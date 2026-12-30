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

test('pages wait for their fonts before showing', function (string $path, bool $loggedIn) {
    if ($loggedIn) {
        $this->actingAs(User::factory()->create());
    }

    $html = $this->get($path)->assertOk()->getContent();

    expect(substr_count($html, 'as="font"'))->toBe(3)
        // The script has to come after the stylesheet that names the fonts.
        ->and(strpos($html, "classList.add('pp-fonts-pending')"))->toBeGreaterThan(strpos($html, 'rel="stylesheet"'));
})->with([
    'home' => ['/', false],
    'login' => ['/login', false],
    'about' => ['/about', false],
    'privacy' => ['/privacy', false],
    'correspondence' => ['/correspondence', true],
]);
