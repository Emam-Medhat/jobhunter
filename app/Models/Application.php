<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    public const STAGES = ['wishlist' => 'Saved', 'applied' => 'Applied', 'screening' => 'Reviewing', 'interview' => 'Interview', 'offer' => 'Offer', 'hired' => 'Hired', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    protected $guarded = [];

    protected function casts(): array { return ['applied_at' => 'date', 'next_action_at' => 'date', 'archived_at' => 'datetime', 'marked_applied_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }
    public function job() { return $this->belongsTo(Job::class); }
    public function events() { return $this->hasMany(ApplicationEvent::class)->orderByDesc('id'); }
    public function interviews() { return $this->hasMany(ApplicationInterview::class)->orderBy('scheduled_at'); }
    public function cv() { return $this->belongsTo(Cv::class); }
}
