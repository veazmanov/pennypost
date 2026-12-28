<?php

use App\Models\Message;
use App\Models\User;

test('the about page shows delivered, in-the-post and member counts', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    User::factory()->create(['name' => null]); // hasn't finished onboarding
    User::factory()->create()->delete();        // deleted account

    Message::factory()->for($alice, 'sender')->for($bob, 'recipient')->delivered()->count(3)->create();
    Message::factory()->for($alice, 'sender')->for($bob, 'recipient')->count(2)->create();
    Message::factory()->for($alice, 'sender')->for($bob, 'recipient')->draft()->create();

    $this->get(route('about'))
        ->assertOk()
        ->assertViewHas('deliveredCount', 3)
        ->assertViewHas('inTransitCount', 2)
        ->assertViewHas('memberCount', 2)
        ->assertSee('3 letters delivered')
        ->assertSee('2 in the post')
        ->assertSee('2 members');
});

test('public information pages separate the ethos, delivery examples and questions', function () {
    $this->get('/about')->assertOk()->assertSee(route('schedule'))->assertSee(route('faq'))
        ->assertDontSee('Is Penny Post open source?');
    $this->get('/schedule')->assertOk()->assertSee(Message::scheduleDescription())
        ->assertSeeInOrder(['Monday 11:59', 'Tuesday 12:00', 'Monday 12:00', 'Tuesday 12:00', 'Monday 12:01', 'Wednesday 12:00']);
    $this->get('/faq')->assertOk()->assertSee('Is Penny Post open source?')->assertSee(route('schedule'));
});

test('the welcome page serves responsive local artwork and no external fonts', function () {
    $this->get('/')->assertOk()
        ->assertSee('image/avif')->assertSee('image/webp')
        ->assertSee(asset('images/writing-640.avif'))
        ->assertSee(asset('images/writing-1920.webp'))
        ->assertDontSee('drive.vjbe.net')->assertDontSee('fonts.bunny.net');
});

test('About shows the current build sizes and limits in a closed native disclosure', function () {
    $stats = json_decode(file_get_contents(public_path('build/about-stats.json')), true, flags: JSON_THROW_ON_ERROR);
    $this->get('/about')->assertOk()
        ->assertSeeInOrder(['<details', 'Stats for nerds', '0 KB', number_format($stats['cssGzip'] / 1000, 2).' KB',
            number_format($stats['fonts'] / 1000, 1).' KB', $stats['cssBudget'] / 1000 .' KB',
            $stats['jsBudget'] / 1000 .' KB', '</details>'], false)
        ->assertDontSee('<details open', false);
});
