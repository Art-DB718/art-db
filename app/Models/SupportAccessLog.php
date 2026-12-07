<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line per look an admin took at an account's private records
 * while that account had support access switched on. Shown to the
 * account owner on the "Support access" page.
 */
class SupportAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_user_id', 'owner_user_id', 'subject', 'subject_id', 'path'];

    public const SUBJECT_LABELS = [
        'artworks'      => 'Artworks',
        'collections'   => 'Collections',
        'exhibitions'   => 'Exhibitions',
        'inquiries'     => 'Inquiries',
        'contacts'      => 'Contacts',
        'contact_groups'=> 'Contact groups',
        'sales'         => 'Sales & invoices',
        'private_rooms' => 'Private rooms',
        'locations'     => 'Locations',
        'saved_reports' => 'Saved reports',
        'webservices'   => 'Webservices',
    ];

    public function admin() { return $this->belongsTo(User::class, 'admin_user_id')->withTrashed(); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }

    public function getSubjectLabelAttribute(): string
    {
        return self::SUBJECT_LABELS[$this->subject] ?? ucfirst(str_replace('_', ' ', (string) $this->subject));
    }
}
