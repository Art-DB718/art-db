<?php

namespace App\Filament\Resources\LocationResource\RelationManagers;

use App\Filament\Resources\ArtworkResource;
use App\Models\Artwork;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists the artworks currently stored at this location. Opens from
 * the "Edit location" page as its own tab so Kat can audit what is in
 * a given depozitár (or sub-section) without going back to Artworks
 * and filtering by location by hand.
 */
class ArtworksRelationManager extends RelationManager
{
    protected static string $relationship = 'artworks';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            // Rebuild the base query so that parent locations ALSO
            // include artworks from their sub-sections (one level deep).
            // The default relation would only return artworks whose
            // location_id matches the parent itself — a depozitár split
            // into A/B would then show empty under the parent even
            // though its children hold the inventory.
            ->modifyQueryUsing(function (Builder $query) {
                $location = $this->getOwnerRecord();
                $childIds = $location->children()->pluck('id')->all();
                if (empty($childIds)) {
                    return $query;
                }
                $query->getQuery()->wheres = [];
                return $query->whereIn('location_id', array_merge([$location->id], $childIds));
            })
            ->columns([
                Tables\Columns\ImageColumn::make('primary_image')
                    ->disk('public')
                    ->height(48)
                    ->square(),
                Tables\Columns\TextColumn::make('inventory_id')
                    ->label('Inventory')
                    ->fontFamily('mono')->size('xs')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->limit(60)
                    ->url(fn ($record) => ArtworkResource::getUrl('edit', ['record' => $record]))
                    ->color('primary'),
                Tables\Columns\TextColumn::make('artist.last_name')
                    ->label('Artist')
                    ->formatStateUsing(fn ($record): string => $record->artist?->display_name ?? '—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('location.name')
                    ->label('Sub-section')
                    // Only shows a value when the artwork actually lives
                    // in a sub-section (i.e. not the parent row itself).
                    ->formatStateUsing(fn ($state, $record) => $record->location_id === $this->getOwnerRecord()->id
                        ? '—'
                        : $state)
                    ->badge()
                    ->color('info')
                    ->visible(fn () => $this->getOwnerRecord()->children()->exists()),
                Tables\Columns\TextColumn::make('year')->toggleable(),
                Tables\Columns\TextColumn::make('status.name')
                    ->label('Status')
                    ->badge()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('price')
                    ->money(fn ($record) => $record->currency ?? 'EUR')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('title')
            ->filters([])
            ->headerActions([])
            // Rows are read-only in this view — the primary action is
            // the title link above which opens the full artwork editor.
            // No "attach existing" button because the relation is a plain
            // hasMany (artwork.location_id), not a pivot.
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn ($record) => ArtworkResource::getUrl('edit', ['record' => $record]))
                    ->openUrlInNewTab(false),
            ])
            ->bulkActions([]);
    }
}
