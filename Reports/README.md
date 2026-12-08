# Reports for FreeScout

A FreeScout module that adds a read-only Reports page to the top menu. It shows conversation volume, response times, workload by person, the busiest customers and, when the Client Files module is installed, how client files are moving through their stages, how long each stage takes, how much each person is carrying, and which files are due soon. Every report can be downloaded as CSV.

The page loads no external scripts, stylesheets or fonts, and the chart is inline SVG, so it works on a LAN with no internet access.

## Using the page

Pick a period with the buttons at the top (Last 7 days, Last 30 days, This month or Custom), or type dates in From and To. Picking a period fills in its dates, and changing a date switches the period to Custom. Nothing changes until you press Show report, and the page tells you when there are changes waiting.

Every report except Client files starts with four numbers for the period: conversations created, conversations closed, the median time to a first reply, and how many customer conversations are still waiting for a first reply. They use the same rules as the Volume and Response times reports below, so they always match those reports and their CSV files. The date range is written out in words above them, with the mailbox and time zone.

The Volume chart shows created and closed conversations side by side for each day. Ranges longer than 62 days are drawn as two lines instead. Point at a day, or click the chart and use the arrow keys, to see that day's exact numbers. "Show the numbers for each day" opens the same numbers as a table. Workload, Busiest customers and Client files draw a bar next to each number so the rows are easy to compare. In the stuck files list, the days in stage are shown as a chip; files that have waited twice the limit or more get a red chip with a warning sign and the words "twice the limit or more" for screen readers.

Each report has a Print button. The printed page leaves out the menus, filters and buttons, and includes the day-by-day table.

## Filters

- Period: last 7 days, last 30 days (the default), this month, or a custom range. A period always runs from 00:00 on its first day to 23:59:59 on its last day, in the viewer's FreeScout timezone. Ranges end today at the latest and cover at most 366 days. Invalid custom dates fall back to the last 30 days, with a warning.
- Mailbox: one mailbox, or all the mailboxes you can access. Admins can access every mailbox. Other users get the mailboxes they are a member of, less archived ones (the same rule FreeScout uses for its own menus). A mailbox you can't access is ignored if it is put in the URL.

A URL parameter in the wrong shape, such as `preset[]=1`, is ignored and its default is used.

## Who sees what

Any logged-in user can open Volume, Response times, Busiest customers and Due dates. Their numbers only include conversations in mailboxes they can access, and Due dates only includes client files they can open (see below). Workload by person, Client files, Time in stages and Capacity by person are for admins only: other users do not see their tabs and get a 403 if they open the address.

A user with the FreeScout permission "User can see only assigned conversations" gets the same three reports, but every number, customer name and CSV row covers only the conversations FreeScout lets that user open: conversations assigned to them, or created by them, in mailboxes they can access. This is the rule in FreeScout's `ConversationPolicy::checkIsOnlyAssigned`, and it is applied in the one method every conversation query goes through, so no report or CSV can skip it. The page says that the numbers are limited this way. Admins are never restricted (FreeScout ignores the permission for admins), and the permission also applies when it is set for all users at once.

Two small differences from FreeScout's screens, both on the safe side:

- FreeScout's own conversation lists show such a user only conversations assigned to them, while its permission check also lets them open conversations they created. The reports follow the permission check, so a conversation the user created and then handed to someone else is counted. The user can open it, so this shows nothing they could not already see.
- A module can widen "assigned" through the `conversation.is_user_assignee` filter (for example, several assignees per conversation). The reports cannot see that filter from SQL and count only the `user_id` assignee, so such a user may see fewer conversations in the reports than they can open.

## What each report counts

Conversations that are deleted, drafts or marked as spam are never counted.

### Volume

- Created: conversations whose creation time falls on that day.
- Closed: conversations whose status is Closed now and whose closing time falls on that day. FreeScout keeps the old closing time when a conversation is reopened, so a reopened conversation is not counted as closed until it is closed again.

Days are cut in the viewer's timezone.

### Response times

All times are calendar hours (not business hours), rounded to two decimals.

- Time to first reply: covers conversations started by a customer and created in the period. "First reply" is the earliest published reply a team member sent in the conversation: a thread of type Message with a user as its author. Internal notes, drafts, customer messages and status or assignment changes do not count. Conversations a team member started (outgoing email, phone) are left out, because their first message is already from the team.
- Still awaiting a first reply: conversations from that same group that have no reply yet. They are left out of the median and percentile rather than counted as zero.
- Median: the middle value; with an even count, the mean of the two middle values.
- 90th percentile: nearest-rank method. Sort the values and take the one at position ceil(0.9 × n). With one conversation, that conversation's time is both the median and the 90th percentile.
- Time to close, median: covers conversations closed in the period that are still closed, measured from creation to closing. They may have been created before the period.

### Workload by person (admins)

One row per user who is not deleted (deleted users also appear if they have numbers in the period).

