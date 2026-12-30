<?php

use App\Models\User;

test('every header shows the wordmark', function (string $path, bool $loggedIn) {
    if ($loggedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->get($path)->assertOk()->assertSee('<span class="pp-brand-name"><i>Penny</i>Post</span>', false);
})->with([
    'home' => ['/', false],
    'login' => ['/login', false],
    'about' => ['/about', false],
    'correspondence' => ['/correspondence', true],
]);

test('the icons that pages link to exist', function () {
    expect(public_path('favicon.ico'))->toBeFile()
        ->and(public_path('apple-touch-icon.png'))->toBeFile();
});
