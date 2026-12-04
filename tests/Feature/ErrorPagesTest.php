<?php

it('shows a plain page with no stack trace for a missing page and a server error', function () {
    config(['app.debug' => false]);
    $this->get('/definitely-not-a-page')->assertNotFound()->assertSee('Page not found')->assertSee('Back to the home page')->assertDontSee('Stack trace')->assertDontSee('vendor/laravel');

    \Illuminate\Support\Facades\Route::get('/__boom', fn () => throw new RuntimeException('secret detail'));
    $this->get('/__boom')->assertStatus(500)->assertSee('Something went wrong')->assertDontSee('secret detail')->assertDontSee('vendor/laravel');
});
