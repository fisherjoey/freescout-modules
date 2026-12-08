<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Away and vacation: a date range per person with a delegate, and on each
 * file handed over, who it goes back to and which away record moved it.
 */
class ClientFilesAway extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('cf_away')) {
            Schema::create('cf_away', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('user_id')->index();
                $t->unsignedInteger('delegate_user_id')->index();
                $t->date('starts_on');
                $t->date('ends_on');
                $t->unsignedInteger('created_by_user_id')->nullable();
                // Set when the files were handed to the delegate.
                $t->dateTime('started_at')->nullable();
                // Set when the away period ended or was cleared; the row is kept as a record.
                $t->dateTime('ended_at')->nullable()->index();
                $t->timestamps();
            });
        }
        if (!Schema::hasColumn('cf_files', 'away_original_owner_id')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->unsignedInteger('away_original_owner_id')->nullable();
                $t->unsignedInteger('away_id')->nullable()->index();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('cf_files', 'away_original_owner_id')) {
            Schema::table('cf_files', function (Blueprint $t) {
                $t->dropIndex(['away_id']);
                $t->dropColumn(['away_original_owner_id', 'away_id']);
            });
        }
        Schema::dropIfExists('cf_away');
    }
}
