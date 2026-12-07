<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Services\Checklist;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Services\Households;

class ClientFilesController extends Controller
{
    public function board(Request $request)
    {
        $user = auth()->user();
        $stages = Stage::ordered();
        $mine = $this->flag($request, 'mine');
        // Only files the user may access (FileService::canAccess, set-based).
        $q = ClientFile::with(['customer', 'owner'])->whereNull('closed_at')->orderBy('stage_changed_at')->orderBy('id');
        FileService::scopeAccessible($q, $user);
        if ($mine) {
            $q->where('owner_user_id', $user->id);
        }
        $files = $q->get();
        $ids = $files->pluck('id')->all();
        // Only conversations that still exist count; dangling link rows are ignored.
        $counts = ClientFile::conversationCounts($ids);
        $newest = ClientFile::newestConversationIds($ids);
        $outstanding = Checklist::outstandingCounts($ids);
        $households = Households::namesFor($files->pluck('customer_id')->unique()->values()->all());
        $closed_q = ClientFile::with(['customer', 'owner', 'stage'])->whereNotNull('closed_at');
        $closed = FileService::scopeAccessible($closed_q, $user)->orderBy('closed_at', 'desc')->limit(25)->get();
        return view('clientfiles::board', compact('stages', 'files', 'counts', 'newest', 'outstanding', 'households', 'closed', 'mine'));
    }

    public function stages()
    {
        $this->adminOnly();
        return view('clientfiles::stages', ['stages' => Stage::ordered(), 'users' => \App\User::nonDeleted()->get()]);
    }

    public function saveStages(Request $request)
    {
        $this->adminOnly();
        $rows = $this->stageRows($request);
        $valid_users = \App\User::nonDeleted()->pluck('id')->map(function ($id) {
            return (int) $id;
        })->all();
        $notes = [];
        $pos = 1;
        foreach ($rows as $row) {
            $name = trim($row['name'] ?? '');
            if (!empty($row['delete']) && !empty($row['id'])) {
                $in_use = ClientFile::where('stage_id', $row['id'])->exists();
                if (!$in_use) {
                    Stage::where('id', $row['id'])->delete();
                    \DB::table('cf_stage_users')->where('stage_id', (int) $row['id'])->delete();
                }
                continue;
            }
            if ($name === '') {
                continue;
            }
            $owner = !empty($row['owner_user_id']) ? (int) $row['owner_user_id'] : null;
            if ($owner && !in_array($owner, $valid_users, true)) {
                $owner = null;
            }
            $mode = $row['assign_mode'] ?? '';
            if (!isset(Stage::$modes[$mode])) {
                // Forms from before modes existed: an owner means named.
                $mode = $owner ? Stage::MODE_NAMED : Stage::MODE_POOL;
            }
            if ($mode === Stage::MODE_NAMED && !$owner) {
                $mode = Stage::MODE_POOL;
                $notes[] = '"' . $name . '" had no person picked and is now a pool';
            }
            $list = array_values(array_intersect(array_map('intval', (array) ($row['users'] ?? [])), $valid_users));
            if (in_array($mode, [Stage::MODE_ROUND_ROBIN, Stage::MODE_LEAST_LOADED], true) && !$list) {
                $notes[] = '"' . $name . '" has nobody in its list, so files there stay in the pool';
            }
            $data = [
                'name' => mb_substr($name, 0, 100),
                'position' => $pos++,
                'owner_user_id' => $mode === Stage::MODE_NAMED ? $owner : null,
                'assign_mode' => $mode,
                'is_final' => !empty($row['is_final']) ? 1 : 0,
            ];
            if (!empty($row['id'])) {
                Stage::where('id', $row['id'])->update($data);
                $stage = Stage::find($row['id']);
            } else {
                $stage = Stage::create($data);
            }
            // The editor always sends the list (a hidden empty value keeps the key
            // present). Rows from older forms without it keep their saved list.
            if ($stage && array_key_exists('users', $row)) {
                $stage->setUserIds($list);
            }
        }
        if ($notes) {
            // Floating flashes are printed as raw HTML: escape the stage names.
            \Session::flash('flash_warning_floating', e('Stages saved. ' . implode('. ', $notes) . '.'));
        } else {
            \Session::flash('flash_success_floating', 'Stages saved');
        }
        return redirect()->route('clientfiles.stages');
    }

    public function setStage(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        $stage = Stage::findOrFail($this->id($request, 'stage_id'));
        FileService::moveStage($file, $stage, auth()->user());
        return response()->json(['status' => 'ok']);
    }

    public function take($id)
    {
        FileService::take($this->accessibleFile($id), auth()->user());
        return response()->json(['status' => 'ok']);
    }

    public function release($id)
    {
        FileService::release($this->accessibleFile($id), auth()->user());
        return response()->json(['status' => 'ok']);
    }

