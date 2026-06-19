<?php

namespace App\Filament\Resources;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Models\Form;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FormResource extends Resource
{
    protected static ?string $model = Form::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    /**
     * Scope every resource query to the authenticated creator (RNF-13).
     * This is the list-level isolation layer; per-record isolation is handled
     * by FormPolicy.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->maxLength(65535)
                    ->columnSpanFull(),

                Repeater::make('fields')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->maxItems(50)
                    ->reorderable(true)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('type')
                            ->options(FormFieldType::class)
                            ->required()
                            ->native(false)
                            ->columnSpan(1),
                        TextInput::make('label')
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(1),
                        TextInput::make('key')
                            ->maxLength(255)
                            ->helperText('Leave blank to auto-generate from the label.')
                            ->columnSpan(1),
                        Textarea::make('help_text')
                            ->maxLength(65535)
                            ->columnSpan(1),
                        Toggle::make('is_required')
                            ->columnSpan(1),
                        KeyValue::make('options')
                            ->visible(fn (Get $get): bool => FormFieldType::hasOptionsFromValue($get('type')))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->sortable(),
                TextColumn::make('responses_count')
                    ->counts('responses')
                    ->label('Responses'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No forms yet')
            ->recordActions([
                EditAction::make(),
                self::publishAction(),
                self::pauseAction(),
                self::closeAction(),
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('heroicon-o-document-duplicate')
                    ->requiresConfirmation()
                    ->action(function (Form $record, Action $action): void {
                        $copy = $record->duplicate();
                        $action->redirect(self::getUrl('edit', ['record' => $copy]));
                    }),
                DeleteAction::make(),
            ]);
    }

    /**
     * Relation managers rendered as tabs on the Edit page (Fase 3: per-form
     * responses panel). The cross-creator isolation cascade flows from
     * {@see getEloquentQuery()} to every record loaded by these managers.
     *
     * @return array<class-string>
     */
    public static function getRelations(): array
    {
        return [
            ResponsesRelationManager::class,
        ];
    }

    /**
     * Reusable "publish" action: visible when the form is not already
     * published, guarded against zero-field forms, and authorized via the
     * `update` ability (design decision #3). Used as both a row action on
     * the list and a header action on the edit page.
     */
    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label('Publish')
            ->icon('heroicon-o-rocket-launch')
            ->color('success')
            ->authorize('update')
            ->visible(fn (Form $record): bool => $record->status !== FormStatus::Published)
            ->disabled(fn (Form $record): bool => $record->fields()->count() === 0)
            ->action(fn (Form $record) => $record->publish());
    }

    /**
     * Reusable "pause" action: visible only when the form is published.
     */
    public static function pauseAction(): Action
    {
        return Action::make('pause')
            ->label('Pause')
            ->icon('heroicon-o-pause')
            ->color('warning')
            ->authorize('update')
            ->visible(fn (Form $record): bool => $record->status === FormStatus::Published)
            ->action(fn (Form $record) => $record->pause());
    }

    /**
     * Reusable "close" action: visible only when the form is published.
     * Re-openable via the publish action (see canTransitionTo).
     */
    public static function closeAction(): Action
    {
        return Action::make('close')
            ->label('Close')
            ->icon('heroicon-o-lock-closed')
            ->color('gray')
            ->authorize('update')
            ->visible(fn (Form $record): bool => $record->status === FormStatus::Published)
            ->action(fn (Form $record) => $record->close());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForms::route('/'),
            'create' => CreateForm::route('/create'),
            'edit' => EditForm::route('/{record}/edit'),
        ];
    }
}
