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
