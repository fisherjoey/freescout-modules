# ClosureReply

A FreeScout module that sends a "we are closed" notice to customers who start a new conversation while the office is closed. Closures and weekly office hours are set per mailbox, and the notice says when the office reopens.

License: AGPL-3.0-or-later.

## What it does

For each mailbox, an admin sets the following on Mailbox settings > Closures:

- Closures. Each one has a first day, a last day (inclusive) and an optional label. They are whole days in the instance time zone. Overlapping or touching closures are combined.
- Office hours, optional. For each weekday, an opening and a closing time, or closed. Hours cannot cross midnight. When office hours are on, any time outside them counts as closed.
- The notice: a plain-text subject (at most 128 characters) and an HTML message (at most 10,000 characters). Four variables are available:
  - `{reopen_date}`: the first open moment after the closed period, such as "Wednesday, January 6, 2027 at 10:00 AM". When there are no office hours the mailbox reopens at midnight, so only the date is shown.
  - `{closure_label}`: the label of the first labelled closure that the closed period runs into. It is empty outside closures.
  - `{customer_first_name}`: the customer's first name, used only when it is a single short word of letters (apostrophes and hyphens allowed, 30 characters at most). Anything else, including a name that was not set, becomes "there" ("Hello there,"). The first name comes from the sender's display name, which anyone can choose freely, so it is never put into the notice as typed.
  - `{mailbox_name}`: the mailbox name.

  Any other `{...}` is rejected when saving, and the error names the unknown variable. That includes core's `{%...%}` variables. The message goes through core's sanitiser (`Helper::purifyHtml`, then `Helper::stripDangerousTags`) when it is saved, and again when it is rendered. Values put into the message are HTML-escaped.

The settings page has a Preview button. It renders the subject and message for the values in the form (without saving them) at a chosen local date and time, and shows the computed reopen date. The page also lists the next 10 open and close changes, so the admin can check the schedule. These are taken from the saved settings, or from the preview time after a preview.

When a mailbox has no closures and no office hours, the module does nothing for it.

How the settings page works:

- Closures are rows of two date pickers and a label. Each row shows its length in days, or a warning when the last day is before the first. The bin button removes a row and moves the cursor to the next one. Add closure adds an empty row and puts the cursor in it. The server still checks every row when you save.
- Office hours are a weekly grid with an Open switch per day and opening and closing times. "Use Monday's hours for every open day" copies Monday's times to the other open days.
- The variable buttons under the message insert a variable where the cursor is, in the subject or the message. Both fields show how many characters are used.
- Preview shows the notice as an email, with the From name, subject and message, and says whether the office is closed at that moment and when it reopens.
- A side panel lists the closures coming up, with their length and how soon they start, and the next 10 open and close changes.
- The Save button stays at the bottom of the screen, and a note appears next to it when there are unsaved changes.

## When a notice is sent

A notice is sent only when all of these are true:

- A customer starts a new conversation. The module listens on `conversation.created_by_customer`, which core fires only for new conversations. Replies to existing conversations never get a notice. Core's own auto-reply follows the same rule.
- The module is switched on for the mailbox, and the mailbox is closed at that moment.
- The message is not automatic and not a bounce. The module skips messages that have:
  - an `Auto-Submitted` header with any value. Core treats `Auto-Submitted: no` as automatic too, and the module is never less careful than core.
  - an `X-Auto-Response-Suppress` header.
  - `Precedence` or `X-Precedence` set to `bulk`, `junk`, `list` or `auto_reply`, in any case.
  - an `X-Autoreply`, `X-Autorespond`, `X-Autoresponder`, `List-Id` or `List-Unsubscribe` header.
  - `Return-Path: <>`.
  - anything else that core's `MailHelper::isAutoResponder` flags.

  Threads that core marked as bounces are skipped too, and so are imported and spam conversations.
