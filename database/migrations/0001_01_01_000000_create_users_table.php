<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 32)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('role', 16)->default('member');          // captain | member
            $table->boolean('is_active')->default(true);
            $table->string('notify_via', 8)->default('email');      // email | push | both
            // Null zolang de uitnodiging nog niet is geaccepteerd.
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });

        // Precies één actieve aanvoerder: de database weigert een tweede.
        DB::statement("CREATE UNIQUE INDEX users_one_active_captain ON users (role) WHERE role = 'captain' AND is_active = 1");

        // Eenmalige, tijdelijke links voor uitnodiging en wachtwoordherstel.
        // Alleen een hash van het token wordt opgeslagen.
        Schema::create('account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                              // invite | reset
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_tokens');
        Schema::dropIfExists('users');
    }
};
