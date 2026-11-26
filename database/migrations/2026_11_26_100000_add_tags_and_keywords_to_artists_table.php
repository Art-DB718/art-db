<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artists', function (Blueprint $table) {
            // Controlled-style vocabulary — medium/style/movement labels a
            // Gallery or Collector attaches to the artist so later searches
            // and filters can match ("oil", "sculpture", "surrealism").
            $table->json('tags')->nullable()->after('statement');

            // Free-form keywords — anything the controlled tags don't cover,
            // used by global search and matching against a contact/collector's
            // saved interests.
            $table->json('keywords')->nullable()->after('tags');
        });
    }

    public function down(): void
    {
        Schema::table('artists', function (Blueprint $table) {
            $table->dropColumn(['tags', 'keywords']);
        });
    }
};