    public function rename(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        // An array or blank label is ignored, as before.
        $label = ClientFile::cleanLabel($request->input('label'));
        if ($label !== '') {
            $file->label = $label;
            $file->save();
        }
        return response()->json(['status' => 'ok']);
    }

    /**
     * Move a conversation into another file of the same customer or household,
     * or into a new file. The user must be able to view the conversation and
     * access both the file it leaves (if any) and the file it joins.
     */
    public function moveConversation(Request $request, $conv)
    {
        $conversation = \App\Conversation::findOrFail($conv);
        $user = auth()->user();
        if (!FileService::canView($user, $conversation)) {
            abort(403);
        }
        $file_id = $this->str($request, 'file_id');
        $label = $this->str($request, 'label', '');
        if ($file_id !== 'new' && ($file_id === null || !ctype_digit($file_id))) {
            abort(422, 'Invalid file');
        }
        $current = ClientFile::fileFor($conversation->id);
        if ($current && !FileService::canAccess($current, $user)) {
            abort(403);
        }
        if ($file_id === 'new') {
            $file = FileService::openNew($conversation, $label, $user);
        } else {
            $file = ClientFile::findOrFail((int) $file_id);
            if (!FileService::canAccess($file, $user)) {
                abort(403);
            }
            if (!in_array((int) $file->customer_id, Households::relatedCustomerIds($conversation->customer_id), true)) {
                abort(422, 'File belongs to a different customer');
            }
            FileService::link($file, $conversation);
            FileService::log($file, $user, 'Conversation #' . $conversation->number . ' moved in');
            if ($file->owner_user_id) {
                FileService::assignToOwner($file, $conversation, $user);
            }
        }
        return response()->json(['status' => 'ok', 'file_id' => $file->id]);
    }

    /** HTML of the bar under the conversation subject. */
    public static function barHtml($conversation)
    {
        $user = auth()->user();
        if (!$user || !$conversation || !$conversation->id) {
            return '';
        }
        $file = ClientFile::fileFor($conversation->id);
        // A file holding conversations this user cannot view: say so, show nothing of it.
        $locked = $file && !FileService::canAccess($file, $user);
        $household = $conversation->customer_id ? Households::ofCustomer($conversation->customer_id) : null;
        return view('clientfiles::partials.bar', [
            'conversation' => $conversation,
            'file' => $locked ? null : $file,
            'locked' => $locked,
            'files' => $conversation->customer_id && !$locked ? FileService::pickableFiles($conversation->customer_id, $user) : collect(),
            'stages' => Stage::ordered(),
            'items' => $file && !$locked ? Checklist::items($file) : collect(),
            'household' => $household,
        ])->render();
    }

    // Checklist

    public function addItem(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        return $this->attempt(function () use ($file, $request) {
            Checklist::add($file, $this->str($request, 'name', ''), auth()->user());
        });
    }

    public function itemStatus(Request $request, $id, $item)
    {
        $file = $this->accessibleFile($id);
        $status = $this->str($request, 'status', '');
        return $this->attempt(function () use ($file, $item, $status) {
            Checklist::setStatus($file, $item, $status, auth()->user());
        });
    }

    public function removeItem($id, $item)
    {
        $file = $this->accessibleFile($id);
        return $this->attempt(function () use ($file, $item) {
            Checklist::remove($file, $item, auth()->user());
        });
    }

    public function waiting(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        Checklist::setWaiting($file, $this->flag($request, 'on'), auth()->user());
        return response()->json(['status' => 'ok']);
    }

