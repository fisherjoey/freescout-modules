<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alert emails per sending mailbox per day, for the daily cap. Created only
 * when missing, so up() can run again safely.
 */
class CreateFileAlertsMailCounts extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('fa_mail_counts')) {
            Schema::create('fa_mail_counts', function (Blueprint $t) {
                $t->unsignedInteger('mailbox_id');
                $t->date('day');
                $t->unsignedInteger('sent')->default(0);
                $t->primary(['mailbox_id', 'day']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('fa_mail_counts');
    }
}
