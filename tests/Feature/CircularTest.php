<?php

use App\Actions\AnonymizeUser;
use App\Models\Circular;
use App\Models\Message;
use App\Models\User;

function circularWith(User ...$members): Circular
{
    $circular = Circular::create(['name' => 'The Reading Group']);
    foreach ($members as $member) {
        $circular->addMember($member);
    }

    return $circular;
}

function circularLetter(Circular $circular, User $sender, string $body, bool $delivered = true): Message
{
    return Message::factory()->for($sender, 'sender')->create([
        'recipient_id' => null,
        'circular_id' => $circular->id,
        'body' => $body,
        'delivered_at' => $delivered ? now() : null,
    ]);
}

test('creating a circular needs a name and makes you its first member', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/circulars', ['name' => ' '])->assertSessionHasErrors('name');
    $this->post('/circulars', ['name' => 'The Reading Group'])->assertRedirect(route('circulars.show', Circular::sole()));

    expect(Circular::sole()->members()->pluck('users.id')->all())->toBe([$user->id]);
    $this->get('/correspondence')->assertOk()->assertSee('The Reading Group');
    $this->get('/circulars/create')->assertOk();
});

test('any member can add someone by username or an unambiguous name', function () {
    [$ada, $grace, $alan] = [
        User::factory()->create(['name' => 'Ada']),
        User::factory()->create(['name' => 'Grace', 'username' => 'grace']),
        User::factory()->create(['name' => 'Alan']),
    ];
    User::factory()->count(2)->create(['name' => 'Sam']);
    $circular = circularWith($ada);
    $url = route('circulars.members.store', $circular);

    $this->actingAs($ada)->post($url, ['member' => '@Grace'])->assertSessionHasNoErrors();
    $this->actingAs($grace)->post($url, ['member' => 'alan'])->assertSessionHasNoErrors();
    $this->post($url, ['member' => 'Sam'])->assertSessionHasErrors('member');
    $this->post($url, ['member' => 'Nobody'])->assertSessionHasErrors('member');

    expect($circular->members()->pluck('users.id')->sort()->values()->all())->toBe([$ada->id, $grace->id, $alan->id]);
});

test('adding someone twice does not mark their letters read', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    $joined = $circular->members()->find($grace->id)->pivot->last_read_at;

    $this->travel(1)->days();
    $circular->addMember($grace);

    expect($circular->members()->find($grace->id)->pivot->last_read_at)->toBe($joined);
});

test('nobody outside a circular can see it or its letters', function () {
    [$ada, $stranger] = User::factory()->count(2)->create();
    $circular = circularWith($ada);
    $letter = circularLetter($circular, $ada, 'Members only.');

    $this->actingAs($stranger)->get(route('circulars.show', $circular))->assertNotFound();
    $this->post(route('circulars.members.store', $circular), ['member' => $stranger->name])->assertNotFound();
    $this->delete(route('circulars.leave', $circular))->assertNotFound();
    $this->get(route('messages.download', [$letter, 'txt']))->assertNotFound();
});

test('members see delivered letters, and only the writer sees one in the post', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    circularLetter($circular, $ada, 'Already here.');
    $sealed = circularLetter($circular, $ada, 'Still travelling.', delivered: false);

    $this->actingAs($grace)->get(route('circulars.show', $circular))->assertSee('Already here.')->assertDontSee('Still travelling.');
    $this->get(route('messages.download', [$sealed, 'txt']))->assertNotFound();
    $this->actingAs($ada)->get(route('circulars.show', $circular))->assertSee('Still travelling.');

    $this->travelTo($sealed->scheduled_for);
    $this->artisan('messages:deliver');
    $this->actingAs($grace)->get(route('circulars.show', $circular))->assertSee('Still travelling.');
    expect($this->get(route('messages.download', [$sealed, 'txt']))->assertOk()->getContent())->toContain('To: The Reading Group');
});

test('a new member can read the older letters, which do not count as unread', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada);
    circularLetter($circular, $ada, 'Before Grace joined.');
    $this->travel(1)->days();
    $circular->addMember($grace);

    $this->actingAs($grace)->get('/correspondence')->assertSee('1 letter')->assertDontSee('Unread');
    $this->get(route('circulars.show', $circular))->assertSee('Before Grace joined.');
});

