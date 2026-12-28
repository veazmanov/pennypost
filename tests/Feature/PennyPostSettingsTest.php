<?php

use App\Models\Message;
use App\Models\User;
use App\Notifications\FeedbackReceivedNotification;
use App\Notifications\LoginLinkNotification;
use Illuminate\Support\Facades\Notification;

test('public contact links and the private feedback inbox can be changed independently', function () {
    config([
        'pennypost.contact_email' => 'contact@example.org',
        'pennypost.feedback_email' => 'feedback@example.org',
        'pennypost.repository_url' => 'https://example.org/repo',
    ]);
    Notification::fake();

    foreach (['/about', '/faq', '/privacy'] as $page) {
        $this->get($page)->assertOk()->assertSee('mailto:contact@example.org')
            ->assertSee('https://example.org/repo')->assertDontSee('feedback@example.org')
            ->assertDontSee('pennypost@vjbe.net');
    }
    $this->get('/faq')->assertSee('https://example.org/repo/issues');
    $this->actingAs(User::factory()->create())->post('/feedback', ['message' => 'A note'])
        ->assertSessionHas('status', 'feedback-sent');
    Notification::assertSentOnDemand(FeedbackReceivedNotification::class,
        fn ($notification, $channels, $recipient) => $recipient->routes['mail'] === 'feedback@example.org');
});

test('the login form, email and signed URL use the same expiry', function () {
    config(['pennypost.login_link_minutes' => 1]);
    Notification::fake();
    $this->freezeTime();
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email])->assertRedirect(route('login'));
    $this->get('/login')->assertSee('expires in 1 minute.');
    $mail = Notification::sent($user, LoginLinkNotification::class)->sole()->toMail($user);
    expect(implode(' ', $mail->introLines))->toContain('expires in 1 minute and');
    parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY), $params);
    expect((int) $params['expires'])->toBe(now()->addMinute()->timestamp);
    $this->travel(61)->seconds();
    $this->get($mail->actionUrl)->assertForbidden();
});

test('manual draft, autosave and failed send share enclosure limits without losing the letter', function () {
    config(['pennypost.max_enclosures' => 1, 'pennypost.max_enclosure_length' => 32]);
    [$sender, $friend] = User::factory()->count(2)->create();
    $this->actingAs($sender)->get('/messages/create')
        ->assertSee('enclosureUrls.length < 1', false)->assertSee('32 characters');
    $data = [
        'recipient_id' => $friend->id, 'body' => 'Save these words.',
        'enclosures' => ['https://example.org/'.str_repeat('a', 20), 'https://example.org/b', 'https://example.org/c'],
    ];
    $this->post('/messages', ['intent' => 'draft'] + $data)
        ->assertSessionHasErrors(['enclosures', 'enclosures.0']);
    $this->postJson('/messages/autosave', $data)->assertOk();
    $draft = Message::sole();
    expect($draft->enclosures)->toBe(['https://example.org/b']);
    $this->put(route('messages.update', $draft), ['intent' => 'send'] + $data)
        ->assertSessionHasErrors(['enclosures', 'enclosures.0']);
    expect($draft->refresh()->is_draft)->toBeTrue()
        ->and($draft->body)->toBe($data['body'])
        ->and($draft->enclosures)->toBe(['https://example.org/b']);
});

test('draft and thread pagination use their own configured page sizes', function () {
    config(['pennypost.letters_per_page' => 1, 'pennypost.drafts_per_page' => 2]);
    [$sender, $friend] = User::factory()->count(2)->create();
    Message::factory()->for($sender, 'sender')->for($friend, 'recipient')->count(3)->create();
    Message::factory()->for($sender, 'sender')->draft()->count(3)->create();
    $this->actingAs($sender)->get(route('correspondence.show', $friend))
        ->assertViewHas('letters', fn ($letters) => $letters->count() === 1 && $letters->hasMorePages());
    $this->get(route('messages.drafts'))
        ->assertViewHas('drafts', fn ($drafts) => $drafts->count() === 2 && $drafts->hasMorePages());
});

test('only the author with an enabled journal can access a private entry', function () {
    [$author, $other] = User::factory()->count(2)->create(['journal_enabled' => true]);
    $this->actingAs($author)->post('/journal', ['day' => today()->toDateString(), 'body' => 'Private']);
    $entry = $author->journalEntries()->sole();
    $url = route('messages.download', [$entry, 'txt']);
    $this->get($url)->assertOk();
    $this->actingAs($other)->get($url)->assertNotFound();
    $this->actingAs($author)->patch('/profile/journal', ['enabled' => 0]);
    $this->get($url)->assertNotFound();
});
