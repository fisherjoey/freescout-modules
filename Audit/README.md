# Audit

A FreeScout module for admins. It keeps an access log of who opened which conversation, reports conversations closed long ago, and lets an admin purge those conversations by hand after several checks.

License: AGPL-3.0-or-later. Version 0.2.0.

## Access log

Admins find it under Manage, Access log.

What it records:

- A row each time a signed-in user opens a conversation page. It hooks `conversation.view.start`, which core fires after its own access checks, so users who are refused the page are not logged. If the same user opens the same conversation again within 10 minutes of their last view, the existing row is updated (`last_seen_at` and a view counter) instead of adding a new one.
- A row each time someone exports a CSV from this module's pages (the access log or the retention report), with the number of rows exported.

Each row holds ids and names as they were at that moment: user id and display name, conversation id and number, mailbox id, the conversation's customer email, the IP address, and the times. It never stores subjects, message text or attachment names.

What it does not record, and why:

- Changes of assignee or status. Core already writes these to each conversation's history.
- Sign-ins, sign-outs and failed sign-ins. Core already records these in its activity log. The access log page links to it (Manage, Logs, Users).
- Attachment downloads. Core's download route (`/storage/attachment/...`) has no hook. It runs without a session, since the token in the link is what grants access, so the module could not tell who downloaded a file. Inline images in a conversation go through the same route, so logging it would also add a row for every image on every page view. The module leaves downloads out for these reasons.

The page filters by user, date range (on the first view time), conversation number and customer email, and pages through the results. The CSV export uses the same filters.

The table shows how long ago each row happened, with the exact server time when you point at it. Each user has a small initials chip. Filters apply when you press Apply filters, and Clear filters appears once any filter is set. The export button downloads the rows that match the current filters.

### Keeping log rows

Rows are kept for 400 days by default. Admins can change this on the page; the minimum is 30 days. The `audit:prune` command deletes rows whose last view is older than that. The module adds it to core's schedule through the `schedule` filter at 03:17 every day, so it runs on any install where cron runs `php artisan schedule:run` every minute, as FreeScout requires. Pruning never touches the purge history.

## Retention report

Admins find it under Manage, Retention.

How long to keep client records is the firm's decision, so the module does not pick a default. Until an admin enters a number of years, the report lists nothing and the purge form does not appear.

Once a period of N years is set, a conversation is eligible when all of these hold:

- Its status is Closed.
- It was closed strictly more than N years ago (`closed_at`).
- None of its threads is dated at or after that cutoff. This covers every thread type: customer messages, replies, notes, line items and chats. A thread with no date also keeps the conversation.

The thread rule exists because `closed_at` alone is not reliable. Core sets it only when a user closes a conversation in the UI, never clears it on reopen, and some paths (the API, other modules calling `Thread::createExtended`) change the status without touching it. A conversation closed in 2019, reopened by a reply in 2025 and closed again that way still has a 2019 `closed_at`; its 2025 thread keeps it off the list.

A conversation closed exactly N years ago to the second is not yet eligible, and the same goes for a thread dated exactly at the cutoff. On 29 February the cutoff falls on 28 February, never 1 March, so a leap day never makes anything eligible early.

If the ClientFiles module is installed (the `cf_files` table exists), the report also lists client files closed more than N years ago. A conversation that belongs to a client file is eligible only when that file was also closed more than N years ago. A conversation in an open file is never eligible. Without ClientFiles, conversations are judged on their own dates.

The report shows eligible counts per mailbox. It also offers a CSV of the eligible conversations with mailbox, number, subject, customer, customer email, closed date and, with ClientFiles, the file's closed date. Subjects can contain client details, so every download of this CSV is written to the access log.

The Retention page explains the rules at the top and shows whether a period is set. While no period is set, it says so and lists nothing apart from the purge history.

## Purge

Nothing is ever purged automatically. A purge only happens when an admin submits the form, and every one of these checks must pass first:

1. The page shows a dry-run count of what this run would delete, next to the CSV link.
2. The admin types the exact phrase `PURGE <count>`, for example `PURGE 134`. Case, spacing and the number must match.
3. The request is a POST with a valid CSRF token, from an admin.
4. On submit, the module recomputes the eligible set. If the count or the set of conversations differs from what the page showed (for example, one was reopened in the meantime), it stops and deletes nothing.

On the page, the purge form is a separate red panel with three steps: check the dry-run count (and download the list), decide about access log rows, and type the phrase. The Delete button stays off until the typed phrase matches exactly, and the page says whether it matches as you type. Once pressed, the button turns off so the form cannot be sent twice. These are conveniences only; the checks above all run on the server whatever the browser does. The purge history shows each outcome as a labelled badge: done, running, interrupted, partial or failed.

