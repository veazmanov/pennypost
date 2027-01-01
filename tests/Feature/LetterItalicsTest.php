<?php

use App\Models\Message;
use App\Models\User;
use App\Support\LetterExport;
use App\Support\LetterText;

test('letter text becomes safe HTML with italics', function (string $body, string $html) {
    expect((string) LetterText::html($body))->toBe($html);
})->with([
    'italics' => ['I *really* mean *it*', 'I <em>really</em> mean <em>it</em>'],
    'escaped' => ['5 \* 3 \* 2 and C:\\\\dir', '5 * 3 * 2 and C:\dir'],
    'escaped inside italics' => ['*a \* b*', '<em>a * b</em>'],
    'no partner' => ['a * b', 'a * b'],
    'not across lines' => ["*a\nb*", "*a\nb*"],
    'HTML' => ['*<script>* & <b>', '<em>&lt;script&gt;</em> &amp; &lt;b&gt;'],
    'stray backslash' => ['*a\b*', '<em>a\b</em>'],
]);

test('escaped text always displays as it was typed', function () {
    $typed = 'a *b* \*c\* \\\\ * \\';

    expect((string) LetterText::html(LetterText::escape($typed)))->toBe($typed)
        ->and(LetterText::plain(LetterText::escape($typed)))->toBe($typed);
});

test('a letter as long as allowed still renders', function () {
    $text = str_repeat('a', 9999).str_repeat('\*', 4999);

    expect((string) LetterText::html("*$text*"))->toStartWith('<em>a')->toEndWith('*</em>')
        ->and((string) LetterText::html("*$text"))->toStartWith('*a');
});

test('text too long for the pattern shows without italics rather than not at all', function () {
    expect((string) LetterText::html(str_repeat('<\*', 2_000_000)))->toStartWith('&lt;*&lt;*');
});

test('italics show in letters, draft previews and downloads', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create();
    $body = 'I *really* mean 2 \* 2';
    $letter = Message::factory()->delivered()->for($user, 'sender')->for($friend, 'recipient')->create(compact('body'));
    Message::factory()->draft()->for($user, 'sender')->for($friend, 'recipient')->create(compact('body'));

    $this->actingAs($user)->get(route('correspondence.show', $friend))->assertSee('I <em>really</em> mean 2 * 2', false);
    $this->get(route('messages.drafts'))->assertSee('I <em>really</em> mean 2 * 2', false);

    expect((new LetterExport($letter))->toText())->toContain('I *really* mean 2 * 2');
    expect(view('exports.letter', ['letter' => new LetterExport($letter)])->render())->toContain('I <em>really</em> mean 2 * 2');
});

test('the migration keeps asterisks in existing letters as they were', function () {
    $typed = 'So *this* costs 5 * 3 \ 2';
    $letter = Message::factory()->create(['body' => $typed]);
    $migration = require database_path('migrations/2026_12_31_000000_escape_asterisks_in_letters.php');

    $migration->up();
    expect((string) LetterText::html($letter->refresh()->body))->toBe($typed);

    $migration->down();
    expect($letter->refresh()->body)->toBe($typed);
});

test('asterisks from a page opened before italics existed stay asterisks', function () {
    $user = User::factory()->create(['journal_enabled' => true]);
    $this->actingAs($user);

    $this->postJson(route('messages.autosave.store'), ['body' => '2 *3* 4'])->assertOk();
    $letter = Message::sole();
    expect($letter->body)->toBe('2 \*3\* 4');

    $this->putJson(route('messages.autosave.update', $letter), ['body' => '2 *3* 4', 'italics' => true])->assertOk();
    expect($letter->fresh()->body)->toBe('2 *3* 4');

    $this->put(route('messages.update', $letter), ['body' => '*old*'])->assertRedirect();
    expect($letter->fresh()->body)->toBe('\*old\*');

    $this->postJson(route('journal.store'), ['day' => today()->toDateString(), 'body' => '*old*'])->assertOk();
    expect($user->journalEntries()->sole()->body)->toBe('\*old\*');
});
