<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Plan catalogue. Prices are deliberately NULL: no final prices exist until the user decides them. */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'free', 'name' => 'Free', 'monthly_ai_credits' => 0, 'max_cvs' => 3, 'features' => json_encode(['ats_ai'])],
            ['code' => 'pro', 'name' => 'Pro', 'monthly_ai_credits' => 50, 'max_cvs' => 10, 'features' => null],
            ['code' => 'premium', 'name' => 'Premium', 'monthly_ai_credits' => 200, 'max_cvs' => 100, 'features' => null],
        ] as $p) {
            DB::table('plans')->updateOrInsert(['code' => $p['code']], $p + ['price_cents' => null, 'currency' => 'USD', 'updated_at' => now(), 'created_at' => now()]);
        }
    }
}
