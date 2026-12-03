<?php

namespace Database\Factories;

use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CandidateProfile> */
class CandidateProfileFactory extends Factory
{
    protected $model = CandidateProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'full_name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'current_country' => fake()->country(),
            'current_city' => fake()->city(),
            'nationality' => fake()->country(),
            'headline' => fake()->jobTitle(),
            'years_of_experience' => fake()->numberBetween(0, 20),
            'current_position' => fake()->jobTitle(),
            'expected_salary' => fake()->numberBetween(20, 200) * 1000,
            'salary_currency' => 'USD',
            'remote_preference' => fake()->randomElement(CandidateProfile::REMOTE_OPTIONS),
            'relocation_preference' => fake()->randomElement(CandidateProfile::RELOCATION_OPTIONS),
            'work_authorization' => 'Authorized to work in my country of residence',
            'requires_visa_sponsorship' => false,
            'english_proficiency' => 'advanced',
        ];
    }
}
