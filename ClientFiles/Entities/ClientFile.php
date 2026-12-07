<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Entities;

use Illuminate\Database\Eloquent\Model;

class ClientFile extends Model
{
    protected $table = 'cf_files';
    protected $fillable = ['customer_id', 'label', 'stage_id', 'owner_user_id', 'closed_at', 'stage_changed_at', 'waiting_since'];
    protected $dates = ['closed_at', 'stage_changed_at', 'waiting_since'];

    const MAX_LABEL = 150;

    /** A label as stored: trimmed and at most MAX_LABEL characters. Anything but a string gives ''. */
    public static function cleanLabel($label)
    {
        if (!is_string($label)) {
            return '';
        }
        return trim(mb_substr(trim($label), 0, self::MAX_LABEL));
    }

    public function daysInStage()
    {
        $since = $this->stage_changed_at ?: $this->created_at;
        return $since ? (int) $since->diffInDays(now()) : 0;
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    public function customer()
    {
        return $this->belongsTo(\App\Customer::class, 'customer_id');
    }

    public function owner()
    {
        return $this->belongsTo(\App\User::class, 'owner_user_id');
    }

    /**
     * Ids of the file's conversations that still exist. Link rows left behind by
     * a conversation deleted outside core's hooks are ignored.
     */
    public function conversationIds()
    {
        return \DB::table('cf_file_conversations as fc')
            ->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
            ->where('fc.file_id', $this->id)->orderBy('fc.conversation_id')->pluck('fc.conversation_id');
    }

    /** The newest existing conversation id of each file: [file_id => conversation_id]. */
    public static function newestConversationIds(array $file_ids)
    {
        if (!$file_ids) {
            return collect();
        }
        return \DB::table('cf_file_conversations as fc')
            ->join('conversations as c', 'c.id', '=', 'fc.conversation_id')
            ->whereIn('fc.file_id', $file_ids)->groupBy('fc.file_id')
            ->select('fc.file_id', \DB::raw('max(fc.conversation_id) as cid'))->pluck('cid', 'file_id');
    }

    /** Existing conversations per file: [file_id => count]. */
    public static function conversationCounts(?array $file_ids = null)
    {
        $q = \DB::table('cf_file_conversations as fc')
            ->join('conversations as c', 'c.id', '=', 'fc.conversation_id');
        if ($file_ids !== null) {
            $q->whereIn('fc.file_id', $file_ids ?: [0]);
        }
        return $q->groupBy('fc.file_id')->select('fc.file_id', \DB::raw('count(*) as n'))->pluck('n', 'file_id');
    }

    public function daysWaiting()
    {
        return $this->waiting_since ? (int) $this->waiting_since->diffInDays(now()) : null;
    }

    public function events()
    {
        return \DB::table('cf_events')->where('file_id', $this->id)->orderBy('id', 'desc')->limit(20)->get();
    }

    public static function fileFor($conversation_id)
    {
        $fid = \DB::table('cf_file_conversations')->where('conversation_id', $conversation_id)->value('file_id');
        return $fid ? self::find($fid) : null;
    }
}
