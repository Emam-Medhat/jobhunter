<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Phase MS1: one thread between one candidate and one employer user. */
class Conversation extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['last_message_at' => 'datetime']; }

    public function candidate(): BelongsTo { return $this->belongsTo(User::class, 'candidate_id'); }
    public function employer(): BelongsTo { return $this->belongsTo(User::class, 'employer_id'); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function job(): BelongsTo { return $this->belongsTo(Job::class); }
    public function messages(): HasMany { return $this->hasMany(Message::class)->orderBy('id'); }

    public function involves(?User $user): bool
    {
        return $user !== null
            && ((int) $this->candidate_id === (int) $user->id || (int) $this->employer_id === (int) $user->id);
    }

    public function otherParty(User $user): ?User
    {
        return (int) $this->candidate_id === (int) $user->id ? $this->employer : $this->candidate;
    }
}
