<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Due dates per file, and the stage history: one row per time a file is in a
 * stage. Existing files get one history row for the stage they are in now.
 */
class ClientFilesDueDates extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('cf_files', 'due_date')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->date('due_date')->nullable()->index();
            });
        }

        if (!Schema::hasTable('cf_stage_history')) {
            Schema::create('cf_stage_history', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('file_id')->index();
                $t->unsignedInteger('stage_id')->index();
                // Who moved the file into the stage; NULL when it happened automatically.
                $t->unsignedInteger('user_id')->nullable();
                $t->dateTime('entered_at')->index();
                $t->dateTime('left_at')->nullable();
            });
        }

        self::backfillHistory();
    }

    /**
     * One open row per file that has no history yet, for the stage it is in,
     * entered when the file last changed stage (or opened). Running it again
     * adds nothing.
     */
    public static function backfillHistory()
    {
        \DB::table('cf_files')->orderBy('id')->select('id', 'stage_id', 'stage_changed_at', 'created_at')
            ->chunk(500, function ($files) {
                $have = \DB::table('cf_stage_history')->whereIn('file_id', $files->pluck('id')->all())
                    ->pluck('file_id')->flip();
                $rows = [];
                foreach ($files as $f) {
                    if (isset($have[$f->id])) {
                        continue;
                    }
                    $rows[] = [
                        'file_id' => $f->id,
                        'stage_id' => $f->stage_id,
                        'user_id' => null,
                        'entered_at' => $f->stage_changed_at ?: ($f->created_at ?: now()),
                        'left_at' => null,
                    ];
                }
                if ($rows) {
                    \DB::table('cf_stage_history')->insert($rows);
                }
            });
    }

    public function down()
    {
        Schema::dropIfExists('cf_stage_history');
        if (Schema::hasColumn('cf_files', 'due_date')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->dropIndex(['due_date']);
                $t->dropColumn('due_date');
            });
        }
    }
}
