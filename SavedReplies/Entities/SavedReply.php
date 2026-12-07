<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Entities;

use App\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A reusable reply snippet.
 *
 * Personal (mailbox_id NULL): only its creator sees, edits and deletes it.
 * Shared (mailbox_id set): every user who can access the mailbox sees and
 * uses it. Admins can create, edit and delete shared replies; other users
 * only when core's permission "Users are allowed to edit/delete saved
 * replies" (Manage > Users > Permissions) is on for them.
 */
class SavedReply extends Model
{
    // Not "saved_replies": that is the table of FreeScout's official Saved
    // Replies module.
    protected $table = 'sr_replies';
    protected $fillable = ['name', 'body', 'user_id', 'mailbox_id'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mailbox()
    {
        return $this->belongsTo(\App\Mailbox::class, 'mailbox_id');
    }

    public function isPersonal()
    {
        return empty($this->mailbox_id);
    }

    /** IDs of the mailboxes whose shared replies the user may see and manage. */
    public static function mailboxIdsFor(User $user)
    {
        return array_map('intval', $user->mailboxesIdsCanView());
    }

    /** May the user see and use replies of this scope (null = personal)? */
    public static function canUseScope(User $user, $mailbox_id)
    {
        if (empty($mailbox_id)) {
            return true;
        }
        return in_array((int) $mailbox_id, self::mailboxIdsFor($user), true);
    }

    /**
     * May the user create, edit or delete shared replies of this mailbox?
     * Admins always; other users need mailbox access plus core's
     * PERM_EDIT_SAVED_REPLIES (global setting or their own override).
     */
    public static function canManageShared(User $user, $mailbox_id)
    {
        if (empty($mailbox_id) || !self::canUseScope($user, $mailbox_id)) {
            return false;
        }
        return $user->isAdmin() || $user->hasPermission(User::PERM_EDIT_SAVED_REPLIES);
    }

    /** May the user save a reply into this scope (null = personal)? */
    public static function canSaveToScope(User $user, $mailbox_id)
    {
        if (empty($mailbox_id)) {
            return true;
        }
        return self::canManageShared($user, $mailbox_id);
    }

    public function canView(User $user)
    {
        if ($this->isPersonal()) {
            return (int) $this->user_id === (int) $user->id;
        }
        return self::canUseScope($user, $this->mailbox_id);
    }

    public function canEdit(User $user)
    {
        if ($this->isPersonal()) {
            return (int) $this->user_id === (int) $user->id;
        }
        return self::canManageShared($user, $this->mailbox_id);
    }

    /** Core's permission covers editing and deleting alike. */
    public function canDelete(User $user)
    {
        return $this->canEdit($user);
    }

    /**
     * Replies the user can see: their own personal ones plus shared ones for
     * mailboxes they can access. With $mailbox_id, only shared replies of that
     * mailbox (plus personal ones) are included.
     */
    public static function visibleTo(User $user, $mailbox_id = null)
    {
        $ids = self::mailboxIdsFor($user);
        if ($mailbox_id !== null) {
            $ids = in_array((int) $mailbox_id, $ids, true) ? [(int) $mailbox_id] : [];
        }

        return self::query()
            ->where(function ($q) use ($user, $ids) {
                $q->where(function ($q) use ($user) {
                    $q->whereNull('mailbox_id')->where('user_id', $user->id);
                });
                if ($ids) {
                    $q->orWhereIn('mailbox_id', $ids);
                }
            })
            ->orderBy('name')
            ->orderBy('id');
    }
}
