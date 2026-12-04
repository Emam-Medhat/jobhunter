<?php

use App\Livewire\Candidate\Dashboard;
use App\Models\Cv;
use App\Models\CvAnalysis;
use Livewire\Livewire;

it('shows only the owner data: CVs, analysis, history, and handles an empty account', function () {
    $a = makeUser(); $b = makeUser();
    Livewire::actingAs($a)->test(Dashboard::class)->assertSee('No finished analysis yet')->assertSee('No CVs uploaded');
    $cv = Cv::create(['user_id' => $b->id, 'version' => 1, 'label' => 'SecretLabelB', 'original_name' => 'b.pdf', 'storage_path' => 'x', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64), 'is_default' => true]);
    CvAnalysis::create(['cv_id' => $cv->id, 'user_id' => $b->id, 'status' => 'ok', 'input_hash' => str_repeat('b', 64), 'result' => ['quality_score' => 77, 'ats_score' => 66, 'professional_level' => 'senior']]);
    Livewire::actingAs($a)->test(Dashboard::class)->assertDontSee('SecretLabelB')->assertDontSee('AI estimate');   // no analysis section for another user's CV
    Livewire::actingAs($b)->test(Dashboard::class)->assertSee('SecretLabelB')->assertSee('77')->assertSee('AI estimate');
});
