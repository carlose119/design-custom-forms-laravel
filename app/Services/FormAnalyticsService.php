<?php

namespace App\Services;

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use App\Models\ResponseValue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only analytics over a form's responses.
 *
 * All methods are pure: they query the database but never mutate state.
 * Time-based windows honor `Carbon::setTestNow()` so tests can pin a
 * deterministic "now" and the analytics are reproducible.
 */
class FormAnalyticsService
{
    /**
     * Daily response counts for the last $days days, oldest first.
     *
     * Days with zero responses are still present in the returned array so
     * the chart always renders a continuous timeline. Each row carries the
     * `date` (Y-m-d string) and the `count` of responses submitted on that
     * day. The final day is "today" — the window is inclusive on both ends.
     *
     * @return array<int, array{date: string, count: int}>
     */
    public function responseTimeline(Form $form, int $days = 30): array
    {
        $end = now()->startOfDay();
        $start = (clone $end)->subDays($days - 1);

        $counts = $form->responses()
            ->where('submitted_at', '>=', $start)
            ->where('submitted_at', '<', (clone $end)->addDay())
            ->get(['submitted_at'])
            ->groupBy(fn ($r) => $r->submitted_at->format('Y-m-d'))
            ->map->count();

        $timeline = [];
        for ($i = 0; $i < $days; $i++) {
            $date = (clone $start)->addDays($i)->format('Y-m-d');
            $timeline[] = [
                'date' => $date,
                'count' => (int) ($counts[$date] ?? 0),
            ];
        }

        return $timeline;
    }

    /**
     * Completion rate as a percentage 0-100.
     *
     * V1 simplification (per spec): with no `max_responses` we return 100
     * because we do not yet track page views, so visitor counts are
     * unavailable. When `max_responses` is set, the rate is the
     * (current responses / cap) * 100. The result is clamped to 100 to
     * avoid surprising values when a form is over its cap.
     */
    public function completionRate(Form $form): float
    {
        if ($form->max_responses === null) {
            return 100.0;
        }

        $total = $form->responses()->count();

        return min(100.0, round(($total / $form->max_responses) * 100, 2));
    }

    /**
     * Per-option counts for a choice field (radio/checkbox/select).
     *
     * For radio and select, each response has exactly one option value.
     * For checkbox, each response can carry multiple options — every
     * selected option counts once per response. The returned rows are
     * sorted by descending count (ties broken by option label) and the
     * percentage is computed over the total selections (sum of counts).
     *
     * Returns an empty array for non-choice fields, even if the field has
     * response values, because the per-option breakdown is meaningless
     * for free-text inputs.
     *
     * @return array<int, array{option: string, count: int, percentage: float}>
     */
    public function fieldBreakdown(Form $form, FormField $field): array
    {
        if (! $field->type->hasOptions()) {
            return [];
        }

        $options = array_values($field->options ?? []);

        if (empty($options)) {
            return [];
        }

        // Eager-load formField because ResponseValue::getValueAttribute uses
        // the related field's type to decide whether to JSON-decode the
        // stored value (checkbox) or hand it back as a raw string.
        $values = ResponseValue::query()
            ->with('formField:id,type')
            ->where('form_field_id', $field->id)
            ->whereHas('response', fn ($q) => $q->where('form_id', $form->id))
            ->get();

        $counts = array_fill_keys($options, 0);

        foreach ($values as $value) {
            $decoded = $value->value;

            if (is_array($decoded)) {
                // Checkbox: multiple selections per response.
                foreach ($decoded as $option) {
                    $option = (string) $option;
                    if (array_key_exists($option, $counts)) {
                        $counts[$option]++;
                    }
                }

                continue;
            }

            $option = (string) $decoded;
            if (array_key_exists($option, $counts)) {
                $counts[$option]++;
            }
        }

        $total = array_sum($counts);

        return Collection::make($counts)
            ->map(function (int $count, string $option) use ($total): array {
                $percentage = $total > 0
                    ? round(($count / $total) * 100, 2)
                    : 0.0;

                return [
                    'option' => $option,
                    'count' => $count,
                    'percentage' => $percentage,
                ];
            })
            ->sortByDesc('count')
            ->sortBy('option', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Response counts grouped by hour of day (0-23).
     *
     * Every hour bucket is present in the returned array even when its
     * count is zero, so the bar chart always has 24 columns. The bucket
     * key is the integer hour in 24-hour format.
     *
     * @return array<int, array{hour: int, count: int}>
     */
    public function hourlyDistribution(Form $form): array
    {
        $counts = $form->responses()
            ->get(['submitted_at'])
            ->groupBy(fn ($r) => (int) $r->submitted_at->format('G'))
            ->map->count();

        $distribution = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $distribution[] = [
                'hour' => $hour,
                'count' => (int) ($counts[$hour] ?? 0),
            ];
        }

        return $distribution;
    }

    /**
     * Top-level summary used by the Analytics page header cards.
     *
     * @return array{
     *   total_responses: int,
     *   responses_today: int,
     *   responses_this_week: int,
     *   responses_this_month: int,
     *   avg_per_day: float,
     *   peak_day: array{date: string|null, count: int}
     * }
     */
    public function summary(Form $form): array
    {
        $total = $form->responses()->count();
        $today = $form->responses()
            ->where('submitted_at', '>=', now()->startOfDay())
            ->count();
        $thisWeek = $form->responses()
            ->where('submitted_at', '>=', now()->startOfWeek())
            ->count();
        $thisMonth = $form->responses()
            ->where('submitted_at', '>=', now()->startOfMonth())
            ->count();

        // Peak day: find the date with the most responses. Done in PHP
        // so the daily bucket can be reused later if more consumers join.
        $byDate = $form->responses()
            ->get(['submitted_at'])
            ->groupBy(fn ($r) => $r->submitted_at->format('Y-m-d'))
            ->map->count()
            ->sortDesc();

        $peakDate = $byDate->keys()->first();
        $peakCount = $peakDate !== null ? (int) $byDate->first() : 0;

        // avg_per_day: total responses divided by the number of distinct
        // calendar days on which at least one response was submitted.
        // When the form has no responses, the average is 0.
        $distinctDays = max(1, $byDate->count());
        $avgPerDay = $total > 0
            ? round($total / $distinctDays, 2)
            : 0.0;

        return [
            'total_responses' => $total,
            'responses_today' => $today,
            'responses_this_week' => $thisWeek,
            'responses_this_month' => $thisMonth,
            'avg_per_day' => $avgPerDay,
            'peak_day' => [
                'date' => $peakDate,
                'count' => $peakCount,
            ],
        ];
    }
}
