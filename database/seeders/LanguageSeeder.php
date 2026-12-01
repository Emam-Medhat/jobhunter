<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /** Reference data (ISO 639-1 language names), not job data. */
    public function run(): void
    {
        $langs = ['en' => 'English', 'ar' => 'Arabic', 'fr' => 'French', 'de' => 'German', 'es' => 'Spanish', 'it' => 'Italian',
            'pt' => 'Portuguese', 'ru' => 'Russian', 'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'hi' => 'Hindi',
            'tr' => 'Turkish', 'nl' => 'Dutch', 'pl' => 'Polish', 'uk' => 'Ukrainian'];
        foreach ($langs as $code => $name) {
            Language::updateOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
