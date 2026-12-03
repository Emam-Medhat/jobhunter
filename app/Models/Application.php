<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    public const STAGES = ['wishlist' => 'Wishlist', 'applied' => 'Applied', 'screening' => 'Screening', 'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    protected $guarded = [];

    protected function casts(): array { return ['applied_at' => 'date', 'next_action_at' => 'date', 'archived_at' => 'datetime']; }

    public function job() { return $this->belongsTo(Job::class); }
    public function events() { return $this->hasMany(ApplicationEvent::class)->orderByDesc('id'); }
}
