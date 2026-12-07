<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Http\Controllers;

use App\Conversation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Services\SavedReplyService;

class SavedRepliesController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $replies = SavedReply::visibleTo($user)->with('mailbox', 'user')->get();
        return view('sr_replies::index', [
            'personal' => $replies->filter(function ($r) { return $r->isPersonal(); }),
            'shared' => $replies->reject(function ($r) { return $r->isPersonal(); })->sortBy(function ($r) {
                return mb_strtolower(($r->mailbox ? $r->mailbox->name : '') . "\0" . $r->name);
            }),
        ]);
    }

    public function create(Request $request)
    {
        $reply = new SavedReply();
        $mailbox_id = SavedReplyService::idInput($request->input('mailbox_id'));
        if ($mailbox_id && SavedReply::canSaveToScope(auth()->user(), $mailbox_id)) {
            $reply->mailbox_id = $mailbox_id;
        }
        return $this->form($reply);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        list($errors, $data) = SavedReplyService::validate($request->all(), $user);
        if ($errors) {
            return redirect()->back()->withErrors($errors)->withInput();
        }
        SavedReplyService::save($data, $user);
        \Session::flash('flash_success_floating', 'Saved reply created');
        return redirect()->route('sr_replies.index');
    }

    public function edit($id)
    {
        return $this->form($this->findEditable($id));
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $reply = $this->findEditable($id);
        list($errors, $data) = SavedReplyService::validate($request->all(), $user, $reply);
        if ($errors) {
            return redirect()->back()->withErrors($errors)->withInput();
        }
        SavedReplyService::save($data, $user, $reply);
        \Session::flash('flash_success_floating', 'Saved reply updated');
        return redirect()->route('sr_replies.index');
    }

    public function destroy(Request $request, $id)
    {
        $this->findEditable($id, 'delete')->delete();
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 'ok']);
        }
        \Session::flash('flash_success_floating', 'Saved reply deleted');
        return redirect()->route('sr_replies.index');
    }

    /** JSON list for the editor picker: personal replies plus the mailbox's shared ones. */
    public function picker(Request $request)
    {
        $user = auth()->user();
        $mailbox_id = SavedReplyService::idInput($request->input('mailbox_id'));
        if (!$mailbox_id || !SavedReply::canUseScope($user, $mailbox_id)) {
            abort(403);
        }
        $items = SavedReply::visibleTo($user, $mailbox_id)->get()->map(function ($r) {
            return [
                'id' => $r->id,
                'name' => $r->name,
                'shared' => !$r->isPersonal(),
                'preview' => SavedReplyService::preview($r->body, 80),
            ];
        })->values();
        return response()->json(['status' => 'success', 'replies' => $items]);
    }

    /** The reply's body with variables filled in for one conversation. */
    public function render(Request $request, $id)
    {
        $user = auth()->user();
        $reply = SavedReply::findOrFail($id);
        if (!$reply->canView($user)) {
            abort(403);
        }

        $conversation = null;
        $conversation_id = SavedReplyService::idInput($request->input('conversation_id'));
        if ($conversation_id) {
            $conversation = Conversation::findOrFail($conversation_id);
            if (!$user->can('view', $conversation)) {
                abort(403);
            }
        } else {
            // New conversation not saved yet: mailbox and user variables only.
            $mailbox_id = SavedReplyService::idInput($request->input('mailbox_id'));
            if (!$mailbox_id || !SavedReply::canUseScope($user, $mailbox_id)) {
                abort(403);
            }
            $conversation = new Conversation();
            $conversation->mailbox_id = $mailbox_id;
        }

        if (!SavedReplyService::appliesToMailbox($reply, $conversation->mailbox_id)) {
            abort(403);
        }

        return response()->json([
            'status' => 'success',
            'html' => SavedReplyService::render($reply, $conversation, $user),
        ]);
    }

    protected function form(SavedReply $reply)
    {
        $user = auth()->user();
        // Only mailboxes the user may share replies into. A shared reply the
        // user may edit always has its own mailbox in this list.
        $mailboxes = $user->mailboxesCanView()->filter(function ($m) use ($user) {
            return SavedReply::canSaveToScope($user, $m->id);
        })->values();
        return view('sr_replies::form', ['reply' => $reply, 'mailboxes' => $mailboxes]);
    }

    protected function findEditable($id, $action = 'edit')
    {
        $user = auth()->user();
        $reply = SavedReply::findOrFail($id);
        $allowed = $action === 'delete' ? $reply->canDelete($user) : $reply->canEdit($user);
        if (!$allowed) {
            // A shared reply the user can see but not change: 403. Anything
            // else (other users' personal replies, other mailboxes): 404, so
            // its existence is not confirmed.
            abort($reply->canView($user) ? 403 : 404);
        }
        return $reply;
    }
}
