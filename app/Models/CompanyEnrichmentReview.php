<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyEnrichmentReview extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['candidates' => 'array', 'resolved_at' => 'datetime'];
    }

    public function company() { return $this->belongsTo(Company::class); }
}
