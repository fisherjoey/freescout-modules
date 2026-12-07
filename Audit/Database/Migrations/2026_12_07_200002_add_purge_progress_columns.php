<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purge rows are now written before anything is deleted (outcome "running")
 * and updated after each batch, so a run that dies halfway still leaves a
 * record. These columns hold that progress. Safe to run again: each column
 * is added only when missing, and down() drops only the columns it added.
 */
class AddPurgeProgressColumns extends Migration
{
    private function columns()
    {
        return [
            'fingerprint' => function (Blueprint $t) {
                $t->string('fingerprint', 64)->nullable();
            },
            'skipped_count' => function (Blueprint $t) {
                $t->unsignedInteger('skipped_count')->default(0);
            },
            'skipped_ids' => function (Blueprint $t) {
                $t->text('skipped_ids')->nullable();
            },
            'log_rows_removed' => function (Blueprint $t) {
                $t->unsignedInteger('log_rows_removed')->nullable();
            },
            'error' => function (Blueprint $t) {
                $t->string('error', 191)->nullable();
            },
            'updated_at' => function (Blueprint $t) {
                $t->timestamp('updated_at')->nullable();
            },
            'finished_at' => function (Blueprint $t) {
                $t->timestamp('finished_at')->nullable();
            },
        ];
    }

    public function up()
    {
        foreach ($this->columns() as $name => $add) {
            if (!Schema::hasColumn('audit_purges', $name)) {
                Schema::table('audit_purges', $add);
            }
        }
    }

    public function down()
    {
        foreach (array_keys($this->columns()) as $name) {
            if (Schema::hasColumn('audit_purges', $name)) {
                Schema::table('audit_purges', function (Blueprint $t) use ($name) {
                    $t->dropColumn($name);
                });
            }
        }
    }
}
