<?php

namespace App\Filament\Resources;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Exports\ResponseCsvExport;
use App\Exports\ResponseExport;
use App\Filament\Resources\FormResource\Pages\Analytics;
use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Filament\Resources\FormResource\RelationManagers\VersionHistoryRelationManager;
use App\Filament\Resources\FormResource\RelationManagers\WebhooksRelationManager;
use App\Mail\FormShareMail;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormTemplate;
use App\Models\User;
use App\Services\QrCodeGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Maatwebsite\Excel\Facades\Excel;

use function Livewire\store;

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
                Select::make('template_id')
                    ->label('Start from template')
                    ->options(fn () => FormTemplate::active()->pluck('name', 'id'))
                    ->placeholder('No template — build from scratch')
                    ->searchable()
                    ->nullable()
                    ->columnSpanFull()
                    ->visible(fn (?string $operation): bool => $operation === 'create')
                    ->rule(function () {
                        return function (string $attribute, mixed $value, \Closure $fail): void {
                            if ($value !== null && ! FormTemplate::active()->find($value)) {
                                $fail('The selected template is not available.');
                            }
                        };
                    }),
                TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->maxLength(65535)
                    ->columnSpanFull(),

                Section::make('Availability')
                    ->description('Bound the response window and cap submissions. Leave blank to keep the form open with no limit.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DateTimePicker::make('opens_at')
                            ->label('Opens at')
                            ->placeholder('No opening date')
                            ->native(false)
                            ->seconds(false),
                        DateTimePicker::make('closes_at')
                            ->label('Closes at')
                            ->placeholder('No closing date')
                            ->native(false)
                            ->seconds(false)
                            // Cross-field rule: closes_at must be on or after
                            // opens_at when both are set. The closure returns
                            // [] when opens_at is empty, which short-circuits
                            // the rule without triggering the validation.
                            ->rule(function (Get $get): array {
                                $opensAt = $get('opens_at');

                                if (! $opensAt) {
                                    return [];
                                }

                                $reference = $opensAt instanceof \DateTimeInterface
                                    ? $opensAt->format('Y-m-d H:i:s')
                                    : (string) $opensAt;

                                return ['after_or_equal:'.$reference];
                            }),
                        TextInput::make('max_responses')
                            ->label('Max responses (cupo)')
                            ->placeholder('No limit')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(4294967295)
                            ->columnSpanFull(),
                    ]),

                Section::make('Settings')
                    ->description('Notification preferences and custom messages for this form.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('notify_on_response')
                            ->label('Email notification on new response')
                            ->helperText('Send an email when a response is submitted.')
                            ->default(true),
                        Toggle::make('single_response')
                            ->label('Single response per respondent')
                            ->helperText('Limit each respondent to one submission using a browser cookie.')
                            ->default(false),
                        Textarea::make('closure_message')
                            ->label('Closure message')
                            ->helperText('Custom message shown when the form is not available. Leave blank for default.')
                            ->maxLength(65535)
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Branding')
                    ->description('Customize the look and feel of the public form. Leave blank for defaults.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        ColorPicker::make('brand_primary_color')
                            ->label('Primary color')
                            ->placeholder('#3B82F6')
                            ->nullable(),
                        ColorPicker::make('brand_background_color')
                            ->label('Background color')
                            ->placeholder('#FFFFFF')
                            ->nullable(),
                        TextInput::make('brand_logo_url')
                            ->label('Logo URL')
                            ->placeholder('https://example.com/logo.png')
                            ->maxLength(2048)
                            ->nullable()
                            ->columnSpanFull(),
                    ]),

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
                        // NOTE: ->visible() doesn't work inside Repeater with
                        // relationship() for nested JSON keys or reactivity.
                        // Fields are always visible; users fill what's relevant.
                        KeyValue::make('options')
                            ->label('Options')
                            ->helperText('Key-value pairs for Radio, Checkbox, and Select fields.')
                            ->columnSpanFull(),
                        KeyValue::make('allowed_mimes')
                            ->label('Allowed MIME types')
                            ->helperText('e.g. application/pdf, image/jpeg — for File fields only.')
                            ->columnSpanFull(),
                        TextInput::make('max_file_size')
                            ->label('Max file size')
                            ->numeric()
                            ->minValue(1)
                            ->suffix('KB')
                            ->nullable()
                            ->columnSpan(1),

                        // ── Validation (flat — Section/Fieldset inside Repeater
                        // causes state-scope issues due to
                        // EntanglesStateWithSingularRelationship trait) ──
                        Placeholder::make('_validation_header')
                            ->label('Validation')
                            ->content('Optional rules enforced on the public form.')
                            ->columnSpanFull(),
                        TextInput::make('validation_rules.min_length')
                            ->label('Min length')
                            ->numeric()
                            ->minValue(0)
                            ->nullable()
                            ->columnSpan(1)
                            ->visible(fn (Get $get): bool => self::supportsTextOverlay($get('type'))),
                        TextInput::make('validation_rules.max_length')
                            ->label('Max length')
                            ->numeric()
                            ->minValue(0)
                            ->nullable()
                            ->columnSpan(1)
                            ->visible(fn (Get $get): bool => self::supportsTextOverlay($get('type'))),
                        TextInput::make('validation_rules.pattern')
                            ->label('Pattern (regex)')
                            ->maxLength(255)
                            ->helperText('Stored raw; wrapped with /…/ at rule-construction.')
                            ->columnSpan(1)
                            ->visible(fn (Get $get): bool => self::supportsTextOverlay($get('type')))
                            ->rule(function (Get $get) {
                                $pattern = $get('validation_rules.pattern');

                                if ($pattern === null || $pattern === '') {
                                    return [];
                                }

                                if (@preg_match('/'.$pattern.'/', '') === false) {
                                    return function (string $attribute, mixed $value, \Closure $fail): void {
                                        $fail('The pattern is not a valid regular expression.');
                                    };
                                }

                                return [];
                            }),
                        TextInput::make('validation_rules.min_value')
                            ->label('Min value')
                            ->numeric()
                            ->nullable()
                            ->columnSpan(1)
                            ->visible(fn (Get $get): bool => self::isNumberType($get('type'))),
                        TextInput::make('validation_rules.max_value')
                            ->label('Max value')
                            ->numeric()
                            ->nullable()
                            ->columnSpan(1)
                            ->visible(fn (Get $get): bool => self::isNumberType($get('type'))),

                        // ── Conditional Logic ──
                        // NOTE: $get() inside a Repeater item cannot traverse
                        // nested JSON state for existing records (Filament v5
                        // limitation with CanEntangleWithSingularRelationships).
                        // All fields are always visible; the public form's
                        // evaluateConditions() checks the `enabled` flag.
                        Placeholder::make('_conditional_header')
                            ->label('Conditional Logic')
                            ->content('Show or hide this field based on other field values.')
                            ->columnSpanFull(),
                        Toggle::make('conditional_rules.enabled')
                            ->label('Enable conditional logic')
                            ->default(false)
                            ->columnSpan(2),
                        Select::make('conditional_rules.action')
                            ->label('Action')
                            ->options([
                                'show' => 'Show this field when…',
                                'hide' => 'Hide this field when…',
                            ])
                            ->default('show')
                            ->nullable()
                            ->columnSpan(1),
                        Select::make('conditional_rules.rules.0.field_id')
                            ->label('Source field')
                            ->options(function (Get $get) {
                                $fields = $get('../../fields') ?? [];
                                $options = [];
                                foreach ($fields as $index => $fieldData) {
                                    $id = $fieldData['id'] ?? $index;
                                    $label = $fieldData['label'] ?? "Field #{$id}";
                                    $options[$id] = $label;
                                }

                                return $options;
                            })
                            ->searchable()
                            ->nullable()
                            ->columnSpan(1),
                        Select::make('conditional_rules.rules.0.operator')
                            ->label('Operator')
                            ->options([
                                'equals' => 'Equals',
                                'not_equals' => 'Not equals',
                                'contains' => 'Contains',
                            ])
                            ->default('equals')
                            ->nullable()
                            ->columnSpan(1),
                        TextInput::make('conditional_rules.rules.0.value')
                            ->label('Value')
                            ->nullable()
                            ->columnSpan(1),
                    ]),

                Section::make('Translations')
                    ->description('Add translations for other languages. The default language (Spanish) uses the main form fields above.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        Repeater::make('translations')
                            ->relationship()
                            ->columns(2)
                            ->collapsible()
                            ->defaultItems(0)
                            ->schema([
                                Select::make('locale')
                                    ->options(['en' => 'English', 'pt' => 'Portuguese'])
                                    ->required()
                                    ->columnSpan(1),
                                TextInput::make('title')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpan(1),
                                Textarea::make('description')
                                    ->maxLength(65535)
                                    ->nullable()
                                    ->columnSpan(2),
                            ]),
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
            ->filters([
                SelectFilter::make('status')
                    ->options(FormStatus::class),
            ])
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
            WebhooksRelationManager::class,
            VersionHistoryRelationManager::class,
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

    /**
     * Reusable "preview" action: opens the preview route in a new tab.
     */
    public static function previewAction(): Action
    {
        return Action::make('preview')
            ->label('Preview')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->authorize('update')
            ->url(fn (Form $record): string => route('forms.preview', $record->id))
            ->openUrlInNewTab();
    }

    /**
     * Reusable "QR code" action: shows a modal with a scannable QR
     * code pointing to the form's public URL. The modal exposes the
     * URL as a copyable input and a one-click SVG download so creators
     * can print the QR on flyers, posters, etc.
     *
     * The QR is generated on demand by {@see QrCodeGenerator}
     * and rendered as inline SVG, so the modal works for any form
     * status (draft/published/paused/closed) and stays self-contained —
     * no extra HTTP route is required.
     */
    public static function qrCodeAction(): Action
    {
        return Action::make('qrCode')
            ->label('QR Code')
            ->icon('heroicon-o-qr-code')
            ->color('gray')
            ->authorize('view')
            ->modalHeading('QR Code')
            ->modalDescription('Scan this QR code with a mobile device to open the form.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (Form $record): View {
                $generator = app(QrCodeGenerator::class);
                $url = url('/f/'.$record->slug);

                return view('filament.forms.actions.qr-code', [
                    'svg' => $generator->generate($url),
                    'dataUri' => $generator->dataUri($url),
                    'url' => $url,
                    'filename' => 'form-'.$record->slug.'-qr.svg',
                ]);
            });
    }

    /**
     * Reusable "API Token" action: lets the creator mint a personal
     * access token (Sanctum) for the v1 REST API. The modal asks for
     * a human-readable name (e.g. "Zapier integration") so the token
     * is identifiable later in the database.
     *
     * The plaintext token is returned exactly once via a Filament
     * notification (the modal is form-only — the token is NEVER
     * persisted in plaintext). Sanctum stores the SHA-256 hash on
     * the user, so the plaintext cannot be recovered after the
     * notification is dismissed. The creator must copy the token
     * immediately and store it in their secret manager of choice.
     *
     * Available for any form regardless of status — the token
     * authorizes API access to the creator's own account, not the
     * form itself, so a draft form can still issue tokens.
     */
    public static function apiTokenAction(): Action
    {
        return Action::make('apiToken')
            ->label('API Token')
            ->icon('heroicon-o-key')
            ->color('gray')
            ->authorize('view')
            ->modalHeading('Generate API Token')
            ->modalDescription('Mint a personal access token to access this form\'s data via the REST API. The plaintext token is shown only once.')
            ->modalSubmitActionLabel('Generate Token')
            ->form([
                TextInput::make('name')
                    ->label('Token name')
                    ->placeholder('e.g. Zapier integration')
                    ->helperText('A human-readable label so you can identify this token later.')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data) {
                /** @var User $user */
                $user = auth()->user();

                // createToken returns a NewAccessToken whose
                // `plainTextToken` property is the only handle the
                // creator will ever have to the token. The DB row
                // stores the SHA-256 hash only.
                $newToken = $user->createToken($data['name']);

                Notification::make()
                    ->success()
                    ->title('API Token Generated')
                    ->body('Copy this token now — it will not be shown again. Token: '.$newToken->plainTextToken)
                    ->persistent()
                    ->send();
            });
    }

    /**
     * Reusable "embed" action: shows a modal with the iframe embed code
     * for the form, ready to copy and paste into external websites.
     */
    public static function embedAction(): Action
    {
        return Action::make('embed')
            ->label('Get Embed Code')
            ->icon('heroicon-o-code-bracket')
            ->color('gray')
            ->authorize('update')
            ->modalHeading('Embed Code')
            ->modalDescription('Copy the code below to embed this form on an external website.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->form([
                Textarea::make('embed_code')
                    ->label('Embed Code')
                    ->rows(3)
                    ->disabled()
                    ->default(fn (Form $record): string => '<iframe src="'.url('/embed/'.$record->slug).'" width="100%" height="600" frameborder="0"></iframe>'),
                Textarea::make('embed_url')
                    ->label('Direct URL')
                    ->rows(1)
                    ->disabled()
                    ->default(fn (Form $record): string => url('/embed/'.$record->slug)),
            ]);
    }

    /**
     * Build the export filename using the form's slug and the current date
     * (ISO Y-m-d) so files sort lexicographically. Centralized here so the
     * two header mounts and the test all use the same builder.
     */
    public static function exportFilename(Form $form): string
    {
        return 'form-'.$form->slug.'-responses-'.now()->format('Y-m-d').'.xlsx';
    }

    /**
     * Build the CSV export filename using the form's slug and the current
     * date (ISO Y-m-d) so files sort lexicographically.
     */
    public static function exportCsvFilename(Form $form): string
    {
        return 'form-'.$form->slug.'-responses-'.now()->format('Y-m-d').'.csv';
    }

    /**
     * Whether the given field type accepts the text/email length + pattern
     * overlay keys. Mirrors the keys {@see FormField::getValidationRules()}
     * reads from `validation_rules`; kept in sync by referencing the enum
     * values so adding a new text-like type updates both call sites.
     */
    public static function supportsTextOverlay(string|FormFieldType|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        $type = $value instanceof FormFieldType
            ? $value
            : FormFieldType::tryFrom($value);

        if ($type === null) {
            return false;
        }

        return in_array($type, [
            FormFieldType::Text,
            FormFieldType::Textarea,
            FormFieldType::Email,
        ], true);
    }

    /**
     * Whether the given field type is the number type, accepting the
     * min_value/max_value overlay keys.
     */
    public static function isNumberType(string|FormFieldType|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        $type = $value instanceof FormFieldType
            ? $value
            : FormFieldType::tryFrom($value);

        return $type === FormFieldType::Number;
    }

    /**
     * Whether the given field type is the file type, accepting
     * allowed_mimes and max_file_size configuration.
     */
    public static function isFileType(string|FormFieldType|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        $type = $value instanceof FormFieldType
            ? $value
            : FormFieldType::tryFrom($value);

        return $type === FormFieldType::File;
    }

    /**
     * Whether the given field type requires options (Radio, Checkbox, Select).
     */
    public static function isChoiceType(string|FormFieldType|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        $type = $value instanceof FormFieldType
            ? $value
            : FormFieldType::tryFrom($value);

        return in_array($type, [
            FormFieldType::Radio,
            FormFieldType::Checkbox,
            FormFieldType::Select,
        ], true);
    }

    /**
     * Reusable export action: triggers a synchronous .xlsx download of the
     * form's responses via {@see ResponseExport}. Authorized by the `view`
     * ability so the cross-creator cascade (RNF-13) is reused — non-owners
     * see a denied response and the file is never produced.
     *
     * The action generates the .xlsx in memory, captures the bytes, and
     * pushes the `download` effect onto the Livewire component store so the
     * browser initiates the download. We pre-capture because Livewire v4.3.1
     * does not strip a `BinaryFileResponse` returned from an action — the
     * `SupportFileDownloads` hook captures the download in the `download`
     * effect but leaves the `BinaryFileResponse` in the method return, which
     * fails JSON encoding on the Livewire response.
     */
    public static function exportResponsesAction(): Action
    {
        return Action::make('export')
            ->label('Export to Excel')
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize('view')
            ->form([
                DateTimePicker::make('from')
                    ->label('From')
                    ->placeholder('No start date')
                    ->native(false)
                    ->seconds(false),
                DateTimePicker::make('to')
                    ->label('Until')
                    ->placeholder('No end date')
                    ->native(false)
                    ->seconds(false),
            ])
            ->action(function (Form $record, Action $action, array $data) {
                \Log::info('Export action called with data:', $data);
                $filename = self::exportFilename($record);
                $from = $data['from'] ? Carbon::parse($data['from']) : null;
                $to = $data['to'] ? Carbon::parse($data['to']) : null;
                $content = Excel::raw(new ResponseExport($record, $from, $to), \Maatwebsite\Excel\Excel::XLSX);
                \Log::info('Export content length:', ['length' => strlen($content)]);

                store($action->getLivewire())->set('download', [
                    'name' => $filename,
                    'content' => base64_encode($content),
                    'contentType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);

                $action->getLivewire()->skipRender();

                return null;
            });
    }

    /**
     * Reusable CSV export action: triggers a synchronous .csv download of
     * the form's responses via {@see ResponseCsvExport}. Authorized by the
     * `view` ability so the cross-creator cascade (RNF-13) is reused.
     *
     * Follows the same pattern as {@see exportResponsesAction()} but
     * generates CSV instead of XLSX.
     */
    public static function exportCsvAction(): Action
    {
        return Action::make('exportCsv')
            ->label('Export to CSV')
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize('view')
            ->form([
                DateTimePicker::make('from')
                    ->label('From')
                    ->placeholder('No start date')
                    ->native(false)
                    ->seconds(false),
                DateTimePicker::make('to')
                    ->label('Until')
                    ->placeholder('No end date')
                    ->native(false)
                    ->seconds(false),
            ])
            ->action(function (Form $record, Action $action, array $data) {
                \Log::info('CSV Export action called with data:', $data);
                $filename = self::exportCsvFilename($record);
                $from = $data['from'] ? Carbon::parse($data['from']) : null;
                $to = $data['to'] ? Carbon::parse($data['to']) : null;
                $export = new ResponseCsvExport($record, $from, $to);
                $content = $export->getCsvContent();
                \Log::info('CSV Export content length:', ['length' => strlen($content)]);

                store($action->getLivewire())->set('download', [
                    'name' => $filename,
                    'content' => base64_encode($content),
                    'contentType' => 'text/csv',
                ]);

                $action->getLivewire()->skipRender();

                return null;
            });
    }

    /**
     * Reusable "share via email" action: opens a modal where the creator
     * enters one or more recipient email addresses and an optional personal
     * message. On submit, each recipient receives a FormShareMail with the
     * form link and the creator's message.
     *
     * Rate-limited to 10 emails per minute per creator to prevent abuse.
     */
    public static function shareViaEmailAction(): Action
    {
        return Action::make('shareViaEmail')
            ->label('Share via Email')
            ->icon('heroicon-o-envelope')
            ->color('primary')
            ->authorize('update')
            ->modalHeading('Share Form via Email')
            ->modalDescription('Send a personalized email with a link to this form.')
            ->modalSubmitActionLabel('Send')
            ->form([
                Textarea::make('emails')
                    ->label('Recipient emails')
                    ->placeholder('alice@example.com, bob@example.com')
                    ->helperText('Enter one or more email addresses, separated by commas.')
                    ->required()
                    ->rows(3)
                    ->columnSpanFull()
                    ->rules([
                        'required',
                        function () {
                            return function (string $attribute, mixed $value, \Closure $fail): void {
                                if (empty(trim($value))) {
                                    $fail('Please enter at least one email address.');

                                    return;
                                }

                                $emails = array_map('trim', explode(',', $value));
                                $emails = array_filter($emails);

                                if (empty($emails)) {
                                    $fail('Please enter at least one email address.');

                                    return;
                                }

                                foreach ($emails as $email) {
                                    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                        $fail("The email address \"{$email}\" is not valid.");
                                    }
                                }
                            };
                        },
                    ]),
                Textarea::make('message')
                    ->label('Personal message (optional)')
                    ->placeholder('Please fill out this form at your earliest convenience.')
                    ->nullable()
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->action(function (Form $record, array $data): void {
                $creator = auth()->user();
                $rateLimitKey = "form-share:{$creator->id}";

                // Rate limit: 10 emails per minute
                if (RateLimiter::tooManyAttempts($rateLimitKey, 10)) {
                    Notification::make()
                        ->danger()
                        ->title('Rate limit exceeded')
                        ->body('You can only send 10 share emails per minute. Please try again shortly.')
                        ->send();

                    return;
                }

                $emails = array_map('trim', explode(',', $data['emails']));
                $emails = array_filter($emails);

                foreach ($emails as $email) {
                    RateLimiter::hit($rateLimitKey, 60);
                    Mail::to($email)->send(new FormShareMail($record, $email, $data['message'] ?? null));
                }

                Notification::make()
                    ->success()
                    ->title('Emails sent')
                    ->body(count($emails).' invitation(s) sent successfully.')
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForms::route('/'),
            'create' => CreateForm::route('/create'),
            'edit' => EditForm::route('/{record}/edit'),
            'analytics' => Analytics::route('/{record}/analytics'),
        ];
    }
}
