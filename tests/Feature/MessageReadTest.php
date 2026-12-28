<?php

use App\Models\Message;
use App\Models\User;

test('a thread with an unread letter gets a bold unread label on My correspondence', function () {
    $user = User::factory()->create();
    $other = User::factory()->create(['name' => 'Ada Lovelace']);
    Message::factory()->delivered()->for($other, 'sender')->for($user, 'recipient')->create();

    $this->actingAs($user)->get(route('correspondence.index'))
        ->assertOk()
        ->assertSee('font-bold', false)
        ->assertSeeText('(1) Unread')->assertSeeText('Unread letters');
});

test('opening a thread marks the letters to you as read', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $toMe = Message::factory()->delivered()->for($other, 'sender')->for($user, 'recipient')->create();
    $fromMe = Message::factory()->delivered()->for($user, 'sender')->for($other, 'recipient')->create();

    $this->actingAs($user)->get(route('correspondence.show', $other))->assertOk();

    expect($toMe->fresh()->read_at)->not->toBeNull()
        ->and($fromMe->fresh()->read_at)->toBeNull();

    $this->actingAs($user)->get(route('correspondence.index'))
        ->assertOk()
        ->assertDontSee('font-bold', false);
});

test('your own letters never count as unread to you', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    Message::factory()->delivered()->for($user, 'sender')->for($other, 'recipient')->create();

    $this->actingAs($user)->get(route('correspondence.index'))
        ->assertOk()
        ->assertDontSee('font-bold', false);
});

test('letters still in the post are not unread and are not marked read', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $inThePost = Message::factory()->for($other, 'sender')->for($user, 'recipient')->create();

    $this->actingAs($user)->get(route('correspondence.show', $other))->assertOk();

    expect($inThePost->fresh()->read_at)->toBeNull();
});

test('older pages stay unread until opened and equal timestamps have a stable order', function () {
    [$reader, $friend] = User::factory()->count(2)->create();
    $this->freezeTime();
    $letters = Message::factory()->delivered()->for($friend, 'sender')->for($reader, 'recipient')->count(26)->create();
    $url = route('correspondence.show', $friend);
    $this->actingAs($reader)->get($url)->assertOk()->assertSee('Older letters')
        ->assertSee('id="letter-'.$letters->last()->id.'"', false)
        ->assertDontSee('id="letter-'.$letters->first()->id.'"', false);
    expect(Message::whereNull('read_at')->count())->toBe(1);
    $this->get(route('correspondence.index'))->assertSeeText('(26) Unread');
    $this->get($url.'?page=2')->assertSee('Newer letters')
        ->assertSee('id="letter-'.$letters->first()->id.'"', false);
    expect(Message::whereNull('read_at')->count())->toBe(0);
});

test('thread summaries exclude incoming drafts and incoming undelivered letters', function () {
    [$reader, $friend] = User::factory()->count(2)->create();
    Message::factory()->draft()->for($friend, 'sender')->for($reader, 'recipient')->create();
    Message::factory()->for($friend, 'sender')->for($reader, 'recipient')->create();
    Message::factory()->for($reader, 'sender')->for($friend, 'recipient')->create();
    Message::factory()->draft()->for($reader, 'sender')->for($friend, 'recipient')->create();
    $this->actingAs($reader)->get(route('correspondence.index'))
        ->assertViewHas('correspondences', function ($threads) use ($friend) {
            $thread = $threads->sole();

            return $thread->is($friend) && $thread->letterCount === 1 && $thread->draftCount === 1 && ! $thread->hasUnread;
        });
});
