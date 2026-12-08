# Mentions for FreeScout

A FreeScout module that adds @mentions to internal notes. Type `@` while writing a note, pick a teammate from the list, and save the note. That teammate gets a notification in the bell menu and, if they want one, an email with a link to the conversation.

Mentions only work in notes. Replies to customers never trigger them, and any mention markup that ends up in a reply is removed before the reply is saved or sent.

## What it does

- While you write a note, typing `@` followed by the start of a first or last name opens a list of matching teammates under the word you are typing, with their photo or initials. Use the arrow keys and Enter, or click, to insert one. Escape closes the list until you change the word, and clicking outside the editor closes it too. When nobody matches, the list says "No matching colleague" instead of disappearing. The list stays closed in reply and forward mode.
- The browser asks the server once per conversation and search, and narrows a complete answer itself as you keep typing, so the list does not blink with every key. The server still checks every mention when the note is saved.
- The list only offers active users who can open the conversation: admins and members of the mailbox. A user who may only see their assigned conversations is offered only when the conversation is assigned to them. It returns at most 10 names (the `autocomplete_limit` setting in `Config/config.php`) and never includes email addresses.
- When the note is saved, the server reads the stored note body and works out who was mentioned. It ignores what the browser claims. A mention of someone who doesn't exist, is disabled or deleted, has no access to the mailbox, or can't see the conversation turns into plain text and notifies nobody. The note's author is never notified, and someone mentioned twice is notified once.
- Each mentioned user gets one bell notification that reads "Dev Admin mentioned you in conversation #12". Users who keep mention emails switched on also get FreeScout's usual note notification email, which includes the note and a link to the conversation.
- In the conversation view, mentions in notes appear as small blue pills. After a mention is inserted, the editor adds a no-break space so the next word does not stick to it.
- Each user's Notifications page gets an extra row, "I am @mentioned in a note", with an Email checkbox. The Browser and Mobile columns show a dash with "Not available for mentions" for screen readers. It is ticked by default for existing and new users. Untick it to stop the emails. Mentions still show up in the bell.

## How it uses FreeScout's notifications

The module doesn't send anything itself. FreeScout already collects notification events during a request and processes them once the request ends (`Subscription::processEvents()`). Adding a note registers a "user added a note" event. Before core sends anything it runs the `subscription.users_to_notify` filter, which lets a module add users to its recipient lists, one list per medium.

The module hooks in at that point:

1. `conversation.note_added` records the id of the new note, but only if core has queued a "note added" event for it. Forward notes and imported notes get no such event, so they are not recorded. The record is dropped when core finishes its batch of events (`subscription.process_events`), so in a long-running process such as a queue worker an old note can't be notified again with a later one.
2. `subscription.users_to_notify` parses that note, checks every mentioned user again, and adds them to core's menu list. Users who keep mention emails switched on also go into core's email list. If a user is already in a list (because they follow the conversation, for example), they aren't added again.
3. Core does the rest as usual: the `SendNotificationToUsers` email job, the `WebsiteNotification` row in the `notifications` table that the bell reads, and the browser push. The email job checks access one more time before it sends.

This approach avoids a separate notification table or mail path. Mention emails share core's undo delay, queue, retry logic, send log and threading headers. Core's notification types can't carry a custom "mentioned" type, so the bell text is changed when it is displayed. The `thread.action_text` filter receives the user who is looking at the bell and checks whether the note mentions them.

The email opt-out is a row in core's `subscriptions` table (medium 1, event 140). Core's Notifications page saves it with the rest of the form. Because the row also appears in the default notification settings under Manage > Settings > Alerts, an admin can choose the default for new users there.

## How mentions are stored

The editor inserts `<span class="fs-mention" data-mention-id="12">@Alex Test</span>`. Every time a thread is saved, a model `saving` hook rewrites the body:

- In a note, each valid mention becomes `<a href="#mention-12">@Alex Test</a>`, with the name taken from the user record, not from the browser. FreeScout's HTML purifier keeps this form when it displays the note. Invalid mentions become plain text.
- In a reply (and in the message created when a conversation is forwarded), every mention marker is replaced by its plain text. No user id or markup reaches the customer.

When a note is displayed, the `thread.body_output` filter turns each `#mention-N` link into a badge and escapes the visible text again. Names that contain HTML are always shown as text.

## Install

1. Copy this folder to `Modules/Mentions` in your FreeScout install.
2. Activate it in one of two ways:
   - In the web UI, open Manage > Modules and click Activate on Mentions. This does everything in step 3 for you.
   - From the command line, run `php artisan module:enable Mentions`, then `php artisan freescout:module-install mentions`.

`module:enable` only marks the module active. `freescout:module-install mentions` runs the module's migration, creates the link `public/modules/mentions` that points to the module's `Public` folder, and clears the cache. The browser loads the autocomplete script and its styles through that link.

Don't install with `module:enable` and `migrate` alone. They don't create the link. The module then leaves its script and styles out of the page, so the rest of FreeScout keeps working, but the @ autocomplete doesn't appear until the link exists. To create it later, run `php artisan freescout:module-install mentions`, or open Manage > Modules once as an admin (that page recreates missing module links). The web server user needs write access to `public/modules`.

The migration gives every existing user the mention email subscription. Tested on FreeScout 1.8 with PHP 8.4.

## Tests

The tests run against a real FreeScout install and a separate database that they migrate fresh. See the README at the root of this repository.

```
FREESCOUT_TEST_DB=freescout_test_mentions phpunit
```

They cover mention parsing, the access rules, reply handling, XSS cases, deduplication, the opt-out, the autocomplete endpoint (including malformed query parameters), the guard for a missing public link, and several notes in one long-running process. Queued jobs are faked, so no mail is sent.

## Limits

- Editing an existing note doesn't notify anyone newly mentioned in it. The edit is still checked and cleaned. FreeScout fires no "note added" event for edits.
- The search covers one word. Type the start of a first name or a last name. A space ends the search.
- Pasting a mention into a reply removes the markup but keeps the visible text, such as "@Alex Test", because the agent can see that text in the editor before sending.
- The notification email uses FreeScout's standard note wording ("added a note"). Only the bell says "mentioned you". Core's email subject filter doesn't receive the recipient, so the subject can't be personalised.
- If one request saves several notes on the same conversation, core sends one notification per user for that conversation, not one per note.
- Users who switch mention emails off get no browser push for mentions, because core sends browser pushes to the email recipients list.
- There are no team or group mentions.
- Emails need FreeScout's queue worker (the usual cron job), like every other FreeScout notification.
- While the module is disabled, its row is missing from the Notifications page. FreeScout saves that page by deleting all of the user's notification settings and storing only the boxes shown. A user who saves their Notifications page while Mentions is disabled therefore loses the mention email setting, and after the module is enabled again they get no mention emails (the bell still works) until they tick the box again. The same applies to the defaults under Manage > Settings > Alerts if an admin saves them while the module is disabled. Core gives a module no way to keep a setting through that save, so this is not fixed. If the module was disabled for a while, ask users to check that box on their Notifications page.

## License

AGPL-3.0-or-later, the same as FreeScout.
