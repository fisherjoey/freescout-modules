<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Entities;

use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $table = 'cr_notices';

    public $timestamps = false;

    protected $fillable = ['mailbox_id', 'email', 'reopen_at', 'conversation_id', 'created_at'];

    protected $casts = [
        'mailbox_id' => 'integer',
        'conversation_id' => 'integer',
    ];
}
