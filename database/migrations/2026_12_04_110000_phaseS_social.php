<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase S: social layer (connections, follows, feed posts). Additive only: five new tables, no existing table touched.
// Connections are mutual (a request that must be accepted); follows are one-way and need no acceptance.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('addressee_id')->constrained('users')->cascadeOnDelete();
            $t->string('status', 20)->default('pending');   // pending | accepted | declined
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
            $t->unique(['requester_id', 'addressee_id']);
            $t->index(['addressee_id', 'status']);
        });

        Schema::create('follows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('following_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['follower_id', 'following_id']);
        });

        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->string('visibility', 20)->default('connections');   // public | connections
            $t->unsignedInteger('comments_count')->default(0);
            $t->unsignedInteger('reactions_count')->default(0);
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('post_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->timestamps();
            $t->index(['post_id', 'created_at']);
        });

        Schema::create('post_reactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('type', 20)->default('like');
            $t->timestamps();
            $t->unique(['post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_reactions');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('follows');
        Schema::dropIfExists('connections');
    }
};
