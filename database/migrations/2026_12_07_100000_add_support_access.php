<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support access: admins can read an account's private records only
 * while that account has switched support access on, and every look
 * is logged for the account owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('support_access_until')->nullable();
        });

        Schema::create('support_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject', 64);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('path')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['owner_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('support_access_until');
        });
    }
};
