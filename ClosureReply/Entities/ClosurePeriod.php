<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Entities;

use Illuminate\Database\Eloquent\Model;

class ClosurePeriod extends Model
{
    protected $table = 'cr_closures';

    protected $fillable = ['mailbox_id', 'start_date', 'end_date', 'label'];

    protected $casts = [
        'mailbox_id' => 'integer',
    ];
}
