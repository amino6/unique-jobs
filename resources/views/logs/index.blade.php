<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laravel Log Viewer</title>
    {{-- Tailwind CSS via CDN --}}
    <script src="https://cdn.tailwindcss.com"></script>
    {{-- Alpine.js for interactivity (collapsible stack traces) --}}
    <script src="//unpkg.com/alpinejs" defer></script>

    <style>
        body {
            background-color: #f1f5f9; /* A lighter gray */
        }
        /* Style for the pre-wrap code blocks */
        .log-entry-message {
            white-space: pre-wrap;
            word-wrap: break-word;
            font-family: 'Fira Code', 'Courier New', monospace;
            font-size: 0.9rem;
            line-height: 1.6;
        }
    </style>
</head>
<body class="p-4 md:p-8">

<div class="max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-gray-800">Application Logs 📜</h1>
        <div class="flex justify-between items-center mb-6">
            <form action="{{ route('logs.clear') }}" method="POST" onsubmit="return confirm('Are you sure you want to clear the logs?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-4 py-2 bg-red-600 text-white font-semibold rounded-lg shadow-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-opacity-75">
                    Clear Logs
                </button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4" role="alert">
            <p>{{ session('status') }}</p>
        </div>
    @endif

    <div class="space-y-4">
        @forelse ($logs as $log)
            @php
                // --- Configuration for log levels ---
                $levelStyles = [
                    'emergency' => ['icon' => '🔥', 'color' => 'red'],
                    'alert'     => ['icon' => '🚨', 'color' => 'red'],
                    'critical'  => ['icon' => '💥', 'color' => 'red'],
                    'error'     => ['icon' => '❌', 'color' => 'red'],
                    'warning'   => ['icon' => '⚠️', 'color' => 'yellow'],
                    'notice'    => ['icon' => '📝', 'color' => 'blue'],
                    'info'      => ['icon' => 'ℹ️', 'color' => 'sky'],
                    'debug'     => ['icon' => '🐞', 'color' => 'gray'],
                ];
                $style = $levelStyles[strtolower($log['level'])] ?? ['icon' => '❓', 'color' => 'gray'];
                $badgeColorClass = "bg-{$style['color']}-100 text-{$style['color']}-800";

                // --- Logic for highlighting specific keywords ---
                $message = e($log['message']); // Escape the entire message first for security


                $keywordsToHighlight = [
                    e('==== JOB TIMING END ====')       => 'bg-red-200 text-red-900', // 🔴 red style
                ];

                foreach ($keywordsToHighlight as $keyword => $classes) {
                    $replacement = '<div class="my-2 p-2 w-full '.$classes.' font-bold rounded-md text-center">'
                                . $keyword
                                . '</div>';
                    $message = str_replace($keyword, $replacement, $message);
                }

                $highlightedMessage = $message;

                // --- Logic to separate the stack trace ---
                $mainMessage = $highlightedMessage;
                $stackTrace = null;
                $traceDelimiter = 'Stack trace:';
                if (str_contains($log['message'], $traceDelimiter)) {
                    $parts = explode($traceDelimiter, $log['message'], 2);

                    // Re-apply highlighting for just the main part
                    $mainMessage = e($parts[0]);
                    foreach ($keywordsToHighlight as $keyword => $classes) {
                        $replacement = '<div class="my-2 p-2 w-full '.$classes.' font-bold rounded-md text-center">'
                                    . $keyword
                                    . '</div>';
                        $mainMessage = str_replace($keyword, $replacement, $mainMessage);
                    }

                    $stackTrace = e($traceDelimiter . $parts[1]);
                }

                $keywordsToHighlight = [
                    e('---- JOB TIMING PAUSED ----'),
                    e('---- JOB TIMING END ----'),
                    e('==== JOB TIMING COMPLETED ===='),
                ];
                $highlightedReplacements = [];
                foreach ($keywordsToHighlight as $keyword) {
                    // **MODIFIED PART**: Use a <div> for a full-width, block-level highlight.
                    $highlightedReplacements[] = '<div class="my-2 p-2 w-full bg-yellow-200 text-yellow-900 font-bold rounded-md text-center">' . $keyword . '</div>';
                }
                $highlightedMessage = str_replace($keywordsToHighlight, $highlightedReplacements, $message);

                // --- Logic to separate the stack trace for collapsing ---
                $mainMessage = $highlightedMessage;
                $stackTrace = null;
                $traceDelimiter = 'Stack trace:';
                if (str_contains($log['message'], $traceDelimiter)) {
                    $parts = explode($traceDelimiter, $log['message'], 2);
                    // Re-apply highlighting to the main message part only
                    $mainMessage = str_replace($keywordsToHighlight, $highlightedReplacements, e($parts[0]));
                    $stackTrace = e($traceDelimiter . $parts[1]); // Escape the stack trace part
                }
            @endphp

            <div x-data="{ open: false }" class="bg-white shadow-md rounded-lg overflow-hidden">
                {{-- Log Header --}}
                <div class="p-4 flex justify-between items-center border-b border-gray-200">
                    <div class="flex items-center space-x-3">
                        <span class="text-xl">{{ $style['icon'] }}</span>
                        <span class="text-xs font-bold uppercase tracking-wider px-2 py-1 rounded-full {{ $badgeColorClass }}">
                            {{ $log['level'] }}
                        </span>
                        <span class="text-gray-500 font-mono text-sm">{{ $log['timestamp'] }}</span>
                    </div>
                    @if($stackTrace)
                        <button @click="open = !open" class="text-sm font-medium text-sky-600 hover:text-sky-800 focus:outline-none">
                            <span x-show="!open">Show Details</span>
                            <span x-show="open">Hide Details</span>
                        </button>
                    @endif
                </div>

                {{-- Log Message Body --}}
                <div class="p-4">
                    <code class="text-gray-800 log-entry-message">{!! $mainMessage !!}</code>
                </div>

                {{-- Collapsible Stack Trace --}}
                @if($stackTrace)
                    <div x-show="open" class="bg-gray-50 p-4 border-t border-gray-200" style="display: none;">
                        <h4 class="font-bold text-md text-gray-700 mb-2">Stack Trace</h4>
                        <pre><code class="text-red-700 text-sm log-entry-message">{!! $stackTrace !!}</code></pre>
                    </div>
                @endif
            </div>

        @empty
            <div class="bg-white shadow-lg rounded-lg p-12 text-center">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">No Logs Found</h3>
                <p class="mt-1 text-sm text-gray-500">The log file is currently empty.</p>
            </div>
        @endforelse
    </div>
</div>

</body>
</html>