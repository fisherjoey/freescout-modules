# Client Files for FreeScout

A FreeScout module that groups a customer's conversations into a client file. A file has a stage, one owner, a document checklist, and a history. Moving a file to a new stage can assign it to a set person, hand it to the next person in a rotation, give it to whoever has the least work, or put it in a pool for someone to take.

It was written for a tax practice, where a return passes through intake, prep, review and filing and each step has a different owner. Any team that hands work from person to person can use it.

## What it does

- A new email from a customer joins that customer's newest open file. If the customer is in a household, it joins the newest open file of anyone in the household. Only files whose conversations are all in the same mailbox as the new email count, and a file with no conversations left never counts. If there is no such file, a file opens at the first stage with the sender as its customer. So a customer who writes to two mailboxes gets a file in each.
- A bar under the subject of each conversation shows the file, its stage and its owner. You can change the stage, take or release the file, switch files, or start a new one. The checklist sits in a collapsed row in the same bar.
- Changing a stage reassigns every conversation in the file through FreeScout's own assign action, so the new owner gets the usual notification (the bell, and email if the instance can send it) and the thread shows who assigned it. A conversation is never assigned to someone who cannot open it (see Access below): it is left as it is and the file's history says "Conversation #N not assigned to NAME: they cannot open it".
- The Files page lists the open files you may access in a column per stage. Each column header says how the stage assigns files. Each card shows the days in the stage (red after five), the household name, "waiting N days" when the file is waiting on the client, and how many checklist items are outstanding. There is a "My files" filter.
- A file reaching the final stage closes. The customer's next email opens a new file.
- The history of each file (who did what, when) is kept and the latest entries show under the bar.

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

A pool sends no notification when a file arrives, so staff watch the Files page or the Unassigned folder. To hand a file over without anyone watching, use Least loaded for that stage and list the preparers.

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

- Admins keep a default list at Files > Default checklist (one item per line). Each new file gets a copy, all outstanding. Files that already exist are not changed.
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

## Deleted conversations

Moving a conversation to Deleted keeps it in its file, because it can be restored. Deleting it forever removes it from its file and writes "Conversation #N deleted forever" to the file's history. A file whose conversations are all gone stays open with its stage, owner, checklist and history, and the board shows it without a link. Link rows left behind by older deletes are ignored everywhere.

## Install

1. Copy this folder to `Modules/ClientFiles` in your FreeScout install.
2. Run `php artisan module:enable ClientFiles`, then `php artisan migrate --force` and `php artisan freescout:clear-cache`.

Tested on FreeScout 1.8 with PHP 8.4. Default stages: Engagement requested, Intake, Prep, Review, Second review, Signing, Payment, Filing, Complete. Default checklist: T4 slips, T5 / investment slips, Receipts, Last year's return.

The migrations only add tables and columns. Every one has a working `down()`. Each one checks for its tables and columns first, so running it again on a database that already has them changes nothing (the default stages are only added when the stages table is created).

## Tests

The tests use the shared harness in `../harness` and a separate database:

    FREESCOUT_TEST_DB=freescout_test_clientfiles phpunit

Request parameters that should be text or a number but arrive as an array get a 422 response.

## Limits

- Merged conversations don't move files.
- Several open files per customer or household: new email goes to the newest one, and staff move conversations by hand.
- Notifications are FreeScout's own assign notifications. Nothing extra is sent when a file enters a pool stage.
- A file whose conversations are spread over several mailboxes is only open to people with access to all of them. Such files only appear when staff with that access, or an admin, move conversations between them by hand.
- A "see only assigned" user who owns a file does not get new email to it automatically. Someone else assigns it to them in FreeScout, as usual.
- The access rule on the Files page is computed in SQL. It follows FreeScout's view rule but not modules that change who counts as a conversation's assignee through the `conversation.is_user_assignee` filter. The per-file checks use FreeScout's own policy.
- FreeScout's "limit customer visibility" option is not applied to the household search.
- Least loaded counts open files, not conversations or hours.

## License

AGPL-3.0, the same as FreeScout.
