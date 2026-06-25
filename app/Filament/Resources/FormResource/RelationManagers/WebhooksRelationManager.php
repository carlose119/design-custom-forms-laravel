<?php

namespace App\Filament\Resources\FormResource\RelationManagers;

use App\Models\Webhook;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WebhooksRelationManager extends RelationManager
{
    protected static string $relationship = 'webhooks';

    protected static ?string $title = 'Webhooks';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('url')
                    ->searchable()
                    ->limit(50),
                TextColumn::make('events')
                    ->formatStateUsing(fn ($state): string => is_array($state) ? implode(', ', $state) : (string) $state),
                IconColumn::make('is_active')
                    ->boolean(),
                TextColumn::make('last_triggered_at')
                    ->dateTime()
                    ->placeholder('Never'),
                TextColumn::make('last_status_code')
                    ->placeholder('N/A'),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                Action::make('create')
                    ->label('Add Webhook')
                    ->icon('heroicon-o-plus')
                    ->form([
                        TextInput::make('url')
                            ->label('Webhook URL')
                            ->required()
                            ->url()
                            ->maxLength(2048),
                        TextInput::make('secret')
                            ->label('Secret (optional)')
                            ->helperText('Used for HMAC signature verification.')
                            ->maxLength(255)
                            ->nullable(),
                        CheckboxList::make('events')
                            ->label('Events')
                            ->options([
                                'response.submitted' => 'Response Submitted',
                            ])
                            ->required()
                            ->default(['response.submitted']),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ])
                    ->action(function (array $data): void {
                        $this->getOwnerRecord()->webhooks()->create($data);

                        Notification::make()
                            ->success()
                            ->title('Webhook created')
                            ->send();
                    }),
            ])
            ->recordActions([
                DeleteAction::make(),
            ]);
    }
}
