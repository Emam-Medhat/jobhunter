<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array'];
    }

    /** null features = every feature is included. */
    public function allows(string $feature): bool
    {
        return $this->features === null || in_array($feature, $this->features, true);
    }
}
