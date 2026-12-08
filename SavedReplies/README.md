# Saved Replies for FreeScout

A FreeScout module for reusable reply snippets. Staff save a reply once and insert it into the reply or note editor of any conversation.

## What it does

- A saved reply has a name and a body. The body is edited with the same editor FreeScout uses for mailbox signatures, so it allows the same formatting.
- A reply is either personal, visible only to the person who made it, or shared with a mailbox, visible to everyone who can access that mailbox.
- The reply and note editor in a conversation gets a speech-bubble button. It opens a dialog with your personal replies ("Your replies") and the shared replies of that conversation's mailbox ("Shared with this mailbox") on the left, and a preview of the chosen reply on the right. The preview is the reply exactly as it will be inserted, with the variables filled in for this conversation. Type to filter by name. Use the arrow keys to choose and Enter to insert, or click a reply and then Insert reply (double-click also inserts). Escape closes the dialog. The reply goes in at the cursor. If the list or a preview cannot load, the dialog says so and offers to try again.
- Manage > Saved Replies (`/sr/saved-replies`) lists your personal and shared replies in one table, with a Personal or Shared badge and the mailbox. A search box filters by name and text, and buttons show all, personal or shared replies. You can create, edit and delete the replies you are allowed to change; others show "View only". Delete asks for confirmation in a dialog. With no replies yet, the page shows a short explanation and a Create button. Plain users get the Manage menu for this link.
- The create and edit form has an "Insert variable" menu with plain names (Client, You, Mailbox, Conversation) that puts the variable at the cursor, a line under "Visible to" that says in plain words who can see and change the reply, and a live preview. The preview fills in a sample client (Alex Martin), your own details and the chosen mailbox, and marks variables it does not know. It only shows text and simple formatting; the saved body is still cleaned on the server as before.
- FreeScout's own variables work in the body, the ones core fills in for mailbox signatures: `{%customer.fullName%}`, `{%customer.firstName%}`, `{%customer.lastName%}`, `{%customer.email%}`, `{%customer.company%}`, `{%user.fullName%}`, `{%user.firstName%}`, `{%user.lastName%}`, `{%user.email%}`, `{%user.phone%}`, `{%user.jobTitle%}`, `{%user.photoUrl%}`, `{%mailbox.name%}`, `{%mailbox.email%}`, `{%mailbox.fromName%}`, `{%conversation.number%}`, `{%subject%}`, and the `,fallback=` form. They are filled in when the reply is inserted, using the current conversation and the signed-in user. Variables added by other modules through the `mail_vars.replace` filter also work. Unknown variables are left as typed so you can see and fix them before sending.

## Permissions

- Personal replies: only the owner sees, edits and deletes them. Admins do not see other people's personal replies. Every user can create personal replies.
- Shared replies are visible to, and can be inserted by, admins and every user with access to the mailbox. Users never see shared replies of mailboxes they cannot access.
- Creating, editing and deleting shared replies follows FreeScout's own permission "Users are allowed to edit/delete saved replies". Admins can always do it. Other users can do it only for mailboxes they have access to, and only when that permission is on for them: either for everyone under Manage > Settings > General, or for one user under Manage > Users > (user) > Permissions, where a per-user setting overrides the general one. FreeScout has no separate permission for creating saved replies, so the same permission also controls creating a shared reply and turning a personal reply into a shared one. The permission is off by default, so until an admin turns it on, only admins can change shared replies.
- Users without the permission see shared replies in the list without Edit and Delete buttons. Opening the edit page of such a reply, or posting a change to it, answers 403.
- Removing a user from a mailbox removes their access to its shared replies.
- Deleting a user deletes their personal replies. Deleting a mailbox deletes its shared replies.

## Security

- The module's styles are printed once per page in core's `layout.head` hook, with the page's CSP nonce, for signed-in users only. The editor script still runs inside core's own nonce'd script block.

- Bodies are cleaned on save the way core cleans mailbox auto-replies and signatures: HTML Purifier with core's whitelist, then core's dangerous-tag strip. Scripts, event handlers, `javascript:` links, iframes, forms and inputs are removed.
- Variable values (a customer's name, for example) are HTML-escaped when inserted, the same as in signatures.
- Names and previews are escaped everywhere they are shown. The editor list builds its items as text, not HTML.
- Every change is a POST with a CSRF token. Edit and delete answer 404 for replies you cannot see, and 403 for shared replies you can see but not change.
- Malformed request parameters, such as `name[]=x` or `?mailbox_id[]=1`, are treated as missing. They give a validation error or a 403, never a server error, and are never read as an id.

## Install

1. Copy this folder to `Modules/SavedReplies` in your FreeScout install.
2. Activate it in Manage > Modules, or run `php artisan module:enable SavedReplies` and then `php artisan freescout:module-install savedreplies`. The second command runs the migration and clears the cache.

Tested on FreeScout 1.8 with PHP 8.4.

## Names, and FreeScout's official Saved Replies module

FreeScout sells an official Saved Replies module. This module keeps its data and internal names apart from that one:

- Database table `sr_replies` (the official module uses `saved_replies`). The migration class is `CreateSrRepliesTable`.
- URLs under `/sr/saved-replies`, route names `sr_replies.*`, view namespace `sr_replies::`, config key `sr_replies`, and the editor toolbar button `sr_replies`.

The module folder, PHP namespace (`Modules\SavedReplies`) and alias (`savedreplies`) are still the plain names. Two modules with the same folder and namespace can't be installed side by side, so don't install both on one site. The separate table means that a database which once had the official module, or still has its table, doesn't conflict with this one.

Upgrading from 0.1.0: version 0.1.0 created the table `saved_replies`. Before you run 0.1.1, rename it and its migration record by hand:

```
RENAME TABLE saved_replies TO sr_replies;
UPDATE migrations SET migration = '2026_12_07_100001_create_sr_replies_table'
 WHERE migration = '2026_12_07_100001_create_saved_replies_table';
```

Then run `php artisan freescout:clear-cache`. Only do this if the `saved_replies` table came from this module (its columns are `id, name, body, user_id, mailbox_id, created_at, updated_at`). The official module's table has a `text` column instead of `body`.

## Configuration

`Config/config.php` sets the longest name (150 characters) and body (65000 characters) accepted. They are read under the config key `sr_replies`. There are no settings in the UI.

## Limits

- On a new conversation that has not been saved as a draft yet, only mailbox and user variables are filled in. Customer variables are left as typed.
- No folders, tags or sort order for replies. The list is sorted by name.
- No attachments in saved replies. Images can be included by URL.
- A shared reply moved to "Only me" becomes the personal reply of whoever moved it.

## Tests

Run from this folder with the monorepo harness (see the top-level README). The suite migrates its own database fresh.

```
FREESCOUT_TEST_DB=freescout_test_savedreplies phpunit
```

## License

AGPL-3.0, the same as FreeScout.
