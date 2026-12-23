<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Location extends Model
{
    use HasFactory, SoftDeletes;
    use \App\Models\Concerns\OwnerPrivate;

    protected $fillable = [
        'uuid', 'name', 'type', 'parent_id',
        'address_line1', 'address_line2', 'city', 'postal_code', 'country_id',
        'notes', 'owner_user_id',
    ];

    protected static function booted(): void
    {
        static::creating(function ($m) {
            $m->uuid ??= (string) Str::uuid();
            if (empty($m->owner_user_id) && ($u = auth()->user()) && ! $u->isAdmin()) {
                $m->owner_user_id = $u->id;
            }
        });
    }

    public function owner()     { return $this->belongsTo(\App\Models\User::class, 'owner_user_id'); }
    public function country()   { return $this->belongsTo(Country::class); }
    public function artworks()  { return $this->hasMany(Artwork::class); }
    public function exhibitions() { return $this->hasMany(Exhibition::class); }

    /** Parent location this one is a sub-section of (e.g. "Malý depozitár"). */
    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Direct sub-sections (one level — the UI only nests one deep). */
    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /**
     * Human-readable hierarchical label, e.g. "Malý depozitár › A". Used in
     * the artwork location picker and the Locations table so sub-sections
     * are not ambiguous with their parent.
     */
    public function getFullNameAttribute(): string
    {
        return $this->parent
            ? trim(($this->parent->name ?? '').' › '.($this->name ?? ''))
            : ($this->name ?? '');
    }
}