- Assigned now: Active or Pending conversations assigned to the person at this moment. This ignores the period.
- Replies sent: replies the person sent during the period, counted the same way as "first reply" above.
- Closed: conversations the person closed during the period that are still closed. Conversations closed without a recorded user (for example by an automatic rule) are not credited to anyone.

### Busiest customers

The 10 customers with the most conversations created in the period. Ties are listed in customer ID order.

### Client files (admins, needs the Client Files module)

This report appears only if the `cf_files` and `cf_stages` tables exist. Without them the page says the module is not installed and the CSV link returns 404. Nothing else depends on Client Files.

It reads these columns and nothing else from the Client Files tables:

- `cf_stages`: `id`, `name`, `position` (required).
- `cf_files`: `id`, `customer_id`, `label`, `stage_id`, `closed_at`, `created_at` (required).
- `cf_files.owner_user_id` (optional): shown as the Owner of a stuck file. If the column is missing, the Owner column is empty and the page says why.
- `cf_files.stage_changed_at` (optional): when the file entered its current stage. If the column is missing, days in stage are counted from `created_at` and the page says so.

If a required column is missing, for example because Client Files changed its tables, the page names the missing columns instead of showing the report, and the CSV links return 404. The report does not read `cf_stages.owner_user_id`, `cf_stages.assign_mode`, `cf_stage_users` or `cf_assignees`, so the Owner column is whoever `cf_files.owner_user_id` names at that moment, however Client Files chose them.

It is a snapshot of right now. It ignores the period, and since client files are not tied to a mailbox, it covers every file.

- Open files per stage: files with no closing date, grouped by their current stage.
- Average days in stage: for open files, the average time since they entered their current stage, in days with one decimal. Files without a stage-change time use their creation time.
- Stuck files: open files that have been in their current stage for N whole days or more. N defaults to 5 (the Client Files board also turns red at 5 days) and can be set from 1 to 365 with `stuck_days` in the URL or the box on the page.

### Time in stages, Capacity by person and Due dates (need Client Files 0.4.0 or later)

These three reports read the due dates and the stage history that Client Files 0.4.0 added. If anything they read is missing, the page lists it (for example `cf_stage_history (table)` or `cf_files.due_date`), says that it comes with Client Files 0.4.0 or later, and the CSV links return 404. If Client Files is not installed at all, the page says so. The report never queries a table or column that is not there.

They read:

- `cf_stages`: `id`, `name`, `position`, `is_final`.
- `cf_files`: `id`, `customer_id`, `label`, `stage_id`, `owner_user_id`, `closed_at`, `created_at`, `due_date` (and `stage_changed_at` when it exists).
- `cf_stage_history`: `file_id`, `stage_id`, `entered_at`, `left_at`, and `owner_user_id` (who owned the file when it left the stage). One row is one visit: a file that goes back to an earlier stage gets a new row.
- `cf_file_conversations`, for the Due dates scoping below.

The reports use these terms:

- A *visit* is one stay of a file in one stage, from `entered_at` to `left_at`. A visit with no `left_at` is still open: the file is there now.
- An *open file* is a file that is not closed and not in a final stage (a stage marked `is_final`, such as Complete).
- A file is *completed* in a period when it entered a final stage during the period. If it did that more than once, the last time counts.
- *Today* is today's date in your own FreeScout time zone, and due dates are compared with it as plain dates.

#### Time in stages (admins)

Shows where files wait, using every visit that started in the period.

- Median and 90th percentile days per stage: calendar days from entering to leaving, counted over finished visits only. They use the same median and nearest-rank percentile as Response times. Visits still open are not in these numbers; they are counted under "Still in stage", with their average age so far. A file that went Prep, Review, Prep counts as two Prep visits.
- Slowest stage: the stage with the highest median. A tie goes to the higher 90th percentile. The chart draws it in orange with the words "Slowest stage" next to its name, and the table gives it a "Slowest" tag, so colour is never the only clue.
- Final stages are left out of the chart and the table, because a file stays in them once it is done.
- Files completed: files completed in the period, and the median days from each file's first visit to any stage (which may be before the period) to the moment it was completed.

When the history table is empty (a new install, or files that have not moved yet) the page says so instead of drawing an empty chart.

#### Capacity by person (admins)

Shows how much each person is carrying: one row per user who is not deleted, plus an Unassigned row for files and visits with no owner.

Right now, ignoring the period:

- Open files: open files the person owns (`cf_files.owner_user_id`).
- Late: of those, files whose due date is before today. A file due today is not late.
- Due within 7 days: files due today or in the next 7 days.
- Average days in current stage: counted from `stage_changed_at`, or from `created_at` when that column is missing, like the Client files report.

For the period:

- Completed: files completed in the period, credited to whoever owned the file when it left its last stage before the final one (`owner_user_id` on that history row).
- Stages finished and their median days: visits that ended in the period (final stages left out), credited to the `owner_user_id` on the history row.

