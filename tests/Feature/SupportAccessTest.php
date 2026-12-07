<?php

use App\Enums\UserRole;
use App\Filament\Pages\SupportAccess;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\Contact;
use App\Models\Sale;
use App\Models\Scopes\OwnerScope;
use App\Models\SupportAccessLog;
use App\Models\User;
use App\Support\OwnerAccess;
use Livewire\Livewire;

// Admins cannot read another account's private records unless that
// account has switched on time-limited support access; every such look
// is logged for the owner. Accounts never see each other's records.

beforeEach(function () {
    $mk = fn (UserRole $role) => User::factory()->create([
        'role' => $role, 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(7), 'onboarded_at' => now(),
    ]);
    $this->alpha = $mk(UserRole::Gallery);
    $this->beta  = $mk(UserRole::Gallery);
    $this->admin = $mk(UserRole::Admin);

    $artist = Artist::create(['first_name' => 'Test', 'last_name' => 'Artist']);
    $this->alphaWork    = Artwork::create(['artist_id' => $artist->id, 'title' => 'Alpha Secret Work', 'owner_user_id' => $this->alpha->id]);
    $this->alphaContact = Contact::create(['last_name' => 'Alphacollector', 'email' => 'c@alpha.test', 'owner_user_id' => $this->alpha->id]);
    $this->betaContact  = Contact::create(['last_name' => 'Betacollector',  'email' => 'c@beta.test',  'owner_user_id' => $this->beta->id]);
    $this->orphan       = Contact::create(['last_name' => 'Ownerless', 'email' => 'c@none.test']);
    Sale::create(['owner_user_id' => $this->alpha->id, 'sale_date' => now()]);
});

function inPanel(): void
{
    request()->attributes->set(OwnerScope::REQUEST_FLAG, true);
}

it('decides access by ownership, admin role and an active grant', function () {
    expect(OwnerAccess::can($this->alpha, $this->alpha->id))->toBeTrue()
        ->and(OwnerAccess::can($this->beta, $this->alpha->id))->toBeFalse()
        ->and(OwnerAccess::can($this->beta, null))->toBeFalse()
        ->and(OwnerAccess::can($this->admin, null))->toBeTrue()
        ->and(OwnerAccess::can($this->admin, $this->alpha->id))->toBeFalse()
        ->and(OwnerAccess::can(null, $this->alpha->id))->toBeFalse();

    $this->alpha->grantSupportAccess(24);

    expect(OwnerAccess::can($this->admin, $this->alpha->id))->toBeTrue()
        ->and(OwnerAccess::can($this->admin, $this->beta->id))->toBeFalse()
        ->and(OwnerAccess::can($this->beta, $this->alpha->id))->toBeFalse();
});

it('stops honouring a grant once it has expired or been revoked', function () {
    $this->alpha->grantSupportAccess(24);
    $this->travel(25)->hours();
    OwnerAccess::flush();
    expect(OwnerAccess::can($this->admin, $this->alpha->id))->toBeFalse();

    $this->alpha->grantSupportAccess(24);
    $this->alpha->revokeSupportAccess();
    expect(OwnerAccess::can($this->admin, $this->alpha->id))->toBeFalse();
});

it('keeps private models inside the owner\'s workspace in the panel, even for unfiltered queries', function () {
    inPanel();

    $this->actingAs($this->alpha);
    expect(Contact::pluck('last_name')->all())->toBe(['Alphacollector'])
        ->and(Contact::find($this->betaContact->id))->toBeNull()
        ->and(Sale::count())->toBe(1);

    $this->actingAs($this->beta);
    expect(Contact::pluck('last_name')->all())->toBe(['Betacollector'])
        ->and(Sale::count())->toBe(0);
});

it('shows an admin only ownerless records until an account allows support access', function () {
    inPanel();
    $this->actingAs($this->admin);

    expect(Contact::pluck('last_name')->all())->toBe(['Ownerless'])
        ->and(Sale::count())->toBe(0)
        ->and(Artwork::query()->workspace()->count())->toBe(0);

    $this->alpha->grantSupportAccess(24);

    expect(Contact::orderBy('last_name')->pluck('last_name')->all())->toBe(['Alphacollector', 'Ownerless'])
        ->and(Sale::count())->toBe(1)
        ->and(Artwork::query()->workspace()->pluck('title')->all())->toBe(['Alpha Secret Work']);
});

