<?php

namespace Database\Factories;

use App\Models\CandidateEducation;
use App\Models\CandidateProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\CandidateEducation> */
class CandidateEducationFactory extends Factory
{
    protected $model = CandidateEducation::class;

    public function definition(): array
    {
        return [
            'candidate_profile_id' => CandidateProfile::factory(),
            'institution' => fake()->company().' University', 'degree' => 'BSc', 'field_of_study' => 'Computer Science', 'start_year' => 2015, 'end_year' => 2019,
        ];
    }
}
