<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateTagsTables extends Migration
{
    public function up()
    {
        Schema::create('tg_tags', function (Blueprint $t) {
            $t->increments('id');
            // Display name, as typed (trimmed, at most 50 characters).
            $t->string('name', 50);
            // Lower-cased name. Unique, so names are unique ignoring case
            // whatever the database collation is. On MySQL the column is
            // binary-collated so that "cafe" and "café" stay different tags.
            $key = $t->string('name_key', 100)->unique();
            if (\DB::connection()->getDriverName() === 'mysql') {
                $key->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            // Key from the fixed palette in Tag::$colors, or NULL for the default grey.
            $t->string('color', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('tg_conversation_tag', function (Blueprint $t) {
            $t->unsignedInteger('conversation_id');
            $t->unsignedInteger('tag_id')->index();
            $t->unsignedInteger('user_id')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->primary(['conversation_id', 'tag_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('tg_conversation_tag');
        Schema::dropIfExists('tg_tags');
    }
}
