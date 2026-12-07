<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Entities;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'cr_settings';
    protected $primaryKey = 'mailbox_id';
    public $incrementing = false;

    protected $fillable = ['mailbox_id', 'enabled', 'hours_enabled', 'hours', 'subject', 'body'];

    protected $casts = [
        'mailbox_id' => 'integer',
        'enabled' => 'boolean',
        'hours_enabled' => 'boolean',
    ];

    /** Stored hours as an array keyed by ISO weekday (1 = Monday). */
    public function hoursArray()
    {
        $h = json_decode((string) $this->hours, true);
        return is_array($h) ? $h : [];
    }
}
