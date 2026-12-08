# Client Files for FreeScout

A FreeScout module that groups a customer's conversations into a client file. A file has a stage, one owner, a document checklist, and a history. Moving a file to a new stage can assign it to a set person, hand it to the next person in a rotation, give it to whoever has the least work, or put it in a pool for someone to take.

It was written for a tax practice, where a return passes through intake, prep, review and filing and each step has a different owner. Any team that hands work from person to person can use it.

## What it does

- A new email from a customer joins that customer's newest open file. If the customer is in a household, it joins the newest open file of anyone in the household. Only files whose conversations are all in the same mailbox as the new email count, and a file with no conversations left never counts. If there is no such file, a file opens at the first stage with the sender as its customer. So a customer who writes to two mailboxes gets a file in each.
- A bar under the subject of each conversation shows the file, its stage and its owner. You can change the stage, take or release the file, switch files, or start a new one. The checklist sits in a collapsed row in the same bar.
- Changing a stage reassigns every conversation in the file through FreeScout's own assign action, so the new owner gets the usual notification (the bell, and email if the instance can send it) and the thread shows who assigned it. A conversation is never assigned to someone who cannot open it (see Access below): it is left as it is and the file's history says "Conversation #N not assigned to NAME: they cannot open it".
- The Files page lists the open files you may access in a column per stage. Each column header says how the stage assigns files. Each card shows the days in the stage (amber from three days, red from five), the household name, "Waiting N days" when the file is waiting on the client, and how many checklist items are outstanding. There is a "My files" filter and a search box.
- A file reaching the final stage closes. The customer's next email opens a new file.
- The history of each file (who did what, when) is kept. The bar shows the latest entry and opens to the last ten.

## Screens

- The bar under a conversation's subject has four rows. The first holds the file (a picker when the customer or household has more than one), the household, the number of conversations in the file, "New file", the owner, and "Take file" or "Release". The second holds the stage picker and a strip with one segment per stage, so you can see how far along the file is. The third is the checklist: a one-line summary that opens into the items. The last row shows the latest history entry and opens into the last ten.
- After you change the stage, take or release a file, move a conversation, or mark a file as waiting on the client, a message at the top of the page confirms it and offers Undo. Undo after a stage change moves the file back to its previous stage, and that stage's assignment mode runs again, so the owner may not be the one it had before. Undo after "Take file" only appears when the file had no owner.
- Each checklist item has three buttons: Outstanding, Received and Not needed. A click saves at once and the page does not reload.
- "New file", renaming a household, removing a member and deleting a household use small forms on the page, not browser pop-ups. Server errors appear as plain sentences, in the message at the top of the page or under the household section.
- The Files page shows the stages as columns side by side. When they do not fit, scroll sideways. The search box filters cards by client name, household or file label as you type. Press / to jump to it.
- Edit stages shows how many files are at each stage. A stage with files cannot be deleted, and if you tick Delete on one anyway, the message after saving says it was kept.
- Each checklist at Files > Checklists is a list with buttons to move an item up or down or remove it. Without JavaScript it falls back to a text box with one item per line.

## Example: a tax return

One way to set the stages for a tax practice where each step has a different owner:

| Stage | Mode | Setting |
|---|---|---|
| Engagement requested | Round robin | the people who accept new engagements |
| Intake | Named person | the intake coordinator |
| Prep | Pool | preparers click Take file |
| Review | Pool | reviewers click Take file |
| Second review | Pool | the same |
| Signing, Payment, Filing | Pool | anyone can pick it up |
| Complete | Final | closes the file |

An email arrives and opens a file at Engagement requested, which hands it to the next person on the rotation. They move it to Intake, where it belongs to the coordinator, along with every later email from the client, until intake is done. Moving it to Prep unassigns it. The next free preparer clicks Take file, and every conversation in the file moves to them. Review and second review work the same way. While waiting for a signature or a payment, "Waiting on client" shows how long the file has waited. Moving the file to Complete closes it, and the client's next email opens a new file.

