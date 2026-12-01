<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyCareerPage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['approved' => 'boolean', 'enabled' => 'boolean', 'last_fetched_at' => 'datetime'];
    }

    public function company() { return $this->belongsTo(Company::class); }
    public function source() { return $this->belongsTo(Source::class); }
}
