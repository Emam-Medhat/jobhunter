<?php

namespace Database\Factories;

use App\Models\Certification;
use App\Models\CandidateProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Certification> */
class CertificationFactory extends Factory
{
    protected $model = Certification::class;

    public function definition(): array
    {
        return [
            'candidate_profile_id' => CandidateProfile::factory(),
            'name' => fake()->words(3, true), 'issuer' => fake()->company(),
        ];
    }
}
