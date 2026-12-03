<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function subscription() { return $this->belongsTo(Subscription::class); }
}
