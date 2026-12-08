# Ticket Number for FreeScout

Gives each mailbox its own ticket references, such as `TAX-00042` or `2026-00042`. The reference appears next to the conversation number in the conversation list and conversation header. It is also added to email subjects, and staff can search by it. FreeScout's own conversation numbers are never changed.

## What it does

- An admin sets a format for each mailbox, for example `TAX-{number:5}`. Every conversation created in that mailbox from then on gets the next reference. Drafts get one when they are published, so a discarded draft does not use up a number.
- A reference is stored when it is issued. Changing the format later only affects new conversations. If a conversation moves to another mailbox, it keeps its reference.
- An admin can raise the next number, for example to start at 1000. It can never be lowered or set to a number that was already issued. The database enforces this with unique indexes on (mailbox, number) and (mailbox, reference). Issuing takes a row lock on the mailbox's settings row, so two conversations created at the same moment never get the same number.
- The reference shows up in:
  - a "Ticket" column in conversation lists (hidden on narrow screens, like the Number column)
  - a label under the subject in the conversation view
  - customer emails, where the subject becomes `Re: Your return [TAX-00042]` (this can be turned off per mailbox)
  - auto replies
  - staff notification emails, where the subject becomes `[#123 TAX-00042] Your return`
  - search, so typing `TAX-00042` finds the conversation
- Optionally, a customer reply that arrives without usable mail headers can be matched to its conversation by the reference in the subject. This is off by default. See below.
- Conversations created before a mailbox had a format, or while the module was disabled, get no reference and show only FreeScout's number. References are never added to them later.

## How customer replies are matched

FreeScout matches a reply to its conversation using the mail headers (`In-Reply-To`, `References`) and a marker in the message body. It does not look at the subject. The module does not change any of this, so replies keep threading the same way whether the module is enabled or disabled, and whether or not the conversation has a reference.

The module adds one fallback, subject matching. It is off by default, and an admin has to turn it on for each mailbox. When it is on and FreeScout's header matching finds nothing for an email from a customer, the module reads the first reference in the subject, such as `[TAX-00042]` or `[#TAX-00042]`, and attaches the email to that conversation only if all of these are true:

- the conversation is in the mailbox that received the email, so one mailbox's prefix can never pull a reply into another mailbox's conversation, even when both use the same format
- exactly one conversation in that mailbox has that reference
- the address in the email's From header is the conversation's customer (the customer email on the conversation, or another address saved for the same customer), and FreeScout would record that same address as the sender
- the conversation is not deleted, and the email is not a bounce

When the module makes a match, it ignores the To and Cc of the incoming email, so the match never adds anyone to the conversation's Cc. A reply matched by its headers is handled by FreeScout as usual.

Only the module's own references are read. FreeScout's `[#123]` numbers, plain digits such as `[123]`, and tags without a digit such as `[EXTERNAL]` are skipped. Only the first 200 characters of the subject are searched, and only the first reference found there is tried.

### Why it is off by default

A reference in a subject is easy to guess. Two things FreeScout does made the first version of this fallback (0.1.0) unsafe:

- FreeScout takes the sender of an incoming email from its `Reply-To` header when there is one, and anyone can put any address there.
- When a reply is matched to a conversation, FreeScout adds the reply's To and Cc addresses to the conversation's Cc, and the staff reply form fills in that Cc.

In 0.1.0, someone could send an email from their own domain (so it passes SPF, DKIM and DMARC) with a client's address in `Reply-To`, their own address in `Cc` and a subject full of guessed references. The module attached it to the client's conversation, and the next staff reply would have gone to the outsider too. Version 0.1.1 checks the From header instead of `Reply-To`, it accepts only the customer and not other people on the conversation, it tries only one reference, and it drops the To and Cc of a subject match.

Anyone who can send email with the customer's own address in the From header can still add a message to that customer's conversation. That is possible when the customer's domain does not enforce DMARC. Such a message still cannot add recipients. If replies without headers are rare in your mailbox, leave subject matching off. FreeScout's header matching handles normal replies.

Upgrading from 0.1.0 turns subject matching off for every mailbox, because 0.1.0 had it on without anyone choosing it. Turn it back on per mailbox if you need it.

## Install

1. Copy this folder to `Modules/TicketNumber` in your FreeScout install.
2. Run `php artisan module:enable TicketNumber`, then `php artisan migrate --force` and `php artisan freescout:clear-cache`.
3. As an admin, open a mailbox's settings menu and choose **Ticket Numbers**.

Tested on FreeScout 1.8.254 with PHP 8.4 and MySQL.

## Configuration

Settings are per mailbox and admin-only.

| Setting | Meaning |
|---|---|
| Format | Up to 40 characters. Leave it empty to stop issuing references (existing ones stay). |
| Next number | Optional. Can only go up. Maximum 999999999. |
| Customer emails | Add `[reference]` to the subject of replies and auto replies sent to customers. |
| Reply matching | Subject matching, described above. Off unless ticked. |

