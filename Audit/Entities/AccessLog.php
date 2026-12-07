<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Entities;

use Illuminate\Database\Eloquent\Model;

class AccessLog extends Model
{
    const ACTION_VIEW = 'view';
    const ACTION_EXPORT = 'export';

    protected $table = 'audit_access_log';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dates = ['created_at', 'last_seen_at'];
}
