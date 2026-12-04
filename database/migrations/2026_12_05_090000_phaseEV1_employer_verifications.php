<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase EV1: an employer asks to be verified, an admin decides.
 * companies.verified_at already exists; from now on the only thing that sets it is an approved request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employer_verifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $t->string('status', 10)->default('pending');   // pending | approved | rejected
            $t->text('message')->nullable();                // what the employer told the reviewer
            $t->text('admin_note')->nullable();             // why it was approved or rejected
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status'], 'employer_verifications_company_status_index');
            $t->index('status', 'employer_verifications_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_verifications');
    }
};
