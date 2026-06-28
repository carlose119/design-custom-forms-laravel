<?php

namespace App\Filament\Resources\FormResource\Pages;

use App\Filament\Resources\FormResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EditForm extends EditRecord
{
    protected static string $resource = FormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FormResource::previewAction(),
            ActionGroup::make([
                FormResource::shareViaEmailAction(),
                FormResource::embedAction(),
                FormResource::qrCodeAction(),
                FormResource::apiTokenAction(),
                FormResource::exportResponsesAction(),
                FormResource::exportCsvAction(),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical'),
            FormResource::publishAction(),
            FormResource::pauseAction(),
            FormResource::closeAction(),
            DeleteAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        if ($this->hasCombinedRelationManagerTabsWithContent()) {
            return $schema->components([
                $this->getMetricsSection(),
                $this->getRelationManagersContentComponent(),
            ]);
        }

        return $schema->components([
            $this->getMetricsSection(),
            $this->getFormContentComponent(),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function getMetricsSection(): Section
    {
        $record = $this->getRecord();

        $totalResponses = $record->responses()->count();
        $responsesToday = $record->responses()
            ->where('submitted_at', '>=', now()->startOfDay())
            ->count();
        $responsesThisWeek = $record->responses()
            ->where('submitted_at', '>=', now()->startOfWeek())
            ->count();

        $components = [
            TextEntry::make('total_responses')
                ->label('Total Responses')
                ->state($totalResponses),
            TextEntry::make('responses_today')
                ->label('Responses Today')
                ->state($responsesToday),
            TextEntry::make('responses_this_week')
                ->label('Responses This Week')
                ->state($responsesThisWeek),
        ];

        if ($record->max_responses !== null) {
            $percentage = $record->max_responses > 0
                ? round(($totalResponses / $record->max_responses) * 100)
                : 0;

            $components[] = TextEntry::make('response_progress')
                ->label('Progress')
                ->state("{$totalResponses} / {$record->max_responses} ({$percentage}%)");
        }

        return Section::make('Metrics')
            ->description('Basic form analytics')
            ->schema($components)
            ->columns(4)
            ->columnSpanFull();
    }
}
