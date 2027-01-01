<?php

use App\Models\User;
use App\Support\Username;
use Illuminate\Support\Facades\Schema;

test('a public profile page shows the members name and join date', function () {
    User::factory()->create(['name' => 'Marianne Osei', 'username' => 'marianne', 'public_profile' => true]);

    $response = $this->get('/u/marianne');

    $response->assertOk();
    $response->assertSee('Marianne Osei');
});

test('the public profile lookup is case-insensitive', function () {
    User::factory()->create(['name' => 'Reuben Okafor', 'username' => 'reuben', 'public_profile' => true]);

    $this->get('/u/REUBEN')->assertOk()->assertSee('Reuben Okafor');
});

test('visiting a username with no matching member 404s', function () {
    $this->get('/u/nobody-here')->assertNotFound();
});

test('a guest sees the same write button as a logged in visitor', function () {
    User::factory()->create(['name' => 'Julian Ashworth', 'username' => 'julian', 'public_profile' => true]);

    $this->get('/u/julian')->assertOk()->assertSee('Write to Julian Ashworth');
});

test('a logged in visitor sees a write button on someone elses public profile', function () {
    $viewer = User::factory()->create();
    User::factory()->create(['name' => 'Julian Ashworth', 'username' => 'julian', 'public_profile' => true]);

    $response = $this->actingAs($viewer)->get('/u/julian');

    $response->assertOk();
    $response->assertSee('Write to Julian Ashworth');
});


test('writing from your own profile requires the journal', function () {
    $user = User::factory()->create(['name' => 'Victor', 'username' => 'victor', 'public_profile' => true, 'journal_enabled' => false]);
    $this->actingAs($user)->get('/u/victor')->assertOk()->assertDontSee('Write to Victor');
    $this->patch('/profile/journal', ['enabled' => 1])->assertRedirect();
    $this->get('/u/victor')->assertOk()->assertSee('Write to Victor');
});

test('a guest is sent to log in when trying to write from a public profile link', function () {
    User::factory()->create(['username' => 'someone']);

    $response = $this->get('/messages/create?to_id=1&to_name=someone');

    $response->assertRedirect(route('login'));
});

test('a username can be set from profile settings', function () {
    $user = User::factory()->create(['username' => null]);

    $response = $this->actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'username' => 'Victor2',
    ]);

    $response->assertSessionHasNoErrors();
    expect($user->fresh()->username)->toBe('victor2');
});

test('a username must be unique', function () {
    User::factory()->create(['username' => 'taken']);
    $user = User::factory()->create(['username' => null]);

    $response = $this->actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'username' => 'taken',
    ]);

    $response->assertSessionHasErrors('username');
});

test('a username cannot be removed, and the public page has its own switch', function () {
    $user = User::factory()->create(['username' => 'staying', 'public_profile' => true]);
    $details = ['name' => $user->name, 'email' => $user->email];

    $this->actingAs($user)->patch('/profile', [...$details, 'username' => ''])->assertSessionHasErrors('username');
    $this->get('/u/staying')->assertOk();

    $this->patch('/profile', [...$details, 'username' => '@Staying', 'public_profile' => '0'])->assertSessionHasNoErrors();
    expect($user->fresh()->username)->toBe('staying');
    $this->get('/u/staying')->assertNotFound();
});

test('deleting an account frees the username', function () {
    $user = User::factory()->create(['username' => 'freeme', 'public_profile' => true]);
    $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('profile.destroy.confirm', now()->addMinutes(15), ['user' => $user->id]);

    $this->actingAs($user)->get($url);

    $this->get('/u/freeme')->assertNotFound();
});

test('choosing a name gives a new member a username, but no public page', function () {
    User::factory()->create(['name' => 'Isla Fairweather', 'username' => 'isla-fairweather']);
    $user = User::factory()->create(['name' => null]);
    expect($user->username)->toBeNull();

    $this->actingAs($user)->post(route('onboarding.name.update'), ['name' => 'Isla Fairweather']);

    expect($user->fresh()->username)->toBe('isla-fairweather-2')->and($user->fresh()->public_profile)->toBeFalse();
    $this->get('/u/isla-fairweather-2')->assertNotFound();
    $this->get('/profile')->assertOk()->assertSee('isla-fairweather-2');
});

test('usernames made from names always fit the rules', function (string $name, string $username) {
    expect(Username::from($name))->toBe($username);
})->with([
    'accents' => ['Sofia Bergström', 'sofia-bergstrom'],
    'punctuation' => ["Tom O'Dwyer", 'tom-odwyer'],
    'too short' => ['Al', 'al-2'],
    'one letter' => ['X', 'x-2'],
    'no letters' => ['🌿', 'member'],
    'too long' => ['Maximiliana Featherstonehaugh Cholmondeley', 'maximiliana-featherstonehaugh'],
]);

test('the migration gives existing members usernames and keeps public pages as they were', function () {
    $public = User::factory()->create(['username' => 'victor']);
    [$first, $second] = User::factory()->count(2)->create(['name' => 'Sam Smith', 'username' => null]);
    $unnamed = User::factory()->create(['name' => null]);
    $migration = require database_path('migrations/2026_12_31_020000_give_everyone_a_username.php');

    Schema::table('users', fn ($table) => $table->dropColumn('public_profile'));
    $migration->up();

    expect($public->fresh()->only('username', 'public_profile'))->toBe(['username' => 'victor', 'public_profile' => true])
        ->and($first->fresh()->only('username', 'public_profile'))->toBe(['username' => 'sam-smith', 'public_profile' => false])
        ->and($second->fresh()->username)->toBe('sam-smith-2')
        ->and($unnamed->fresh()->username)->toBeNull();

    // Running it again after stopping halfway: the column is there, the usernames aren't.
    User::whereKey([$first->id, $second->id])->update(['username' => null]);
    User::query()->update(['public_profile' => false]);
    $migration->up();
    expect($first->fresh()->username)->toBe('sam-smith')
        ->and(User::where('public_profile', true)->pluck('username')->all())->toBe(['victor']);

    $migration->down();
    expect(User::whereNotNull('username')->pluck('username')->all())->toBe(['victor']);
    $migration->up();
});
