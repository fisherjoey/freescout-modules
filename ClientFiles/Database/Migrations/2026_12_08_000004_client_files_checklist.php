<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Document checklist per file, default items, and "waiting on client". */
class ClientFilesChecklist extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('cf_checklist_defaults')) {
            Schema::create('cf_checklist_defaults', function (Blueprint $t) {
                $t->increments('id');
                $t->string('name', 150);
                $t->unsignedInteger('position')->default(0);
                $t->timestamps();
            });
            $names = ['T4 slips', 'T5 / investment slips', 'Receipts', "Last year's return"];
            foreach ($names as $i => $name) {
                \DB::table('cf_checklist_defaults')->insert([
                    'name' => $name, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if (!Schema::hasTable('cf_file_items')) {
            Schema::create('cf_file_items', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('file_id')->index();
                $t->string('name', 150);
                $t->unsignedInteger('position')->default(0);
                // outstanding | received | not_needed
                $t->string('status', 20)->default('outstanding');
                $t->unsignedInteger('status_user_id')->nullable();
                $t->timestamp('status_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasColumn('cf_files', 'waiting_since')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->timestamp('waiting_since')->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('cf_files', 'waiting_since')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->dropColumn('waiting_since');
            });
        }
        Schema::dropIfExists('cf_file_items');
        Schema::dropIfExists('cf_checklist_defaults');
    }
}
