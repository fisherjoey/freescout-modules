<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The table is called sr_replies, not saved_replies: FreeScout's official
 * Saved Replies module uses saved_replies, and both must be able to exist in
 * one database.
 */
class CreateSrRepliesTable extends Migration
{
    public function up()
    {
        Schema::create('sr_replies', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 150);
            $t->longText('body');
            // Creator. For a personal reply (mailbox_id NULL) this is also the only user who sees it.
            $t->unsignedInteger('user_id')->index();
            // NULL = personal reply. Otherwise shared with everyone who can access the mailbox.
            $t->unsignedInteger('mailbox_id')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sr_replies');
    }
}
