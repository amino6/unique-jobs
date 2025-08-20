<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;

class LogViewerController extends Controller
{
    /**
     * Display the logs.
     */
    public function index()
    {
        $logFile = storage_path('logs/laravel.log');
        $logs = [];

        if (File::exists($logFile)) {
            $content = File::get($logFile);

            // This regex pattern is the key. It looks for the start of a new log entry.
            // It correctly handles multi-line stack traces or messages.
            $pattern = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (.+?)\.(.+?): (.*)/s';

            preg_match_all($pattern, $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $logs[] = [
                    'timestamp' => $match[1],
                    'env' => $match[2],
                    'level' => strtolower($match[3]),
                    'message' => trim($match[4]),
                ];
            }

            // Reverse the array to show the latest logs first
            $logs = array_reverse($logs);
        }

        return view('logs.index', ['logs' => $logs]);
    }

    /**
     * Clear the log file.
     */
    public function clear()
    {
        $logFile = storage_path('logs/laravel.log');

        if (File::exists($logFile)) {
            File::put($logFile, '');
        }

        return redirect()->route('logs.index')->with('status', 'Logs cleared successfully!');
    }
}
