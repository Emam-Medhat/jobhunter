<?php

namespace App\Services\Moderation;

use App\Models\ContentReport;
use App\Models\Message;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase MOD1: reports and moderation. Hiding keeps the row for the record and removes it from view;
 * deleting removes it for good. Both are audited. Nothing here messages a user about a report.
 */
class Moderation
{
    public const TYPES = ['post', 'comment', 'message'];

    public static function report(User $reporter, string $type, int $targetId, string $reason): ContentReport
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['report' => 'Unknown content type.']);
        }

        $target = self::find($type, $targetId);
        if (! $target) {
            throw ValidationException::withMessages(['report' => 'That content no longer exists.']);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Say why you are reporting this.']);
        }
        if (mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Keep the reason under 500 characters.']);
        }

        $already = ContentReport::where('reporter_id', $reporter->id)->where('type', $type)
            ->where('target_id', $targetId)->where('status', 'open')->exists();
        if ($already) {
            throw ValidationException::withMessages(['report' => 'You already reported this.']);
        }

        return ContentReport::create([
            'reporter_id' => $reporter->id, 'type' => $type, 'target_id' => $targetId,
            'reason' => $reason, 'status' => 'open',
        ]);
    }

    public static function find(string $type, int $id): ?Model
    {
        return match ($type) {
            'post' => Post::find($id),
            'comment' => PostComment::find($id),
            'message' => Message::find($id),
            default => null,
        };
    }

    public static function hide(ContentReport $report, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($report, $admin, $note) {
            $target = $report->target();
            $target?->forceFill(['hidden_at' => now()])->save();
            $report->forceFill(['status' => 'hidden', 'handled_by' => $admin->id, 'handled_at' => now(), 'note' => $note])->save();
            self::closeOtherReports($report, $admin, 'hidden', $note);
            AuditLogger::log('moderation.hidden', $admin, ['type' => $report->type, 'target_id' => $report->target_id]);
        });
    }

    public static function delete(ContentReport $report, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($report, $admin, $note) {
            $target = $report->target();
            if ($target instanceof Post) {
                \App\Services\Media\PostMediaStore::purge($target);
            }
            $target?->delete();
            $report->forceFill(['status' => 'deleted', 'handled_by' => $admin->id, 'handled_at' => now(), 'note' => $note])->save();
            self::closeOtherReports($report, $admin, 'deleted', $note);
            AuditLogger::log('moderation.deleted', $admin, ['type' => $report->type, 'target_id' => $report->target_id]);
        });
    }

    public static function dismiss(ContentReport $report, User $admin, ?string $note = null): void
    {
        $report->forceFill(['status' => 'dismissed', 'handled_by' => $admin->id, 'handled_at' => now(), 'note' => $note])->save();
        AuditLogger::log('moderation.dismissed', $admin, ['type' => $report->type, 'target_id' => $report->target_id]);
    }

    private static function closeOtherReports(ContentReport $report, User $admin, string $status, ?string $note): void
    {
        ContentReport::where('type', $report->type)->where('target_id', $report->target_id)
            ->where('id', '!=', $report->id)->where('status', 'open')
            ->update(['status' => $status, 'handled_by' => $admin->id, 'handled_at' => now(), 'note' => $note, 'updated_at' => now()]);
    }

    public static function openCount(): int
    {
        return ContentReport::where('status', 'open')->count();
    }
}
