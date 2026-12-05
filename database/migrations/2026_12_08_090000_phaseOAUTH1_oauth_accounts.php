<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per third-party identity that can sign a user in.
 *
 * Additive only: a new table, nothing on users or anywhere else is touched. A user can hold
 * several rows (one per provider) and a provider identity belongs to exactly one user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            // The provider's own id for the person: Google sub, LinkedIn sub, GitHub numeric id.
            $table->string('provider_user_id', 191);
            $table->string('email', 190)->nullable();
            $table->string('name')->nullable();
            $table->string('avatar_url', 500)->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            // A provider identity is unique across the whole table: that is what stops one person's
            // identity being attached to two accounts.
            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_accounts');
    }
};