- The sender is not a no-reply style address: `noreply`, `no-reply`, `donotreply`, `mailer-daemon`, `postmaster` or `bounce`, with or without a `+tag` or `-suffix`. The sender is also not one of the instance's own mailbox addresses or aliases.
- This address has not already had a notice for this closed period. Each notice is recorded in `cr_notices`, which has a unique key on mailbox, lower-cased address and reopen moment. A customer who writes three times over the winter break gets one notice. If the admin changes the schedule and the reopen moment moves, the customer can get one more notice with the new date.

Outside office hours, each evening or weekend is its own closed period, so a customer who writes on two evenings gets two notices.

## How it works with core's Auto Reply

The notice is sent by `Modules\ClosureReply\Jobs\SendClosedNotice`, a subclass of core's `App\Jobs\SendAutoReply`. It only swaps the subject and message, on an in-memory copy of the mailbox that is never saved. Everything else comes from core:

- the mail driver taken from the mailbox settings
- the `Auto-Submitted: auto-replied` header
- `In-Reply-To` and `References`
- the auto-reply Message-ID
- replying from the alias the customer wrote to
- core's branding footer
- the send log entry (`SendLog::MAIL_TYPE_AUTO_REPLY`), so core's loop counter also counts these notices
- the conversation's "auto reply off" flag

The job goes on core's `emails` queue.

Only one auto-reply goes out, and while the mailbox is closed the notice wins. If core's Auto Reply is also on for the mailbox, the module answers core's `autoreply.should_send` filter with "no" for every new conversation that arrives while the mailbox is closed. This holds even when the module itself sends nothing for that conversation, for example because the address already had a notice or the sender is a no-reply address. While the mailbox is open, the module does nothing and core's Auto Reply works as usual. The open-or-closed decision is made once per conversation, so core's filter and the module's own hook always agree, even if the clock passes a closing time between the two calls.

## Time zone

All dates and times use the instance time zone from Manage > Settings (`app.timezone`). Core has no per-mailbox time zone. Each day's hours are built from that day's own local wall-clock times, so daylight saving changes are handled for each day separately. If the time zone setting is not a valid zone name, the module sends nothing, does not interfere with core's Auto Reply, and shows a warning on its settings page.

The module uses the time zone database bundled with PHP. In PHP's 2026 database, America/Edmonton stays on UTC-6 all year from November 1, 2026. Reopen times follow whichever database the server's PHP has.

## Install

1. Copy the `ClosureReply` folder into FreeScout's `Modules` directory.
2. Enable the module under Manage > Modules, or run `php artisan module:enable ClosureReply`.
3. Run `php artisan migrate`. The migration creates `cr_settings`, `cr_closures` and `cr_notices`, and it can be rolled back.
4. Open a mailbox, go to Mailbox settings > Closures, set things up and turn the notice on.

Only admins can see or change the settings. Saving and previewing are POST requests with a CSRF token.

## Tests

The tests use the shared harness in `../harness`. They run against a separate database:

```
FREESCOUT_TEST_DB=freescout_test_closurereply phpunit
```

Run this from this folder, inside the FreeScout container, as the web server user. The suite covers:

- the schedule maths: DST changes, year boundaries, weekend and closed-weekday reopening, inclusive end dates, merging, invalid time zones
- the template rules and sanitising
- validation
- the dedupe table
- loop and bounce suppression
- the one-auto-reply rule
- permissions, CSRF and escaping

The end-to-end tests feed email through core's `FetchEmails::saveCustomerThread`, run the queued jobs straight away, and capture mail in an in-memory transport.

## Limits

- Dates and weekday names are formatted in English.
- There is one time zone for the whole instance.
- Hours are one interval per day, with no split shifts and no hours that cross midnight.
- A closure is at most 366 days long, between the years 2000 and 2100. A mailbox can have at most 100 closures. The module looks ahead about three years for a reopening. If it finds none, no notice is sent.
- Notices for conversations created by the API, chat or other modules depend on those paths firing `conversation.created_by_customer` with a saved thread. Chat conversations have no email address, so they never get a notice.
- Core's queued-job inspector (`App\Job::getPayloadCommand`) only knows core's job classes, so it shows nothing for a queued closed notice. Sending is not affected.
- `cr_notices` rows are kept as a record and are not pruned. They are deleted along with the mailbox.
