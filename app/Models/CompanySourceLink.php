<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySourceLink extends Model
{
    protected $fillable = ['company_id', 'source_key', 'external_id', 'first_seen_at', 'last_seen_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function company() { return $this->belongsTo(Company::class); }
}
