# Tags for FreeScout

A FreeScout module for putting free-form tags on conversations. Staff tag a conversation from the conversation page, see the tags in every conversation list, and search by tag. Admins rename, recolour, merge and delete tags.

## What it does

- Under the subject of each conversation there is a row of tag chips and an "Add tag" box. Click the box to list the tags you are allowed to see (see Permissions), or type to narrow the list. Use the arrow keys and Enter, or click, to add one. If the name is new, the last row offers to create it, and Enter on a name nobody has used yet creates it too. Escape closes the list. The list is built by the module, so it looks and works the same in every browser.
- Clicking a chip's name lists every conversation with that tag. The × button on a chip removes the tag. From the keyboard, Backspace in the empty box moves to the last chip's × button, Backspace or Delete there removes that tag, and the left and right arrow keys move between chips.
- Adding and removing happen without reloading the page, so a reply you are writing stays as it is. The history line for the change appears the next time the conversation is opened.
- When a conversation gets close to the limit, a counter shows how many tags it has. At the limit the box is replaced by a message that says to remove a tag first.
- Tags are shared by all mailboxes. Names are unique ignoring case, so "Urgent" and "urgent" are the same tag. The module keeps the first spelling until an admin renames it.
- Each tag can have a colour from a fixed palette (red, orange, yellow, green, teal, blue, purple, pink), or the default grey. Chips are drawn with a light background and dark text of that colour, so the text stays readable (WCAG AA contrast). The JSON endpoints still return the tag's main colour as before.
- Conversation lists (folders, search results, customer profiles) show the tags in front of the subject. The module loads the tags for a whole page in one query.
- Search has a "tag" filter with the same kind of list as the "Add tag" box. It combines with FreeScout's other filters and the search text. Search results only include conversations in mailboxes the user can see, because the module adds to FreeScout's own search query.
- Adding or removing a tag adds a line to the conversation history, like the ones for status and assignee changes ("Ann added the tag Missing T4").
- Admins get Manage > Tags. It lists every tag with the number of conversations. Rename edits the name in place (Escape cancels). The colour button opens a palette of named colours. Merge opens a dialog in two steps: first choose the tag to merge into, then confirm a summary that says how many conversations move and that the first tag is deleted. Delete opens a dialog that says how many conversations lose the tag. Merging moves every conversation from one tag to the other and deletes the first. If you rename a tag to a name another tag already has, the module refuses; merge the two tags instead.
- The module's styles are printed once per page in core's `layout.head` hook, with the page's CSP nonce, for signed-in users only. Every inline script carries the nonce too.
- When FreeScout merges two conversations, the surviving one gets the other's tags. When a conversation is deleted for good, its tags are removed from it.

## Permissions

- Anyone who can open a conversation can tag and untag it. Other requests get a 403.
- The manage page and its actions are for admins only. Only admins see how many conversations carry each tag.
- Tag names can contain client names, so a user sees a tag name only if they can see a conversation that carries it:
  - Admins see every tag in suggestions and in the search filter list, including tags that are on no conversation.
  - Other users see a tag there only while it is on at least one conversation they could open: one in a mailbox they have access to, not archived. If the user has the "User can see only assigned conversations" permission, the conversation must also be assigned to them or created by them, which is the same rule FreeScout uses for opening it.
  - A user with no mailboxes sees no tag names at all.
- Anyone who can open a conversation can type any name into its "Add tag" box. A new name creates the tag. A name that already exists, perhaps only in a mailbox the user cannot see, attaches that existing tag, because names are unique across all mailboxes. Both cases get the same status, the same response fields and the same history line. Once attached, the tag is on a conversation the user can see, so it appears in their suggestions from then on.
- Removing a tag answers the same way whether or not the tag id exists, so ids cannot be probed.

Limits of this scheme:

- After attaching a name that already existed, the chip shows the stored spelling, colour and id of that tag. Someone who types an existing name exactly can tell from the chip that the name was already in use somewhere, but learns nothing beyond the name they typed. Closing this gap would need separate tags per mailbox, which this module does not have.
- The "only assigned conversations" rule uses the conversation's assignee and creator. A module that changes who counts as an assignee (through core's `conversation.is_user_assignee` filter) is not taken into account in suggestions.

## Limits

- The module trims tag names, collapses runs of spaces and strips control characters. A name cannot be empty and can be at most 50 characters.
- A conversation can have at most 20 tags. The check and the insert run in one transaction that locks the conversation row, so two people adding tags at the same moment cannot go over the limit. Adding a tag the conversation already has, including two people adding the same tag at once, is not an error and leaves one history line.
- Search filters by one tag at a time.
- Tags are not shown in the customer search tab and do not filter customers.
- Merging two conversations keeps the 20-tag limit, so the merged conversation drops any tags beyond it.
- On MySQL the lower-cased name is stored with a binary collation, so "cafe" and "café" are different tags. On PostgreSQL the database default applies.

## Install

1. Copy this folder to `Modules/Tags` in your FreeScout install.
2. Run `php artisan module:enable Tags`, then `php artisan migrate --force` and `php artisan freescout:clear-cache`.

The module creates two tables, `tg_tags` and `tg_conversation_tag`. Tested on FreeScout 1.8 with PHP 8.4 and MySQL.

## Tests

The tests use the shared harness in `../harness` and need their own database, which they wipe and migrate on every run:

```
FREESCOUT_TEST_DB=freescout_test_tags phpunit
```

Run it from this folder inside the FreeScout container.

## License

AGPL-3.0, the same as FreeScout.
