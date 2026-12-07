<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Entities;

use Illuminate\Database\Eloquent\Model;

class MailboxSetting extends Model
{
    protected $table = 'tn_mailbox_settings';
    protected $primaryKey = 'mailbox_id';
    public $incrementing = false;
    protected $guarded = [];
    protected $casts = [
        'mailbox_id' => 'integer',
        'next_number' => 'integer',
        'customer_subject' => 'boolean',
        'match_subject' => 'boolean',
    ];

    public function isActive()
    {
        return (string) $this->format !== '';
    }
}
