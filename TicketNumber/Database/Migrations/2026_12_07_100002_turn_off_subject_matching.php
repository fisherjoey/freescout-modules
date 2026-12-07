<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;

/**
 * Version 0.1.0 turned subject matching on by default, and its settings page
 * ticked the box for every mailbox, so no admin ever chose it. It is unsafe
 * enough that an admin must now opt in per mailbox: switch it off for every
 * existing mailbox and make off the column default.
 */
class TurnOffSubjectMatching extends Migration
{
    public function up()
    {
        $this->setDefault(false);
        $this->disableExisting();
    }

    public function down()
    {
        // Only the column default goes back. Mailboxes stay off.
        $this->setDefault(true);
    }

    public function disableExisting()
    {
        \DB::table('tn_mailbox_settings')->update(['match_subject' => false]);
    }

    protected function setDefault($on)
    {
        $table = \DB::getTablePrefix() . 'tn_mailbox_settings';
        $driver = \DB::connection()->getDriverName();
        if ($driver === 'mysql') {
            \DB::statement('ALTER TABLE `' . $table . '` ALTER COLUMN `match_subject` SET DEFAULT ' . ($on ? '1' : '0'));
        } elseif ($driver === 'pgsql') {
            \DB::statement('ALTER TABLE "' . $table . '" ALTER COLUMN "match_subject" SET DEFAULT ' . ($on ? 'true' : 'false'));
        }
    }
}
