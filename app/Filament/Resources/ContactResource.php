<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactResource\Pages;
use App\Filament\Resources\ContactResource\RelationManagers;
use App\Models\Contact;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationGroup = 'CRM';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'last_name';

    /** Feeds the admin top-bar Global search box. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['first_name', 'last_name', 'organization', 'email'];
    }

    public static function getGlobalSearchResultTitle($record): string
    {
        return trim(($record->first_name ?? '').' '.($record->last_name ?? ''))
            ?: ($record->organization ?? $record->email ?? '—');
    }

    public static function getGlobalSearchResultDetails($record): array
    {
        $bits = array_filter([$record->organization, $record->email]);
        return ['' => implode(' · ', $bits)];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identity')->schema([
                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                    Forms\Components\TextInput::make('first_name')->maxLength(255),
                    Forms\Components\TextInput::make('last_name')->maxLength(255),
                    Forms\Components\TextInput::make('organization')->maxLength(255)->columnSpan(2),
                    Forms\Components\TextInput::make('email')->email()->maxLength(255),
                    Forms\Components\TextInput::make('phone')->tel()->maxLength(255),
                    // Many-to-many groups — contact can belong to several.
                    // Free-text "+" quick-creates a new group inline.
                    Forms\Components\Select::make('groups')
                        ->relationship('groups', 'name')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->label('Groups')
                        ->columnSpan(2)
                        ->createOptionForm([
                            Forms\Components\TextInput::make('name')
                                ->required()->maxLength(255),
                            Forms\Components\Textarea::make('description')
                                ->rows(2),
                        ]),
                    Forms\Components\Select::make('source')
                        ->options([
                            'website'     => 'Website',
                            'exhibition'  => 'Exhibition',
                            'referral'    => 'Referral',
                            'art_fair'    => 'Art fair',
                            'newsletter'  => 'Newsletter',
                            'other'       => 'Other',
                        ])
                        ->native(false),
                ]),
            ]),

            Forms\Components\Section::make('Address')->schema([
                Forms\Components\Grid::make(['default' => 1, 'lg' => 2])->schema([
                    Forms\Components\TextInput::make('address_line1')->label('Address line 1')->columnSpan(2),
                    Forms\Components\TextInput::make('address_line2')->label('Address line 2')->columnSpan(2),
                    Forms\Components\TextInput::make('city'),
                    Forms\Components\TextInput::make('postal_code'),
                    Forms\Components\Select::make('country_id')
                        ->relationship('country', 'name')->searchable()->preload(),
                ]),
            ])->collapsed(),

            Forms\Components\Section::make('CRM')->schema([
                Forms\Components\Select::make('interestedArtists')
                    ->label('Interested in artists')
                    ->relationship(
                        'interestedArtists',
                        'last_name',
                        // Filament builds the options query as
                        //   SELECT DISTINCT artists.*, pivot…
                        //   LEFT JOIN contact_artist_interest …
                        // Postgres cannot DISTINCT over JSON columns, and
                        // artists.tags / artists.keywords are JSON — the
                        // preloaded picker and the attached-labels fetch
                        // both 500 the moment anyone opens a contact that
                        // was touched by the Sale→interests backfill.
                        // Same workaround as CollectionResource's artworks
                        // picker: drop the LEFT JOIN + DISTINCT on the
                        // picker query (saves still get the real relation
                        // query with the pivot JOIN).
                        function ($query) {
                            $base = $query->getQuery();
                            if (($base->joins[0]->type ?? null) !== 'left') {
                                return $query;
                            }
                            $base->joins    = null;
                            $base->distinct = false;
                            return $query->select('artists.*')->reorder('artists.last_name');
                        }
                    )
                    ->getOptionLabelFromRecordUsing(fn ($record) => trim(($record->first_name ?? '').' '.($record->last_name ?? '')))
                    ->multiple()
                    ->searchable(['first_name', 'last_name'])
                    ->preload()
                    ->helperText('Which artists the contact follows or is likely to buy from.')
                    ->columnSpanFull(),
                Forms\Components\TagsInput::make('interests')
                    ->label('Free-text tags (e.g. painting, sculpture)')
                    ->placeholder('painting, sculpture, …')
                    ->columnSpanFull(),
                Forms\Components\DateTimePicker::make('last_contact_at'),
                Forms\Components\Toggle::make('subscribed_to_newsletter')->label('Subscribed to newsletter'),
                Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->columns([
                Tables\Columns\TextColumn::make('last_name')
                    // Anchor column handles the full tokenized multi-column
                    // search (first + last + organization + email), so
                    // `Tatiana Šeliga` matches a contact split across
                    // first_name/last_name. Individual columns below are
                    // left sortable but non-searchable to avoid redundant
                    // OR clauses against the whole phrase.
                    ->searchableAccentlessAcross(['first_name', 'last_name', 'organization', 'email'])
                    ->sortable()
                    ->url(fn ($record) => Pages\EditContact::getUrl(['record' => $record]))
                    ->color('primary'),
                Tables\Columns\TextColumn::make('first_name')->sortable(),
                Tables\Columns\TextColumn::make('organization')->toggleable(),
                Tables\Columns\TextColumn::make('email')->copyable()->icon('heroicon-m-envelope'),
                Tables\Columns\TextColumn::make('groups.name')->label('Groups')->badge()->color('gray')->limitList(3)
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('interestedArtists.last_name')->label('Interests')->badge()->color('info')->limitList(3)
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('country.name')->label('Country')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('subscribed_to_newsletter')
                    ->label('Newsletter')
                    ->badge()
                    ->formatStateUsing(fn (?bool $state, $record): string => match (true) {
                        $state === true  && $record->newsletter_status_updated_at !== null => 'Subscribed '.$record->newsletter_status_updated_at->format('d.m.Y'),
                        $state === true                                                     => 'Subscribed',
                        $state === false && $record->newsletter_status_updated_at !== null => 'Unsubscribed '.$record->newsletter_status_updated_at->format('d.m.Y'),
                        default                                                             => '—',
                    })
                    ->color(fn (?bool $state): string => match ($state) {
                        true  => 'success',
                        false => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('purchased_artwork_lines_count')
                    ->counts('purchasedArtworkLines')
                    ->label('Artworks bought')
                    ->badge()
                    ->color(fn (int $state) => $state > 0 ? 'success' : 'gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('sales_count')->counts('sales')->label('Sales')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('last_name')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->filters([
                Tables\Filters\SelectFilter::make('groups')->relationship('groups', 'name')->multiple()->preload(),
                Tables\Filters\SelectFilter::make('interestedArtists')->label('Interested in artist')
                    ->relationship('interestedArtists', 'last_name')
                    ->searchable(),
                Tables\Filters\SelectFilter::make('country')->relationship('country', 'name'),
                Tables\Filters\TernaryFilter::make('subscribed_to_newsletter')->label('Newsletter'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\Action::make('sendPrivateRoom')
                        ->label('Send Private Room')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('gray')
                        ->form([
                            Forms\Components\Select::make('private_room_id')
                                ->label('Private Room')
                                ->options(
                                    \App\Models\PrivateRoom::query()
                                        ->orderByDesc('updated_at')
                                        ->limit(50)
                                        ->get()
                                        ->mapWithKeys(fn ($r) => [$r->id => $r->title.' ('.$r->artworks()->count().' works)'])
                                )
                                ->searchable()
                                ->required(),
                            Forms\Components\Textarea::make('note')
                                ->label('Personal note (optional)')
                                ->rows(3),
                        ])
                        ->action(function (Contact $record, array $data) {
                            $room = \App\Models\PrivateRoom::find($data['private_room_id']);
                            if (! $room) return;

                            // Chráň sa pred kontaktom bez e-mailu — Mail::to(null)
                            // by hodilo 500. Ukáž toast a ukonči.
                            if (blank($record->email)) {
                                \Filament\Notifications\Notification::make()
                                    ->title('Contact has no e-mail address')
                                    ->body('Add an e-mail to '.$record->display_name.' before sending.')
                                    ->danger()->send();
                                return;
                            }

                            // Attach contact ako recipient (pivot)
                            $room->recipients()->syncWithoutDetaching([
                                $record->id => ['status' => 'sent', 'sent_at' => now()],
                            ]);

                            $room->forceFill(['sent_at' => now()])->save();

                            // Mail recipientovi
                            $url = $room->publicUrl();
                            $greeting = trim('Dear '.($record->first_name ?: $record->display_name));
                            $html = '<p>'.e($greeting).',</p>'
                                .($data['note'] ?? null
                                    ? '<p>'.nl2br(e($data['note'])).'</p>'
                                    : '')
                                .'<p>You are invited to a private viewing: <strong>'.e($room->title).'</strong>.</p>'
                                .'<p><a href="'.e($url).'" style="display:inline-block;padding:12px 24px;background:#111827;color:#fff;text-decoration:none;letter-spacing:0.1em;text-transform:uppercase;font-size:0.75rem;">Open private viewing</a></p>'
                                .'<p style="color:#6b7280">Or copy this link: '.e($url).'</p>';

                            try {
                                \Illuminate\Support\Facades\Mail::html($html, function ($m) use ($record, $room) {
                                    $m->to($record->email)
                                      ->subject('Private viewing: '.$room->title);
                                });
                                \Filament\Notifications\Notification::make()
                                    ->title('Private Room sent')
                                    ->body('Sent to '.$record->email)
                                    ->success()->send();
                            } catch (\Throwable $e) {
                                \Filament\Notifications\Notification::make()
                                    ->title('Failed to send')
                                    ->body($e->getMessage())
                                    ->danger()->send();
                            }
                        })
                        ->modalSubmitActionLabel('Send'),
                    Tables\Actions\DeleteAction::make(),
                ]),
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
            RelationManagers\SalesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListContacts::route('/'),
            'create' => Pages\CreateContact::route('/create'),
            'edit'   => Pages\EditContact::route('/{record}/edit'),
        ];
    }

    use \App\Filament\Concerns\OwnerScoped;
}