One run deletes at most 500 conversations, oldest closed first. If more are eligible, the admin runs it again and confirms the new count. Deletion goes through core's own "delete forever" code (`Conversation::deleteConversationsForever`), in batches of 100. Core removes threads, attachments (files and rows), followers and folder links, then updates folder counters. Before each batch core fires `conversations.before_delete_forever` with the ids, so other modules can remove their own rows. This module does not touch other modules' tables.

A run can take a while, and a client can write in while it does. So just before each batch is deleted, the module locks those conversation rows (`SELECT ... FOR UPDATE` inside a transaction) and checks every rule above again with the same cutoff. Only the conversations that still pass are deleted. Any that were reopened, got a new thread, joined a reopened client file or were deleted by someone else are skipped and kept. The purge record lists the skipped ids, and the page reports "Skipped N: no longer eligible."

### Purge records

Each run writes one row to `audit_purges` before it deletes anything. The row holds who ran it, when, from which IP, the number of years and cutoff used, the planned count and the fingerprint of the planned set, with the outcome `running`. After each batch the row is updated with how many were deleted and skipped so far. At the end the outcome becomes `done`, or `failed` with the error message if something went wrong. A batch that hits an error is rolled back as a whole in the database.

To keep a web request from stopping half way, the purge ignores the browser closing the connection (`ignore_user_abort`) and raises PHP's time limit to 900 seconds (`purge_time_limit`) when it is lower; an unlimited limit is left alone. If PHP still dies (a fatal error, or the time limit), a shutdown handler marks the row `failed`. If even that cannot run, the row stays `running`; once it has had no progress for 30 minutes (`purge_stale_minutes`) the Retention page shows it as `interrupted`, with the count deleted up to the last finished batch.

Rows written by version 0.1.0 have no progress columns and may show the outcome `partial`, which that version used for a run that stopped on an error.

Purge records are append-only at the application level. The model refuses to save changes to a row, to delete one, and to run mass updates, increments, deletes or truncates through its query builder. The single exception is `Purge::progress()`, which may change only the outcome and progress columns (deleted, skipped, access log rows removed, error, updated and finished times) of a row whose outcome is still `running`. Who, when, the years, the cutoff, the planned count and the fingerprint never change once written. The prune command leaves these rows alone. This is enforced by PHP code only: the migration's `down()` drops the table, and anyone with database access or code that writes through `\DB::table()` can still change or delete rows.

### Access log rows of purged conversations

The purge form has an option, off by default, "Also remove access log rows for the purged conversations". When ticked, after each batch the module deletes its own `view` rows for the conversations that batch deleted, and the purge record notes how many. Rows for skipped conversations and export rows are kept. It is off by default because those rows are the record of who saw what.

## Install

Copy the `Audit` folder into `Modules/` in your FreeScout install, then:

```
php artisan module:enable Audit
php artisan migrate --force
php artisan freescout:clear-cache
```

Make sure cron runs `php artisan schedule:run` every minute, as FreeScout already requires, so log pruning happens.

Settings (log retention days, retention years) are stored in core's options table. Defaults for the log retention, the dedupe window, the per-run cap and the batch size are in `Config/config.php`.

## Limits

- Purged conversations leave their customers behind. Core's delete-forever does not delete customer records.
- Modules that do not listen to `conversations.before_delete_forever` keep rows that point at deleted conversations. ClientFiles 0.2.0 does listen to it and removes its own links when conversations are deleted forever. The retention page only counts links whose conversation still exists, in case an older module version left some behind.
- Core notification rows (the bell menu) that reference a purged conversation are left for core to clean up.
- Any thread dated after the cutoff keeps a conversation, including a note or line item added without reopening it. That is deliberate: it errs toward keeping records.
- A conversation linked to a client file that no longer exists is treated as not eligible.
- Customer emails can outlive a purge. Unless the purge option above is ticked, the access log keeps conversation ids, numbers and customer emails of purged conversations until those rows age out. That is the record of who saw what; it holds no content. Other modules may keep emails too: ClosureReply's `cr_notices` table records the address of every closed-office notice it sent and keeps it with no expiry. Audit never touches other modules' tables, so the firm's retention policy should cover those separately.
- Purges run inside the web request. With the default cap of 500 this is fine on small installs; very large attachments on remote storage may need a smaller cap. A run cut off by the server still leaves its record (see Purge records).

## Tests

```
cd Audit && phpunit
```

The tests use `../harness/bootstrap.php` and need `FREESCOUT_TEST_DB` set to a disposable database, which the suite migrates fresh.
