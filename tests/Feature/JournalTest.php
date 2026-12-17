<?php

use App\Actions\AnonymizeUser;
use App\Models\Message;
use App\Models\User;

test('multiple notes can be backdated and moved between days', function () {
    $day = today()->subDays(40)->toDateString();
    $author = User::factory()->create(['journal_enabled' => true]);
    $this->actingAs($author);
    foreach (['Early thoughts', 'Late thoughts'] as $body) {
        $this->post('/journal', compact('day', 'body'))->assertRedirect(route('journal.index', compact('day')));
    }
    $this->get('/journal?day='.$day)->assertOk()->assertSeeInOrder(['Early thoughts', 'Late thoughts']);
    $this->get('/journal')->assertDontSee('Early thoughts');
    $this->getJson('/journal/pages')->assertJsonCount(2, 'data');
    $this->put('/journal/'.Message::first()->id, ['day' => today()->toDateString(), 'body' => 'Revised'])->assertRedirect();
    $this->get('/journal')->assertSee('Revised');
    $this->post('/journal', ['day' => today()->addDay()->toDateString(), 'body' => 'Future'])->assertSessionHasErrors('day');
});

test('passages remain private even from the friend they are marked for', function () {
    [$author, $friend] = User::factory()->count(2)->create(['journal_enabled' => true]);
    $day = today()->toDateString();
    $this->actingAs($author)->post('/journal', ['day' => $day, 'body' => 'Private. Tell about the bookshop.']);
    $note = Message::sole();
    $url = '/journal/'.$note->id;
    $mark = ['friend_id' => $friend->id, 'passage' => 'the bookshop'];
    $this->post($url.'/marks', $mark)->assertRedirect();
    $this->get('/journal')->assertOk()->assertSee($friend->name);
    $reader = '/journal/pages?friend='.$friend->id;
    $this->getJson($reader)->assertOk()->assertJsonPath('data.0.body', 'the bookshop')->assertDontSee('Private.');
    $this->actingAs($friend)->getJson($reader)->assertJsonCount(0, 'data');
    $this->getJson('/journal/pages')->assertJsonCount(0, 'data');
    $this->get('/journal')->assertDontSee('bookshop');
    $this->delete($url)->assertNotFound();
    $this->put($url, ['day' => $day, 'body' => 'Change'])->assertNotFound();
    $this->post($url.'/marks', $mark)->assertNotFound();
    $this->actingAs($author)->put($url, ['day' => $day, 'body' => 'New text'])->assertRedirect();
    $this->assertDatabaseCount('journal_marks', 0);
});

test('journal notes export once and are erased on account deletion', function () {
    $author = User::factory()->create(['journal_enabled' => true]);
    $this->actingAs($author)->post('/journal', ['day' => today()->toDateString(), 'body' => 'One note']);
    $export = json_decode($this->get('/profile/export')->streamedContent(), true);
    expect($export['journal'][0]['body'])->toBe('One note')
        ->and($export['sent_and_draft_letters'])->toBeEmpty()
        ->and($export['received_letters'])->toBeEmpty();
    (new AnonymizeUser)($author);
    $this->assertDatabaseCount('messages', 0);
});

test('the journal is opt-in and turning it off keeps private notes out of correspondence', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/correspondence')->assertDontSeeText('Journal');
    $this->get('/journal')->assertForbidden();
    $this->get('/journal/pages')->assertForbidden();
    $this->post('/journal')->assertForbidden();
    $this->post('/messages', ['intent' => 'send', 'recipient_id' => $user->id, 'body' => 'A letter to myself'])
        ->assertRedirect(route('correspondence.show', $user));
    expect(Message::sole()->delivered_at)->toBeNull();
    $this->patch('/profile/journal', ['enabled' => 1])->assertRedirect();
    $this->get('/journal')->assertSee('A letter to myself');
    $this->patch('/profile/journal', ['enabled' => 0])->assertRedirect();
    $this->get('/journal/days')->assertForbidden();
    $this->get('/correspondence/'.$user->id)->assertDontSee('A letter to myself');
    $this->get('/messages/'.Message::sole()->id.'/download/txt')->assertNotFound();
    $this->patch('/profile/journal', ['enabled' => 1]);
    $this->get('/journal')->assertSee('A letter to myself');
});

test('days list is private and groups notes under one editable title per date', function () {
    [$user, $other] = User::factory()->count(2)->create(['journal_enabled' => true]);
    $day = today()->subDays(3)->toDateString();
    $this->actingAs($user)->put('/journal/title', ['day' => $day, 'title' => 'First title'])->assertRedirect();
    $this->put('/journal/title', ['day' => $day, 'title' => 'At the bookshop']);
    $this->get('/journal/days')->assertSee('At the bookshop')->assertDontSee('First title');
    foreach (['One', 'Two'] as $body) {
        $this->post('/journal', compact('day', 'body'));
    }
    $this->post('/journal', ['day' => today()->toDateString(), 'body' => 'Three']);
    $list = $this->get('/journal/days')->assertSeeInOrder(['Untitled', 'At the bookshop']);
    expect(substr_count($list->getContent(), 'At the bookshop'))->toBe(1);
    $this->actingAs($other)->get('/journal/days')->assertDontSee('At the bookshop');
    $this->actingAs($user)->put('/journal/title', ['day' => $day, 'title' => '']);
    $this->get('/journal?day='.$day)->assertDontSee('At the bookshop')->assertSee('One')->assertSee('Two');
});
