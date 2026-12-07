<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateClosureReplyTables extends Migration
{
    public function up()
    {
        // One row per mailbox that has been configured.
        Schema::create('cr_settings', function (Blueprint $t) {
            $t->unsignedInteger('mailbox_id')->primary();
            $t->boolean('enabled')->default(false);
            // Weekly office hours are only applied when this is on.
            $t->boolean('hours_enabled')->default(false);
            // JSON: {"1": ["10:00", "16:00"], "6": null, ...}, ISO weekday keys.
            $t->text('hours')->nullable();
            $t->string('subject', 128)->nullable();
            $t->text('body')->nullable();
            $t->timestamps();
        });

        // Closures: whole local days, end date inclusive.
        Schema::create('cr_closures', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('mailbox_id');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('label', 100)->nullable();
            $t->timestamps();
            $t->index('mailbox_id');
        });

        // One row per closed notice sent. The unique key is the dedupe: one
        // notice per customer address per closed window, the window being
        // identified by the moment the mailbox reopens.
        Schema::create('cr_notices', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('mailbox_id');
            $t->string('email', 191);
            // UTC, stored as a plain DATETIME so no connection time zone shifts it.
            $t->dateTime('reopen_at');
            $t->unsignedInteger('conversation_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['mailbox_id', 'email', 'reopen_at'], 'cr_notices_window_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('cr_notices');
        Schema::dropIfExists('cr_closures');
        Schema::dropIfExists('cr_settings');
    }
}
