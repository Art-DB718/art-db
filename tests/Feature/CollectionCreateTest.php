<?php

use App\Enums\UserRole;
use App\Filament\Resources\CollectionResource\Pages\CreateCollection;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Collection;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// The create page used to preload every artwork as an HTML option, which
// broke (HTTP 500) once a gallery had 1000+ artworks.

it('creates a private collection with artworks from the admin form', function () {
    $user = User::factory()->create(['role' => UserRole::Gallery, 'subscription_plan' => 'studio', 'subscription_status' => 'active']);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $artist   = Artist::create(['first_name' => 'Test', 'last_name' => 'Artist', 'is_published' => true]);
    $artworks = collect(['One', 'Two', 'Three'])->map(fn (string $title) => Artwork::create([
        'artist_id'     => $artist->id,
        'title'         => $title,
        'owner_user_id' => $user->id,
    ]));

    Livewire::test(CreateCollection::class)
        ->assertOk()
        ->fillForm([
            'title'     => 'Konceptuálne umenie',
            'is_public' => false,
            'artworks'  => $artworks->pluck('id')->all(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $collection = Collection::where('title', 'Konceptuálne umenie')->firstOrFail();

    expect($collection->is_public)->toBeFalse()
        ->and($collection->owner_user_id)->toBe($user->id)
        ->and($collection->artworks()->count())->toBe(3);
});

// Filament always adds SELECT DISTINCT for BelongsToMany pickers. Postgres
// cannot DISTINCT over json columns (artworks.tags, condition_report), so
// loading labels or search results for the picker returned HTTP 500.

it('loads option labels and search results for the artworks picker', function () {
    $user = User::factory()->create(['role' => UserRole::Gallery, 'subscription_plan' => 'studio', 'subscription_status' => 'active']);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $artist  = Artist::create(['first_name' => 'Rudolf', 'last_name' => 'Fila', 'is_published' => true]);
    $artwork = Artwork::create(['artist_id' => $artist->id, 'title' => 'Proserpina', 'owner_user_id' => $user->id]);

    // In two collections already — must still come back once.
    Collection::create(['title' => 'A', 'owner_user_id' => $user->id])->artworks()->attach($artwork->id);
    Collection::create(['title' => 'B', 'owner_user_id' => $user->id])->artworks()->attach($artwork->id);

    $page = Livewire::test(CreateCollection::class)->set('data.artworks', [$artwork->id]);

    $labels = $page->instance()->getFormSelectOptionLabels('data.artworks');
    expect($labels)->toHaveCount(1)
        ->and($labels[0]['label'])->toContain('Proserpina')->toContain('Fila');

    $results = $page->instance()->getFormSelectSearchResults('data.artworks', 'Proser');
    expect($results)->toHaveCount(1);
});
