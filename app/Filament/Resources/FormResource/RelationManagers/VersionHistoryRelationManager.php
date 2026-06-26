<?php

namespace App\Filament\Resources\FormResource\RelationManagers;

use App\Models\FormVersion;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VersionHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Version History';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('version_number')
                    ->label('Version')
                    ->sortable()
                    ->badge(),
                TextColumn::make('change_summary')
                    ->label('Summary')
                    ->placeholder('No summary')
                    ->limit(50),
                TextColumn::make('createdBy.name')
                    ->label('Changed by')
                    ->placeholder('System'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('version_number', 'desc')
            ->recordActions([
                Action::make('restore')
                    ->label('Restore')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Restore Version')
                    ->modalDescription('This will revert the form to this version. A new version will be created.')
                    ->action(function (FormVersion $record): void {
                        $form = $record->form;
                        $snapshot = $record->snapshot;

                        // Revert form attributes
                        $form->update([
                            'title' => $snapshot['title'] ?? $form->title,
                            'description' => $snapshot['description'] ?? $form->description,
                            'notify_on_response' => $snapshot['notify_on_response'] ?? $form->notify_on_response,
                            'single_response' => $snapshot['single_response'] ?? $form->single_response,
                            'closure_message' => $snapshot['closure_message'] ?? $form->closure_message,
                            'opens_at' => $snapshot['opens_at'] ?? $form->opens_at,
                            'closes_at' => $snapshot['closes_at'] ?? $form->closes_at,
                            'max_responses' => $snapshot['max_responses'] ?? $form->max_responses,
                            'brand_primary_color' => $snapshot['brand_primary_color'] ?? $form->brand_primary_color,
                            'brand_background_color' => $snapshot['brand_background_color'] ?? $form->brand_background_color,
                            'brand_logo_url' => $snapshot['brand_logo_url'] ?? $form->brand_logo_url,
                        ]);

                        // Restore fields: delete current, recreate from snapshot
                        $form->fields()->delete();
                        if (isset($snapshot['fields']) && is_array($snapshot['fields'])) {
                            foreach ($snapshot['fields'] as $index => $fieldData) {
                                $form->fields()->create($fieldData);
                            }
                        }

                        Notification::make()
                            ->success()
                            ->title('Version restored')
                            ->body("Form reverted to version {$record->version_number}. A new version has been created.")
                            ->send();
                    })
                    ->visible(fn (FormVersion $record): bool => $record->version_number !== $record->form->versions()->max('version_number')),
            ]);
    }
}
