<?php

namespace App\Filament\Resources\FormResource\RelationManagers;

use App\Enums\FormFieldType;
use App\Filament\Resources\FormResource;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Support\ResponseValueFormatter;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class ResponsesRelationManager extends RelationManager
{
    protected static string $relationship = 'responses';

    protected static ?string $title = 'Responses';

    /**
     * Highest response ID observed during this component mount. Seeded in
     * mount() from the current max and advanced by checkForNewResponses()
     * on each render/poll tick. The property is intentionally public so
     * tests can assert its state directly.
     */
    public ?int $lastSeenMaxId = null;

    public function mount(): void
    {
        parent::mount();

        $this->lastSeenMaxId = (int) (Response::where('form_id', $this->ownerRecord->id)->max('id') ?? 0);
    }

    /**
     * Override the Livewire render() entry point so the new-response check
     * runs on every request — initial render, every poll tick, and every
     * $refresh. This piggybacks the existing wire:poll('10s.visible')
     * directive: no extra JS, no extra HTTP request, and the visibility
     * gating is inherited for free.
     */
    public function render(): View
    {
        $this->checkForNewResponses();

        return parent::render();
    }

    /**
     * Compare the form's current max response id against the baseline
     * captured in $lastSeenMaxId. If it advanced, dispatch a single
     * notification whose title collapses the burst count and advance the
     * baseline. Deletions never decrease $lastSeenMaxId, so a delete-only
     * tick is a no-op (max id is null, which compares as <= baseline).
     *
     * The burst count is computed with a row count restricted to ids
     * strictly greater than the baseline, not as (max - baseline).
     * Auto-increment gaps (caused by rolled-back inserts or prior deletes)
     * would otherwise inflate the count and report more "new" responses
     * than actually exist.
     */
    protected function checkForNewResponses(): void
    {
        $currentMax = (int) (Response::where('form_id', $this->ownerRecord->id)->max('id') ?? 0);

        if ($currentMax <= (int) $this->lastSeenMaxId) {
            return;
        }

        $newCount = Response::where('form_id', $this->ownerRecord->id)
            ->where('id', '>', $this->lastSeenMaxId)
            ->count();

        $this->lastSeenMaxId = $currentMax;

        if ($newCount === 0) {
            return;
        }

        $title = $newCount === 1
            ? '1 new response'
            : "{$newCount} new responses";

        Notification::make()
            ->success()
            ->title($title)
            ->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['values.formField']))
            ->searchUsing(function (Builder $query, string $search): void {
                $query->whereHas('values', fn ($vq) => $vq->where('value', 'like', "%{$search}%"));
            })
            ->columns([
                TextColumn::make('id')
                    ->label('#'),
                TextColumn::make('submitted_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->defaultPaginationPageOption(25)
            ->searchable()
            ->filters([
                Filter::make('submitted_at')
                    ->form([
                        DatePicker::make('submitted_from')->label('From'),
                        DatePicker::make('submitted_until')->label('Until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['submitted_from'], fn ($q, $date) => $q->where('submitted_at', '>=', $date))
                            ->when($data['submitted_until'], fn ($q, $date) => $q->where('submitted_at', '<=', $date));
                    }),
            ])
            // Livewire poll: every 10s, only when the tab is visible
            // (RNF-04 / realtime-responses capability). The value is
            // interpolated directly into the directive so the
            // `wire:poll.10s.visible` attribute is emitted.
            ->poll('10s.visible')
            ->headerActions([
                FormResource::exportResponsesAction(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->infolist(fn (Schema $schema): Schema => $schema->components([
                        RepeatableEntry::make('values')
                            ->schema([
                                TextEntry::make('formField.label')
                                    ->label('Field'),
                                TextEntry::make('value')
                                    ->html()
                                    ->formatStateUsing(function (mixed $state, ResponseValue $record): string {
                                        $field = $record->formField;

                                        if ($field === null) {
                                            return '';
                                        }

                                        $formatted = ResponseValueFormatter::format(
                                            $field->type,
                                            $state,
                                            $field->options ?? [],
                                        );

                                        if ($field->type === FormFieldType::File && $formatted !== '') {
                                            return '<a href="' . $formatted . '" target="_blank" rel="noopener" class="text-primary-600 underline">' . $formatted . '</a>';
                                        }

                                        return $formatted;
                                    }),
                            ]),
                        KeyValueEntry::make('metadata')
                            ->keyLabel('Key')
                            ->valueLabel('Value'),
                    ])),
                DeleteAction::make(),
            ]);
    }
}
