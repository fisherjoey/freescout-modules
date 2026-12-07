<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Http\Controllers;

use App\Conversation;
use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Mentions\Services\MentionService;

class MentionsController extends Controller
{
    /**
     * Autocomplete: users who may be mentioned in a conversation or mailbox,
     * filtered by first name, last name or full name. Returns id, name and
     * photo only; no email addresses.
     */
    public function users(Request $request)
    {
        $me = auth()->user();
        $target = null;

        // A saved conversation scopes the list to users who can view it. On a
        // new conversation there is only the mailbox.
        $conversation = null;
        $conversation_id = self::idParam($request, 'conversation_id');
        $mailbox_id = self::idParam($request, 'mailbox_id');
        if ($conversation_id) {
            $conversation = Conversation::find($conversation_id);
        }
        if ($conversation) {
            if (!$me->can('view', $conversation)) {
                abort(403);
            }
            $target = $conversation;
        } elseif ($mailbox_id) {
            $mailbox = Mailbox::find($mailbox_id);
            if (!$mailbox || !$mailbox->userHasAccess($me->id)) {
                abort(403);
            }
            $target = $mailbox;
        } else {
            abort(404);
        }

        $q = $request->input('q', '');
        $q = is_string($q) ? mb_strtolower(trim($q)) : '';
        $q = mb_substr($q, 0, 50);
        $limit = (int) config('mentions.autocomplete_limit', 10);
        if ($limit < 1) {
            $limit = 10;
        }

        $result = [];
        foreach (MentionService::eligibleUsers($target) as $user) {
            if ($user->id == $me->id) {
                continue;
            }
            if ($q !== '' && !self::matches($user, $q)) {
                continue;
            }
            $result[] = [
                'id'    => $user->id,
                'name'  => $user->getFullName(),
                'photo' => $user->getPhotoUrl(false) ?: '',
            ];
            if (count($result) >= $limit) {
                break;
            }
        }

        return response()->json(['users' => $result]);
    }

    /**
     * A positive integer id from the query, or 0. Arrays and other shapes
     * (`?conversation_id[]=1`) count as absent.
     */
    private static function idParam(Request $request, $key)
    {
        $value = $request->input($key);
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && $value !== '' && ctype_digit($value) && strlen($value) <= 10) {
            return (int) $value;
        }

        return 0;
    }

    private static function matches($user, $q)
    {
        $first = mb_strtolower((string) $user->first_name);
        $last = mb_strtolower((string) $user->last_name);
        $full = trim($first . ' ' . $last);

        return mb_strpos($first, $q) === 0
            || mb_strpos($last, $q) === 0
            || mb_strpos($full, $q) === 0;
    }
}
