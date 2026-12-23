<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleLineItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id', 'artwork_id', 'description',
        'quantity', 'unit_price', 'line_total', 'position',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function ($m) {
            $m->line_total = (float) $m->quantity * (float) $m->unit_price;
        });

        // Keď riadok predaja odkazuje na artwork, prestav jeho status na "Sold".
        // Beží aj pri edite (zmena artwork_id na iné dielo) — nové dielo sa
        // označí ako predané; staré nevraciame, lebo neevidujeme predošlý stav.
        // Taktiež: autor zakúpeného diela sa zapíše do buyer-kontaktových
        // "interested artists" — ďalší match-a-contact filter potom vie, že
        // tento zberateľ reálne kupuje tohto autora.
        static::saved(function (SaleLineItem $m): void {
            if (! $m->artwork_id) {
                return;
            }
            Artwork::whereKey($m->artwork_id)->update(['status_id' => 4]);

            $sale = $m->sale;
            if ($sale?->buyer_contact_id) {
                \App\Observers\SaleObserver::syncBuyerInterests($sale);
            }
        });
    }

    public function sale()    { return $this->belongsTo(Sale::class); }
    public function artwork() { return $this->belongsTo(Artwork::class); }
}
