<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            // Self-referencing parent so a location can be a sub-section of
            // another (e.g. "Malý depozitár" → "Malý depozitár A/B/C").
            // Nullable + SET NULL on delete: deleting a parent doesn't
            // orphan its children, just flattens them to top level.
            $table->foreignId('parent_id')
                ->nullable()
                ->after('id')
                ->constrained('locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
