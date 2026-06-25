<?php

namespace App\Filament\Resources\FormResource\Pages;

use App\Filament\Resources\FormResource;
use App\Models\Form;
use App\Services\FormAnalyticsService;
use BackedEnum;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only "Analytics" page for a single form.
 *
 * Renders the daily response timeline, per-field breakdowns for choice
 * fields, the hourly distribution, and a header of summary cards. All
 * data is computed by {@see FormAnalyticsService} so the page stays a
 * thin view over the service.
 *
 * Access is gated by the resource's `view` ability, which is wired to
 * the per-record {@see \App\Policies\FormPolicy::view()} — non-owners
 * receive a 403.
 */
class Analytics extends ViewRecord
{
    protected static string $resource = FormResource::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Analytics';

    /**
     * Custom view that renders the analytics layout. The view receives a
     * `summary`, `timeline`, `hourly`, `fields` and `breakdowns` payload
     * via {@see getViewData()}.
     */
    protected string $view = 'filament.pages.analytics';

    /**
     * Header — no actions for now; creators can jump back to the Edit
     * page via the resource sub-navigation.
     *
     * @return array<int, \Filament\Actions\Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * Title shown above the analytics dashboard. Falls back to the
     * default "View {title}" when the static title is not configured.
     */
    public function getTitle(): string
    {
        return 'Analytics — '.$this->getRecord()->title;
    }

    /**
     * Payload forwarded to the Blade view. All the data is computed
     * once per request — the view is rendered with the result already
     * computed so the template stays free of business logic.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var Form $form */
        $form = $this->getRecord();

        $service = app(FormAnalyticsService::class);

        $summary = $service->summary($form);
        $timeline = $service->responseTimeline($form, 14);
        $hourly = $service->hourlyDistribution($form);

        $breakdowns = [];
        foreach ($form->fields()->get() as $field) {
            if (! $field->type->hasOptions()) {
                continue;
            }
            $breakdowns[] = [
                'field' => $field,
                'rows' => $service->fieldBreakdown($form, $field),
            ];
        }

        return [
            'summary' => $summary,
            'timeline' => $timeline,
            'hourly' => $hourly,
            'breakdowns' => $breakdowns,
            'completionRate' => $service->completionRate($form),
        ];
    }
}
