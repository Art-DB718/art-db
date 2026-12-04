<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Print / invoice settings become per-owner.
 *
 * Until now there was one shared row (id = 1), so every gallery's
 * certificates, invoices and reports carried the same company header.
 * Each user now gets their own row; a row with owner_user_id = NULL is
 * the platform's own (used on the public /platform pages only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->unique()
                ->constrained('users')->cascadeOnDelete();
        });

        // Hand the existing shared row to the gallery it actually
        // describes: the one whose profile name matches company_name
        // ("Foo Gallery" also matches "Foo Gallery s.r.o."). No single
        // match → the row stays ownerless (platform row).
        $row = DB::table('invoice_settings')->orderBy('id')->first();
        if ($row && filled($row->company_name)) {
            $company = mb_strtolower(trim($row->company_name));

            $owners = DB::table('galleries')
                ->whereNotNull('owner_user_id')
                ->get(['name', 'owner_user_id'])
                ->filter(function ($g) use ($company) {
                    $name = mb_strtolower(trim((string) $g->name));

                    return $name !== '' && (str_starts_with($company, $name) || str_starts_with($name, $company));
                })
                ->pluck('owner_user_id')
                ->unique();

            if ($owners->count() === 1) {
                DB::table('invoice_settings')->where('id', $row->id)->update(['owner_user_id' => $owners->first()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });
    }
};
