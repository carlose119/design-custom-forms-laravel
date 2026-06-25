{{--
    Analytics dashboard view.

    Receives from the Analytics page (Filament\Resources\Pages\Analytics):
      $summary     — header cards: total_responses, responses_today, etc.
      $timeline    — [{date, count}] daily counts for the last 14 days.
      $hourly      — [{hour, count}] responses grouped by hour of day (0-23).
      $breakdowns  — [{field, rows}] per choice-field option breakdown.
      $completionRate — float 0-100.

    All chart rendering is done with inline Tailwind bars — no JS charting
    library is used, so the view is fully self-contained.
--}}
<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Summary header cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Responses</div>
                <div class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">
                    {{ $summary['total_responses'] }}
                </div>
            </x-filament::card>

            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Responses Today</div>
                <div class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">
                    {{ $summary['responses_today'] }}
                </div>
            </x-filament::card>

            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Responses This Week</div>
                <div class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">
                    {{ $summary['responses_this_week'] }}
                </div>
            </x-filament::card>

            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Avg / Day</div>
                <div class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">
                    {{ $summary['avg_per_day'] }}
                </div>
            </x-filament::card>
        </div>

        {{-- Peak day + completion rate --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Peak Day</div>
                <div class="mt-1 text-lg text-gray-900 dark:text-white">
                    @if ($summary['peak_day']['date'])
                        <span class="font-semibold">{{ $summary['peak_day']['date'] }}</span>
                        <span class="text-sm text-gray-500"> · {{ $summary['peak_day']['count'] }} responses</span>
                    @else
                        <span class="text-gray-500">No responses yet</span>
                    @endif
                </div>
            </x-filament::card>

            <x-filament::card>
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Completion Rate</div>
                <div class="mt-1 text-lg text-gray-900 dark:text-white">
                    <span class="font-semibold">{{ $completionRate }}%</span>
                </div>
            </x-filament::card>
        </div>

        {{-- Response timeline (bar chart, 14 days) --}}
        <x-filament::card>
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Response Timeline</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Daily response counts for the last 14 days.</p>

            @php
                $maxTimeline = max(1, max(array_column($timeline, 'count')));
            @endphp

            <div class="mt-4 flex h-40 items-end gap-2">
                @foreach ($timeline as $bucket)
                    <div class="flex flex-1 flex-col items-center">
                        <div
                            class="w-full rounded-t bg-primary-500"
                            style="height: {{ ($bucket['count'] / $maxTimeline) * 100 }}%"
                            title="{{ $bucket['date'] }}: {{ $bucket['count'] }} responses"
                        ></div>
                        <div class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">
                            {{ \Illuminate\Support\Str::substr($bucket['date'], -5) }}
                        </div>
                        <div class="text-xs font-semibold text-gray-900 dark:text-white">
                            {{ $bucket['count'] }}
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::card>

        {{-- Hourly distribution (24 hours) --}}
        <x-filament::card>
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Hourly Distribution</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Responses grouped by hour of day.</p>

            @php
                $maxHourly = max(1, max(array_column($hourly, 'count')));
            @endphp

            <div class="mt-4 flex h-32 items-end gap-1">
                @foreach ($hourly as $bucket)
                    <div class="flex flex-1 flex-col items-center">
                        <div
                            class="w-full rounded-t bg-primary-400"
                            style="height: {{ ($bucket['count'] / $maxHourly) * 100 }}%"
                            title="{{ $bucket['hour'] }}:00 — {{ $bucket['count'] }} responses"
                        ></div>
                        @if ($bucket['hour'] % 3 === 0)
                            <div class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">
                                {{ str_pad((string) $bucket['hour'], 2, '0', STR_PAD_LEFT) }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::card>

        {{-- Field breakdown (one card per choice field) --}}
        <x-filament::card>
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Field Breakdown</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Per-option counts for choice fields.</p>

            @if (empty($breakdowns))
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                    No choice fields in this form yet.
                </p>
            @else
                <div class="mt-4 space-y-4">
                    @foreach ($breakdowns as $block)
                        <div>
                            <div class="text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ $block['field']->label }}
                                <span class="ml-1 text-xs text-gray-500">({{ ucfirst($block['field']->type->value) }})</span>
                            </div>

                            @php
                                $maxBlock = max(1, max(array_column($block['rows'], 'count')));
                            @endphp

                            <div class="mt-2 space-y-1">
                                @foreach ($block['rows'] as $row)
                                    <div class="flex items-center gap-2">
                                        <div class="w-24 truncate text-sm text-gray-700 dark:text-gray-200">
                                            {{ $row['option'] }}
                                        </div>
                                        <div class="flex-1 rounded bg-gray-100 dark:bg-white/5">
                                            <div
                                                class="h-4 rounded bg-primary-500"
                                                style="width: {{ ($row['count'] / $maxBlock) * 100 }}%"
                                            ></div>
                                        </div>
                                        <div class="w-16 text-right text-sm tabular-nums text-gray-700 dark:text-gray-200">
                                            {{ $row['count'] }} ({{ $row['percentage'] }}%)
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::card>
    </div>
</x-filament-panels::page>