    /** Make a reminder draft (never sent), or return the text to copy. */
    public function reminder($id)
    {
        $file = $this->accessibleFile($id);
        try {
            $r = Checklist::draftReminder($file, auth()->user());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'msg' => $e->getMessage()], 422);
        }
        if ($r['status'] === 'draft') {
            return response()->json([
                'status' => 'draft',
                'conversation_id' => $r['conversation']->id,
                'thread_id' => $r['thread']->id,
                'url' => route('conversations.view', ['id' => $r['conversation']->id]),
            ]);
        }
        return response()->json(['status' => 'text', 'text' => $r['text'], 'reason' => $r['reason']]);
    }

    public function checklistDefaults()
    {
        $this->adminOnly();
        return view('clientfiles::checklist', ['defaults' => Checklist::defaults()]);
    }

    public function saveChecklistDefaults(Request $request)
    {
        $this->adminOnly();
        $names = preg_split('/\r\n|\r|\n/', $this->str($request, 'names', ''));
        $saved = Checklist::saveDefaults($names);
        \Session::flash('flash_success_floating', e('Saved ' . count($saved) . ' default ' . (count($saved) == 1 ? 'item' : 'items')));
        return redirect()->route('clientfiles.checklist');
    }

    // Households. Customers are global in FreeScout, but a household decides
    // which file a member's next email joins. So a non-admin may only add or
    // remove a customer they can see a conversation of, and may only rename or
    // delete a household when they can see a conversation of every member.

    public function householdSearch(Request $request)
    {
        return response()->json(['results' => Households::search($this->str($request, 'q', ''), 10)]);
    }

    public function householdCreate(Request $request)
    {
        $customer = \App\Customer::findOrFail($this->id($request, 'customer_id'));
        $name = $this->str($request, 'name', '');
        $this->mayChange([$customer->id]);
        return $this->attempt(function () use ($name, $customer) {
            $h = Households::create($name, $customer, auth()->user());
            return ['household_id' => $h->id];
        });
    }

    public function householdAdd(Request $request, $id)
    {
        $household = $this->household($id);
        $customer = \App\Customer::findOrFail($this->id($request, 'customer_id'));
        $this->mayChange([$customer->id]);
        return $this->attempt(function () use ($household, $customer) {
            Households::addMember($household, $customer, auth()->user());
        });
    }

    public function householdRemove($id, $customer)
    {
        $household = $this->household($id);
        $this->mayChange([(int) $customer]);
        Households::removeMember($household, $customer, auth()->user());
        return response()->json(['status' => 'ok']);
    }

    public function householdRename(Request $request, $id)
    {
        $household = $this->household($id);
        $name = $this->str($request, 'name', '');
        $this->mayChange(Households::memberIds($household->id));
        return $this->attempt(function () use ($household, $name) {
            Households::rename($household, $name, auth()->user());
        });
    }

    public function householdDelete($id)
    {
        $household = $this->household($id);
        $this->mayChange(Households::memberIds($household->id));
        Households::delete($household, auth()->user());
        return response()->json(['status' => 'ok']);
    }

    protected function household($id)
    {
        $h = Households::find($id);
        if (!$h) {
            abort(404);
        }
        return $h;
    }

    /** 403 unless the user can view a conversation of each of these customers (admins pass). */
    protected function mayChange(array $customer_ids)
    {
        $user = auth()->user();
        foreach ($customer_ids as $cid) {
            if (!FileService::canViewCustomer($user, $cid)) {
                abort(403, 'You can only change households for customers whose conversations you can see.');
            }
        }
    }

    /** The file, if the signed-in user may work on it (403 otherwise). */
    protected function accessibleFile($id)
    {
        $file = ClientFile::findOrFail((int) $id);
        if (!FileService::canAccess($file, auth()->user())) {
            abort(403);
        }
        return $file;
    }

    /** Run $fn; rule violations become a 422 JSON error with a plain message. */
    protected function attempt(callable $fn)
    {
        try {
            $extra = $fn();
        } catch (\DomainException $e) {
            return response()->json(['status' => 'error', 'msg' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'msg' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            abort(404);
        }
        return response()->json(array_merge(['status' => 'ok'], is_array($extra) ? $extra : []));
    }

    // Request parameters. Anything but the expected scalar (an array, say) is a
    // 422, never a PHP error.

    /** A string parameter; absent gives $default, an array or object gives 422. */
    protected function str(Request $request, $key, $default = null)
    {
        $v = $request->input($key);
        if ($v === null) {
            return $default;
        }
        if (is_int($v) || is_float($v) || is_bool($v)) {
            return (string) $v;
        }
        if (!is_string($v)) {
            abort(422, 'Invalid ' . $key);
        }
        return $v;
    }

    /** A positive whole-number id parameter, or 422. */
    protected function id(Request $request, $key)
    {
        $v = $request->input($key);
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (!is_string($v) || !ctype_digit($v) || (int) $v < 1) {
            abort(422, 'Invalid ' . $key);
        }
        return (int) $v;
    }

    /** A yes/no parameter: absent, "", "0" are no; an array is 422. */
    protected function flag(Request $request, $key)
    {
        return (bool) $this->str($request, $key, '');
    }

    /**
     * The stage editor's rows, checked before anything is saved: each row an
     * array of plain values, "users" a list of plain values, ids whole numbers.
     */
    protected function stageRows(Request $request)
    {
        $rows = $request->input('stages', []);
        if (!is_array($rows)) {
            abort(422, 'Invalid stages');
        }
        $scalar = function ($v) {
            return $v === null || is_string($v) || is_int($v);
        };
        foreach ($rows as $row) {
            if (!is_array($row)) {
                abort(422, 'Invalid stage row');
            }
            foreach (['id', 'name', 'delete', 'owner_user_id', 'assign_mode', 'is_final'] as $k) {
                if (array_key_exists($k, $row) && !$scalar($row[$k])) {
                    abort(422, 'Invalid ' . $k);
                }
            }
            if (isset($row['id']) && $row['id'] !== '' && !ctype_digit((string) $row['id'])) {
                abort(422, 'Invalid id');
            }
            if (array_key_exists('users', $row)) {
                if (!is_array($row['users'])) {
                    abort(422, 'Invalid users');
                }
                foreach ($row['users'] as $u) {
                    if (!$scalar($u)) {
                        abort(422, 'Invalid users');
                    }
                }
            }
        }
        return $rows;
    }

    protected function adminOnly()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }
    }
}
