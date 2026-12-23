<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\GalleryOnly;
use App\Filament\Resources\LocationResource\Pages;
use App\Models\Location;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class LocationResource extends Resource
{
    use GalleryOnly;

    protected static ?string $model = Location::class;
    protected static ?string $navigationIcon = 'heroicon-o-map-pin';
    protected static ?string $navigationGroup = 'System';

    public static function canViewAny(): bool { return auth()->check(); }
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'name';

    public const TYPES = [
        'storage'  => 'Storage',
        'gallery'  => 'Gallery',
        'museum'   => 'Museum',
        'studio'   => 'Studio',
        'private'  => 'Private',
        'shipping' => 'Shipping',
    ];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(255),
            Forms\Components\Select::make('parent_id')
                ->label('Sub-section of')
                ->helperText('Optional. Make this a sub-section of another location (e.g. "Malý depozitár A" under "Malý depozitár"). Only top-level locations are offered — no nested hierarchies.')
                ->relationship(
                    'parent',
                    'name',
                    // Only show top-level locations as potential parents
                    // AND never list the current record itself (otherwise a
                    // location could point at itself as its own parent).
                    fn ($query, ?Location $record = null) => $query
                        ->whereNull('parent_id')
                        ->when($record?->id, fn ($q, $id) => $q->whereKeyNot($id)),
                )
                ->searchable()
                ->preload()
                ->nullable(),
            Forms\Components\Select::make('type')
                ->options(self::TYPES)
                ->default('storage')
                ->required(),
            Forms\Components\Fieldset::make('Address')->schema([
                Forms\Components\TextInput::make('address_line1')->label('Address line 1')->columnSpan(2),
                Forms\Components\TextInput::make('address_line2')->label('Address line 2')->columnSpan(2),
                Forms\Components\TextInput::make('city'),
                Forms\Components\TextInput::make('postal_code'),
                Forms\Components\Select::make('country_id')
                    ->relationship('country', 'name')
                    ->searchable()
                    ->preload(),
            ])->columns(['default' => 1, 'lg' => 2]),
            Forms\Components\Textarea::make('notes')
                ->rows(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchableAccentless()
                    // Prefix sub-section rows with "↳" so the hierarchy is
                    // visible at a glance even without grouping.
                    ->formatStateUsing(fn ($state, Location $record) => $record->parent_id
                        ? '↳ '.$state
                        : $state)
                    // Link straight to the edit page so the artworks tab
                    // (the ArtworksRelationManager) is one click away.
                    ->url(fn (Location $record) => Pages\EditLocation::getUrl(['record' => $record]))
                    ->color('primary')
                    ->sortable(),
                Tables\Columns\TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => self::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('city')->searchableAccentless()->sortable(),
                Tables\Columns\TextColumn::make('country.name')->label('Country')->sortable(),
                Tables\Columns\TextColumn::make('artworks_total')
                    ->label('Artworks')
                    // For parent rows, "Artworks" = direct + every
                    // sub-section's direct. For leaf rows, just the
                    // direct count. Computed via a single subquery on
                    // the base table query so sorting + pagination stay
                    // DB-side (no N+1 per row).
                    ->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect([
                'artworks_total' => \App\Models\Artwork::query()
                    ->whereNull('deleted_at')
                    ->selectRaw('count(*)')
                    ->whereIn('location_id', function ($sub) {
                        $sub->select('id')
                            ->from('locations as l2')
                            ->whereNull('l2.deleted_at')
                            ->where(function ($w) {
                                $w->whereColumn('l2.id', 'locations.id')
                                  ->orWhereColumn('l2.parent_id', 'locations.id');
                            });
                    }),
            ]))
            // Group by parent so sub-sections cluster under their parent row.
            ->groups([
                Tables\Grouping\Group::make('parent.name')
                    ->label('Parent location')
                    ->collapsible(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(self::TYPES),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            LocationResource\RelationManagers\ArtworksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit'   => Pages\EditLocation::route('/{record}/edit'),
        ];
    }

    use \App\Filament\Concerns\OwnerScoped;
}
