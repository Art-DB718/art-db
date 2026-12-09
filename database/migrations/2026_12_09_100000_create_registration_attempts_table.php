<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_attempts', function (Blueprint $table) {
            $table->id();
            // May be null when the submit arrived with no e-mail typed in yet.
            $table->string('email')->nullable()->index();
            // 'succeeded' — user row created & Registered event dispatched.
            // 'failed_validation' — form validation threw (duplicate email,
            //   weak password, missing field, …); errors JSON has the per-field
            //   messages so we can see WHICH rule tripped.
            // 'failed_other' — anything after validation (DB error, mail
            //   provider exception bubbling up, …); errors JSON has the
            //   exception message.
            $table->string('status', 32)->index();
            $table->json('errors')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_attempts');
    }
};
