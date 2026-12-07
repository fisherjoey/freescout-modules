<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

use Carbon\Carbon;
use Modules\Audit\Entities\AccessLog;

class AccessLogger
{
    /**
     * Record that $user opened $conversation. A repeat view within the dedupe
     * window of the same user's last view of it updates that row instead of
     * adding one.
     */
    public static function recordView($conversation, $user, $ip = null)
    {
        if (!$conversation || !$user || !$conversation->id) {
            return null;
        }
        $now = Clock::now();
        $since = $now->copy()->subMinutes((int) config('audit.view_dedupe_minutes', 10));

        $row = AccessLog::where('user_id', $user->id)
            ->where('conversation_id', $conversation->id)
            ->where('action', AccessLog::ACTION_VIEW)
            ->where('last_seen_at', '>=', $since)
            ->orderBy('last_seen_at', 'desc')
            ->first();

        if ($row) {
            AccessLog::where('id', $row->id)->update([
                'last_seen_at' => $now,
                'view_count' => \DB::raw('view_count + 1'),
            ]);
            return $row->fresh();
        }

        return AccessLog::create([
            'action' => AccessLog::ACTION_VIEW,
            'user_id' => $user->id,
            'user_name' => self::name($user),
            'conversation_id' => $conversation->id,
            'conversation_number' => $conversation->number,
            'mailbox_id' => $conversation->mailbox_id,
            'customer_email' => self::email($conversation->customer_email),
            'view_count' => 1,
            'ip' => $ip,
            'created_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    /** Record a CSV export: what was exported and how many rows it held. */
    public static function recordExport($user, $what, $rows, $ip = null)
    {
        $now = Clock::now();
        return AccessLog::create([
            'action' => AccessLog::ACTION_EXPORT,
            'user_id' => $user ? $user->id : null,
            'user_name' => $user ? self::name($user) : '',
            'detail' => mb_substr($what . ' (' . (int) $rows . ' rows)', 0, 191),
            'view_count' => 1,
            'ip' => $ip,
            'created_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    /** Delete rows last touched before the retention window. Returns rows deleted. */
    public static function prune()
    {
        $cutoff = Clock::now()->subDays(Settings::logRetentionDays());
        $total = 0;
        do {
            $ids = AccessLog::where('last_seen_at', '<', $cutoff)->orderBy('id')->limit(1000)->pluck('id')->all();
            if ($ids) {
                $total += AccessLog::whereIn('id', $ids)->delete();
            }
        } while (count($ids) === 1000);
        return $total;
    }

    /**
     * Normalise filters from request input. Unknown or malformed values are
     * dropped rather than guessed.
     */
    public static function filters(array $in)
    {
        // Every value must be a plain string: "?user[]=1" and the like are
        // dropped, never cast.
        $str = function ($k) use ($in) {
            return (isset($in[$k]) && is_string($in[$k])) ? trim($in[$k]) : '';
        };
        $f = [];
        if ($str('user') !== '' && ctype_digit($str('user'))) {
            $f['user'] = (int) $str('user');
        }
        foreach (['from', 'to'] as $k) {
            $v = $str($k);
            if ($v !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                try {
                    $d = Carbon::createFromFormat('Y-m-d', $v);
                    if ($d->format('Y-m-d') === $v) {
                        $f[$k] = $v;
                    }
                } catch (\Exception $e) {
                    // ignored
                }
            }
        }
        $number = ltrim($str('number'), '#');
        if ($number !== '' && ctype_digit($number)) {
            $f['number'] = (int) $number;
        }
        if ($str('customer') !== '') {
            $f['customer'] = self::email($str('customer'));
        }
        if (in_array($str('action'), [AccessLog::ACTION_VIEW, AccessLog::ACTION_EXPORT], true)) {
            $f['action'] = $str('action');
        }
        return $f;
    }

    public static function query(array $f)
    {
        $q = AccessLog::query();
        if (isset($f['user'])) {
            $q->where('user_id', $f['user']);
        }
        if (isset($f['from'])) {
            $q->where('created_at', '>=', $f['from'] . ' 00:00:00');
        }
        if (isset($f['to'])) {
            $q->where('created_at', '<=', $f['to'] . ' 23:59:59');
        }
        if (isset($f['number'])) {
            $q->where('conversation_number', $f['number']);
        }
        if (isset($f['customer'])) {
            $q->where('customer_email', $f['customer']);
        }
        if (isset($f['action'])) {
            $q->where('action', $f['action']);
        }
        return $q->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }

    public static function csvHeader()
    {
        return ['Action', 'User', 'User ID', 'Conversation number', 'Conversation ID', 'Customer email', 'Detail', 'First seen (server time)', 'Last seen (server time)', 'Views', 'IP'];
    }

    public static function csvRow(AccessLog $r)
    {
        return [
            $r->action,
            $r->user_name,
            $r->user_id !== null ? (int) $r->user_id : null,
            $r->conversation_number !== null ? (int) $r->conversation_number : null,
            $r->conversation_id !== null ? (int) $r->conversation_id : null,
            $r->customer_email,
            $r->detail,
            $r->created_at ? $r->created_at->format('Y-m-d H:i:s') : null,
            $r->last_seen_at ? $r->last_seen_at->format('Y-m-d H:i:s') : null,
            (int) $r->view_count,
            $r->ip,
        ];
    }

    private static function name($user)
    {
        return mb_substr(trim($user->getFullName()) ?: (string) $user->email, 0, 191);
    }

    private static function email($email)
    {
        $email = trim(mb_strtolower((string) $email));
        return $email === '' ? null : mb_substr($email, 0, 191);
    }
}
