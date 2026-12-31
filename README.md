# Penny Post

Penny Post aims to fix online communication by removing its most
pernicious aspect — instantaneity.

Modern messaging optimizes for speed: read receipts, typing indicators,
notifications the second something lands. That speed comes at a cost —
we write faster than we think, and we feel pressure to reply before
we've had a chance to. Letters never worked that way. You wrote when
you had something to say, sent it, and got on with your life until it
arrived.

Penny Post brings that rhythm online. Write to someone whenever the
moment strikes — draft it, come back to it, take your time. Once
you seal a letter, it waits with everyone else's until the next
daily delivery at noon UTC after at least 24 hours in transit. No
inbox to refresh in between, no indication anything is coming until
it's there. (The schedule lives in `config/pennypost.php`.)


## Seed local database

```sh
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoCorrespondenceSeeder
```

## Run tests

```sh
composer test
```


## Run locally

```sh
php artisan serve
```

## How letters are stored

Letters, drafts and journal notes are plain text in `messages.body`, with one
piece of markup:

- `*text*` is italic. A pair of asterisks has to be on the same line.
- `\*` and `\\` are an asterisk and a backslash the writer typed.
- Anything else, such as an asterisk with no partner, is shown as it is.

Writers never see the markup. `resources/js/editor.js` turns it into italics and
back, and `app/Support/LetterText.php` does the same on the server:

- `LetterText::html()` for pages and PDFs. It escapes HTML, so print it with `{{ }}`.
- `LetterText::plain()` for text downloads and the account export.
- `LetterText::escape()` for putting ordinary text into a letter from code.

Never print `body` directly, or readers will see the backslashes. If you change the
format, change both files.

## Performance budget

Run `npm run build` to build and check assets, or `npm run budget` to check the
existing build. A failed limit exits with a nonzero status. Limits use decimal KB.

- 25 KB of gzipped JavaScript per entry, including its shared static imports.
- 13 KB of gzipped CSS for the shared stylesheet.
- 100, 200, 350 and 350 KB for the 640, 960, 1280 and 1920 px painting variants,
  respectively. The browser selects one AVIF or WebP file.

The check measures build artifacts. Use a cold browser load to check which
assets are actually requested and how quickly the painting appears.
The source painting is [A Man Writing at a Table](https://drive.vjbe.net/2026-09-01-a_man_writing_at_a_table_2001.109.6.jpg).
Space Mono uses the Latin, extended Latin and Vietnamese WOFF2 subsets
from Bunny Fonts, served locally under the license in `resources/fonts/space-mono`.

## To deploy


Penny Post is deployed to a VPS managed by hetzner. Messages are stored in a SQLite database. Only Victor Elgersma can deploy this app, because he has the SSH keys. 


Note to self: 

Make sure to commit build files as I cannot run `npm run build` on the server

Push to `main`, then:

```sh
ssh hetzner /var/www/laravel.vjbe.net/deploy.sh
```

`deploy.sh` checks the server can take the update, backs up the database to `database/backups/`, pulls, runs `composer install` and the migrations with the site in maintenance mode, and rolls everything back if a step fails.
