<?php

namespace Database\Factories;

use App\Models\CandidateExperience;
use App\Models\CandidateProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\CandidateExperience> */
class CandidateExperienceFactory extends Factory
{
    protected $model = CandidateExperience::class;

    public function definition(): array
    {
        return [
            'candidate_profile_id' => CandidateProfile::factory(),
            'title' => fake()->jobTitle(), 'company' => fake()->company(), 'start_date' => fake()->date(), 'is_current' => false,
        ];
    }
}
