<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Entities;

use Illuminate\Database\Eloquent\Model;

class Reference extends Model
{
    protected $table = 'tn_references';
    protected $primaryKey = 'conversation_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = [
        'conversation_id' => 'integer',
        'mailbox_id' => 'integer',
        'number' => 'integer',
    ];
}