test('a new letter is unread for each other member until they open the circular', function () {
    [$ada, $grace, $alan] = User::factory()->count(3)->create();
    $circular = circularWith($ada, $grace, $alan);
    $this->travel(1)->days();
    circularLetter($circular, $ada, 'News.');
    $this->travel(1)->days();

    $this->actingAs($ada)->get('/correspondence')->assertDontSee('Unread');
    $this->actingAs($grace)->get('/correspondence')->assertSee('Unread');
    $this->get(route('circulars.show', $circular));
    $this->get('/correspondence')->assertDontSee('Unread');
    $this->actingAs($alan)->get('/correspondence')->assertSee('Unread');
});

test('circular letters stay out of one-to-one correspondence', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    circularLetter($circular, $ada, 'To everyone.');

    $this->actingAs($grace)->get('/correspondence')->assertViewHas('correspondences', fn ($people) => $people->isEmpty());
    $this->get(route('correspondence.show', $ada))->assertDontSee('To everyone.');
});

test('leaving a circular, or deleting your account, ends your access', function () {
    [$ada, $grace, $alan] = User::factory()->count(3)->create();
    $circular = circularWith($ada, $grace, $alan);
    $letter = circularLetter($circular, $ada, 'News.');

    $this->actingAs($grace)->delete(route('circulars.leave', $circular))->assertRedirect(route('correspondence.index'));
    $this->get(route('circulars.show', $circular))->assertNotFound();
    $this->get(route('messages.download', [$letter, 'txt']))->assertNotFound();

    app(AnonymizeUser::class)($alan);
    expect($circular->members()->pluck('users.id')->all())->toBe([$ada->id]);
});

test('a member can seal a letter to a circular, which travels like any other', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    $page = route('circulars.show', $circular);

    $this->actingAs($ada)->get($page)->assertSee(route('messages.create', ['circular' => $circular->id]));
    $this->get(route('messages.create', ['circular' => $circular->id]))->assertOk()->assertSee('The Reading Group');
    $this->post('/messages', ['intent' => 'send', 'circular_id' => $circular->id, 'italics' => 1, 'body' => 'Dear *all*'])->assertRedirect($page);

    $letter = Message::sole();
    expect($letter->circular_id)->toBe($circular->id)
        ->and($letter->recipient_id)->toBeNull()
        ->and($letter->is_draft)->toBeFalse()
        ->and($letter->scheduled_for->equalTo(Message::nextBatchFor($letter->sent_at)))->toBeTrue();
    $this->get($page)->assertSee('Sealed! Your letter will arrive')->assertSee('Dear <em>all</em>', false);

    $this->actingAs($grace)->get($page)->assertDontSee('Dear <em>all</em>', false);
    $this->travelTo($letter->scheduled_for);
    $this->artisan('messages:deliver');
    $this->get($page)->assertSee('Dear <em>all</em>', false);
});

test('only members can address a circular, and the text is kept as a draft', function (string $method) {
    [$ada, $stranger] = User::factory()->count(2)->create();
    // Someone with the circular's name must not get the letter instead.
    User::factory()->create(['name' => 'The Reading Group']);
    $circular = circularWith($ada);
    $data = ['circular_id' => $circular->id, 'recipient_name' => 'The Reading Group', 'body' => 'Let me in.'];

    $this->actingAs($stranger)->get(route('messages.create', ['circular' => $circular->id]))->assertOk()->assertDontSee('The Reading Group');
    $response = $method === 'autosave'
        ? $this->postJson('/messages/autosave', $data)->assertOk()
        : $this->post('/messages', [...$data, 'intent' => $method]);
    if ($method === 'send') {
        $response->assertSessionHasErrors('recipient_id')->assertSessionHasInput('recipient_name', '');
    } elseif ($method === 'draft') {
        $response->assertSessionHas('recipientWarning')->assertSessionHasInput('recipient_name', '');
    }

    $draft = Message::sole();
    expect($draft->is_draft)->toBeTrue()
        ->and($draft->body)->toBe('Let me in.')
        ->and($draft->circular_id)->toBeNull()
        ->and($draft->recipient_id)->toBeNull();
})->with(['send', 'draft', 'autosave']);

