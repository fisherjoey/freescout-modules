<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Same preparer as last year": a per-stage switch, and the owner a file had
 * while it was in each stage (stored on its stage history row when the file
 * leaves the stage).
 */
class ClientFilesPreferredPreparer extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('cf_stages', 'prefer_previous_owner')) {
            Schema::table('cf_stages', function (Blueprint $t) {
                $t->boolean('prefer_previous_owner')->default(false);
            });
        }
        if (Schema::hasTable('cf_stage_history') && !Schema::hasColumn('cf_stage_history', 'owner_user_id')) {
            Schema::table('cf_stage_history', function (Blueprint $t) {
                // Who owned the file when it left this stage. NULL while the row is open or when nobody owned it.
                $t->unsignedInteger('owner_user_id')->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('cf_stage_history') && Schema::hasColumn('cf_stage_history', 'owner_user_id')) {
            Schema::table('cf_stage_history', function (Blueprint $t) {
                $t->dropColumn('owner_user_id');
            });
        }
        if (Schema::hasColumn('cf_stages', 'prefer_previous_owner')) {
            Schema::table('cf_stages', function (Blueprint $t) {
                $t->dropColumn('prefer_previous_owner');
            });
        }
    }
}
