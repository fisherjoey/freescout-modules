# FreeScout modules

Open-source modules for [FreeScout](https://freescout.net), the self-hosted help desk. They were written for a small tax practice that needed a shared inbox where each client's work passes from person to person, and they are useful to any team that hands conversations between people. Everything is licensed AGPL-3.0, the same as FreeScout, and was written from FreeScout's public hook API and source.

These are independent modules and are not affiliated with or endorsed by the FreeScout project.

| Module | What it does |
|---|---|
| [ClientFiles](ClientFiles) | Groups a customer's conversations into a client file with a stage, an owner, a due date, a document checklist (templates by return type) and a history. Stages can assign by named person, round robin, least loaded or a pool, and can prefer last year's preparer. Households let family members share a file, and an away setting hands a person's files to a colleague and back. A board shows every open file. |
| [Tags](Tags) | Free-form tags on conversations, shown in lists and usable as a search filter. Admins rename, recolour, merge and delete tags. |
| [SavedReplies](SavedReplies) | Reusable reply snippets, personal or shared per mailbox, inserted from the editor. Uses its own table and URLs so it does not collide with FreeScout's official Saved Replies module. |
| [Reports](Reports) | Conversation volume, response times, workload by person, busiest customers, client file stages, time spent in each stage, capacity by person and due dates, with CSV export. Every query is scoped to the mailboxes the viewer can open. |
| [Mentions](Mentions) | @mention a teammate in an internal note. They get FreeScout's own notification, in the bell and by email. |
| [TicketNumber](TicketNumber) | Per-mailbox ticket references shown next to the conversation number and in subjects. Optional subject matching for replies, off by default. |
| [Audit](Audit) | Access log of who opened which conversation, a retention report, and a guarded manual purge that never runs by itself. |
| [FileAlerts](FileAlerts) | Tells the people who could take a file when it lands in a pool stage, and sends a daily list of late, due soon and stuck files plus a weekly summary for admins. Needs ClientFiles. All email goes through a mailbox you choose, with a daily cap. |
| [ClosureReply](ClosureReply) | Closures and office hours per mailbox. New conversations that arrive while closed get one closed notice with the reopening date. |

Each module has its own README with the details, limits and install notes.

## Install

Copy the module's folder into `Modules/` in your FreeScout install, then either activate it in Manage > Modules or run:

```
php artisan module:enable <Name>
php artisan freescout:module-install <alias>
php artisan migrate --force
php artisan freescout:clear-cache
```

Do not copy the `Tests` folders to a production server.

## Tests

Every module has PHPUnit tests that run against a real FreeScout install and a separate database. The suite migrates that database fresh, so never point it at one with data you want. `harness/bootstrap.php` refuses to run unless it is connected to the test database.

```
export FREESCOUT_PATH=/path/to/freescout     # default /var/www/html
export FREESCOUT_TEST_DB=freescout_test      # default
cd ClientFiles && phpunit
```

Needs PHPUnit 9.6 and PHP 8.x. Tested on FreeScout 1.8.254, PHP 8.4 and MariaDB 11.8. PostgreSQL has not been tested.

## Security

These modules handle conversations that can hold sensitive client information. They were reviewed twice by independent reviewers and the findings were fixed before release, but you should still read the access rules in each README before relying on them. To report a vulnerability, use GitHub's private vulnerability reporting on this repository.

## License

AGPL-3.0. See [LICENSE](LICENSE).