test('a draft to a circular its writer has left cannot be sent there', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    $this->actingAs($grace)->post('/messages', ['intent' => 'draft', 'circular_id' => $circular->id, 'body' => 'Too late.']);
    $draft = Message::sole();
    expect($draft->circular_id)->toBe($circular->id);
    $this->delete(route('circulars.leave', $circular));

    $this->get(route('messages.edit', $draft))->assertOk()->assertSee('no longer in “The Reading Group”', false);
    $this->put(route('messages.update', $draft), ['intent' => 'send', 'circular_id' => $circular->id, 'body' => 'Too late.'])
        ->assertRedirect(route('messages.edit', $draft))->assertSessionHasErrors('recipient_id');

    expect($draft->refresh()->is_draft)->toBeTrue()->and($draft->body)->toBe('Too late.');
});

test('drafts, autosave and failed sends keep the circular, and only their writer sees them', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $circular = circularWith($ada, $grace);
    $data = ['circular_id' => $circular->id, 'recipient_name' => $circular->name];

    $this->actingAs($ada)->postJson('/messages/autosave', [...$data, 'body' => 'Half a thought'])->assertJson(['saved' => true]);
    $draft = Message::sole();
    expect($draft->circular_id)->toBe($circular->id);

    $this->put(route('messages.update', $draft), [...$data, 'intent' => 'send', 'body' => ''])
        ->assertSessionHasErrors('body')->assertSessionHasInput('circular_id', $circular->id);
    expect($draft->refresh()->circular_id)->toBe($circular->id);

    $this->put(route('messages.update', $draft), [...$data, 'intent' => 'draft', 'body' => 'Half a thought'])->assertSessionMissing('recipientWarning');
    $this->get(route('circulars.show', $circular))->assertSee('Half a thought');
    $this->get(route('messages.drafts'))->assertSee('The Reading Group');
    $this->get('/correspondence')->assertViewHas('circulars', fn ($all) => (int) $all->sole()->draftCount === 1 && (int) $all->sole()->letterCount === 0);

    $this->actingAs($grace)->get(route('circulars.show', $circular))->assertDontSee('Half a thought');
    $this->get('/correspondence')->assertViewHas('circulars', fn ($all) => (int) $all->sole()->draftCount === 0);
});

test('a letter has a recipient or a circular, never both', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $ada->forceFill(['journal_enabled' => true])->save();
    $circular = circularWith($ada, $grace);

    $this->actingAs($ada)->postJson('/messages/autosave', ['circular_id' => $circular->id, 'recipient_id' => $grace->id, 'body' => 'Hi']);
    $draft = Message::sole();
    expect($draft->only('recipient_id', 'circular_id'))->toBe(['recipient_id' => null, 'circular_id' => $circular->id]);

    $this->putJson(route('messages.autosave.update', $draft), ['recipient_id' => $grace->id, 'body' => 'Hi']);
    expect($draft->refresh()->only('recipient_id', 'circular_id'))->toBe(['recipient_id' => $grace->id, 'circular_id' => null]);

    // From a circular draft to the writer's own journal.
    $this->putJson(route('messages.autosave.update', $draft), ['circular_id' => $circular->id, 'body' => 'Hi']);
    $this->put(route('messages.update', $draft), ['intent' => 'send', 'recipient_id' => $ada->id, 'body' => 'Hi'])->assertRedirect(route('journal.index'));
    expect($draft->refresh()->circular_id)->toBeNull()->and($draft->journal_date)->not->toBeNull();

    expect(fn () => Message::factory()->create(['circular_id' => $circular->id]))->toThrow(LogicException::class);
});

test('search offers only your own circulars, marked as circulars', function () {
    [$ada, $stranger] = [User::factory()->create(['name' => 'Ada']), User::factory()->create(['name' => 'Zed'])];
    $reader = User::factory()->create(['name' => 'Reading Rita']);
    $circular = circularWith($ada);

    $this->actingAs($ada)->getJson('/users/search?q=reading')->assertExactJson([
        ['id' => $circular->id, 'name' => 'The Reading Group', 'circular' => true],
        ['id' => $reader->id, 'name' => 'Reading Rita', 'username' => $reader->username],
    ]);
    $this->actingAs($stranger)->getJson('/users/search?q=reading')->assertJsonCount(1);
});