ClientFiles itself sends no notification when a file arrives in a pool. With the FileAlerts module installed, everyone who could take the file gets an alert, and a daily list covers files that sit too long. Without it, staff watch the Files page or the Unassigned folder. To hand a file over without anyone taking it, use Least loaded for that stage and list the preparers.

## Due dates

- Each file can have a due date. Anyone who can open the file sets it in the bar under a conversation's subject: a date field labelled "Due", with Clear next to it. A message at the top of the page confirms the change and offers Undo.
- The bar says where the file stands, in words and in colour: "No due date", "On track", "Due in 9 days" (due soon: within 14 days, the due day included), or "Late by 3 days" (past the due date and still open). A file at the final stage is never due soon or late.
- Board cards show the due date as a chip, and the customer's Files list shows it for open files. The board has a Sort control: Stage order (the default: first in the stage, first shown), Due date (soonest first, files without one last) and Days in stage (most first).
- Admins can give new files a due date at Files > Edit stages, under "Default due date for new files": no due date, or a month and day such as April 30. A file gets that day this year, or next year once the day has passed. February 29 is not offered as a default, because most years do not have it.
- A due date must be a real date no more than 3 years before or after today.
- Setting, changing and clearing the date each write a line to the file's history.

## Same preparer as last year

Each stage has a "Last year's preparer" option at Files > Edit stages. When it is on and a file enters that stage, the file goes to whoever owned the client's most recent completed file when that file left the same stage. A household member's completed files count too. Files opening at a first stage with the option on are handled the same way.

The person must be active, able to open every conversation in the new file, in the stage's list when the stage uses round robin or least loaded, and not away. If not, the stage's own mode runs and the file's history says why, for example "Last year's preparer is not available (away until Dec 29), handed to the pool". The line does not name the person, because the earlier file may belong to a household member whose conversations the reader cannot open. The pick runs under the same lock as the other automatic picks.

The module records who owned the file when it left each stage (`cf_stage_history.owner_user_id`). Files completed before version 0.4.0 have no such record, so the option starts working with files completed from then on.

## Checklists by return type

- Files > Checklists holds one checklist per return type. It starts with four examples: Employee (the default, with the items of the old single default list), Self-employed, Rental income and Corporate. Admins can rename them, change their items, add new ones and delete them. One is always the default for new files, and the last one cannot be deleted.
- Each file has a return type, shown as a dropdown in the bar. A new file gets the default type and its items.
- Choosing another type on a file whose checklist is untouched (every item Outstanding and every item from its current type) replaces the items with the new type's items.
- If the checklist has work on it (an item marked Received or Not needed, or an item someone added by hand), nothing is removed. Only the new type's missing items are added, matched by name without regard to case, and the message at the top of the page lists what was added.
- Deleting a type leaves the items on its files; their type shows as "Not set".
- Every change of type is written to the file's history.

## Away and vacation

