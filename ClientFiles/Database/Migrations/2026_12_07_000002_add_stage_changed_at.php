<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddStageChangedAt extends Migration
{
    /** Adds the column only if missing, so up() can run again safely. */
    public function up()
    {
        if (Schema::hasColumn('cf_files', 'stage_changed_at')) {
            return;
        }
        Schema::table('cf_files', function (Blueprint $t) {
            $t->timestamp('stage_changed_at')->nullable()->after('closed_at');
        });
        \DB::table('cf_files')->whereNull('stage_changed_at')->update(['stage_changed_at' => \DB::raw('created_at')]);
    }

    public function down()
    {
        Schema::table('cf_files', function (Blueprint $t) {
            $t->dropColumn('stage_changed_at');
        });
    }
}
