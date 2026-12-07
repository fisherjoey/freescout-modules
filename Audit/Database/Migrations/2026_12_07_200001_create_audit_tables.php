<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAuditTables extends Migration
{
    public function up()
    {
        // Who looked at which conversation, and who exported what. Ids and names
        // as they were at the time; never conversation content.
        Schema::create('audit_access_log', function (Blueprint $t) {
            $t->increments('id');
            $t->string('action', 20);
            $t->unsignedInteger('user_id')->nullable();
            $t->string('user_name', 191)->default('');
            $t->unsignedInteger('conversation_id')->nullable();
            $t->unsignedInteger('conversation_number')->nullable();
            $t->unsignedInteger('mailbox_id')->nullable();
            $t->string('customer_email', 191)->nullable();
            $t->string('detail', 191)->nullable();
            $t->unsignedInteger('view_count')->default(1);
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();

            // Dedupe lookup: this user, this conversation, most recent view.
            $t->index(['user_id', 'conversation_id', 'action', 'last_seen_at'], 'audit_log_dedupe');
            // Browsing newest first, and date range filters.
            $t->index('created_at', 'audit_log_created');
            $t->index(['conversation_number', 'created_at'], 'audit_log_number');
            $t->index(['customer_email', 'created_at'], 'audit_log_customer');
            // Pruning.
            $t->index('last_seen_at', 'audit_log_last_seen');
        });

        // One row per purge run. Append-only: the app never updates or deletes these.
        Schema::create('audit_purges', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('user_id')->nullable();
            $t->string('user_name', 191)->default('');
            $t->unsignedInteger('years');
            $t->timestamp('cutoff_at')->nullable();
            $t->unsignedInteger('requested_count');
            $t->unsignedInteger('purged_count');
            $t->string('outcome', 20);
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index('created_at', 'audit_purges_created');
        });
    }

    public function down()
    {
        Schema::dropIfExists('audit_purges');
        Schema::dropIfExists('audit_access_log');
    }
}
