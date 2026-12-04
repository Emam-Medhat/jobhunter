<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase O: one-time sign-in codes. Additive only: one new table and one boolean on users.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('login_otp_enabled')->default(false)->after('profile_public');
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 30)->default('login');   // login | sensitive
            $t->string('channel', 20)->default('email');   // email | sms
            $t->string('code_hash', 255);
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'purpose', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('login_otp_enabled');
        });
    }
};
