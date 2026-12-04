<?php

use App\Livewire\Candidate\Cvs;
use App\Livewire\Candidate\ProfileForm;
use App\Livewire\Social\Feed;
use App\Models\Cv;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

const SEC3_SVG = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';

beforeEach(function () { Storage::fake('local'); Storage::fake('public'); });

function sec3Cv($user): Cv
{
    Livewire::actingAs($user)->test(Cvs::class)->set('file', UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"))->call('saveCv');

    return Cv::firstOrFail();
}

it('CV download works only through a signed, unexpired link, for the owner', function () {
    $a = makeUser(); $b = makeUser();
    $cv = sec3Cv($a);
    $this->actingAs($a)->get("/cvs/{$cv->id}/download")->assertForbidden();                                   // plain URL: no signature
    $this->actingAs($a)->get($cv->downloadUrl().'x')->assertForbidden();                                       // tampered signature
    $expired = URL::temporarySignedRoute('cvs.download', now()->subMinute(), ['cv' => $cv->id]);
    $this->actingAs($a)->get($expired)->assertForbidden();                                                      // expired
    $this->actingAs($a)->get($cv->downloadUrl())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($b)->get($cv->downloadUrl())->assertNotFound();                                            // a valid link is still owner-only
    expect($cv->downloadUrl())->toContain('expires=')->toContain('signature=');
});

it('a logged-out request to the plain storage path or a signed link gets no CV bytes', function () {
    $a = makeUser();
    $cv = sec3Cv($a);
    auth()->logout();
    $path = $cv->storage_path;
    foreach (['/storage/'.$path, '/storage/private/'.$path, '/'.$path, '/cvs/'.basename($path), '/storage/app/private/'.$path] as $url) {
        $r = $this->get($url);
        expect($r->status())->toBeIn([302, 403, 404]);
        expect($r->getContent())->not->toContain('%PDF');
    }
    $this->get($cv->downloadUrl())->assertRedirect('/login');
    expect(Storage::disk('public')->exists($path))->toBeFalse();                                                // never on the public disk
    expect(config('filesystems.disks.public.root'))->not->toBe(config('filesystems.disks.local.root'));
});

it('CV uploads: spoofed, empty, oversize and wrong-type files are refused and nothing is stored', function () {
    $u = makeUser();
    $bad = [
        UploadedFile::fake()->createWithContent('cv.pdf', "<?php system(\$_GET['c']); ?>"),
        UploadedFile::fake()->createWithContent('cv.pdf', ''),
        UploadedFile::fake()->createWithContent('cv.svg', SEC3_SVG),
        UploadedFile::fake()->createWithContent('cv.php', "%PDF-1.4\n<?php ?>"),
        UploadedFile::fake()->createWithContent('cv.pdf.exe', "MZ\x90\x00"),
        UploadedFile::fake()->createWithContent('cv.docx', 'PK not really a zip'),
        UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n".str_repeat('a', 5 * 1024 * 1024 + 10)),
    ];
    foreach ($bad as $f) {
        Livewire::actingAs($u)->test(Cvs::class)->set('file', $f)->call('saveCv');
    }
    expect(Cv::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('stored CV names are random and carry no client name or executable extension', function () {
    $u = makeUser();
    $cv = sec3Cv($u);
    expect($cv->storage_path)->toMatch('#^cvs/'.$u->id.'/[0-9a-z]{26}\.(pdf|docx)$#');
});

it('avatars, covers and post media refuse SVG and script-bearing files', function () {
    $u = makeUser();
    $svg = UploadedFile::fake()->createWithContent('me.svg', SEC3_SVG);
    $spoofPng = UploadedFile::fake()->createWithContent('me.png', SEC3_SVG);
    $php = UploadedFile::fake()->createWithContent('me.php.png', "<?php echo 1;");
    foreach ([$svg, $spoofPng, $php] as $f) {
        Livewire::actingAs($u)->test(ProfileForm::class)->set('avatar', $f)->call('save');
    }
    expect($u->fresh()->avatar_path)->toBeNull();
    foreach ([$svg, $spoofPng, $php] as $f) {
        Livewire::actingAs($u)->test(Feed::class)->set('body', 'x')->set('media', [$f])->call('post')->assertHasErrors(['media']);
    }
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('a valid image is stored under a random name with a safe extension', function () {
    $u = makeUser();
    Livewire::actingAs($u)->test(Feed::class)->set('body', 'pic')->set('media', [UploadedFile::fake()->image('../../evil.php.png', 30, 30)])->call('post');
    $files = Storage::disk('public')->allFiles();
    expect($files)->toHaveCount(1)->and($files[0])->toMatch('#^posts/'.$u->id.'/[A-Za-z0-9]{40}\.png$#');
});
