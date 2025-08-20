<?php

namespace App\Jobs;

use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessApiDataJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 5;

    /**
     * The number of seconds the job can be unique for.
     *
     * @var int
     */
    public $uniqueFor = 604800; // 7 days

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $key,
        public bool $dailyQuotaHit = false,
        public bool $hourlyQuotaHit = false,
        public bool $minutesQuotaHit = false,
        public bool $secondsQuotaHit = false,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // --- API Quota Simulation ---
        $dailyQuotaHit = $this->dailyQuotaHit;
        $hourlyQuotaHit = $this->hourlyQuotaHit;
        $minutesQuotaHit = $this->minutesQuotaHit;
        $secondsQuotaHit = $this->secondsQuotaHit;
        // ----------------------------

        // Get tracking data from cache or initialize it for the first run
        $trackingData = $this->getTrackingData();

        // This attempt's run start time
        $runStart = Carbon::now();

        Log::info('Job started at: '.$runStart->toDateTimeString().' — uniqueId: '.$this->uniqueId());
        Log::info('attempts: '.$this->attempts());

        if ($dailyQuotaHit && $this->attempts() < 3) {
            Log::info('Daily quota hit, releasing job for 24 hours');
            $this->logAndReleaseWithDelay($trackingData, $runStart, 87000); // 24 hours + 10 mins

            return;
        }

        if ($hourlyQuotaHit && $this->attempts() < 3) {
            Log::info('Hourly quota hit, releasing job for 1 hour');
            $this->logAndReleaseWithDelay($trackingData, $runStart, 3720); // 1 hour + 2 mins

            return;
        }

        if ($minutesQuotaHit && $this->attempts() < 3) {
            Log::info('Minutes quota hit, releasing job for 1 minute');
            $this->logAndReleaseWithDelay($trackingData, $runStart, 70); // 1 minute + 10 seconds

            return;
        }

        if ($secondsQuotaHit && $this->attempts() < 3) {
            Log::info('Seconds quota hit, releasing job for a few seconds');
            $this->logAndReleaseWithDelay($trackingData, $runStart, 2); // 2 seconds

            return;
        }

        Log::info('Processing data from external API (simulated) and storing in database');
        sleep(rand(1, 3));

        // Final attempt completed
        $this->logFinalCompletion($trackingData, $runStart);
    }

    protected function logAndReleaseWithDelay(array &$trackingData, Carbon $runStart, int $delaySeconds): void
    {
        $endTime = Carbon::now();
        $thisAttemptSeconds = $runStart->diffInSeconds($endTime);

        // 1. Calculate the total duration *up to this point* for the log message.
        //    This includes this attempt's run time and any *previous* delays,
        //    but excludes the delay we are about to add.
        $totalSecondsSoFar = $trackingData['accumulatedRunSeconds']
                             + $thisAttemptSeconds
                             + $trackingData['accumulatedReleaseDelaySeconds'];

        $durationHuman = CarbonInterval::seconds($totalSecondsSoFar)->cascade()->forHumans();

        // 2. Prepare the log message using the value calculated above.
        $lines = [
            sprintf('uniqueId: %s', $this->uniqueId()),
            sprintf('first started at: %s', $trackingData['firstStartedAt']),
            sprintf('job paused at: %s', $endTime->toDateTimeString()),
            sprintf('current run: %ds', $thisAttemptSeconds),
            sprintf('accumulated run (before this run): %ds', $trackingData['accumulatedRunSeconds']),
            sprintf('accumulated releases (before this run): %ds', $trackingData['accumulatedReleaseDelaySeconds']),
            sprintf('added release delay: %ds', $delaySeconds),
            sprintf('total duration so far (pre-release): %s (%ds)', $durationHuman, $totalSecondsSoFar),
        ];

        Log::info(implode(PHP_EOL, array_merge(['---- JOB TIMING PAUSED ----'], $lines, ['---- JOB TIMING END ----'])));

        // 3. Now, update the tracking data that will be persisted for the *next* attempt.
        $trackingData['accumulatedRunSeconds'] += $thisAttemptSeconds;
        $trackingData['accumulatedReleaseDelaySeconds'] += $delaySeconds;

        // 4. Persist the updated tracking data to the cache before releasing.
        $this->updateTrackingData($trackingData);

        // 5. Release the job.
        $this->release($delaySeconds);
    }

    protected function logFinalCompletion(array $trackingData, Carbon $runStart): void
    {
        $endTime = Carbon::now();
        $thisAttemptSeconds = $runStart->diffInSeconds($endTime);

        // Update final numbers
        $trackingData['accumulatedRunSeconds'] += $thisAttemptSeconds;

        $totalSeconds = $trackingData['accumulatedRunSeconds'] + $trackingData['accumulatedReleaseDelaySeconds'];
        $durationHuman = CarbonInterval::seconds($totalSeconds)->cascade()->forHumans();

        $lines = [
            sprintf('uniqueId: %s', $this->uniqueId()),
            sprintf('first started at: %s', $trackingData['firstStartedAt']),
            sprintf('job ended at: %s', $endTime->toDateTimeString()),
            sprintf('last run: %ds', $thisAttemptSeconds),
            sprintf('accumulated run: %ds', $trackingData['accumulatedRunSeconds']),
            sprintf('accumulated releases: %ds', $trackingData['accumulatedReleaseDelaySeconds']),
            sprintf('total duration: %s (%ds)', $durationHuman, $totalSeconds),
        ];

        Log::info(implode(PHP_EOL, array_merge(['==== JOB TIMING COMPLETED ===='], $lines, ['==== JOB TIMING END ===='])));

        // Clean up the cache
        $this->clearTrackingData();
    }

    public function failed(Throwable $exception): void
    {
        // Ensure we clean up the cache if the job fails for any reason
        Log::error('Job '.$this->uniqueId().' has failed. Cleaning up tracking data.', ['exception' => $exception->getMessage()]);
        $this->clearTrackingData();
    }

    public function uniqueId(): string
    {
        return 'process-api-data-'.$this->key;
    }

    protected function getCacheKey(): string
    {
        return 'job_timing_tracker:'.$this->uniqueId();
    }

    protected function getTrackingData(): array
    {
        return Cache::get($this->getCacheKey(), function () {
            // This closure only runs if the key is not found in the cache (i.e., the first attempt)
            return [
                'firstStartedAt' => Carbon::now()->toDateTimeString(),
                'accumulatedRunSeconds' => 0,
                'accumulatedReleaseDelaySeconds' => 0,
            ];
        });
    }

    protected function updateTrackingData(array $data): void
    {
        Cache::put($this->getCacheKey(), $data, now()->addDays(5));
    }

    protected function clearTrackingData(): void
    {
        Cache::forget($this->getCacheKey());
    }

    public function middleware(): array
    {
        return [new WithoutOverlapping($this->uniqueId())->dontRelease()];
    }
}
