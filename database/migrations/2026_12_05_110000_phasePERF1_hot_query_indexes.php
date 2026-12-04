<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PERF1: additive indexes for the hot pages. Nothing is dropped or changed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $t) {
            $t->index(['status', 'deleted_at'], 'jobs_status_deleted_idx');      // the "active jobs" counters and filters
            $t->index('deleted_at', 'jobs_deleted_at_idx');                      // soft-delete scope on every query
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->index('created_at', 'posts_created_idx');                        // the feed orders by newest
            $t->index(['visibility', 'hidden_at', 'created_at'], 'posts_feed_idx');
        });
        Schema::table('notifications', function (Blueprint $t) {
            $t->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notifications_feed_idx');   // paginated list, newest first
            $t->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notifications_unread_idx');    // unread counter
        });
        Schema::table('applications', function (Blueprint $t) {
            $t->index(['job_id', 'stage'], 'applications_job_stage_idx');        // employer applicants by stage
            $t->index(['user_id', 'archived_at'], 'applications_user_archived_idx');
        });
        Schema::table('job_matches', function (Blueprint $t) {
            $t->index(['user_id', 'score', 'job_id'], 'job_matches_user_score_job_idx');   // top matches without a filesort
        });
    }

    public function down(): void
    {
        Schema::table('jobs', fn (Blueprint $t) => $t->dropIndex('jobs_status_deleted_idx') || $t->dropIndex('jobs_deleted_at_idx'));
        Schema::table('posts', fn (Blueprint $t) => $t->dropIndex('posts_created_idx') || $t->dropIndex('posts_feed_idx'));
        Schema::table('notifications', fn (Blueprint $t) => $t->dropIndex('notifications_feed_idx') || $t->dropIndex('notifications_unread_idx'));
        Schema::table('applications', fn (Blueprint $t) => $t->dropIndex('applications_job_stage_idx') || $t->dropIndex('applications_user_archived_idx'));
        Schema::table('job_matches', fn (Blueprint $t) => $t->dropIndex('job_matches_user_score_job_idx'));
    }
};
