<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Modules\ClientFiles\Entities\ClientFile;

/**
 * cf_stage_history: one row per time a file is in a stage. A row opens
 * (left_at NULL) when the file opens or enters a stage, and closes when the
 * file moves on. Going back to an earlier stage opens a new row, so every
 * visit is kept. The final stage's row stays open until the file is moved
 * out of it again.
 */
class StageHistory
{
    /**
     * The file has just entered $stage_id: close its open row, if any, and
     * open a new one. $owner_id is who owned the file while it was in the
     * stage it is leaving (stored on the closed row).
     */
    public static function enter(ClientFile $file, $stage_id, $user = null, $owner_id = null, $at = null)
    {
        $at = $at ?: now();
        self::close($file, $owner_id, $at);
        \DB::table('cf_stage_history')->insert([
            'file_id' => $file->id,
            'stage_id' => (int) $stage_id,
            'user_id' => $user ? $user->id : null,
            'entered_at' => $at,
            'left_at' => null,
        ]);
    }

    /** Close the file's open row(s). */
    public static function close(ClientFile $file, $owner_id = null, $at = null)
    {
        $data = ['left_at' => $at ?: now()];
        if (self::hasOwnerColumn()) {
            $data['owner_user_id'] = $owner_id ? (int) $owner_id : null;
        }
        \DB::table('cf_stage_history')->where('file_id', $file->id)->whereNull('left_at')->update($data);
    }

    /** Every row of the file, oldest first. */
    public static function rows(ClientFile $file)
    {
        return \DB::table('cf_stage_history')->where('file_id', $file->id)->orderBy('entered_at')->orderBy('id')->get();
    }

    protected static $ownerColumn = null;

    public static function hasOwnerColumn()
    {
        if (self::$ownerColumn === null) {
            self::$ownerColumn = \Schema::hasColumn('cf_stage_history', 'owner_user_id');
        }
        return self::$ownerColumn;
    }
}
