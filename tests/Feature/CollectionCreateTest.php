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
