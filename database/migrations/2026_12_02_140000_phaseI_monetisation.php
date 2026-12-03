<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase I: monetisation infrastructure. New tables only. No prices are final and no payment provider is involved: subscriptions and invoices are internal records an admin manages by hand until payments are approved. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();          // free | pro | premium
            $t->string('name', 60);
            $t->unsignedInteger('monthly_ai_credits')->default(0);
            $t->unsignedInteger('max_cvs')->default(3);
            $t->json('features')->nullable();          // e.g. ["ats_ai","skills_gap"] - null means everything
            $t->unsignedInteger('price_cents')->nullable();   // null: no price decided yet, by design
            $t->string('currency', 3)->default('USD');
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->string('status', 20)->default('active');   // active | canceled | expired
            $t->string('source', 20)->default('internal'); // internal = assigned by an admin by hand; no gateway exists
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->timestamp('canceled_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();        // INV-2026-0001
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('amount_cents')->nullable();   // null while the plan has no price
            $t->string('currency', 3)->default('USD');
            $t->string('status', 20)->default('open');  // open | paid | void
            $t->string('note', 255)->nullable();
            $t->timestamp('issued_at');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
