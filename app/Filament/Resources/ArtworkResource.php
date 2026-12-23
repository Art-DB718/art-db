<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ArtworkResource\Pages;
use App\Models\Artwork;
use App\Models\Contact;
use App\Models\Sale;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ArtworkResource extends Resource
{
    protected static ?string $model = Artwork::class;
    protected static ?string $navigationIcon = 'heroicon-o-photo';
    protected static ?string $navigationGroup = 'Catalogue';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Fields that feed Filament's global search box in the admin top
     * bar. Includes the artist's first+last name so Kat can type e.g.
     * "fila" or "stano" and land on the artwork without going through
     * /admin/artworks first. Accents are matched by Filament's own
     * global-search LIKE pipeline; it is not the accentless macro used
     * on the Artworks table.
     *
     * @return array<int, string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'inventory_id', 'artist.first_name', 'artist.last_name'];
    }

    public static function getGlobalSearchResultTitle($record): string
    {
        $artist = $record->artist?->display_name;
        return trim(($artist ? $artist.' — ' : '').($record->title ?? '—'));
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails($record): array
    {
        $bits = array_filter([
            $record->inventory_id,
            $record->year_created,
            $record->medium?->name,
        ]);
        return ['' => implode(' · ', $bits)];
    }

    public static function getGlobalSearchEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['artist', 'medium']);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make('Artwork')
                ->persistTabInQueryString('tab')
                ->tabs([

                Forms\Components\Tabs\Tab::make('Basic')->schema([
                    Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                        Forms\Components\TextInput::make('title')->required()->maxLength(255)->columnSpan(2),
                        Forms\Components\Select::make('artist_id')
                            ->relationship('artist', 'last_name')
                            ->getOptionLabelFromRecordUsing(fn (\App\Models\Artist $record) => $record->display_name)
                            ->searchable(['first_name', 'last_name'])
                            ->preload()
                            ->required()
                            ->visible(fn (): bool => ! auth()->user()?->isArtist())
                            ->createOptionForm([
                                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                    Forms\Components\TextInput::make('first_name')->required(),
                                    Forms\Components\TextInput::make('last_name')->required(),
                                    Forms\Components\TextInput::make('birth_year')->numeric()
                                        ->minValue(1000)->maxValue(date('Y')),
                                    Forms\Components\TextInput::make('death_year')->numeric()
                                        ->minValue(1000)->maxValue(date('Y')),
                                    Forms\Components\TextInput::make('birth_place'),
                                    Forms\Components\Select::make('country_id')
                                        ->relationship('country', 'name')->searchable()->preload(),
                                ]),
                                Forms\Components\Textarea::make('short_bio')->rows(2)->maxLength(300)
                                    ->helperText('Short bio (max 300 chars) — for listing cards.'),
                                Forms\Components\Toggle::make('is_published')
                                    ->label('Published on public site'),
                            ])
                            ->createOptionModalHeading('Add a new artist'),
                        Forms\Components\TextInput::make('inventory_id')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Auto-generated on save (e.g. INV-SIKR-0001)'),
                        Forms\Components\TextInput::make('year_created')->numeric()->minValue(1000)->maxValue(date('Y') + 1),
                        Forms\Components\TextInput::make('year_created_end')->numeric()->label('Year (range end, optional)'),
                        Forms\Components\Select::make('medium_id')
                            ->relationship('medium', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                                Forms\Components\Select::make('parent_id')
                                    ->relationship('parent', 'name')->searchable()->preload()
                                    ->label('Parent medium (optional)'),
                                Forms\Components\TextInput::make('position')->numeric()->default(0),
                                Forms\Components\Textarea::make('description')->rows(2),
                            ])
                            ->createOptionModalHeading('Add a new medium'),
                        Forms\Components\Select::make('genre_id')
                            ->relationship('genre', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                                Forms\Components\Textarea::make('description')->rows(2),
                            ])
                            ->createOptionModalHeading('Add a new genre'),
                        Forms\Components\Select::make('status_id')
                            ->relationship('status', 'name')
                            ->preload()
                            ->default(1)
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                                Forms\Components\ColorPicker::make('color')->default('#999999'),
                                Forms\Components\Toggle::make('is_public')
                                    ->label('Visible on public site')->default(true),
                                Forms\Components\Toggle::make('counts_as_available')
                                    ->label('Counts as available for sale')->default(true),
                                Forms\Components\TextInput::make('position')->numeric()->default(0),
                            ])
                            ->createOptionModalHeading('Add a new status'),
                        Forms\Components\TextInput::make('materials')->columnSpan(2)
                            ->placeholder('e.g. Oil on canvas, mixed media'),
                    ]),
                    Forms\Components\Fieldset::make('Artwork dimensions')
                        ->schema([
                            Forms\Components\TextInput::make('height_cm')->label('Height')->numeric()->suffix('cm'),
                            Forms\Components\TextInput::make('width_cm')->label('Width')->numeric()->suffix('cm'),
                            Forms\Components\TextInput::make('depth_cm')->label('Depth')->numeric()->suffix('cm'),
                            Forms\Components\TextInput::make('weight_kg')->label('Weight')->numeric()->suffix('kg'),
                        ])->columns(['default' => 2, 'sm' => 4]),
                    Forms\Components\Fieldset::make('Frame dimensions')
                        ->schema([
                            Forms\Components\TextInput::make('frame_height_cm')->label('Height')->numeric()->suffix('cm'),
                            Forms\Components\TextInput::make('frame_width_cm')->label('Width')->numeric()->suffix('cm'),
                            Forms\Components\TextInput::make('frame_depth_cm')->label('Depth')->numeric()->suffix('cm'),
                        ])->columns(['default' => 1, 'sm' => 3]),
                    Forms\Components\Textarea::make('description')->rows(4)->columnSpanFull(),
                    Forms\Components\Textarea::make('damage_notes')
                        ->label('Damage / condition notes')
                        ->rows(3)
                        ->columnSpanFull()
                        ->placeholder('e.g. small scratch on left edge, slight discoloration in top right, frame chip…')
                        ->helperText('Visible damage or condition issues — quick reference. For full condition documentation use the History tab.'),
                    Forms\Components\TagsInput::make('tags')
                        ->columnSpanFull()
                        ->placeholder('Press Enter to add a tag')
                        ->helperText('Free-form tags — e.g. abstract, figurative, large-format, university-thesis. Shown as chips on the public artwork page.')
                        ->separator(','),
                ]),

                Forms\Components\Tabs\Tab::make('Edition & Signature')->schema([
                    Forms\Components\Fieldset::make('Edition')->schema([
                        Forms\Components\TextInput::make('edition_number')->numeric(),
                        Forms\Components\TextInput::make('edition_total')->numeric(),
                        Forms\Components\TextInput::make('edition_notes')->placeholder('AP, 1/10, etc.'),
                    ])->columns(['default' => 1, 'sm' => 3]),
                    Forms\Components\Fieldset::make('Signature')->schema([
                        Forms\Components\Toggle::make('is_signed'),
                        Forms\Components\Toggle::make('is_dated'),
                        Forms\Components\Toggle::make('is_framed'),
                        Forms\Components\Textarea::make('signature_description')->columnSpanFull()->rows(2),
                    ])->columns(['default' => 1, 'sm' => 3]),
                ]),

                Forms\Components\Tabs\Tab::make('Pricing')->schema([
                    Forms\Components\Fieldset::make('Asking price')
                        ->schema([
                            Forms\Components\TextInput::make('price')
                                ->label('Price')
                                ->numeric()
                                ->prefix('€')
                                ->step('0.01'),
                            Forms\Components\Select::make('currency')
                                ->options(['EUR' => 'EUR', 'USD' => 'USD', 'GBP' => 'GBP', 'CZK' => 'CZK'])
                                ->default('EUR'),
                            Forms\Components\Toggle::make('price_on_request')->label('Price on request'),
                        ])->columns(['default' => 1, 'sm' => 3]),

                    Forms\Components\Fieldset::make('Acquisition')
                        ->visible(fn (): bool => ! auth()->user()?->isArtist())
                        ->schema([
                            Forms\Components\TextInput::make('purchase_price')
                                ->label('Acquisition cost')
                                ->numeric()
                                ->prefix('€')
                                ->step('0.01')
                                ->helperText('What the gallery / collector paid when the work was acquired.'),
                            Forms\Components\DatePicker::make('purchase_date')
                                ->label('Acquisition date')
                                ->native(false),
                            Forms\Components\TextInput::make('insurance_value')
                                ->label('Insurance value')
                                ->numeric()
                                ->prefix('€')
                                ->step('0.01')
                                ->helperText('Optional — declared value for insurance / loan agreements.'),
                        ])->columns(['default' => 1, 'sm' => 3]),
                ]),

                Forms\Components\Tabs\Tab::make('History')->schema([
                    Forms\Components\Textarea::make('provenance')->rows(3)->columnSpanFull()
                        ->visible(fn (): bool => ! auth()->user()?->isArtist()),
                    Forms\Components\Toggle::make('provenance_is_public')
                        ->label('Show provenance on the public web')
                        ->helperText('Off by default. Turn on only when you want visitors to see the ownership history.')
                        ->default(false)
                        ->visible(fn (): bool => ! auth()->user()?->isArtist()),
                    Forms\Components\Textarea::make('exhibition_history')->rows(3)->columnSpanFull(),
                    Forms\Components\Textarea::make('literature')->rows(3)->columnSpanFull(),
                    Forms\Components\Textarea::make('condition_notes')->rows(3)->columnSpanFull(),
                    Forms\Components\Toggle::make('has_certificate_of_authenticity')->label('Has Certificate of Authenticity'),

                    Forms\Components\Fieldset::make('Scanned documents')
                        ->visible(fn (): bool => (bool) (auth()->user()?->isGallery() || auth()->user()?->isCollector() || auth()->user()?->isAdmin()))
                        ->schema([
                            Forms\Components\FileUpload::make('certificate_of_authenticity_document')
                                ->label('Certificate of Authenticity (file)')
                                ->helperText('Upload a scan/PDF of the existing certificate (e.g. issued by the original gallery).')
                                ->disk('public')
                                ->directory('artworks/certificates')
                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                                ->openable()
                                ->downloadable(),
                            Forms\Components\FileUpload::make('invoice_document')
                                ->label('Invoice (file)')
                                ->helperText('Upload a scan/PDF of the original purchase invoice.')
                                ->disk('public')
                                ->directory('artworks/invoices')
                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                                ->openable()
                                ->downloadable(),
                        ])->columns(['default' => 1, 'lg' => 2]),
                ]),

                Forms\Components\Tabs\Tab::make('Location & Images')->schema([
                    Forms\Components\Select::make('location_id')
                        ->relationship('location', 'name')
                        // Show hierarchy in the option label (e.g.
                        // "Malý depozitár › A") so sub-sections are
                        // unambiguous in the picker.
                        ->getOptionLabelFromRecordUsing(fn (\App\Models\Location $record) => $record->full_name)
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                Forms\Components\TextInput::make('name')
                                    ->required()->maxLength(255)->columnSpan(2),
                                Forms\Components\Select::make('parent_id')
                                    ->label('Sub-section of')
                                    ->relationship('parent', 'name', fn ($query) => $query->whereNull('parent_id'))
                                    ->searchable()->preload()->nullable()->columnSpan(2),
                                Forms\Components\Select::make('type')
                                    ->options(\App\Filament\Resources\LocationResource::TYPES)
                                    ->default('storage')->required(),
                                Forms\Components\TextInput::make('city'),
                                Forms\Components\TextInput::make('address_line1')
                                    ->label('Address')->columnSpan(2),
                                Forms\Components\Select::make('country_id')
                                    ->relationship('country', 'name')->searchable()->preload(),
                                Forms\Components\TextInput::make('postal_code'),
                            ]),
                        ])
                        ->createOptionModalHeading('Add a new location'),
                    Forms\Components\FileUpload::make('primary_image')->image()->disk('public')->directory('artworks'),
                    Forms\Components\FileUpload::make('gallery_images')
                        ->image()
                        ->multiple()
                        ->reorderable()
                        // Keep admin drag order == DB order == public gallery order.
                        // Without appendFiles(), Filament/FilePond prepends new
                        // uploads at the top and reverses drag order before save,
                        // so the admin view is upside-down from the public page.
                        ->appendFiles()
                        ->disk('public')
                        ->directory('artworks/gallery'),
                ]),

                Forms\Components\Tabs\Tab::make('Maintenance')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->visible(fn (): bool => ! auth()->user()?->isArtist())
                    ->schema([
                        Forms\Components\Repeater::make('maintenances')
                            ->relationship()
                            ->label('Restoration records')
                            ->addActionLabel('+ Add restoration record')
                            ->orderColumn('position')
                            ->collapsible()
                            ->collapsed()
                            ->cloneable()
                            ->defaultItems(0)
                            ->itemLabel(function (array $state): ?string {
                                $date = $state['restoration_date'] ?? null;
                                $name = $state['restorer_name'] ?? null;
                                $returned = $state['restoration_returned_at'] ?? null;
                                $status = $returned ? '✅ Returned' : '🔧 In restoration';
                                $bits = array_filter([
                                    $date ? \Illuminate\Support\Carbon::parse($date)->format('d. m. Y') : null,
                                    $name,
                                ]);
                                return $bits ? $status.' · '.implode(' · ', $bits) : $status;
                            })
                            ->schema([
                                Forms\Components\Fieldset::make('Restoration')
                                    ->schema([
                                        Forms\Components\DatePicker::make('restoration_date')
                                            ->label('Date sent to restoration')
                                            ->native(false),
                                        Forms\Components\DatePicker::make('restoration_returned_at')
                                            ->label('Date returned')
                                            ->native(false)
                                            ->helperText('Leave empty if still in restoration.'),
                                        Forms\Components\TextInput::make('restoration_price')
                                            ->label('Restoration cost')
                                            ->numeric()
                                            ->prefix('€')
                                            ->step('0.01'),
                                        Forms\Components\Textarea::make('restoration_notes')
                                            ->label('Restoration notes')
                                            ->rows(3)
                                            ->columnSpanFull()
                                            ->placeholder('What was restored, scope of work, materials used, observations…'),
                                    ])->columns(['default' => 1, 'lg' => 2]),

                                Forms\Components\Fieldset::make('Restorer contact')
                                    ->schema([
                                        Forms\Components\TextInput::make('restorer_name')
                                            ->label('Name / studio')
                                            ->maxLength(255)
                                            ->columnSpan(2),
                                        Forms\Components\TextInput::make('restorer_email')
                                            ->label('Email')
                                            ->email()
                                            ->maxLength(255),
                                        Forms\Components\TextInput::make('restorer_phone')
                                            ->label('Phone')
                                            ->tel()
                                            ->maxLength(255),
                                    ])->columns(['default' => 1, 'lg' => 2]),

                                Forms\Components\FileUpload::make('documents')
                                    ->label('Documents')
                                    ->helperText('Reports, invoices, certificates — PDF / DOC / images.')
                                    ->multiple()
                                    ->reorderable()
                                    ->appendFiles()
                                    ->downloadable()
                                    ->openable()
                                    ->disk('public')
                                    ->directory('artworks/restoration/documents')
                                    ->acceptedFileTypes([
                                        'application/pdf',
                                        'application/msword',
                                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                        'image/jpeg',
                                        'image/png',
                                    ])
                                    ->columnSpanFull(),

                                Forms\Components\FileUpload::make('photos')
                                    ->label('Photos')
                                    ->helperText('Before / after / in-progress photos.')
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->appendFiles()
                                    ->openable()
                                    ->disk('public')
                                    ->directory('artworks/restoration/photos')
                                    ->columnSpanFull(),
                            ]),
                    ]),

                // SNG-style Condition Report — a fillable loan-protocol with
                // 26 damage checkboxes for the body + 6 for the frame, plus
                // exhibition/borrower context and signatures. The entire blob
                // lives in the `condition_report` JSON column so adding fields
                // later doesn't need a migration. PDF is generated from the
                // same data via /prints/artwork/{artwork}/condition-report.pdf.
                // SNG-style Condition Report — a fillable loan-protocol with
                // 26 damage checkboxes for the body + 6 for the frame, plus
                // exhibition/borrower context and signatures. The entire blob
                // lives in the `condition_report` JSON column so adding fields
                // later doesn't need a migration. All labels, section titles
                // and option values are reactively translated from
                // lang/{locale}/condition_report.php so the form reads in
                // the language the user picks at the top.
                Forms\Components\Tabs\Tab::make('Condition Report')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (): bool => ! auth()->user()?->isArtist())
                    ->schema([
                        // Language picker FIRST. Stored in condition_report.
                        // language; ->live() so the rest of the tab relabels
                        // the moment it changes.
                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.language.section')
                        )
                            ->description(fn (Forms\Get $get): string =>
                                self::crT($get, 'form.language.section_desc')
                            )
                            ->schema([
                                // Deliberately NOT ->required(): a required()
                                // on a nested JSON-blob key silently blocked
                                // Create because Filament seeds the default()
                                // only when the parent condition_report blob
                                // is already an array. crLang() falls back
                                // to the global default anyway.
                                Forms\Components\Select::make('condition_report.language')
                                    ->label(fn (Forms\Get $get): string =>
                                        self::crT($get, 'form.language.field')
                                    )
                                    ->options(config('prints.languages'))
                                    ->default(config('prints.default_language', 'en'))
                                    ->native(false)
                                    ->live(),
                            ]),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.metadata.section')
                        )
                            ->schema([
                                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                    Forms\Components\Select::make('condition_report.stage')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.stage'))
                                        ->helperText(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.stage_help'))
                                        ->options(fn (Forms\Get $get): array =>
                                            self::translatedList(['incoming','pre_shipment','installation','post_shipment','return','baseline','incident'], 'stages', self::crLang($get))
                                        ),
                                    Forms\Components\Select::make('condition_report.overall_rating')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.overall'))
                                        ->options(fn (Forms\Get $get): array =>
                                            self::translatedList(['excellent','good','fair','poor'], 'ratings', self::crLang($get))
                                        ),
                                    Forms\Components\DatePicker::make('condition_report.report_date')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.report_date'))
                                        ->native(false)
                                        ->displayFormat('d.m.Y')
                                        ->closeOnDateSelection(),
                                    Forms\Components\Toggle::make('condition_report.needs_conservator_review')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.needs_conservator'))
                                        ->helperText(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.needs_conservator_help')),
                                    Forms\Components\Textarea::make('condition_report.reason')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.reason'))
                                        ->rows(2)
                                        ->columnSpan(2),
                                    Forms\Components\Textarea::make('condition_report.examination_limitations')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.limitations'))
                                        ->helperText(fn (Forms\Get $get): string => self::crT($get, 'form.metadata.limitations_help'))
                                        ->rows(2)
                                        ->columnSpan(2),
                                ]),
                            ])
                            ->collapsible(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.exhibition.section')
                        )
                            ->description(fn (Forms\Get $get): string =>
                                self::crT($get, 'form.exhibition.section_desc')
                            )
                            ->schema([
                                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                    Forms\Components\Select::make('condition_report.exhibition_id')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.pick'))
                                        ->options(fn ($record) => $record?->exhibitions()->pluck('title', 'exhibitions.id')->toArray() ?? [])
                                        ->searchable()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Forms\Set $set) {
                                            if (! $state) return;
                                            $ex = \App\Models\Exhibition::find($state);
                                            if (! $ex) return;
                                            $set('condition_report.exhibition_title', $ex->title);
                                            $set('condition_report.place', $ex->venue ?: ($ex->location?->name));
                                            $duration = trim(
                                                ($ex->start_date?->format('d.m.Y') ?? '')
                                                . ($ex->end_date ? '-'.$ex->end_date->format('d.m.Y') : '')
                                            );
                                            $set('condition_report.duration', $duration);
                                            $set('condition_report.curator', $ex->curator);
                                        })
                                        ->columnSpan(2),
                                    Forms\Components\TextInput::make('condition_report.exhibition_title')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.title'))
                                        ->maxLength(255)
                                        ->columnSpan(2),
                                    Forms\Components\TextInput::make('condition_report.institution')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.institution'))
                                        ->maxLength(255)
                                        ->columnSpan(2),
                                    Forms\Components\TextInput::make('condition_report.place')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.place'))
                                        ->maxLength(255),
                                    Forms\Components\TextInput::make('condition_report.duration')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.duration'))
                                        ->placeholder('22.10.2026-7.2.2027')
                                        ->maxLength(255),
                                    Forms\Components\TextInput::make('condition_report.contact_person')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.contact'))
                                        ->maxLength(255),
                                    Forms\Components\TextInput::make('condition_report.curator')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.exhibition.curator'))
                                        ->maxLength(255),
                                ]),
                            ])
                            ->collapsible(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.install_transport.section')
                        )
                            ->schema([
                                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                    Forms\Components\Toggle::make('condition_report.installation_per_agreement')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.install_transport.install_toggle')),
                                    Forms\Components\Toggle::make('condition_report.transport_per_agreement')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.install_transport.transport_toggle')),
                                    Forms\Components\Textarea::make('condition_report.installation_notes')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.install_transport.install_notes'))
                                        ->rows(2)
                                        ->columnSpan(2),
                                    Forms\Components\Textarea::make('condition_report.transport_notes')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.install_transport.transport_notes'))
                                        ->rows(2)
                                        ->columnSpan(2),
                                ]),
                            ])
                            ->collapsible()
                            ->collapsed(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'section_body')
                        )
                            ->description(fn (Forms\Get $get): string => self::crT($get, 'form.body_frame.body_desc'))
                            ->schema([
                                Forms\Components\CheckboxList::make('condition_report.body_damages')
                                    ->label(fn (Forms\Get $get): string => self::crT($get, 'section_body'))
                                    ->options(fn (Forms\Get $get): array => self::translatedDamageOptions(
                                        \App\Support\ConditionReport::bodyDamages(),
                                        'body',
                                        self::crLang($get),
                                    ))
                                    ->columns(['default' => 1, 'lg' => 2])
                                    ->bulkToggleable(),
                                Forms\Components\Textarea::make('condition_report.body_notes')
                                    ->label(fn (Forms\Get $get): string => self::crT($get, 'form.body_frame.body_notes'))
                                    ->rows(3),
                            ])
                            ->collapsible(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'section_frame')
                        )
                            ->schema([
                                Forms\Components\CheckboxList::make('condition_report.frame_damages')
                                    ->label(fn (Forms\Get $get): string => self::crT($get, 'section_frame'))
                                    ->options(fn (Forms\Get $get): array => self::translatedDamageOptions(
                                        \App\Support\ConditionReport::frameDamages(),
                                        'frame',
                                        self::crLang($get),
                                    ))
                                    ->columns(['default' => 1, 'lg' => 2])
                                    ->bulkToggleable(),
                                Forms\Components\Textarea::make('condition_report.frame_notes')
                                    ->label(fn (Forms\Get $get): string => self::crT($get, 'form.body_frame.frame_notes'))
                                    ->rows(2),
                            ])
                            ->collapsible()
                            ->collapsed(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.annotated.section')
                        )
                            ->description(fn (Forms\Get $get): string => self::crT($get, 'form.annotated.section_desc'))
                            ->schema([
                                Forms\Components\FileUpload::make('condition_report.annotated_images')
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->appendFiles()
                                    ->disk('public')
                                    ->directory('artworks/condition-report'),
                            ])
                            ->collapsible()
                            ->collapsed(),

                        Forms\Components\Section::make(fn (Forms\Get $get): string =>
                            self::crT($get, 'form.handover.section')
                        )
                            ->schema([
                                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                    Forms\Components\TextInput::make('condition_report.checked_by')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.handover.checked_by'))
                                        ->maxLength(255),
                                    Forms\Components\Select::make('condition_report.checked_by_role')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.handover.role'))
                                        ->options(fn (Forms\Get $get): array =>
                                            self::translatedList(['registrar','curator','conservator','collection_manager','gallery_owner','artist','other'], 'roles', self::crLang($get))
                                        ),
                                    Forms\Components\TextInput::make('condition_report.checked_place')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.handover.place'))
                                        ->maxLength(255),
                                    Forms\Components\DatePicker::make('condition_report.checked_date')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.handover.signed_on'))
                                        ->native(false)
                                        ->displayFormat('d.m.Y')
                                        ->closeOnDateSelection(),
                                    Forms\Components\TextInput::make('condition_report.borrower_recipient')
                                        ->label(fn (Forms\Get $get): string => self::crT($get, 'form.handover.borrower'))
                                        ->maxLength(255)
                                        ->columnSpan(2),
                                ]),
                            ])
                            ->collapsible()
                            ->collapsed(),
                    ]),

                Forms\Components\Tabs\Tab::make('Publishing')->schema([
                    Forms\Components\Toggle::make('is_published')->label('Published on public site'),
                    Forms\Components\Toggle::make('is_featured')->label('Featured (show on homepage)'),
                ]),

                ])->columnSpanFull(),
        ]);
    }

    /**
     * Map a damage-vocabulary list to Filament CheckboxList options,
     * labelled in the given locale. Falls back to the English label
     * baked into ConditionReport.php when a translation is missing,
     * so an added vocabulary key never prints a raw "condition_report.
     * body.x" string.
     *
     * @param  array<string, array{sk: string, en: string}>  $list
     * @return array<string, string>
     */
    protected static function translatedDamageOptions(array $list, string $group, string $locale): array
    {
        $out = [];
        foreach ($list as $key => $labels) {
            $full = 'condition_report.'.$group.'.'.$key;
            $translated = __($full, [], $locale);
            $out[$key] = ($translated === $full) ? $labels['en'] : $translated;
        }
        return $out;
    }

    /** Resolve the Condition Report form's active language from state. */
    protected static function crLang(Forms\Get $get): string
    {
        $lang = $get('condition_report.language');
        if (! is_string($lang) || $lang === '') {
            $lang = (string) config('prints.default_language', 'en');
        }
        return $lang;
    }

    /**
     * Translate a condition_report.* key in the Condition Report form's
     * active language. Returns the key itself (as plain text) when no
     * translation exists, so a missing string is visible in the UI
     * instead of silently blank.
     */
    protected static function crT(Forms\Get $get, string $key): string
    {
        $full = 'condition_report.'.$key;
        $translated = __($full, [], self::crLang($get));
        return is_string($translated) ? $translated : $full;
    }

    /**
     * Build an options array for a Filament Select by translating a set
     * of stable string keys against a subkey of condition_report (e.g.
     * stages, ratings, roles) in the active locale.
     *
     * @param  array<int, string>  $keys
     * @return array<string, string>
     */
    protected static function translatedList(array $keys, string $group, string $locale): array
    {
        $out = [];
        foreach ($keys as $k) {
            $full = 'condition_report.'.$group.'.'.$k;
            $t = __($full, [], $locale);
            $out[$k] = is_string($t) && $t !== $full && $t !== '' ? $t : $k;
        }
        return $out;
    }

    public static function table(Table $table): Table
    {
        return $table
            // Clicking a row no longer jumps straight into Edit — users
            // want to scan / search the list without accidentally opening
            // records. The pencil icon in the row's action menu still
            // opens Edit on demand.
            ->recordUrl(null)
            // The Create page redirects here with ?highlight={id} after
            // save. Tag the matching row so the body-end hook's CSS +
            // scroll JS can light it up briefly and bring it into view.
            ->recordClasses(fn (Artwork $record): ?string =>
                request()->integer('highlight') === (int) $record->getKey()
                    ? 'artdb-just-created'
                    : null
            )
            ->columns([
                Tables\Columns\ImageColumn::make('primary_image')
                    ->disk('public')
                    ->square()
                    ->size(50)
                    // Click the thumbnail -> opens the full-size image
                    // in a modal lightbox. Serves the original (admin
                    // bypasses the signed-URL route — it's behind auth).
                    ->action(
                        Tables\Actions\Action::make('viewImage')
                            ->modalHeading(fn (Artwork $record) => $record->title)
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Close')
                            ->modalWidth('5xl')
                            ->modalContent(function (Artwork $record) {
                                $url = \Illuminate\Support\Facades\Storage::disk('public')->url($record->primary_image);
                                $alt = e($record->title);
                                $src = e($url);
                                return new \Illuminate\Support\HtmlString(
                                    '<div class="flex justify-center bg-black/95 -mx-6 -my-4 py-6">
                                        <img src="'.$src.'" alt="'.$alt.'"
                                             style="max-width: 100%; max-height: 80vh; width: auto; height: auto; object-fit: contain;">
                                    </div>'
                                );
                            })
                            ->visible(fn (Artwork $record) => (bool) $record->primary_image),
                    ),
                Tables\Columns\TextColumn::make('inventory_id')->searchableAccentless()->sortable()->copyable()->fontFamily('mono')->size('xs'),
                Tables\Columns\TextColumn::make('artist.last_name')
                    ->label('Artist')
                    ->formatStateUsing(fn ($record): string => $record->artist?->display_name ?? '—')
                    // Tokenized so a full-name search like `Vladimír Gažovič`
                    // matches artist rows split across first + last name.
                    ->searchableAccentlessAcross(['artist.first_name', 'artist.last_name'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->searchableAccentless()
                    ->sortable()
                    ->limit(40)
                    // Title doubles as the "open Edit" link — the rest
                    // of the row stays inert so searching / scanning
                    // doesn't accidentally navigate.
                    ->url(fn (Artwork $record) => Pages\EditArtwork::getUrl(['record' => $record]))
                    ->color('primary'),
                Tables\Columns\TextColumn::make('year_created')->sortable(),
                Tables\Columns\TextColumn::make('dimensions')
                    ->label('Dimensions')
                    ->state(function (Artwork $record): string {
                        $parts = array_filter([
                            $record->height_cm,
                            $record->width_cm,
                            $record->depth_cm,
                        ], fn ($v) => $v !== null && $v !== '');
                        if (empty($parts)) return '—';
                        return implode(' × ', array_map(fn ($v) => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.'), $parts)).' cm';
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('medium.name')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('status.name')
                    ->badge()
                    ->color(fn (?string $state): string => match (strtolower($state ?? '')) {
                        'sold'                                       => 'danger',   // red
                        'for sale', 'for sale or rent', 'for rent'  => 'success',  // green
                        'not for sale', 'not available'              => 'warning',  // yellow
                        'details pending'                            => 'info',     // blue
                        default                                      => 'gray',
                    }),
                Tables\Columns\TextColumn::make('price')
                    ->money(fn ($record) => $record->currency ?? 'EUR')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_published')->boolean()->label('Public'),
                Tables\Columns\TextColumn::make('maintenance_status')
                    ->label('Maintenance')
                    ->badge()
                    ->state(fn (Artwork $record): string => $record->maintenance_status)
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'in_progress' => 'In restoration',
                        'returned'    => 'Returned',
                        default       => '—',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'in_progress' => 'warning',
                        'returned'    => 'success',
                        default       => 'gray',
                    })
                    ->icon(fn (string $state): ?string => match ($state) {
                        'in_progress' => 'heroicon-m-wrench-screwdriver',
                        'returned'    => 'heroicon-m-check-circle',
                        default       => null,
                    })
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('artist')
                    ->relationship('artist', 'last_name', fn ($query) => $query->orderBy('last_name')->orderBy('first_name'))
                    ->getOptionLabelFromRecordUsing(fn ($record) => trim(($record->first_name ?? '').' '.($record->last_name ?? '')))
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('medium')->relationship('medium', 'name'),
                Tables\Filters\SelectFilter::make('status')->relationship('status', 'name'),
                Tables\Filters\TernaryFilter::make('is_published'),

                // Year — mode picker + conditional inputs, mirrors the public
                // /artworks filter so gallery staff can query by exact year,
                // range, before/after, or a decade bucket.
                Tables\Filters\Filter::make('year')
                    ->form([
                        Forms\Components\Select::make('mode')
                            ->label('Year filter')
                            ->options([
                                'exact'  => 'Specific year',
                                'range'  => 'Between years (from – to)',
                                'after'  => 'After year (≥)',
                                'before' => 'Before year (≤)',
                                'decade' => 'Decade',
                            ])
                            ->placeholder('Any year')
                            ->live(),
                        Forms\Components\TextInput::make('year')
                            ->numeric()
                            ->minValue(1000)
                            ->maxValue((int) date('Y'))
                            ->placeholder('e.g. 1975')
                            ->visible(fn (Forms\Get $get) => in_array($get('mode'), ['exact', 'after', 'before'], true)),
                        Forms\Components\TextInput::make('year_from')
                            ->label('From')
                            ->numeric()
                            ->visible(fn (Forms\Get $get) => $get('mode') === 'range'),
                        Forms\Components\TextInput::make('year_to')
                            ->label('To')
                            ->numeric()
                            ->visible(fn (Forms\Get $get) => $get('mode') === 'range'),
                        Forms\Components\Select::make('decade')
                            ->options(collect(range((int) floor(date('Y') / 10) * 10, 1900, -10))
                                ->mapWithKeys(fn ($d) => [$d => "{$d}s ({$d}–".($d + 9).')'])
                                ->all())
                            ->visible(fn (Forms\Get $get) => $get('mode') === 'decade'),
                    ])
                    ->query(function ($query, array $data) {
                        return match ($data['mode'] ?? null) {
                            'exact'  => filled($data['year'] ?? null)      ? $query->where('year_created', (int) $data['year']) : $query,
                            'after'  => filled($data['year'] ?? null)      ? $query->where('year_created', '>=', (int) $data['year']) : $query,
                            'before' => filled($data['year'] ?? null)      ? $query->where('year_created', '<=', (int) $data['year']) : $query,
                            'range'  => $query
                                ->when(filled($data['year_from'] ?? null), fn ($q) => $q->where('year_created', '>=', (int) $data['year_from']))
                                ->when(filled($data['year_to']   ?? null), fn ($q) => $q->where('year_created', '<=', (int) $data['year_to'])),
                            'decade' => filled($data['decade'] ?? null)    ? $query->whereBetween('year_created', [(int) $data['decade'], (int) $data['decade'] + 9]) : $query,
                            default  => $query,
                        };
                    })
                    ->indicateUsing(function (array $data): ?string {
                        return match ($data['mode'] ?? null) {
                            'exact'  => filled($data['year'] ?? null)   ? 'Year: '.$data['year'] : null,
                            'after'  => filled($data['year'] ?? null)   ? 'After '.$data['year'] : null,
                            'before' => filled($data['year'] ?? null)   ? 'Before '.$data['year'] : null,
                            'range'  => (filled($data['year_from'] ?? null) || filled($data['year_to'] ?? null))
                                ? 'Year '.($data['year_from'] ?? '…').'–'.($data['year_to'] ?? '…') : null,
                            'decade' => filled($data['decade'] ?? null) ? $data['decade'].'s' : null,
                            default  => null,
                        };
                    }),

                // Availability — for_sale vs price_on_request.
                Tables\Filters\SelectFilter::make('availability')
                    ->options([
                        'for_sale'   => 'For sale (price shown)',
                        'on_request' => 'Price on request',
                    ])
                    ->query(function ($query, array $data) {
                        return match ($data['value'] ?? null) {
                            'for_sale' => $query->whereNotNull('price')
                                ->where('price', '>', 0)
                                ->where(fn ($q) => $q->whereNull('price_on_request')->orWhere('price_on_request', false)),
                            'on_request' => $query->where('price_on_request', true),
                            default      => $query,
                        };
                    }),

                // Size preset — buckets on the larger of height/width.
                Tables\Filters\SelectFilter::make('size')
                    ->options([
                        'small'  => 'Small (≤ 40 cm)',
                        'medium' => 'Medium (41–100 cm)',
                        'large'  => 'Large (> 100 cm)',
                    ])
                    ->query(function ($query, array $data) {
                        return match ($data['value'] ?? null) {
                            'small'  => $query->where('height_cm', '<=', 40)->where('width_cm', '<=', 40),
                            'medium' => $query->where(fn ($q) => $q
                                ->where(fn ($qq) => $qq->whereBetween('height_cm', [41, 100])->orWhereBetween('width_cm', [41, 100]))
                                ->where(fn ($qq) => $qq->where('height_cm', '<=', 100)->where('width_cm', '<=', 100))),
                            'large'  => $query->where(fn ($q) => $q->where('height_cm', '>', 100)->orWhere('width_cm', '>', 100)),
                            default  => $query,
                        };
                    }),

                Tables\Filters\TernaryFilter::make('is_signed')->label('Signed'),
                Tables\Filters\TernaryFilter::make('is_framed')->label('Framed'),
                Tables\Filters\TernaryFilter::make('has_certificate_of_authenticity')->label('Certificate'),
                Tables\Filters\Filter::make('limited_edition')
                    ->label('Limited edition')
                    ->toggle()
                    ->query(fn ($query) => $query->where(fn ($q) => $q
                        ->whereNotNull('edition_number')
                        ->orWhereNotNull('edition_total'))),

                Tables\Filters\TrashedFilter::make(),
            ])
            ->filtersLayout(Tables\Enums\FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->deferFilters()
            ->paginated([25, 50, 100, 200])
            ->defaultPaginationPageOption(50)
            ->actions([
                Tables\Actions\ActionGroup::make([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('sendInquiry')
                    ->label('Send inquiry')
                    ->icon('heroicon-m-envelope')
                    ->color('primary')
                    ->visible(fn (Artwork $record): bool => auth()->check() && $record->owner_user_id !== auth()->id())
                    ->modalHeading(fn (Artwork $record): string => 'Inquire about: '.$record->title)
                    ->form([
                        Forms\Components\Placeholder::make('to')
                            ->label('To')
                            ->content(fn (Artwork $record): string => $record->owner?->name
                                ? $record->owner->name.' <'.$record->owner->email.'>'
                                : 'No owner set — inquiry will be unrouted'),
                        Forms\Components\Textarea::make('message')
                            ->required()
                            ->rows(6)
                            ->placeholder('Hello, I am interested in this artwork. Could you tell me more about availability, price, condition…')
                            ->maxLength(5000),
                    ])
                    ->action(function (Artwork $record, array $data): void {
                        $inquiry = \App\Models\Inquiry::create([
                            'sender_user_id'    => auth()->id(),
                            'recipient_user_id' => $record->owner_user_id,
                            'artwork_id'        => $record->id,
                            'message'           => $data['message'],
                            'status'            => 'new',
                        ]);
                        $inquiry->load(['sender', 'artwork.artist']);

                        $mailError = null;
                        if ($recipient = $record->owner) {
                            // Mail provider outages must not blow up the whole
                            // Filament action — the Inquiry row is already
                            // saved, and the admin inbox view will show it
                            // regardless. Log the exception and tell the user
                            // what actually happened instead of letting
                            // Filament surface a generic "Something went wrong".
                            try {
                                \Illuminate\Support\Facades\Mail::to($recipient->email)
                                    ->send(new \App\Mail\InquiryReceived($inquiry));
                            } catch (\Throwable $e) {
                                $mailError = $e->getMessage();
                                logger()->warning('inquiry.mail_failed', [
                                    'inquiry_id' => $inquiry->id,
                                    'recipient'  => $recipient->email,
                                    'error'      => $mailError,
                                ]);
                            }
                        }

                        $driver = config('mail.default');
                        $notification = \Filament\Notifications\Notification::make()->title('Inquiry sent');
                        if ($mailError !== null) {
                            $notification
                                ->body('Saved in the admin inbox, but the notification e-mail to '.$recipient->email.' failed: '.$mailError)
                                ->warning();
                        } else {
                            $notification
                                ->body($recipient
                                    ? 'Notification sent to '.$recipient->email.' via '.$driver.' mailer.'
                                    : 'Saved — recipient not set, only visible in admin inbox')
                                ->success();
                        }
                        $notification->send();
                    }),
                Tables\Actions\Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('heroicon-m-document-duplicate')
                    ->action(function (Artwork $record, $livewire): void {
                        $copy = $record->replicate(['uuid', 'inventory_id', 'slug', 'created_at', 'updated_at', 'deleted_at']);
                        $copy->title = $record->title.' (copy)';
                        $copy->is_published = false;
                        $copy->save();
                        Notification::make()
                            ->title('Artwork duplicated as '.$copy->inventory_id)
                            ->success()->send();
                        $livewire->redirect(self::getUrl('edit', ['record' => $copy]));
                    }),
                // 'Print …' actions now open the server-side A4 PDF
                // directly. The old HTML print route relied on the browser
                // honouring @page size:A4, which not every browser does —
                // opening the DomPDF file in the browser's PDF viewer gives
                // a reliably A4-sized page from which the user can print
                // or Save-as-PDF.
                Tables\Actions\Action::make('printCard')
                    ->label('Print artwork card')
                    ->icon('heroicon-m-printer')
                    ->url(fn (Artwork $record): string => route('artworks.pdf.card', $record))
                    ->openUrlInNewTab()
                    ->extraAttributes(fn (Artwork $record): array => self::pdfShareAttrs('card', 'artworks.pdf.card', $record)),
                Tables\Actions\Action::make('printCertificate')
                    ->label('Print certificate')
                    ->icon('heroicon-m-shield-check')
                    ->visible(fn (): bool => ! auth()->user()?->isCollector())
                    ->url(fn (Artwork $record): string => route('artworks.pdf.certificate', $record))
                    ->openUrlInNewTab()
                    ->extraAttributes(fn (Artwork $record): array => self::pdfShareAttrs('certificate', 'artworks.pdf.certificate', $record)),
                Tables\Actions\Action::make('printLabel')
                    ->label('Print label')
                    ->icon('heroicon-m-tag')
                    ->url(fn (Artwork $record): string => route('artworks.pdf.label', $record))
                    ->openUrlInNewTab()
                    ->extraAttributes(fn (Artwork $record): array => self::pdfShareAttrs('label', 'artworks.pdf.label', $record)),
                Tables\Actions\Action::make('printMaintenance')
                    ->label('Print maintenance report')
                    ->icon('heroicon-m-wrench-screwdriver')
                    ->visible(fn (): bool => ! auth()->user()?->isArtist())
                    ->url(fn (Artwork $record): string => route('artworks.pdf.maintenance', $record))
                    ->openUrlInNewTab()
                    ->extraAttributes(fn (Artwork $record): array => self::pdfShareAttrs('maintenance', 'artworks.pdf.maintenance', $record)),
                // The 'Download (PDF)' variants were removed from this menu
                // — the browser print view already surfaces a Save-as-PDF
                // button and auto-fires window.print(), so keeping four
                // extra rows here just doubled every item.
                Tables\Actions\Action::make('enterSale')
                    ->label('Enter sale')
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->modalHeading('Enter a sale')
                    ->modalSubmitActionLabel('Create sale')
                    ->fillForm(fn (Artwork $record): array => [
                        'unit_price' => $record->price,
                        'base_price' => $record->price,
                    ])
                    ->form([
                        Forms\Components\Select::make('buyer_contact_id')
                            ->label('Buyer')
                            ->options(fn (): array => Contact::query()
                                ->orderBy('last_name')->orderBy('first_name')->get()
                                ->mapWithKeys(fn (Contact $c) => [$c->id => $c->display_name])
                                ->all())
                            ->getOptionLabelUsing(fn ($value): ?string => Contact::find($value)?->display_name)
                            ->searchable()
                            ->placeholder('Select a buyer (optional)')
                            ->visible(fn (Forms\Get $get): bool => ! $get('create_new_buyer')),
                        Forms\Components\Toggle::make('create_new_buyer')
                            ->label('Buyer is not in the list — add a new one')
                            ->live(),
                        Forms\Components\Fieldset::make('New buyer')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('create_new_buyer'))
                            ->columns(['default' => 1, 'lg' => 2])
                            ->schema([
                                Forms\Components\TextInput::make('new_first_name')
                                    ->label('First name')->maxLength(255),
                                Forms\Components\TextInput::make('new_last_name')
                                    ->label('Last name')->maxLength(255)
                                    ->required(fn (Forms\Get $get): bool => (bool) $get('create_new_buyer')),
                                Forms\Components\TextInput::make('new_organization')
                                    ->label('Organization')->maxLength(255)->columnSpan(2),
                                Forms\Components\TextInput::make('new_email')
                                    ->label('Email')->email()->maxLength(255),
                                Forms\Components\TextInput::make('new_phone')
                                    ->label('Phone')->tel()->maxLength(255),
                            ]),
                        Forms\Components\DatePicker::make('sale_date')
                            ->default(now())
                            ->required(),
                        Forms\Components\Hidden::make('base_price'),
                        Forms\Components\ToggleButtons::make('discount_percent')
                            ->label('Discount')
                            ->options([
                                0  => 'Full price',
                                10 => '-10 %',
                                15 => '-15 %',
                                20 => '-20 %',
                            ])
                            ->colors([
                                0  => 'gray',
                                10 => 'warning',
                                15 => 'warning',
                                20 => 'danger',
                            ])
                            ->default(0)
                            ->inline()
                            ->live()
                            ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get): void {
                                $base = (float) $get('base_price');
                                $set('unit_price', round($base * (1 - ((int) $state) / 100), 2));
                            }),
                        Forms\Components\TextInput::make('unit_price')
                            ->numeric()
                            ->prefix('€')
                            ->required()
                            ->helperText('Pre-filled from the artwork price — pick a discount above or adjust manually.'),
                    ])
                    ->action(function (Artwork $record, array $data, $livewire): void {
                        $buyerId = $data['buyer_contact_id'] ?? null;

                        if (! empty($data['create_new_buyer'])) {
                            $buyerId = Contact::create([
                                'first_name'   => $data['new_first_name'] ?? null,
                                'last_name'    => $data['new_last_name'] ?? null,
                                'organization' => $data['new_organization'] ?? null,
                                'email'        => $data['new_email'] ?? null,
                                'phone'        => $data['new_phone'] ?? null,
                            ])->getKey();
                        }

                        $sale = Sale::create([
                            'buyer_contact_id' => $buyerId,
                            'sale_date'        => $data['sale_date'],
                            'currency'         => $record->currency ?: 'EUR',
                            'payment_status'   => 'draft',
                        ]);

                        $sale->lineItems()->create([
                            'artwork_id'  => $record->getKey(),
                            'description' => trim($record->title.' — '.($record->artist?->display_name ?? '')),
                            'quantity'    => 1,
                            'unit_price'  => $data['unit_price'] ?? 0,
                            'position'    => 0,
                        ]);

                        $sale->recalculateTotals();

                        Notification::make()
                            ->title('Sale '.$sale->invoice_number.' created')
                            ->success()
                            ->send();

                        $livewire->redirect(SaleResource::getUrl('edit', ['record' => $sale]));
                    }),
                Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('exportCatalogue')
                        ->label('Catalogue (PDF)')
                        ->icon('heroicon-o-book-open')
                        ->color('gray')
                        ->modalHeading('Create PDF Catalogue')
                        ->modalDescription('Pick which sections show on each artwork page + how the selected works are ordered.')
                        ->modalSubmitActionLabel('Create PDF')
                        ->form([
                            Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                Forms\Components\Select::make('per_page')
                                    ->label('Artworks per page')
                                    ->options([
                                        1  => '1 (one full page each)',
                                        2  => '2 per page',
                                        4  => '4 per page (2 × 2 grid)',
                                        6  => '6 per page (2 × 3 grid)',
                                        8  => '8 per page (2 × 4 grid)',
                                        9  => '9 per page (3 × 3 grid)',
                                        10 => '10 per page (2 × 5 grid)',
                                        12 => '12 per page (3 × 4 grid)',
                                    ])
                                    ->default(1)
                                    ->required(),
                                Forms\Components\Select::make('sort_by')
                                    ->label('Sort artworks by')
                                    ->options([
                                        'selection' => 'Keep current selection order',
                                        'artist'    => 'Artist name (A → Z)',
                                        'title'     => 'Title (A → Z)',
                                        'year'      => 'Year (newest first)',
                                        'inventory' => 'Inventory ID',
                                    ])
                                    ->default('artist')
                                    ->required(),
                            ]),
                            Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                Forms\Components\Toggle::make('show_price')
                                    ->label('Show price')
                                    ->default(true),
                                Forms\Components\Toggle::make('show_description')
                                    ->label('Show artwork description')
                                    ->helperText('Only used when 1 artwork per page.')
                                    ->default(true),
                                Forms\Components\Toggle::make('show_provenance')
                                    ->label('Show provenance')
                                    ->helperText('Only used when 1 artwork per page.')
                                    ->default(false),
                                Forms\Components\Toggle::make('include_cover')
                                    ->label('Include cover page')
                                    ->default(true),
                            ]),
                        ])
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data) {
                            $artworks = $records->load(['artist', 'medium', 'genre']);
                            $artworks = match ($data['sort_by'] ?? 'artist') {
                                'artist'    => $artworks->sortBy(fn ($a) => strtolower(($a->artist?->last_name ?? '').' '.($a->artist?->first_name ?? '')))->values(),
                                'title'     => $artworks->sortBy(fn ($a) => strtolower((string) $a->title))->values(),
                                'year'      => $artworks->sortByDesc('year_created')->values(),
                                'inventory' => $artworks->sortBy('inventory_id')->values(),
                                default     => $artworks->values(),
                            };
                            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.artwork-catalogue-pdf', [
                                'artworks' => $artworks,
                                'settings' => \App\Models\InvoiceSetting::current(),
                                'options'  => [
                                    'show_price'       => (bool) ($data['show_price']       ?? true),
                                    'show_description' => (bool) ($data['show_description'] ?? true),
                                    'show_provenance'  => (bool) ($data['show_provenance']  ?? false),
                                    'include_cover'    => (bool) ($data['include_cover']    ?? true),
                                    'per_page'         => (int)  ($data['per_page']         ?? 1),
                                ],
                            ])->setPaper('a4');

                            return response()->streamDownload(
                                fn () => print($pdf->output()),
                                'artwork-catalogue-'.now()->format('Y-m-d').'-'.$records->count().'works.pdf',
                            );
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('exportCertificates')
                        ->label('Certificates (PDF)')
                        ->icon('heroicon-o-shield-check')
                        ->color('gray')
                        ->visible(fn (): bool => ! auth()->user()?->isCollector())
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $artworks = $records->load(['artist', 'medium']);
                            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.artwork-certificates-pdf', [
                                'artworks' => $artworks,
                                'settings' => \App\Models\InvoiceSetting::current(),
                            ])->setPaper('a4');

                            return response()->streamDownload(
                                fn () => print($pdf->output()),
                                'artwork-certificates-'.now()->format('Y-m-d').'-'.$records->count().'works.pdf',
                            );
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('exportLabels')
                        ->label('Labels (PDF)')
                        ->icon('heroicon-o-tag')
                        ->color('gray')
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $artworks = $records->load(['artist', 'medium']);
                            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.artwork-labels-pdf', [
                                'artworks' => $artworks,
                                'settings' => \App\Models\InvoiceSetting::current(),
                            ])->setPaper('a4');

                            return response()->streamDownload(
                                fn () => print($pdf->output()),
                                'artwork-labels-'.now()->format('Y-m-d').'-'.$records->count().'works.pdf',
                            );
                        })
                        ->deselectRecordsAfterCompletion(),

                    // === Status shortcuts — pick a bunch of works and flip
                    //     them all to the same status in one click. Uses
                    //     ArtworkStatus.name matching (case-insensitive) so
                    //     the row stays in sync with the badge on the table.
                    Tables\Actions\BulkAction::make('markForSale')
                        ->label('Mark as For sale')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => self::bulkSetStatus($records, 'For sale'))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('markSold')
                        ->label('Mark as Sold')
                        ->icon('heroicon-o-banknotes')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => self::bulkSetStatus($records, 'Sold'))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('markNotForSale')
                        ->label('Mark as Not for sale')
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => self::bulkSetStatus($records, 'Not for sale'))
                        ->deselectRecordsAfterCompletion(),

                    // === Publish / unpublish shortcuts — flip is_published
                    //     on every selected work. Mirrors the per-row toggle
                    //     but saves clicks when onboarding or hiding a batch.
                    Tables\Actions\BulkAction::make('publish')
                        ->label('Publish')
                        ->icon('heroicon-o-eye')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $count = \App\Models\Artwork::whereIn('id', $records->pluck('id'))->update(['is_published' => true]);
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('%d artwork(s) published', $count))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('unpublish')
                        ->label('Unpublish')
                        ->icon('heroicon-o-eye-slash')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $count = \App\Models\Artwork::whereIn('id', $records->pluck('id'))->update(['is_published' => false]);
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('%d artwork(s) unpublished', $count))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    // === Price visibility toggles — flip price_on_request on
                    //     the whole selection. "Price on request" hides the
                    //     numeric price publicly; "Show price" reveals it
                    //     (the numeric value in artwork.price itself is left
                    //     untouched by both actions).
                    Tables\Actions\BulkAction::make('priceOnRequest')
                        ->label('Price on request')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $count = \App\Models\Artwork::whereIn('id', $records->pluck('id'))->update(['price_on_request' => true]);
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('%d artwork(s) set to "Price on request"', $count))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('showPrice')
                        ->label('Show price')
                        ->icon('heroicon-o-currency-euro')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $count = \App\Models\Artwork::whereIn('id', $records->pluck('id'))->update(['price_on_request' => false]);
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('%d artwork(s) now show their price publicly', $count))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    // === Add selected works to a collection. Existing
                    //     collections + a "+ New collection…" quick-create
                    //     inside the modal.
                    Tables\Actions\BulkAction::make('addToCollection')
                        ->label('Add to collection')
                        ->icon('heroicon-o-rectangle-stack')
                        ->color('gray')
                        ->modalHeading('Add selected artworks to a collection')
                        ->form([
                            Forms\Components\Select::make('collection_id')
                                ->label('Collection')
                                ->options(fn () => \App\Models\Collection::orderBy('title')->pluck('title', 'id')->all())
                                ->searchable()
                                ->required()
                                ->createOptionForm([
                                    Forms\Components\TextInput::make('title')->required()->maxLength(255),
                                    Forms\Components\Textarea::make('description')->rows(2),
                                ])
                                ->createOptionUsing(fn (array $data) => \App\Models\Collection::create($data)->id),
                        ])
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data) {
                            $collection = \App\Models\Collection::find((int) $data['collection_id']);
                            if (! $collection) return;
                            // syncWithoutDetaching keeps existing members and
                            // ignores duplicates — safe to run repeatedly.
                            $collection->artworks()->syncWithoutDetaching($records->pluck('id')->all());
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('Added %d artwork(s) to "%s"', $records->count(), $collection->title))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    // === Change physical location for several works at once.
                    //     Mirrors the single-artwork Location picker on the
                    //     edit form: inline "+ new location" with the same
                    //     minimal fields so Kat can file a freshly arrived
                    //     batch into a brand-new storage row without leaving
                    //     the list view.
                    Tables\Actions\BulkAction::make('changeLocation')
                        ->label('Change location')
                        ->icon('heroicon-o-map-pin')
                        ->color('gray')
                        ->modalHeading('Change location for selected artworks')
                        ->form([
                            Forms\Components\Select::make('location_id')
                                ->label('Location')
                                ->relationship('location', 'name')
                                ->getOptionLabelFromRecordUsing(fn (\App\Models\Location $record) => $record->full_name)
                                ->searchable()
                                ->preload()
                                ->required()
                                ->createOptionForm([
                                    Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                                        Forms\Components\TextInput::make('name')
                                            ->required()->maxLength(255)->columnSpan(2),
                                        Forms\Components\Select::make('parent_id')
                                            ->label('Sub-section of')
                                            ->relationship('parent', 'name', fn ($query) => $query->whereNull('parent_id'))
                                            ->searchable()->preload()->nullable()->columnSpan(2),
                                        Forms\Components\Select::make('type')
                                            ->options(\App\Filament\Resources\LocationResource::TYPES)
                                            ->default('storage')->required(),
                                        Forms\Components\TextInput::make('city'),
                                        Forms\Components\TextInput::make('address_line1')
                                            ->label('Address')->columnSpan(2),
                                        Forms\Components\Select::make('country_id')
                                            ->relationship('country', 'name')->searchable()->preload(),
                                        Forms\Components\TextInput::make('postal_code'),
                                    ]),
                                ])
                                ->createOptionModalHeading('Add a new location'),
                        ])
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data) {
                            $locationId = (int) $data['location_id'];
                            // Direct mass-update — bypasses per-row observers
                            // (no touch on timestamps side effects that would
                            // matter here) and keeps huge batches snappy.
                            \App\Models\Artwork::whereIn('id', $records->pluck('id')->all())
                                ->update(['location_id' => $locationId]);

                            $locationName = \App\Models\Location::find($locationId)?->full_name ?? 'selected location';
                            \Filament\Notifications\Notification::make()
                                ->title(sprintf('Moved %d artwork(s) to "%s"', $records->count(), $locationName))
                                ->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\DeleteBulkAction::make(),
                ])
                    // The default trigger is a tiny "⋮" icon in the table
                    // toolbar — on mobile Kat couldn't find it after
                    // selecting rows. Button + label + primary colour make
                    // it an obvious call-to-action once something is picked.
                    ->label('Actions')
                    ->icon('heroicon-m-bolt')
                    ->color('primary')
                    ->button(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Set every selected artwork's status_id to the ArtworkStatus row whose
     * name matches (case-insensitive). No-op if that status doesn't exist
     * on this install.
     */
    protected static function bulkSetStatus(\Illuminate\Database\Eloquent\Collection $records, string $statusName): void
    {
        $status = \App\Models\ArtworkStatus::whereRaw('LOWER(name) = ?', [strtolower($statusName)])->first();
        if (! $status) {
            \Filament\Notifications\Notification::make()
                ->title("Status '{$statusName}' not found — create it under Artwork Statuses first.")
                ->danger()->send();
            return;
        }
        $count = \App\Models\Artwork::whereIn('id', $records->pluck('id'))->update(['status_id' => $status->id]);
        \Filament\Notifications\Notification::make()
            ->title(sprintf('Marked %d artwork(s) as %s', $count, $status->name))
            ->success()->send();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);

        $user = auth()->user();

        // Isolated per-tenant workspace: every non-admin user sees only
        // artworks they uploaded themselves. Public web still shows the
        // union of all published artworks across tenants.
        // Admins are held to the same rule, widened only by support access
        // the owner has switched on (see OwnerAccess).
        \App\Support\OwnerAccess::apply($query, $user, $query->qualifyColumn('owner_user_id'));

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListArtworks::route('/'),
            'create' => Pages\CreateArtwork::route('/create'),
            'edit'   => Pages\EditArtwork::route('/{record}/edit'),
        ];
    }

    /**
     * HTML attributes that hook a print-action button into window.ArtDbShare
     * (resources/js/app.js). On iOS inside the installed PWA a plain PDF
     * link opens a chrome-less viewer with no Print/Save button, so the
     * delegated click handler intercepts, fetches the PDF as a Blob, and
     * hands it to navigator.share so the native share sheet shows up.
     *
     * @return array<string, string>
     */
    public static function pdfShareAttrs(string $kind, string $routeName, Artwork $record): array
    {
        $slug = \Illuminate\Support\Str::slug(($record->artist?->last_name ?? 'artwork').'-'.$record->title);

        return [
            'data-pdf-share'    => route($routeName, $record),
            'data-pdf-filename' => $kind.'-'.$slug.'.pdf',
        ];
    }
}
