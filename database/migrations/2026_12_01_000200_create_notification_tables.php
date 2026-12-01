<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uitgaande meldingen (outbox). Elke rij is één regel voor één lid;
        // de verzender bundelt rijen per lid en wedstrijd tot één bericht.
        Schema::create('notification_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            // Optioneel: id van het onderwerp (bijv. afmeldverzoek) voor de relevantiecheck.
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('line');
            // Voorkomt dubbele herinneringen bij herhaalde uitvoering.
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->string('status', 16)->default('pending');          // pending | sent | cancelled | failed
            $table->timestamp('available_at');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('push_sent_at')->nullable();
            $table->string('channels_used', 16)->nullable();
            $table->string('cancel_reason', 64)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index(['user_id', 'fixture_id', 'kind', 'status']);
        });

        // Meerdere apparaten per lid.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint', 1000)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 16)->default('aes128gcm');
            $table->string('device_label', 120)->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('description', 500);
            $table->foreignId('fixture_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('notification_messages');
    }
};
