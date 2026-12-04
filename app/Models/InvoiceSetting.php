<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Nastavenie hlavičky a vzhľadu tlačových dokumentov — jeden riadok na
 * vlastníka (owner_user_id). Riadok bez vlastníka patrí platforme.
 *
 *  - current()        nastavenie prihláseného používateľa
 *  - forUser($id)     nastavenie konkrétneho používateľa
 *  - forOwnerOf($m)   nastavenie vlastníka diela / predaja / roomu
 *  - platform()       nastavenie platformy (verejné /platform stránky)
 */
class InvoiceSetting extends Model
{
    protected $table = 'invoice_settings';

    protected $fillable = [
        'owner_user_id',
        'logo_path',
        'company_name',
        'business_id', 'tax_id', 'vat_id',
        'address_line1', 'address_line2', 'city', 'postal_code', 'country',
        'email', 'phone', 'website',
        'bank_account', 'bank_name',
        'footer_notes',
        // Printout design (Design printouts page)
        'cert_intro', 'cert_signature_label', 'cert_show_uuid',
        'card_footer_text', 'card_show_provenance', 'card_show_price', 'card_size', 'card_show_gallery',
        'label_show_price', 'label_show_dimensions', 'label_show_inventory', 'label_size', 'label_show_logo',
    ];

    protected $casts = [
        'cert_show_uuid'        => 'boolean',
        'card_show_provenance'  => 'boolean',
        'card_show_price'       => 'boolean',
        'card_show_gallery'     => 'boolean',
        'label_show_price'      => 'boolean',
        'label_show_dimensions' => 'boolean',
        'label_show_inventory'  => 'boolean',
        'label_show_logo'       => 'boolean',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** Settings of the signed-in user; the platform row for guests. */
    public static function current(): self
    {
        return static::forUser(auth()->id());
    }

    /** Settings of one user, created on first use from their gallery profile. */
    public static function forUser(?int $userId): self
    {
        if (! $userId) {
            return static::platform();
        }

        $settings = static::firstOrCreate(['owner_user_id' => $userId], static::defaultsFor($userId));

        // Pick up column defaults set by the database on insert.
        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }

    /**
     * Settings of whoever owns the given record (artwork, sale, collection,
     * private room). Records without an owner fall back to the signed-in user.
     */
    public static function forOwnerOf(Model $record): self
    {
        return static::forUser($record->owner_user_id ?? auth()->id());
    }

    /** The platform's own row — never a gallery's. */
    public static function platform(): self
    {
        $settings = static::firstOrCreate(['owner_user_id' => null]);

        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }

    /** Starting values for a new owner, taken from their gallery profile. */
    protected static function defaultsFor(int $userId): array
    {
        $gallery = Gallery::with('country')->where('owner_user_id', $userId)->first();

        if (! $gallery) {
            return ['company_name' => User::whereKey($userId)->value('name')];
        }

        return [
            'company_name'  => $gallery->name,
            'logo_path'     => $gallery->logo,
            'address_line1' => $gallery->address_line1,
            'address_line2' => $gallery->address_line2,
            'city'          => $gallery->city,
            'postal_code'   => $gallery->postal_code,
            'country'       => $gallery->country?->name,
            'email'         => $gallery->email,
            'phone'         => $gallery->phone,
            'website'       => $gallery->website,
        ];
    }
}