- The Files page has an Away button, and the user menu has an "Away or on vacation" link that opens the same panel. A person enters the first and last day away and who looks after their files. Admins can also mark someone else away, and see a list of everyone away now or planned.
- On the first day, the person's open files go to the person looking after them. Each file's history says so, and the file remembers who it goes back to. Planned absences start by themselves on the first day.
- The day after the last day, files that the delegate still owns go back to the original owner, if that person is still active and has access to the mailbox of every conversation in the file. Otherwise they stay with the delegate, and the history says why. A file whose owner changed meanwhile (a stage change, Take file, Release) is not moved back.
- A "see only assigned" person gets their files back too: the conversations are assigned to them again as the file returns. That includes any conversation that joined the file while they were away, as long as it is in a mailbox they have.
- Periods that end are handled before periods that start, so back-to-back absences work: if Ann is away until Mar 10 with Ben covering, and Ben is away from Mar 11, Ann's files go back to Ann on Mar 11 before Ben's go to his delegate.
- A file always remembers its true owner. If the person covering goes away too, the file passes to their delegate and still goes back to the true owner once that owner is back. A file is never handed back to someone who is away at that moment; it goes to whoever covers for them.
- "I am back" (or End now, for admins) ends the period at once and hands the files back.
- While someone is away, new files skip them: round robin and least loaded take the next person (the history says who was skipped), or the away person's delegate when nobody else in the list can take it. A named stage gives the file to the named person's delegate. "Last year's preparer" falls back to the stage's own mode.
- Board cards and the bar show "Away until Dec 29" next to an owner who is away, and "Covering for Ivy Intake" on files a delegate holds.
- The delegate must be active, someone other than the person, not away at the same time, and able to open every open file of the person (checked when the period starts today; for planned periods, a file the delegate cannot open stays where it is and its history says so). Nobody is ever assigned a conversation they cannot open.
- Each file moves in its own short database transaction, so automatic assignments elsewhere do not wait for a whole batch. Saving an away period locks the person's user row first, so submitting the form twice leaves one open period.
- The scheduled command `clientfiles:away-sync` starts and ends away periods. It is registered through FreeScout's schedule and runs every 15 minutes when cron runs `php artisan schedule:run`. Opening the Files page runs the same check.

## Assignment modes

Admins set a mode for each stage at Files > Edit stages:

- **Pool**: the file is unassigned until someone clicks "Take file".
- **Named person**: the file goes to the person picked. This is how stages with an owner worked before 0.2.0. The person becomes the file's owner even without access, but they only get the conversations they can open.
- **Round robin**: the file goes to the next person in the stage's list, in user id order, wrapping around. The stage remembers the last person it picked (in the database), so the turn order survives restarts and is separate for each stage.
- **Least loaded**: the file goes to the person in the stage's list who owns the fewest open files across all stages, not counting the file being moved. Ties go to the person who was handed a file longest ago (any assignment counts, including "Take file"), then to the lowest user id.

Round robin and least loaded only pick people who are active and can open every conversation in the file (see Access below; admins can open all of them). If nobody qualifies, the file stays in the pool and its history says so.

Modes apply when a file enters a stage and when a new file opens at the first stage (from an email or from "+ new file"). An email that joins an existing file goes to the file's owner if the owner can open it, and otherwise stays unassigned in the mailbox's Unassigned folder.

Automatic picks run inside a database transaction that first locks a counter row with SELECT ... FOR UPDATE, then reads the loads and stores the new owner. Two picks at the same time therefore run one after the other, and the second sees the first one's result.

When upgrading, stages that had an owner become "Named person" and the rest become "Pool".

## Access

A person may see and work on a file only if they can open every conversation in it, using FreeScout's own rule for opening a conversation:

- Admins can open everything, so they may access every file.
- Anyone else needs access to the mailbox of each conversation in the file (archived mailboxes do not count).
- A user with "User can see only assigned conversations" also needs each conversation to be assigned to them or created by them.
- A file with no conversations left is for admins only.

The module applies this rule in every place it shows or changes a file:

- The Files page, the "My files" filter, the counts on it, the household names on its cards and the "Recently completed" list only include files you may access.
- Changing the stage, taking, releasing, renaming, the checklist, "waiting on client" and reminders return 403 for any other file.
- The bar under a conversation that is in a file you may not access says so and shows nothing else of the file. The file picker in the bar and the Files list on the customer page only list files you may access.
- Moving a conversation needs all three: you can open the conversation, you may access the file it leaves, and you may access the file it joins. The file it joins must also belong to the same customer or household.
- No action assigns a conversation to someone who cannot open it. That covers taking a file, a stage change in any mode, a new email and a move. A "see only assigned" user can therefore only take a file whose conversations are already theirs, and new email to their file stays unassigned.

## Document checklist

