<?php

use App\Enums\UserRole;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Sale;
use App\Models\User;

// /prints/... documents (certificate, card, label, maintenance and
// condition reports, invoices) open only for the record's owner — or for an
// admin when the owner has support access on or the record has no owner.

beforeEach(function () {
    $this->owner = User::factory()->create(['role' => UserRole::Gallery]);
    $this->other = User::factory()->create(['role' => UserRole::Gallery]);
    $this->admin = User::factory()->create(['role' => UserRole::Admin]);

    $artist = Artist::create(['first_name' => 'Test', 'last_name' => 'Artist']);
    $this->artwork = Artwork::create([
        'artist_id' => $artist->id, 'title' => 'Private Work',
        'owner_user_id' => $this->owner->id, 'is_published' => false,
    ]);
    $this->sale = Sale::create(['owner_user_id' => $this->owner->id, 'sale_date' => now()]);
});

dataset('artwork prints', [
    'artworks.print.card', 'artworks.print.certificate', 'artworks.print.label', 'artworks.print.maintenance',
    'artworks.pdf.card', 'artworks.pdf.certificate', 'artworks.pdf.label', 'artworks.pdf.maintenance',
    'artworks.pdf.condition-report',
]);

it('hides artwork documents from another account', function (string $route) {
    $this->actingAs($this->other)->get(route($route, $this->artwork))->assertNotFound();
})->with('artwork prints');

it('opens artwork documents for the owner', function (string $route) {
    $this->actingAs($this->owner)->get(route($route, $this->artwork))->assertOk();
})->with('artwork prints');

it('hides artwork documents and invoices from an admin until the owner allows support access', function () {
    $this->actingAs($this->admin)->get(route('artworks.print.certificate', $this->artwork))->assertNotFound();
    $this->actingAs($this->admin)->get(route('sales.print', $this->sale))->assertNotFound();

    $this->owner->grantSupportAccess(24);

    $this->actingAs($this->admin)->get(route('artworks.print.certificate', $this->artwork))->assertOk();
    $this->actingAs($this->admin)->get(route('sales.print', $this->sale))->assertOk();
});

it('hides a published artwork\'s documents from a collector', function () {
    $this->artwork->update(['is_published' => true]);
    $collector = User::factory()->create(['role' => UserRole::Collector]);

    $this->actingAs($collector)->get(route('artworks.print.certificate', $this->artwork))->assertNotFound();
});

it('hides invoices from another account and opens them for the owner', function (string $route) {
    $this->actingAs($this->other)->get(route($route, $this->sale))->assertNotFound();
    $this->actingAs($this->owner)->get(route($route, $this->sale))->assertOk();
})->with(['sales.print', 'sales.pdf']);

it('hides documents of ownerless records from non-admins', function () {
    $this->artwork->forceFill(['owner_user_id' => null])->saveQuietly();

    $this->actingAs($this->other)->get(route('artworks.print.certificate', $this->artwork))->assertNotFound();
    $this->actingAs($this->admin)->get(route('artworks.print.certificate', $this->artwork))->assertOk();
});

it('sends guests to the login page', function () {
    $this->get(route('artworks.print.certificate', $this->artwork))->assertRedirect(route('login'));
});