it('does not filter private models outside the panel', function () {
    $this->actingAs($this->beta);

    expect(Contact::count())->toBe(3);
});

it('renders the admin panel lists by the same rule', function () {
    $this->actingAs($this->beta)->get('/admin/contacts')
        ->assertOk()->assertSee('Betacollector')->assertDontSee('Alphacollector');

    $this->actingAs($this->admin)->get('/admin/contacts')
        ->assertOk()->assertDontSee('Alphacollector')->assertDontSee('Betacollector');
    $this->actingAs($this->admin)->get('/admin/artworks')
        ->assertOk()->assertDontSee('Alpha Secret Work');
    $this->actingAs($this->admin)->get('/admin/artworks/'.$this->alphaWork->id.'/edit')->assertNotFound();

    $this->alpha->grantSupportAccess(24);

    $this->actingAs($this->admin)->get('/admin/contacts')
        ->assertOk()->assertSee('Alphacollector')->assertDontSee('Betacollector');
    $this->actingAs($this->admin)->get('/admin/artworks/'.$this->alphaWork->id.'/edit')->assertOk();
});

it('logs each kind of record an admin looks at, once per ten minutes', function () {
    $this->alpha->grantSupportAccess(24);

    $this->actingAs($this->admin)->get('/admin/contacts')->assertOk();
    $this->actingAs($this->admin)->get('/admin/contacts')->assertOk();
    $this->actingAs($this->admin)->get(route('artworks.print.certificate', $this->alphaWork))->assertOk();

    $logs = SupportAccessLog::where('owner_user_id', $this->alpha->id)->get();

    expect($logs->pluck('subject')->sort()->values()->all())->toBe(['artworks', 'contacts'])
        ->and($logs->pluck('admin_user_id')->unique()->all())->toBe([$this->admin->id]);

    $this->travel(11)->minutes();
    $this->actingAs($this->admin)->get('/admin/contacts')->assertOk();

    expect(SupportAccessLog::where('subject', 'contacts')->count())->toBe(2);
});

it('does not log owners looking at their own records', function () {
    $this->actingAs($this->alpha)->get('/admin/contacts')->assertOk();

    expect(SupportAccessLog::count())->toBe(0);
});

it('lets an owner switch support access on and off, and shows them the log', function () {
    $this->actingAs($this->alpha);

    Livewire::test(SupportAccess::class)->callAction('allow24h');
    expect($this->alpha->fresh()->hasSupportAccessOn())->toBeTrue()
        ->and($this->alpha->fresh()->support_access_until->diffInHours(now(), true))->toBeLessThan(25);

    SupportAccessLog::create(['admin_user_id' => $this->admin->id, 'owner_user_id' => $this->alpha->id, 'subject' => 'contacts']);
    SupportAccessLog::create(['admin_user_id' => $this->admin->id, 'owner_user_id' => $this->beta->id, 'subject' => 'sales']);

    $this->get('/admin/support-access')
        ->assertOk()->assertSee('Contacts')->assertSee($this->admin->name)->assertDontSee('Sales &amp; invoices', false);

    Livewire::test(SupportAccess::class)->callAction('revoke');
    expect($this->alpha->fresh()->hasSupportAccessOn())->toBeFalse();
});

it('keeps the support access page away from admins', function () {
    $this->actingAs($this->admin)->get('/admin/support-access')->assertForbidden();
});

it('limits the admin export API to permitted accounts', function () {
    $json = $this->actingAs($this->admin, 'sanctum')->getJson(route('api.export.full'))->assertOk()->json();
    expect(collect($json['contacts'])->pluck('last_name')->all())->toBe(['Ownerless'])
        ->and($json['counts']['sales'])->toBe(0)
        ->and($json['artworks'])->toBe([]);

    $this->alpha->grantSupportAccess(24);

    $json = $this->actingAs($this->admin, 'sanctum')->getJson(route('api.export.full'))->assertOk()->json();
    expect(collect($json['contacts'])->pluck('last_name')->sort()->values()->all())->toBe(['Alphacollector', 'Ownerless'])
        ->and($json['counts']['sales'])->toBe(1);
});