- Admins keep one checklist per return type at Files > Checklists (see Checklists by return type). Each new file gets a copy of the default one, all outstanding. Changing a checklist does not change files that already exist.
- On any file, staff can add or remove items and mark each one Outstanding, Received or Not needed. The bar shows who changed an item and when.
- "Waiting on client" marks the file with today's date. Clearing it writes the time waited to the history.
- "Draft reminder" never sends anything. It saves a reply draft on the file's newest conversation, the same way FreeScout saves a draft when you start typing a reply: a draft thread addressed to the customer, and the conversation in the Drafts folder. You open it from the conversation, edit it, and send or discard it as usual. The reminder greets the customer by first name (or "Hello" when there is none) and lists only the outstanding items. Everything in it is escaped. If the file has no conversation you can reply to, you get the text to copy instead.
- Every checklist change, waiting change and reminder is written to the file's history.

## Households

A household is a named group of customers, for spouses and family members who write from different addresses about one return.

- Manage households from the customer's page (Customers > a customer > Conversations or Edit Profile): create one, add members by searching name or email (at most 10 results), remove members, rename, or delete. The conversation sidebar shows a short household line with a link there.
- Customers are shared across all mailboxes in FreeScout, but a household decides which file a member's next email joins. So a user who is not an admin may only create a household for, add, or remove a customer when they can open at least one conversation of that customer, and may only rename or delete a household when they can open a conversation of every member. Admins may manage any household. The search box still finds every customer, as FreeScout's own customer search does.
- A customer is in at most one household. Adding someone who is in another household is refused with a message; households are never merged. Remove the person from their old household first.
- A household file is any file whose customer is a member. Board cards for these files show the household name.
- When members already have separate open files, nothing is moved. New email goes to the newest open file in the household whose conversations are all in the same mailbox as the email. Staff can move a conversation into any file of the same customer or the same household that they may access, from the file picker in the bar.
- Removing a member does not move files or conversations. Their earlier conversations stay where they are, and their next email goes to their own newest open file or opens a new one. The household's open files note the change in their history.
- Deleting a household removes the grouping only. Files and conversations are unchanged, and the change is noted in the history of the household's open files.
- When FreeScout merges two customers, the files of the removed customer move to the one that remains. If only the removed customer was in a household, the remaining customer takes their place. If both were in the same household, one membership is kept. If they were in different households, the remaining customer keeps theirs, the other household loses the removed customer, and its open files note it. Deleting a customer removes their membership.

## Hooks for other modules

Client Files fires these with `\Eventy::action`. Each fires after the database change is saved, once per real change, and never when nothing changed. Add listeners with `\Eventy::addAction($name, $callback, $priority, $number_of_arguments)`.

| Hook | Arguments | When |
|---|---|---|
| `clientfiles.file_opened` | `$file`, `$stage` | A file opens, from an email or from "New file". It is fired after the file's first owner is picked, instead of `stage_changed`. |
| `clientfiles.stage_changed` | `$file`, `$from_stage` (a Stage, or null if it was deleted), `$to_stage`, `$actor` (a User, or null) | A file moves to another stage. Not fired when it is moved to the stage it is in. Fired before the `owner_changed` of the same move. |
| `clientfiles.owner_changed` | `$file`, `$from_user_id` (int or null), `$to_user_id` (int or null), `$actor` (a User, or null when automatic) | The owner changes for any reason: a stage's assignment, Take file, Release, a new file getting its first owner, or an away hand-over or hand-back. |
| `clientfiles.due_date_changed` | `$file`, `$from` ('YYYY-MM-DD' or null), `$to` ('YYYY-MM-DD' or null), `$actor` (a User, or null) | Someone sets, changes or clears a due date. A new file's default due date is part of `file_opened` and does not fire this. |

`$file` is a `Modules\ClientFiles\Entities\ClientFile`.

Public helpers other modules may call:

