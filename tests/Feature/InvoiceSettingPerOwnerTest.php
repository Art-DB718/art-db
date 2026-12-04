<?php

use App\Enums\UserRole;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Gallery;
use App\Models\InvoiceSetting;
use App\Models\User;

// Print / invoice settings are per owner: one gallery's company header
// must never appear on another gallery's documents.

function galleryUser(string $galleryName): User
{
    $user = User::factory()->create(['role' => UserRole::Gallery]);
    Gallery::create(['name' => $galleryName, 'email' => 'hello@'.str($galleryName)->slug().'.test', 'owner_user_id' => $user->id]);

    return $user;
}

it('gives each owner their own settings row, seeded from the gallery profile', function () {
    $a = galleryUser('Alpha Gallery');
    $b = galleryUser('Beta Gallery');

    $sa = InvoiceSetting::forUser($a->id);
    $sb = InvoiceSetting::forUser($b->id);

    expect($sa->id)->not->toBe($sb->id)
        ->and($sa->company_name)->toBe('Alpha Gallery')
        ->and($sb->company_name)->toBe('Beta Gallery')
        ->and($sb->email)->toBe('hello@beta-gallery.test')
        ->and(InvoiceSetting::forUser($a->id)->id)->toBe($sa->id);
});

it('keeps one owner\'s edits away from another owner and from the platform row', function () {
    $a = galleryUser('Alpha Gallery');
    $b = galleryUser('Beta Gallery');

    $this->actingAs($a);
    InvoiceSetting::current()->update(['company_name' => 'Alpha Renamed', 'business_id' => '111']);

    $this->actingAs($b);
    expect(InvoiceSetting::current()->company_name)->toBe('Beta Gallery')
        ->and(InvoiceSetting::current()->business_id)->toBeNull()
        ->and(InvoiceSetting::platform()->owner_user_id)->toBeNull()
        ->and(InvoiceSetting::platform()->company_name)->toBeNull();
});

it('resolves settings by the record owner, not by who is signed in', function () {
    $a = galleryUser('Alpha Gallery');
    $b = galleryUser('Beta Gallery');
    $artist  = Artist::create(['first_name' => 'Test', 'last_name' => 'Artist']);
    $artwork = Artwork::create(['artist_id' => $artist->id, 'title' => 'Owned by Beta', 'owner_user_id' => $b->id]);

    $this->actingAs($a);

    expect(InvoiceSetting::forOwnerOf($artwork)->company_name)->toBe('Beta Gallery');
});

it('prints the owning gallery\'s name on an artwork certificate', function () {
    $a = galleryUser('Alpha Gallery');
    $b = galleryUser('Beta Gallery');
    InvoiceSetting::forUser($a->id);
    $artist  = Artist::create(['first_name' => 'Test', 'last_name' => 'Artist']);
    $artwork = Artwork::create(['artist_id' => $artist->id, 'title' => 'Owned by Beta', 'owner_user_id' => $b->id]);

    $this->actingAs($b)
        ->get(route('artworks.print.certificate', $artwork))
        ->assertOk()
        ->assertSee('Beta Gallery')
        ->assertDontSee('Alpha Gallery');
});

it('uses the platform row for guests', function () {
    galleryUser('Alpha Gallery');

    expect(InvoiceSetting::current()->owner_user_id)->toBeNull();
});
