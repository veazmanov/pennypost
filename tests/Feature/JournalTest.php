<?php

use App\Actions\AnonymizeUser;
use App\Models\Message;
use App\Models\User;

test('one page per user per date autosaves without overwriting newer edits', function () {
    [$user, $other] = User::factory()->count(2)->create(['journal_enabled' => true]);
    $day = today()->subDays(40)->toDateString();
    $note = ['day' => $day, 'body' => 'Morning'];
    $created = $this->actingAs($user)->postJson('/journal', $note)->assertOk()->json();
    $this->postJson('/journal', $note)->assertConflict();
    $edit = ['body' => 'Evening', 'version' => $created['version'], 'day' => $day];
    $this->putJson($created['url'], $edit)->assertOk();
    $this->putJson($created['url'], $edit)->assertConflict();
    $this->get('/journal?day='.$day)->assertSee('Evening')->assertDontSee('Morning');
    $this->get('/journal')->assertDontSee('Evening');
    $this->postJson('/journal', ['day' => today()->addDay()->toDateString(), 'body' => 'Future'])->assertUnprocessable();
    $this->actingAs($other)->postJson('/journal', $note)->assertOk();
    $this->get('/journal?day='.$day)->assertDontSee('Evening');
    $this->putJson($created['url'], $edit)->assertNotFound();
    $this->delete($created['url'])->assertNotFound();
});

test('self letters and saved drafts append to the existing daily page', function () {
    $user = User::factory()->create(['journal_enabled' => true]);
    $this->actingAs($user)->post('/journal', ['day' => today()->toDateString(), 'body' => 'Morning']);
    $letter = ['recipient_id' => $user->id, 'body' => 'Afternoon', 'enclosures' => ['https://example.org']];
    $this->post('/messages', ['intent' => 'draft'] + $letter);
    $this->put('/messages/'.Message::drafts()->sole()->id, ['intent' => 'send'] + $letter)->assertRedirect();
    $this->post('/messages', ['intent' => 'send', 'body' => 'Evening', 'recipient_id' => $user->id]);
    expect(Message::sole()->body)->toBe("Morning\n\nAfternoon\n\nEvening")
        ->and(Message::sole()->enclosures)->toBe(['https://example.org']);
});

test('enabling the journal combines prior self-mail by date and leaves drafts untouched', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach (['First', 'Second'] as $body) {
        Message::factory()->create(['sender_id' => $user->id, 'recipient_id' => $user->id, 'body' => $body]);
    }
    $this->post('/messages', ['intent' => 'draft', 'recipient_id' => $user->id, 'body' => 'Third']);
    $this->patch('/profile/journal', ['enabled' => 1])->assertRedirect();
    expect($user->journalEntries()->sole()->body)->toBe("First\n\nSecond")
        ->and(Message::drafts()->sole()->body)->toBe('Third');
    $this->get('/messages/create')->assertDontSee('Browse journal');
    $this->get('/journal')->assertDontSee('Something to tell');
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
    $this->post('/journal')->assertForbidden();
    // A letter posted before the journal became required for self-mail.
    Message::factory()->create(['sender_id' => $user->id, 'recipient_id' => $user->id, 'body' => 'A letter to myself']);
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
    $this->post('/journal', ['day' => $day, 'body' => 'One and Two']);
    $this->post('/journal', ['day' => today()->toDateString(), 'body' => 'Three']);
    $list = $this->get('/journal/days')->assertSeeInOrder(['Untitled', 'At the bookshop']);
    expect(substr_count($list->getContent(), 'At the bookshop'))->toBe(1);
    $this->actingAs($other)->get('/journal/days')->assertDontSee('At the bookshop');
    $this->actingAs($user)->put('/journal/title', ['day' => $day, 'title' => '']);
    $this->get('/journal?day='.$day)->assertDontSee('At the bookshop')->assertSee('One')->assertSee('Two');
});


test('autosave preserves paragraph breaks and indentation', function () {
    $user = User::factory()->create(['journal_enabled' => true]);
    $day = today()->toDateString();
    $body = "    First paragraph\n\n";
    $response = $this->actingAs($user)->postJson('/journal', compact('day', 'body'))->assertOk();
    expect(Message::sole()->body)->toBe($body);
    $body .= "Next paragraph\n";
    $this->putJson($response->json('url'), compact('day', 'body') + ['version' => $response->json('version')])->assertOk();
    expect(Message::sole()->body)->toBe($body);
});

test('without a journal self-mail is excluded and rejected without losing the text', function () {
    $user = User::factory()->create(['name' => 'Ada', 'journal_enabled' => false]);
    $this->actingAs($user)->getJson('/users/search?q=Ada')->assertExactJson([]);
    $this->post('/messages', ['intent' => 'send', 'recipient_name' => 'Ada', 'body' => 'Keep me'])
        ->assertSessionHasErrors('recipient_id');
    $draft = Message::sole();
    expect($draft->is_draft)->toBeTruthy()->and($draft->recipient_id)->toBeNull()->and($draft->body)->toBe('Keep me');
    $data = ['recipient_id' => $user->id, 'body' => 'Revised'];
    $this->putJson(route('messages.autosave.update', $draft), $data)->assertOk();
    expect($draft->refresh()->recipient_id)->toBeNull();
    $this->put(route('messages.update', $draft), $data + ['intent' => 'send'])->assertSessionHasErrors('recipient_id');
    expect($draft->refresh()->is_draft)->toBeTruthy()->and($draft->body)->toBe('Revised');
});