If `cf_stage_history.owner_user_id` is missing, the page says so and leaves those three columns empty; the right-now columns still work.

Peak weeks: how many files entered one stage in each week of the period, so the seasonal wave shows. Weeks start on Monday in your time zone, and the first and last weeks can be cut short by the period. A file that enters the stage twice in one week counts once that week. The stage is "Prep" when a stage of that name exists, otherwise the first stage that is not final; you can pick another stage on the page (`stage` in the URL). Every week that ties for the highest count is highlighted.

#### Due dates (everyone)

A snapshot of open files by due date: late, due in 7 days (today included), due in 8 to 30 days, later, and no due date, per stage, plus the 25 open files with the earliest due dates. Days left are shown as words ("3 days late", "Due today", "Due in 5 days") and as a chip, red with a warning sign when late. The CSV has the same words in a Status column next to the number.

Who sees what: admins see every open file. Everyone else sees only the files Client Files itself lets them open (`FileService::scopeAccessible`): files with at least one conversation, all of which they can view. That rule follows FreeScout's own, so it covers mailboxes they are not in, archived mailboxes, and "User can see only assigned conversations". A file with no conversations is admins only, as on the Client Files board. If the Client Files code cannot be loaded, non-admins see a message instead of numbers. Picking a mailbox shows only files with a conversation in that mailbox.

## CSV export

Each report has a Download CSV button that uses the same filters as the page. Client files has two downloads, one for stages and one for stuck files. Capacity by person also has one for the peak weeks, and Due dates has one for the counts by stage and one for the urgent files. The Due dates file is named after today's date, because it is a snapshot. The files are UTF-8 with a byte order mark so Excel reads accents correctly, and use comma separators and CRLF line endings (RFC 4180). A text value that starts with `=`, `+`, `-`, `@`, a tab or a carriage return (ignoring leading spaces) gets a single quote added in front, so a spreadsheet shows it as text and does not run it as a formula. Numbers the module computes are written as they are.

## How it is computed

Counting and grouping happen in SQL with bound parameters. The only SQL functions used are `COUNT`, `MIN` and `COALESCE`; there are no date functions in the SQL. Durations (time to first reply, time to close, days in stage) are worked out in PHP from the timestamps, and medians and percentiles are computed in PHP (`Services/Stats.php`), because SQL has no portable percentile function. Conversation timestamps for the volume chart are fetched and grouped into days in PHP, so that days follow the viewer's timezone, daylight saving included.

Every conversation query goes through one method that limits it to the allowed mailboxes and, for restricted users, to their own conversations.

Raw SQL fragments name their columns through the query builder's grammar, so a table prefix (`DB_TABLE_PREFIX` in FreeScout's `.env`) is applied to them the same way Laravel applies it to the rest of the query. A test runs every report against prefixed copies of the tables.

## Database

Tested on MariaDB 11.8 only. FreeScout itself supports MySQL, MariaDB and PostgreSQL. This module keeps to plain SQL that should also run on PostgreSQL, but it has never been run there, so treat PostgreSQL as unsupported until someone tests it.

## Install

1. Copy this folder to `Modules/Reports` in your FreeScout install.
2. Run `php artisan module:enable Reports`, then `php artisan freescout:clear-cache`. The module has no database tables of its own.

Tested on FreeScout 1.8.254 with PHP 8.4 and MariaDB 11.8.

## Tests

The tests use the shared harness in `../harness` and need a separate, throwaway database, which the suite migrates from scratch on every run:

```
FREESCOUT_TEST_DB=freescout_test_reports phpunit
```

Run it from this folder inside the FreeScout container. The clock is fixed in the tests, so the results do not depend on when they run.

## Limits

- Hours are calendar hours. Business hours, holidays and pending periods are not taken into account.
- The Client files report loads every open file into PHP to work out its age. That is fine for thousands of files.
- Timestamps for the volume chart are loaded into PHP. That is fine for a few thousand conversations in a period. A very busy help desk running year-long ranges will find it slow.
- A conversation that moved to another mailbox counts in its current mailbox.
- Imported conversations count by the creation time FreeScout gave them.
- Time in stages, Capacity by person and Due dates load the stage history rows and open files of the period into PHP. That is fine for tens of thousands of rows.
- Those three reports count calendar days, not business days, and a due date has no time of day.
- Stage history only exists from the moment Client Files 0.4.0 was installed. Client Files then gives each existing file one open visit for the stage it is in, starting when it last changed stage, so earlier moves are not in these reports.
- Capacity by person credits work to the owner recorded on each history row. Work done by someone who was not the owner at that moment is credited to the owner.
- FreeScout run with a table prefix: Client Files' own access query names a column without the prefix, so for non-admins Due dates builds the same rule itself, with the prefix applied, instead of calling Client Files. A test checks that both give the same files.
- The interface text is English only.

## License

AGPL-3.0-or-later, the same as FreeScout.