- `\Modules\ClientFiles\Services\FileService::canAccess($file, $user)`: whether the user may see and work on the file (see Access).
- `\Modules\ClientFiles\Entities\Stage::ordered()`: every stage in board order.
- `\Modules\ClientFiles\Services\FileService::dueState($file)`: `'none'`, `'ok'`, `'soon'` (due within 14 days, today included) or `'late'` (past due and not at a final stage). A file at a final stage is `'ok'` whatever its date.

Tables other modules may read:

- `cf_files.due_date` (DATE, null when there is none).
- `cf_stage_history`: one row per time a file is in a stage: `file_id`, `stage_id`, `user_id` (who moved it there, null when automatic), `entered_at`, `left_at` (null while the file is still there; a completed file's final row stays open until the file is moved out of the final stage again) and `owner_user_id` (who owned the file when it left the stage). Moving a file back to an earlier stage adds a new row. Files that existed before 0.4.0 got one row for their stage at the time, entered when they last changed stage.

## Deleted conversations

Moving a conversation to Deleted keeps it in its file, because it can be restored. Deleting it forever removes it from its file and writes "Conversation #N deleted forever" to the file's history. A file whose conversations are all gone stays open with its stage, owner, checklist and history, and the board shows it without a link. Link rows left behind by older deletes are ignored everywhere.

## Install

1. Copy this folder to `Modules/ClientFiles` in your FreeScout install.
2. Run `php artisan module:enable ClientFiles`, then `php artisan migrate --force` and `php artisan freescout:clear-cache`.

Tested on FreeScout 1.8 with PHP 8.4. Default stages: Engagement requested, Intake, Prep, Review, Second review, Signing, Payment, Filing, Complete. Default checklist (Employee): T4 slips, T5 / investment slips, Receipts, Last year's return.

The migrations only add tables and columns, except that 0.4.0 moves the default checklist items into the Employee checklist. Every one has a working `down()`; rolling back 0.4.0 keeps only the default checklist's items. Each one checks for its tables and columns first, so running it again on a database that already has them changes nothing (the default stages are only added when the stages table is created).

## Tests

The tests use the shared harness in `../harness` and a separate database:

    FREESCOUT_TEST_DB=freescout_test_clientfiles phpunit

Times in the due date and away tests come from `DueDates::$now`, so they do not depend on the day the tests run.

Request parameters that should be text or a number but arrive as an array get a 422 response.

## Limits

- A database table prefix (`DB_TABLE_PREFIX`) is not supported. The access rule is computed in SQL with hand-written table aliases (`c`, `fc`, `cf_files`), which a prefix breaks. FreeScout installs normally run without one.
- Merged conversations don't move files.
- Several open files per customer or household: new email goes to the newest one, and staff move conversations by hand.
- Notifications are FreeScout's own assign notifications. Nothing extra is sent when a file enters a pool stage unless the FileAlerts module is installed.
- A file whose conversations are spread over several mailboxes is only open to people with access to all of them. Such files only appear when staff with that access, or an admin, move conversations between them by hand.
- A "see only assigned" user who owns a file does not get new email to it automatically. Someone else assigns it to them in FreeScout, as usual.
- The access rule on the Files page is computed in SQL. It follows FreeScout's view rule but not modules that change who counts as a conversation's assignee through the `conversation.is_user_assignee` filter. The per-file checks use FreeScout's own policy.
- FreeScout's "limit customer visibility" option is not applied to the household search.
- Least loaded counts open files, not conversations or hours.
- Due dates have no reminders of their own. Other modules can read `dueState()` or listen to the hooks.
- "Last year's preparer" only knows owners recorded from 0.4.0 on.
- An away period's dates are whole days in the server's time zone. Hand-overs happen on the first run of the check that day (within 15 minutes when cron runs, or when someone opens the Files page).
- Changing a file's return type is not offered as an Undo, because it may add items.

## License

AGPL-3.0, the same as FreeScout.
