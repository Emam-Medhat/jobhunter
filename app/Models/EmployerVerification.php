<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase EV1: a request to verify a company. Only an admin decision moves it out of pending,
 * and only an approval sets companies.verified_at.
 */
class EmployerVerification extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $guarded = [];

    protected function casts(): array { return ['reviewed_at' => 'datetime']; }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }

    /** The request currently waiting for an admin, if there is one. */
    public static function openFor(int $companyId): ?self
    {
        return static::where('company_id', $companyId)->where('status', self::PENDING)->latest()->first();
    }

    /** Admin decision. Approval is the only place in the app that writes companies.verified_at. */
    public function decide(User $admin, bool $approve, ?string $note = null): void
    {
        $this->forceFill([
            'status' => $approve ? self::APPROVED : self::REJECTED,
            'admin_note' => $note !== null && $note !== '' ? $note : null,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ])->save();

        if ($approve) {
            $this->company->forceFill(['verified_at' => now()])->save();
        }
    }
}
