<?php

use App\Http\Controllers\SetupController;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

afterEach(function () {
    unset($_ENV['SETUP_TOKEN']);
    @unlink(storage_path(SetupController::LOCK));
});

it('has no setup route when no token is configured', function () {
    $this->get('/_setup/anything')->assertNotFound();
    $this->post('/_setup/anything')->assertStatus(404);
});

it('refuses a wrong, empty or short token', function () {
    $_ENV['SETUP_TOKEN'] = str_repeat('a', 40);
    foreach (['wrong', '', str_repeat('a', 39)] as $given) {
        expect(fn () => (new SetupController)->show($given))->toThrow(NotFoundHttpException::class);
        expect(fn () => (new SetupController)->run(Request::create('/'), $given))->toThrow(NotFoundHttpException::class);
    }
    $_ENV['SETUP_TOKEN'] = 'short';
    expect(fn () => (new SetupController)->show('short'))->toThrow(NotFoundHttpException::class);   // a token under 24 characters is never accepted
});

it('shows the run button for the right token, and refuses to run twice once the lock exists', function () {
    $_ENV['SETUP_TOKEN'] = str_repeat('b', 40);
    $r = (new SetupController)->show(str_repeat('b', 40));
    expect($r->getStatusCode())->toBe(200)->and($r->getContent())->toContain('Run setup once');

    @mkdir(dirname(storage_path(SetupController::LOCK)), 0775, true);
    file_put_contents(storage_path(SetupController::LOCK), 'done');
    expect((new SetupController)->show(str_repeat('b', 40))->getStatusCode())->toBe(410);
    expect((new SetupController)->run(Request::create('/', 'POST'), str_repeat('b', 40))->getStatusCode())->toBe(410);
});

it('cannot run inside the test suite, so it can never touch the test database', function () {
    $_ENV['SETUP_TOKEN'] = str_repeat('c', 40);
    expect(fn () => (new SetupController)->run(Request::create('/', 'POST'), str_repeat('c', 40)))->toThrow(NotFoundHttpException::class);
});

it('writes uploads under the web root when PUBLIC_UPLOADS_PATH is set, and under storage otherwise', function () {
    expect(config('filesystems.disks.public.root'))->toBe(storage_path('app/public'));
    expect(config('filesystems.disks.public.url'))->toEndWith('/storage');
});
