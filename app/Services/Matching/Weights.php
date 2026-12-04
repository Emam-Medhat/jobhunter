<?php

namespace App\Services\Matching;

use App\Services\Settings;

class Weights
{
    public const DEFAULTS = ['skills' => 35, 'experience' => 15, 'title' => 15, 'seniority' => 10, 'location' => 10, 'employment_type' => 5, 'salary' => 10, 'remote' => 5];
    public const LABELS = ['skills' => 'Skills compatibility', 'experience' => 'Experience compatibility', 'title' => 'Job title similarity', 'seniority' => 'Seniority compatibility',
        'location' => 'Location compatibility', 'employment_type' => 'Employment type', 'salary' => 'Salary compatibility', 'remote' => 'Remote preference'];

    public static function get(): array
    {
        $saved = (array) Settings::get('match.weights', []);
        $w = [];
        foreach (self::DEFAULTS as $k => $d) { $w[$k] = isset($saved[$k]) && is_numeric($saved[$k]) ? (float) max(0, min(100, (float) $saved[$k])) : $d; }

        return $w;
    }
}
