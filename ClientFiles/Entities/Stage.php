<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Entities;

use Illuminate\Database\Eloquent\Model;

class Stage extends Model
{
    const MODE_POOL = 'pool';
    const MODE_NAMED = 'named';
    const MODE_ROUND_ROBIN = 'round_robin';
    const MODE_LEAST_LOADED = 'least_loaded';

    public static $modes = [
        self::MODE_POOL => 'Pool',
        self::MODE_NAMED => 'Named person',
        self::MODE_ROUND_ROBIN => 'Round robin',
        self::MODE_LEAST_LOADED => 'Least loaded',
    ];

    protected $table = 'cf_stages';
    protected $fillable = ['name', 'position', 'owner_user_id', 'is_final', 'assign_mode', 'rr_last_user_id', 'prefer_previous_owner'];

    public static function ordered()
    {
        return self::orderBy('position')->orderBy('id')->get();
    }

    public static function first_stage()
    {
        return self::orderBy('position')->orderBy('id')->first();
    }

    /**
     * The effective mode. A row with an owner and no explicit rotation mode is
     * named, as it was before modes existed, so code that only sets
     * owner_user_id keeps working.
     */
    public function mode()
    {
        $mode = $this->assign_mode;
        if (!$mode || !isset(self::$modes[$mode])) {
            $mode = self::MODE_POOL;
        }
        if ($mode === self::MODE_POOL && $this->owner_user_id) {
            return self::MODE_NAMED;
        }
        if ($mode === self::MODE_NAMED && !$this->owner_user_id) {
            return self::MODE_POOL;
        }
        return $mode;
    }

    public function isRotation()
    {
        return in_array($this->mode(), [self::MODE_ROUND_ROBIN, self::MODE_LEAST_LOADED], true);
    }

    /** User ids in the stage's round robin / least loaded list, ascending. */
    public function userIds()
    {
        return \DB::table('cf_stage_users')->where('stage_id', $this->id)->orderBy('user_id')->pluck('user_id')->map(function ($id) {
            return (int) $id;
        })->all();
    }

    public function setUserIds(array $ids)
    {
        \DB::table('cf_stage_users')->where('stage_id', $this->id)->delete();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        foreach ($ids as $id) {
            \DB::table('cf_stage_users')->insert(['stage_id' => $this->id, 'user_id' => $id]);
        }
    }

    /** Short text for the board column header, e.g. "Round robin: Ann, Bo" or "Named person: Ann". Plain text, escape on output. */
    public function modeLabel()
    {
        $mode = $this->mode();
        if ($mode === self::MODE_POOL) {
            return __('Pool: anyone can take it');
        }
        $name = function ($id) {
            $u = \App\User::find($id);
            return $u ? $u->getFullName() : ('User #' . $id);
        };
        if ($mode === self::MODE_NAMED) {
            return __('Named person') . ': ' . $name($this->owner_user_id);
        }
        $names = array_map($name, $this->userIds());
        return __(self::$modes[$mode]) . ': ' . ($names ? implode(', ', $names) : __('nobody'));
    }
}