The settings page shows the next reference as you type the format, using the next number and today's date. If the format has a problem, the same problems the server would report are listed under the field. The tokens are listed in a table, and clicking one adds it to the format. If you type a next number lower than the current one, the page warns you before you save. Turning on subject matching shows a plain warning about the risk next to the switch. The server checks everything again when you save, and nothing is saved if a check fails.

Tokens:

| Token | Output |
|---|---|
| `{number}` | The mailbox's sequence number. Required, exactly once. |
| `{number:N}` | The same, zero-padded to N digits (1 to 10). Longer numbers are not cut. |
| `{YYYY}`, `{YY}`, `{MM}` | Year and month of the day the reference was issued (app timezone). |
| `{mailbox}` | The mailbox ID. |

Outside the tokens, only letters, digits and `. _ / -` are allowed. Anything else, including spaces, brackets, `#`, quotes and unknown tokens, is rejected, so the format is never evaluated or passed to a template.

The sequence does not reset each year. With `{YYYY}-{number:4}`, the last ticket of 2026 might be `2026-0417` and the first of 2027 `2027-0418`.

## Disabling

When the module is disabled, FreeScout behaves exactly as it did before: lists, conversation views and subjects show only its own numbers, and replies thread by their headers. The module's two tables (`tn_mailbox_settings`, `tn_references`) stay in place, so when you enable the module again, existing references come back. Conversations created while it was off have no reference.

## Limits

- FreeScout prints `$conversation->number` directly in about ten templates with no hook (page title, the `#` in the conversation header, the Number column, the merge dialog, notification email bodies). The module shows the reference next to the number in those places rather than in place of it.
- Subject matching only helps for replies that arrive without usable headers. Header matching is FreeScout's, and it already handles normal replies. Conversations without a reference (created before the format was set) can only be matched by their headers.
- The `{YYYY}`/`{MM}` part reflects the issue date, so a draft published in January gets January's year and month.
- Merging conversations was not tested. Each conversation keeps the reference it was issued.

## Large attachments

FreeScout has no attachment size setting of its own. Three limits apply, and all three need raising to accept a 25 MB file. These notes are checked against FreeScout 1.8.254.

### 1. PHP (uploads from the browser)

`Helper::getMaxUploadSize()` in `app/Misc/Helper.php` takes the smaller of `upload_max_filesize` and `post_max_size`. `resources/views/layouts/app.blade.php` puts that value on the page as `data-max_upload_size`, and `editorSendFile()` in `public/js/main.js` refuses larger files with a "file too large" message before uploading. The upload endpoint itself (`ConversationsController::upload` in `app/Http/Controllers/ConversationsController.php`) has no size check beyond PHP's. Each file is uploaded in its own request.

In the PHP-FPM `php.ini` (for example `/etc/php/8.x/fpm/php.ini`) or the pool config:

```ini
upload_max_filesize = 25M
post_max_size = 30M
memory_limit = 256M
```

`post_max_size` should be a little larger than `upload_max_filesize` to leave room for the multipart overhead. Outgoing mail is built in memory with the attachments base64-encoded, so a 128M `memory_limit` gets tight with several large files. Restart PHP-FPM afterwards. You can see the current values in Manage > System > Status under "PHP upload_max_filesize / post_max_size" (`resources/views/system/status.blade.php`).

### 2. nginx

nginx rejects request bodies over `client_max_body_size` (1 MB by default) with a 413 before PHP sees them. In the FreeScout `server` block:

```nginx
client_max_body_size 30M;
```

Then reload nginx.

### 3. Max. Message Size (Manage > Settings > General)

This is FreeScout's limit for a whole reply sent to a customer. It is stored as `APP_MAX_MESSAGE_SIZE` in `.env` (default 20, in MB, see `config/app.php`). When you send a reply, `ConversationsController` adds up the body and the non-embedded attachments, multiplies by 1.37 for base64 encoding, and refuses the reply if the result is over the limit. One 25 MB attachment counts as about 34.3 MB, so set it to at least 35. Notes are not checked.

### Beyond FreeScout

Your outgoing mail server has its own limit, which counts the encoded size, so a 25 MB file may still be refused there. Microsoft 365 allows 35 MB by default, and Gmail's limit is 25 MB. Incoming email is read over IMAP by the `freescout:fetch-emails` command, so the nginx and upload limits do not apply to it. The CLI PHP `memory_limit` (often a separate `php.ini`) does.

## Tests

The tests use the harness in `../harness`. They run against a separate database that is migrated fresh on every run:

```
FREESCOUT_TEST_DB=freescout_test_ticketnumber phpunit
```

Run this from this folder, inside the FreeScout container or host.

## License

AGPL-3.0-or-later, the same as FreeScout.
