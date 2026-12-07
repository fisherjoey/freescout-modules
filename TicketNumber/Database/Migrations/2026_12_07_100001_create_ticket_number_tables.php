<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTicketNumberTables extends Migration
{
    public function up()
    {
        // One row per mailbox that has a reference format.
        Schema::create('tn_mailbox_settings', function (Blueprint $t) {
            $t->unsignedInteger('mailbox_id')->primary();
            $t->string('format', 40)->nullable();
            // The next sequence number to issue. Only ever moves up.
            $t->unsignedInteger('next_number')->default(1);
            // Append the reference to customer email subjects.
            $t->boolean('customer_subject')->default(true);
            // Match customer replies by a [reference] in the subject when the
            // mail headers do not identify the conversation.
            $t->boolean('match_subject')->default(true);
            $t->timestamps();
        });

        // The reference issued to a conversation. Frozen at issue time, so later
        // format changes never rename an existing ticket.
        Schema::create('tn_references', function (Blueprint $t) {
            $t->unsignedInteger('conversation_id')->primary();
            // The mailbox that issued the number (a conversation may move later).
            $t->unsignedInteger('mailbox_id');
            $t->unsignedInteger('number');
            $t->string('reference', 64);
            $t->timestamp('created_at')->nullable();
            $t->unique(['mailbox_id', 'number']);
            $t->unique(['mailbox_id', 'reference']);
            $t->index('reference');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tn_references');
        Schema::dropIfExists('tn_mailbox_settings');
    }
}
