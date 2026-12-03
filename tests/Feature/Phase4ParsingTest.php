<?php

use App\Livewire\Candidate\CvReview;
use App\Models\Cv;
use App\Models\CvParsed;
use App\Services\Cv\CvData;
use App\Services\Cv\CvParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

function cvFixture(string $f): UploadedFile { return UploadedFile::fake()->createWithContent($f, file_get_contents(base_path('tests/fixtures/'.$f))); }
function uploadFixture($u, string $f): Cv
{
    Livewire::actingAs($u)->test(\App\Livewire\Candidate\Cvs::class)->set('file', cvFixture($f))->call('saveCv')->assertHasNoErrors();

    return Cv::where('user_id', $u->id)->latest('id')->first();
}

dataset('files', ['synthetic-cv.pdf', 'synthetic-cv.docx']);

it('extracts text and parses all fields from a real PDF and a real DOCX', function (string $f) {
    $u = makeUser();
    $cv = uploadFixture($u, $f);
    $cv->refresh();
    expect($cv->extraction_status)->toBe('ok')->and($cv->extracted_text)->toContain('Layla Example')->toContain('Nile Pay');
    $d = $cv->parsed->data;
    expect($d['full_name'])->toBe('Layla Example')
        ->and($d['email'])->toBe('layla.example@example.test')
        ->and($d['phone'])->toContain('100 123 4567')
        ->and($d['location'])->toBe('Cairo, Egypt')
        ->and($d['summary'])->toContain('7 years')
        ->and($d['skills'])->toContain('Laravel')->toContain('MySQL')->toContain('Team leadership')
        ->and($d['experience'])->toHaveCount(2)
        ->and($d['experience'][0]['title'])->toBe('Senior Backend Developer')->and($d['experience'][0]['company'])->toBe('Nile Pay')
        ->and($d['experience'][0]['start'])->toBe('Jan 2021')->and($d['experience'][0]['end'])->toBe('Present')
        ->and($d['experience'][0]['description'])->toContain('payment APIs')
        ->and($d['experience'][1]['company'])->toBe('Delta Soft')
        ->and($d['education'][0]['institution'])->toBe('Mansoura University')->and($d['education'][0]['year'])->toBe('2017')
        ->and($d['certifications'])->toContain('AWS Certified Cloud Practitioner')
        ->and(collect($d['languages'])->firstWhere('language', 'Arabic')['level'])->toBe('Native')
        ->and($d['projects'][0]['name'])->toBe('Invoice Tracker');
})->with('files');

it('reports a PDF without a text layer as unreadable instead of inventing data', function () {
    $u = makeUser();
    $cv = uploadFixture($u, 'no-text.pdf')->refresh();
    expect($cv->extraction_status)->toBe('failed')->and($cv->extraction_error)->toContain('No readable text')->and($cv->parsed)->toBeNull();
});

it('never invents fields the text does not contain', function () {
    $d = CvParser::parse("Some short note without structure about nothing in particular here");
    expect($d['email'])->toBe('')->and($d['phone'])->toBe('')->and($d['experience'])->toBe([])->and($d['skills'])->toBe([]);
});

it('validates and bounds CV data from any source', function () {
    $d = CvData::normalize(['email' => 'not-an-email', 'skills' => array_merge(['PHP', 'php', ' '], range(1, 200)), 'full_name' => str_repeat('x', 999), 'experience' => [['title' => '', 'company' => ''], 'junk'], 'evil' => 'x']);
    expect($d['email'])->toBe('')->and(count($d['skills']))->toBe(100)->and(mb_strlen($d['full_name']))->toBe(150)->and($d['experience'])->toBe([])->and($d)->not->toHaveKey('evil');
});

it('lets the owner correct the data, keeps the original text, and keeps corrections on re-processing', function () {
    $u = makeUser();
    $cv = uploadFixture($u, 'synthetic-cv.docx');
    $orig = $cv->fresh()->extracted_text;
    Livewire::actingAs($u)->test(CvReview::class, ['cv' => $cv->id])
        ->set('form.full_name', 'Layla E. Example')->set('skillsText', 'PHP, Laravel, Go')->call('add', 'projects')->set('form.projects.1.name', 'New project')->call('save')->assertOk();
    $p = CvParsed::where('cv_id', $cv->id)->first();
    expect($p->user_corrected)->toBeTrue()->and($p->data['full_name'])->toBe('Layla E. Example')->and($p->data['skills'])->toBe(['PHP', 'Laravel', 'Go'])->and($p->data['projects'])->toHaveCount(2);
    \App\Jobs\ProcessCv::dispatch($cv->id);
    expect(CvParsed::where('cv_id', $cv->id)->first()->data['full_name'])->toBe('Layla E. Example')->and($cv->fresh()->extracted_text)->toBe($orig);
});

it('does not let another user open or edit a CV review (IDOR)', function () {
    $a = makeUser(); $b = makeUser();
    $cv = uploadFixture($a, 'synthetic-cv.pdf');
    Livewire::actingAs($b)->test(CvReview::class, ['cv' => $cv->id])->assertNotFound();
    $this->actingAs($b)->get(route('cvs.review', $cv))->assertNotFound();
    $this->actingAs($a)->get(route('cvs.review', $cv))->assertOk()->assertSee('Layla Example', false);
});

it('removes extracted text and parsed data when the CV is deleted', function () {
    $u = makeUser();
    $cv = uploadFixture($u, 'synthetic-cv.pdf');
    Livewire::actingAs($u)->test(\App\Livewire\Candidate\Cvs::class)->call('delete', $cv->id);
    expect(CvParsed::count())->toBe(0)->and(Cv::count())->toBe(0);
});
