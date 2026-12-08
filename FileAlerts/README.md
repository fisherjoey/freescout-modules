# File Alerts for FreeScout

A FreeScout module that adds alerts to the Client Files module. It does two things:

1. When a file lands in a pool stage and nobody owns it, the people who could take it get a note in the bell and an email.
2. On weekday mornings, each person gets a short list of their own files that are late, due soon or stuck. On Mondays, admins also get a summary of all files.

Without these alerts, nobody hears about a file waiting in a pool, and nobody hears about a file that has sat in one stage too long until someone opens the Files board.

The module needs Client Files. Without it, File Alerts does nothing.

## Pool alerts

When Client Files moves a file to a stage (or opens a new file at the first stage), File Alerts reads the file again. It sends an alert only when all of these are true:

- the file is open and not in a final stage,
- the stage's mode is Pool (Named person, Round robin and Least loaded never alert, even when a rotation found nobody and left the file unassigned),
- the file has no owner.

Who gets the alert:

- the people on the stage's own list, if it has one; otherwise every active user,
- and in both cases only people who can open every conversation in the file. This is the same rule Client Files uses for access, so a user with access to only some of the mailboxes, or a user who may only see their assigned conversations, is left out,
- never the person who moved the file,
- at most once an hour for the same person and file (a rolling hour, enforced with a small table and a unique key).

Each person gets:

- a bell entry that reads "A file is ready for you: Client name, Stage". Clicking it opens the file's newest conversation;
- an email with the same message, the client, the file and the stage, a link to open the file and a link to the Files board. Each person can turn these emails off on their Notifications page. The bell entry still appears.

Quiet hours: by default no alert email goes out between 20:00 and 07:00, Edmonton time. An email that falls in the quiet hours waits until they end. When it is finally sent, the module checks again that the file is still unassigned in the same pool stage and that the person can still take it and still wants the email. If anything changed, the email is dropped. The bell entry is never held.

## Daily list

The command `filealerts:digest` runs at 07:30 Monday to Friday, in the instance's time zone (`APP_TIMEZONE`). For every active user, it collects the open files they own that they can open, and lists each file that is:

- late: the due date is before today,
- due soon: the due date is today or within the next 7 days,
- stuck: the file has been in its current stage for more whole days than the stage's limit,
- waiting too long: the file has been waiting on the client for more whole days than the same limit.

The most urgent files come first: late files (the most overdue first), then files due soon (the nearest first), then stuck files (the furthest over the limit first). The email shows at most 25 files and then says "And N more on the Files board". Each row links to the file's newest conversation, and the email links to "My files" on the board. The person also gets one bell entry with the counts. It opens their most urgent file.

People with nothing on their list get nothing: no email, no bell entry. Unassigned files are on nobody's daily list; they appear only in the admins' summary.

Each person gets at most one list a day. Running the command again on the same day sends nothing new. Each person can turn the email off on their Notifications page, and the bell entry still appears.

## Weekly summary for admins

On Mondays the same run also sends each admin one email about all open files: counts of late, due soon and stuck files per stage and per owner (with an "Unassigned" row), and the 15 most urgent files. Each file is counted once, under its most urgent reason. If nothing is late, due soon or stuck, no summary is sent. The summary is email only.

## Settings

Admins open Manage > File alerts. The page has:

- a switch for pool alerts, and the quiet hours (from, until, time zone),
- a switch for the daily list and one for the weekly summary,
- the number of days after which a file counts as stuck (5 by default), and an optional limit per stage. Leave a stage empty to use the default, or enter 0 so that files in that stage are never listed as stuck,
- "Send me a test digest now", which sends the signed-in admin their own daily list and the weekly summary through the same steps as the real run. Nobody else gets anything, it does not use up the day's list, and it is sent even when the list is empty or the admin turned the email off,
- Sending: the mailbox every alert email goes through ("Send alert emails through this mailbox"), and the most alert emails per day (100 by default). Only mailboxes with outgoing email set up are listed, and the first one is the default. When no mailbox has outgoing email set up, the page says that emails cannot be sent; bell alerts still work,
- a "Last run" panel: when the daily list last ran (in the instance time zone, which the panel names), how many were sent and how many were skipped, with one line per reason: emailed, shown in the bell only because the person turned the email off, shown in the bell only because no mailbox can send, waiting for the quiet hours to end, moved to a later day by the daily limit, nothing to report, already sent today, and the same for the weekly summary. Times are formatted by PHP in the instance time zone, not through core's date helper, whose ICU time zone data can differ from PHP's and show the time an hour off.

