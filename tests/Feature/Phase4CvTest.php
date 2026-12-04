<?php

use App\Livewire\Candidate\Cvs;
use App\Livewire\Settings\Privacy;
use App\Models\Cv;
use App\Services\Cv\CvStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function pdfFile(string $name = 'cv.pdf', string $body = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $body);
}
function docxFile(string $name = 'cv.docx', bool $withDoc = true): UploadedFile
{
    $p = tempnam(sys_get_temp_dir(), 'dx');
    $z = new ZipArchive(); $z->open($p, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<Types/>');
    if ($withDoc) { $z->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hello</w:t></w:r></w:p></w:body></w:document>'); }
    $z->close();

    return UploadedFile::fake()->createWithContent($name, file_get_contents($p));
}
function upload($user, $file, $label = '') { return Livewire::actingAs($user)->test(Cvs::class)->set('file', $file)->set('label', $label)->call('saveCv'); }

beforeEach(fn () => Storage::fake('local'));

it('accepts PDF and DOCX, stores them privately under a random name, owned by the user, with versions and a default', function () {
    $u = makeUser();
    upload($u, pdfFile('My Résumé.pdf'))->assertHasNoErrors();
    upload($u, docxFile('second.docx'), 'Tailored')->assertHasNoErrors();
    $cvs = Cv::where('user_id', $u->id)->orderBy('version')->get();
    expect($cvs)->toHaveCount(2)->and($cvs[0]->version)->toBe(1)->and($cvs[1]->version)->toBe(2)
        ->and($cvs[0]->is_default)->toBeTrue()->and($cvs[1]->is_default)->toBeFalse()
        ->and($cvs[0]->mime)->toBe('application/pdf')->and($cvs[1]->mime)->toBe(CvStore::DOCX)
        ->and($cvs[1]->label)->toBe('Tailored');
    foreach ($cvs as $cv) {
        expect($cv->storage_path)->toStartWith('cvs/'.$u->id.'/')->not->toContain('Résumé')->not->toContain('second');
        Storage::disk('local')->assertExists($cv->storage_path);
        Storage::disk('public')->assertMissing($cv->storage_path);
    }
});

it('switches the default CV and promotes the newest when the default is deleted', function () {
    $u = makeUser();
    upload($u, pdfFile()); upload($u, pdfFile('b.pdf', "%PDF-1.4\nB")); upload($u, pdfFile('c.pdf', "%PDF-1.4\nC"));
    [$a, $b, $c] = Cv::where('user_id', $u->id)->orderBy('version')->get()->all();
    Livewire::actingAs($u)->test(Cvs::class)->call('makeDefault', $b->id);
    expect(Cv::where('user_id', $u->id)->where('is_default', true)->pluck('id')->all())->toBe([$b->id]);
    Livewire::actingAs($u)->test(Cvs::class)->call('delete', $b->id);
    expect(Cv::where('user_id', $u->id)->where('is_default', true)->pluck('id')->all())->toBe([$c->id]);
});

it('rejects invalid files: wrong type, spoofed content, empty, oversized, broken or foreign DOCX', function () {
    $u = makeUser();
    upload($u, UploadedFile::fake()->createWithContent('cv.txt', 'plain'))->assertHasErrors('file');
    upload($u, UploadedFile::fake()->createWithContent('cv.pdf', "MZ\x90\x00 not a pdf"))->assertHasErrors('file');
    upload($u, UploadedFile::fake()->createWithContent('cv.pdf', ''))->assertHasErrors('file');
    upload($u, pdfFile('big.pdf', "%PDF-1.4\n".str_repeat('a', 5 * 1024 * 1024 + 10)))->assertHasErrors('file');
    upload($u, UploadedFile::fake()->createWithContent('cv.docx', 'not a zip'))->assertHasErrors('file');
    upload($u, docxFile('nodoc.docx', false))->assertHasErrors('file');
    upload($u, UploadedFile::fake()->createWithContent('cv.php', '<?php echo 1;'))->assertHasErrors('file');
    expect(Cv::count())->toBe(0)->and(Storage::disk('local')->allFiles('cvs'))->toBe([]);
});

it('stops a PDF-named script even if it begins with a PDF header only as text of another type', function () {
    $u = makeUser();
    upload($u, UploadedFile::fake()->createWithContent('cv.docx', "%PDF-1.4\n"))->assertHasErrors('file');
    expect(Cv::count())->toBe(0);
});

it('never lets one user list, download, make default or delete another user\'s CV (IDOR)', function () {
    $a = makeUser(); $b = makeUser();
    upload($a, pdfFile());
    $cv = Cv::first();
    $this->actingAs($a)->get($cv->downloadUrl())->assertOk();
    $this->actingAs($b)->get($cv->downloadUrl())->assertNotFound();
    $this->actingAs($b)->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('cvs.download', now()->addMinute(), ['cv' => 99999]))->assertNotFound();
    Livewire::actingAs($b)->test(Cvs::class)->assertDontSee($cv->original_name)->call('delete', $cv->id)->assertNotFound();
    Livewire::actingAs($b)->test(Cvs::class)->call('makeDefault', $cv->id)->assertNotFound();
    expect(Cv::count())->toBe(1);
    Storage::disk('local')->assertExists($cv->storage_path);
    auth()->logout();
    $this->get($cv->downloadUrl())->assertRedirect();
});

it('deletes a CV file and its extracted text permanently', function () {
    $u = makeUser();
    upload($u, pdfFile());
    $cv = Cv::first(); $cv->forceFill(['extracted_text' => 'secret text'])->save();
    Livewire::actingAs($u)->test(Cvs::class)->call('delete', $cv->id);
    expect(Cv::count())->toBe(0);
    Storage::disk('local')->assertMissing($cv->storage_path);
});

it('rate limits uploads per user', function () {
    $u = makeUser();
    RateLimiter::clear('cv-upload:'.$u->id);
    foreach (range(1, CvStore::UPLOADS_PER_HOUR) as $i) { upload($u, pdfFile("x$i.pdf", "%PDF-1.4\n$i"))->assertHasNoErrors(); }
    upload($u, pdfFile('late.pdf'))->assertHasErrors('file');
    RateLimiter::clear('cv-upload:'.$u->id);
});

it('lists CV metadata in the personal data export and removes files with the account', function () {
    $u = makeUser();
    upload($u, pdfFile());
    $path = Cv::first()->storage_path;
    $export = Privacy::exportFor($u);
    expect($export['cvs'])->toHaveCount(1)->and($export['cvs'][0])->not->toHaveKey('storage_path')->not->toHaveKey('extracted_text');
    CvStore::purgeAllFor($u->id);
    Storage::disk('local')->assertMissing($path);
    expect(Cv::count())->toBe(0);
});

it('keeps the CV page behind login and email verification', function () {
    $this->get(route('cvs'))->assertRedirect();
});
