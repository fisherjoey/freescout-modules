<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;

/**
 * Mention emails are on by default: give every existing user the
 * "mentioned in a note" email subscription. Users can turn it off on their
 * Notifications page.
 */
class SubscribeUsersToMentionEmails extends Migration
{
    const EVENT_MENTIONED = 140;
    const MEDIUM_EMAIL = 1;

    public function up()
    {
        $have = \DB::table('subscriptions')
            ->where('medium', self::MEDIUM_EMAIL)
            ->where('event', self::EVENT_MENTIONED)
            ->pluck('user_id')
            ->all();

        $rows = [];
        foreach (\DB::table('users')->whereNotIn('id', $have ?: [0])->pluck('id') as $user_id) {
            $rows[] = ['user_id' => $user_id, 'medium' => self::MEDIUM_EMAIL, 'event' => self::EVENT_MENTIONED];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            \DB::table('subscriptions')->insert($chunk);
        }
    }

    public function down()
    {
        \DB::table('subscriptions')->where('event', self::EVENT_MENTIONED)->delete();
    }
}
