<?php

namespace App\Filament\Resources\FormResource\RelationManagers;

use App\Filament\Resources\FormResource;
use App\Models\ResponseValue;
use App\Support\ResponseValueFormatter;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResponsesRelationManager extends RelationManager
{
    protected static string $relationship = 'responses';

    protected static ?string $title = 'Responses';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['values.formField']))
            ->columns([
                TextColumn::make('id')
                    ->label('#'),
                TextColumn::make('submitted_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->defaultPaginationPageOption(25)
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
                                    ->formatStateUsing(function (mixed $state, ResponseValue $record): string {
                                        $field = $record->formField;

                                        if ($field === null) {
                                            return '';
                                        }

                                        return ResponseValueFormatter::format(
                                            $field->type,
                                            $state,
                                            $field->options ?? [],
                                        );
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