The page is for admins only. Every action checks for an admin and returns 403 to anyone else. The forms use FreeScout's CSRF token. A field sent as a list where a single value belongs gets a 422.

## How it hooks into FreeScout

The module adds no notification system of its own. It uses FreeScout's:

- Bell: each entry is a core `WebsiteNotification` row in the `notifications` table, tied to a conversation and thread of the file, with the alert in its data. Core's bell only lists conversation notifications, and only those the reader can still open, so an entry disappears for someone who loses access. The `web_notification.header` filter swaps core's text for the alert's own text, escaped. A file with no conversations (only admins can open those) gets no bell entry, only the email.
- Email: a queued job on core's `emails` queue sends a mailable built like core's own user emails (core's mailable preparation and the system email layout, HTML and plain text). Each send is written to core's send log. Emails only ever go to staff accounts, never to customers.
- Opt-outs: two rows in core's `subscriptions` table (email medium, events 150 and 151), shown as two rows on each user's Notifications page through the `notifications_table.general.append` action. The migration ticks both for existing users, and new users get them through core's default subscriptions.
- Schedule: the command is added to core's schedule through the `schedule` filter, so the cron job FreeScout already needs (`php artisan schedule:run` every minute) runs it.
- Admin link: the `menu.manage.append` action.

## Which mailbox sends the emails

Every alert email (pool alerts, daily lists, weekly summaries and the test) goes out through one mailbox's own outgoing settings and from that mailbox's address, the same way core sends its notification emails (`MailHelper::setMailDriver` with the mailbox). FreeScout's system mail settings (Manage > Settings > Mail Settings) are never used.

The reason: on Microsoft 365, a mailbox may only send through OAuth (XOAUTH2). A mailbox's outgoing settings in FreeScout can sign in that way, but the system mail settings cannot, so on such an install they cannot send at all.

The admin picks the mailbox on the File alerts page. Only mailboxes with an outgoing server set are offered. If the picked mailbox later loses its outgoing settings, the first mailbox that still has them is used.

If no mailbox can send:

- no email is queued and nothing fails; the bell entry still appears,
- the "Last run" panel says how many emails were not sent and why,
- the weekly summary (email only) is not marked as sent, so the next Monday run tries again,
- an email already queued when the mailbox loses its settings is dropped when it comes up, with a line in the Laravel log.

Daily limit: mail providers limit how much one mailbox may send in a day. File alerts sends at most the set number of emails per mailbox per day (100 by default, in the `fa_mail_counts` table). An email counts against the day it actually leaves, in the instance time zone: an alert held overnight by the quiet hours counts on the next morning, not on the evening it was raised. Each email takes its slot with one conditional update (`sent < limit`), so two requests can never share the last slot. When a day is full, the email moves to the next day at the end of the quiet hours (07:00 by default), and so on. The bell is never held. The "Last run" panel counts emails held this way.

## Replies to alert emails

Alert emails come from a customer-facing mailbox, and FreeScout imports any email sent to that mailbox. Core only recognises staff replies by the signed Message-ID of its own notification emails, and it posts such a reply into the client's conversation, so a staff member's "on it" would otherwise either become a new customer conversation (quoting client names and file labels) or land in a client's thread. To prevent both:

- the Reply-To is the reader's own address, so a normal reply goes back to them and never reaches the helpdesk,
- the email carries `Auto-Submitted: auto-generated` and `X-Auto-Response-Suppress: All`, so out-of-office replies are not sent,
- its Message-ID is File Alerts' own (`filealerts-USER-RANDOM-HASH@domain`, signed with the app key), and the footer repeats it as a "Reference" with "Replies are not read",
- if a reply reaches the mailbox anyway (reply all, or a mail client that ignores Reply-To), the `fetch_emails.should_save_thread` filter finds the signed reference in its In-Reply-To, References or quoted text, and core skips the message as it does for anything that filter refuses. A reference that is not correctly signed is ignored, so nobody can block mail by faking one.

## How it uses Client Files

File Alerts listens to two Client Files actions:

- `clientfiles.file_opened` ($file, $stage): a file opened at its first stage,
- `clientfiles.stage_changed` ($file, $from_stage, $to_stage, $actor): a file moved. It is expected to fire after the stage's assignment has been stored, which is how Client Files 0.4.0 does it. If no actor is passed, the signed-in user counts as the actor.

It reads `cf_files` (including `due_date` and `waiting_since`), `cf_stages`, `cf_stage_users`, `cf_file_conversations` and `cf_stage_history` (the open row of each file gives the day it entered its stage; without the table, `stage_changed_at` is used). It calls `FileService::canAccess()` for every access check.

Every table and column is checked before it is used. If Client Files is not installed, is switched off in Manage > Modules (core's own active flag; its classes and tables stay behind when it is off), or lacks a core table or column, nothing is sent, and the admin page and the last run panel say so. Without `due_date`, nothing is late or due soon, but stuck files are still listed. File Alerts never changes Client Files data.

## Install

1. Copy this folder to `Modules/FileAlerts` in your FreeScout install.
2. Run `php artisan module:enable FileAlerts`, then `php artisan migrate --force` and `php artisan freescout:clear-cache`.

The migrations add five tables (`fa_pool_alerts`, `fa_digests`, `fa_stage_thresholds`, `fa_runs`, `fa_mail_counts`) and the two email subscriptions for existing users. Every table is created only if missing, and `down()` removes the tables, the subscriptions and the settings.

Emails need FreeScout's queue worker, which the usual cron job starts, like every other FreeScout email. Tested on FreeScout 1.8 with PHP 8.4.

## Tests

The tests use the shared harness in `../harness` and a separate database:

    FREESCOUT_TEST_DB=freescout_test_filealerts phpunit

They cover pool detection per mode, who gets alerts, the hourly limit, quiet hours with a fixed clock, both opt-outs, what goes on the daily list and in which order, the 25-row cap, limits and per-stage limits, running twice, the weekly sums, empty runs, missing Client Files tables and columns, escaping, admin checks, CSRF, list-valued fields, the sending mailbox (choice, default, none set up, settings lost before sending, the From address, and that the mailbox's mail settings are applied rather than the system ones) and the daily limit. Jobs are faked or run against an in-memory mailer, so no email can leave.

## Limits

- Core's bell can only point at a conversation. The daily list's bell entry opens the person's most urgent file, not the board. The board link is in the email.
- The weekly summary is email only, since it covers files nobody may own.
- Releasing a file back to the pool ("Release") does not send a pool alert. Only moving a file into a pool stage, or opening one there, does.
- The daily list runs at a fixed time (`digest_time` in `Config/config.php`, 07:30 by default) in the instance time zone. Quiet hours have their own time zone setting.
- Quiet hours hold emails, not bell entries. A held pool alert is dropped if the file was taken or moved in the meantime. A held daily list drops the files the person can no longer open when it finally goes, and is dropped if none are left.
- A person who unticks an email row while File Alerts is disabled loses that setting when they save their Notifications page, because FreeScout rewrites the whole page on save and the row is missing while the module is off. Ask people to check the two rows after the module has been off for a while.
- Emails need at least one mailbox with outgoing email set up. Without one, only the bell works.
- All alert emails count against one mailbox's daily limit, including pool alerts. A busy day can push some to the next morning.

## License

AGPL-3.0-or-later, the same as FreeScout.