test('a typed name finds a circular unless a person has the same name', function () {
    $ada = User::factory()->create();
    $circular = circularWith($ada);
    $save = fn () => $this->actingAs($ada)->postJson('/messages/autosave', ['recipient_name' => 'the reading group', 'body' => 'Hi']);

    $save();
    expect(Message::latest('id')->first()->circular_id)->toBe($circular->id);

    User::factory()->create(['name' => 'The Reading Group']);
    $save();
    expect(Message::latest('id')->first()->only('recipient_id', 'circular_id'))->toBe(['recipient_id' => null, 'circular_id' => null]);
});

test('the account export includes circular letters you may read', function () {
    [$ada, $grace] = [User::factory()->create(['name' => 'Ada']), User::factory()->create(['name' => 'Grace'])];
    $circular = circularWith($ada, $grace);
    circularLetter($circular, $ada, 'From Ada, \*starred\*.');
    circularLetter($circular, $ada, 'Not here yet.', delivered: false);
    circularLetter($circular, $grace, 'From Grace.');
    circularLetter(circularWith($ada), $ada, 'Another circular.');

    $export = json_decode($this->actingAs($grace)->get('/profile/export')->streamedContent(), true);

    expect($export['received_letters'])->toHaveCount(1)
        ->and($export['received_letters'][0])->toMatchArray(['from' => 'Ada', 'circular' => 'The Reading Group', 'body' => 'From Ada, *starred*.'])
        ->and($export['sent_and_draft_letters'])->toHaveCount(1)
        ->and($export['sent_and_draft_letters'][0])->toMatchArray(['to' => 'The Reading Group', 'to_circular' => true, 'body' => 'From Grace.']);
});

test('adding someone suggests people by name or username who are not in yet', function () {
    [$ada, $isla, $stranger] = [
        User::factory()->create(['name' => 'Ada', 'username' => 'countess']),
        User::factory()->create(['name' => 'Isla Fairweather', 'username' => null]),
        User::factory()->create(['name' => 'Zed']),
    ];
    $circular = circularWith($ada);
    $find = fn (string $q) => $this->actingAs($ada)->getJson(route('users.search', ['not_in' => $circular->id, 'q' => $q]))->assertOk()->json('*.name');

    expect($find('@isla'))->toBe(['Isla Fairweather'])
        ->and($find('countess'))->toBe([])   // already in
        ->and($find('reading'))->toBe([]);   // circulars can't be members
    $this->actingAs($stranger)->getJson('/users/search?q=@countess')->assertJsonFragment(['name' => 'Ada']);
    $this->getJson(route('users.search', ['not_in' => $circular->id, 'q' => 'a']))->assertNotFound();
});

test('a picked suggestion adds exactly that person, even with a shared name', function () {
    $ada = User::factory()->create();
    [, $second] = User::factory()->count(2)->create(['name' => 'Sam']);
    $circular = circularWith($ada);

    $this->actingAs($ada)->post(route('circulars.members.store', $circular), ['member' => 'Sam', 'member_id' => $second->id])->assertSessionHasNoErrors();

    expect($circular->members()->pluck('users.id')->sort()->values()->all())->toBe([$ada->id, $second->id]);
});

test('a typed name that could be two people adds neither', function () {
    $ada = User::factory()->create();
    $circular = Circular::create(['name' => 'The Reading Group']);
    $circular->addMember($ada);
    $named = User::factory()->create(['name' => 'Alice', 'username' => 'alice-smith']);
    $other = User::factory()->create(['name' => 'Someone Else', 'username' => 'alice']);
    $add = fn (array $data) => $this->actingAs($ada)->post(route('circulars.members.store', $circular), $data);

    $add(['member' => 'Alice'])->assertSessionHasErrors('member');
    // A picked suggestion that has gone isn't swapped for someone with the same name.
    $add(['member' => 'alice-smith', 'member_id' => 999999])->assertSessionHasErrors('member');
    expect($circular->members()->pluck('users.id')->all())->toBe([$ada->id]);

    $add(['member' => '@Alice'])->assertSessionHasNoErrors();
    $add(['member' => 'alice-smith'])->assertSessionHasNoErrors();
    expect($circular->members()->count())->toBe(3);
});
