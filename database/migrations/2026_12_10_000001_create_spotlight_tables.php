<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Spotlight\Support\Tables;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        // One row per tracked event. The bigint id is internal: it orders
        // rows for each destination's delivery cursor. The uuid is the
        // public id, and what destinations dedupe on.
        Schema::create(Tables::name('tracked_events'), function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            // The user is a plain indexed morph, never a foreign key: the
            // tables may live on their own connection (spotlight.database).
            $table->string('user_type');
            $table->string('user_id', 191);
            $table->string('event', 191);
            $table->json('properties');
            $table->json('context');
            $table->timestamp('occurred_at');
            // Set by the database when an insert leaves it out, so the
            // delivery settle window always has a time to compare.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_type', 'user_id', 'occurred_at']);
            $table->index(['event', 'occurred_at']);
            $table->index('occurred_at');
            $table->index('created_at');
        });

        // How far each destination has been delivered, by its name.
        Schema::create(Tables::name('destination_cursors'), function (Blueprint $table): void {
            $table->string('destination', 191)->primary();
            $table->unsignedBigInteger('position')->default(0);
            // The last Impex run started for the destination (Impex's ulid).
            $table->ulid('last_run_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('destination_cursors'));
        Schema::dropIfExists(Tables::name('tracked_events'));
    }
};
