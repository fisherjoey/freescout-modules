<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\FileAlerts\Jobs;

use App\SendLog;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\FileAlerts\Mail\AlertMail;
use Modules\FileAlerts\Services\Bridge;
use Modules\FileAlerts\Services\Notifier;
use Modules\FileAlerts\Services\PoolAlerts;
use Modules\FileAlerts\Services\Settings;

/**
 * Sends one alert email to one staff member, the way core's notification
 * jobs do: on the "emails" queue, in the person's language, with a line in
 * core's send log. Everything is checked again when the job runs, because a
 * pool alert may wait out the quiet hours: if the file was taken or moved,
 * the person was disabled, or they turned the email off, nothing is sent.
 * Only staff accounts are ever addressed; customers never are.
 */
class SendAlertEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const POOL = 'pool';
    const DIGEST = 'digest';
    const WEEKLY = 'weekly';

    public $kind;
    public $user_id;
    public $payload;
    public $mailbox_id;

    public $timeout = 120;

    public function __construct($kind, $user_id, array $payload, $mailbox_id = null)
    {
        $this->kind = $kind;
        $this->user_id = (int) $user_id;
        $this->payload = $payload;
        $this->mailbox_id = $mailbox_id;
    }

    /** Whether the email should still go out now. */
    public function stillWanted($user)
    {
        if (!$user || !$user->isActive() || !$user->email) {
            return false;
        }
        if ($this->kind === self::POOL) {
            return Notifier::wantsEmail($user, Notifier::EVENT_POOL)
                && PoolAlerts::stillWaiting($this->payload['file_id'] ?? 0, $this->payload['stage_id'] ?? 0, $user);
        }
        if ($this->kind === self::DIGEST) {
            return !empty($this->payload['test']) || Notifier::wantsEmail($user, Notifier::EVENT_DIGEST);
        }
        if ($this->kind === self::WEEKLY) {
            return $user->isAdmin();
        }
        return false;
    }

    /**
     * A daily list may have waited (quiet hours, the daily limit). Drop the
     * files the person can no longer open, and the whole email if none are
     * left. The admin test is sent as it is. Null means "do not send".
     */
    public function scopedPayload($user)
    {
        $p = $this->payload;
        if ($this->kind !== self::DIGEST || !empty($p['test'])) {
            return $p;
        }
        $kept = [];
        foreach ($p['items'] ?? [] as $item) {
            if (Bridge::canAccess(Bridge::file($item['id'] ?? 0), $user)) {
                $kept[] = $item;
            }
        }
        $dropped = count($p['items'] ?? []) - count($kept);
        if (!$kept) {
            return null;
        }
        if ($dropped) {
            $p['items'] = $kept;
            $p['total'] = max(count($kept), (int) ($p['total'] ?? 0) - $dropped);
            $counts = ['late' => 0, 'due_soon' => 0, 'stuck' => 0];
            foreach ($kept as $i) {
                if (isset($counts[$i['primary'] ?? ''])) {
                    $counts[$i['primary']]++;
                }
            }
            $p['counts'] = $counts;
        }
        return $p;
    }

    public function handle()
    {
        $user = User::find($this->user_id);
        if (!$this->stillWanted($user)) {
            return;
        }
        $payload = $this->scopedPayload($user);
        if ($payload === null) {
            return;
        }
        // Always the sending mailbox's own outgoing settings, as core's
        // notification emails use; never FreeScout's system mail settings.
        $mailbox = $this->mailbox_id ? \App\Mailbox::find($this->mailbox_id) : null;
        if (!Settings::canSend($mailbox)) {
            \Log::warning('[FileAlerts] Alert email to user #' . $this->user_id . ' not sent: the sending mailbox has no outgoing email set up.');
            return;
        }
        \MailHelper::setMailDriver($mailbox, null, null);
        $from = ['address' => $mailbox->email, 'name' => $mailbox->name];
        app()->setLocale($user->getLocale());

        $exception = null;
        try {
            \Mail::to([['name' => $user->getFullName(), 'email' => $user->email]])
                ->send(new AlertMail($this->kind, $payload, $user, $from, \Modules\FileAlerts\Services\ReplyGuard::token($user->id), $mailbox->getEmailDomain()));
        } catch (\Exception $e) {
            $exception = $e;
            \Helper::logException($e, '[FileAlerts] email');
        }
        if ($exception) {
            $status = SendLog::STATUS_SEND_ERROR;
        } else {
            $status = in_array($user->email, (array) \Mail::failures()) ? SendLog::STATUS_SEND_ERROR : SendLog::STATUS_ACCEPTED;
        }
        SendLog::log(null, null, $user->email, SendLog::MAIL_TYPE_USER_NOTIFICATION, $status, null, $user->id,
            $exception ? $exception->getMessage() : null);
    }
}
