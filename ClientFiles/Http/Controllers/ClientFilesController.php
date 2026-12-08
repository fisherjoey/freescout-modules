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
        // Start or end away periods now rather than waiting for the scheduler.
        try {
            \Modules\ClientFiles\Services\Away::sync();
        } catch (\Throwable $e) {
            \Helper::logException($e, '[ClientFiles] away sync');
        }
        $stages = Stage::ordered();
        $mine = $this->flag($request, 'mine');
        $sort = $this->str($request, 'sort', self::SORT_STAGE);
        if (!isset(self::sorts()[$sort])) {
            $sort = self::SORT_STAGE;
        }
        // Only files the user may access (FileService::canAccess, set-based).
        $q = ClientFile::with(['customer', 'owner'])->whereNull('closed_at')->orderBy('stage_changed_at')->orderBy('id');
        FileService::scopeAccessible($q, $user);
        if ($mine) {
            $q->where('owner_user_id', $user->id);
        }
        $files = self::sortFiles($q->get(), $sort);
        $ids = $files->pluck('id')->all();
        // Only conversations that still exist count; dangling link rows are ignored.
        $counts = ClientFile::conversationCounts($ids);
        $newest = ClientFile::newestConversationIds($ids);
        $outstanding = Checklist::outstandingCounts($ids);
        $households = Households::namesFor($files->pluck('customer_id')->unique()->values()->all());
        $closed_q = ClientFile::with(['customer', 'owner', 'stage'])->whereNotNull('closed_at');
        $closed = FileService::scopeAccessible($closed_q, $user)->orderBy('closed_at', 'desc')->limit(25)->get();
        $sorts = self::sorts();
        $away = self::awayData($user);
        $away['open'] = $this->flag($request, 'away');
        return view('clientfiles::board', compact('stages', 'files', 'counts', 'newest', 'outstanding', 'households', 'closed', 'mine', 'sort', 'sorts', 'away'));
    }

    /**
     * What the Away panel needs: who is away today, the signed-in person's
     * record, the open records an admin manages, and the people who can be
     * picked (active users).
     */
    public static function awayData($user)
    {
        $A = \Modules\ClientFiles\Services\Away::class;
        $people = \App\User::where('status', \App\User::STATUS_ACTIVE)->orderBy('first_name')->orderBy('last_name')->get();
        return [
            'current' => $A::current(),
            'mine' => $A::openRecordOf($user->id),
            'records' => $user->isAdmin() ? $A::openRecords() : collect(),
            'people' => $people,
            'names' => \App\User::whereIn('id', $A::openRecords()->pluck('user_id')->merge($A::openRecords()->pluck('delegate_user_id'))->unique()->all())
                ->get()->keyBy('id')->map(function ($u) {
                    return $u->getFullName();
                }),
        ];
    }

    /** Mark someone away. People mark themselves; admins may mark anyone. */
    public function awaySet(Request $request)
    {
        $actor = auth()->user();
        $uid = $request->has('user_id') && $request->input('user_id') !== '' ? $this->id($request, 'user_id') : $actor->id;
        if ((int) $uid !== (int) $actor->id && !$actor->isAdmin()) {
            abort(403, 'Only an administrator can mark someone else away.');
        }
        $user = \App\User::find($uid);
        if (!$user) {
            abort(404);
        }
        $d = $this->str($request, 'delegate_user_id', '');
        if ($d !== '' && !ctype_digit($d)) {
            abort(422, 'Invalid delegate_user_id');
        }
        $delegate = $d === '' ? null : \App\User::find((int) $d);
        $starts = $this->str($request, 'starts_on', '');
        $ends = $this->str($request, 'ends_on', '');
        return $this->attempt(function () use ($user, $starts, $ends, $delegate, $actor) {
            $r = \Modules\ClientFiles\Services\Away::set($user, $starts, $ends, $delegate, $actor);
            $rec = $r['record'];
            $who = (int) $user->id === (int) $actor->id ? __('You are') : $user->getFullName() . ' ' . __('is');
            $from = \Carbon\Carbon::parse($rec->starts_on)->format('M j');
            $to = \Carbon\Carbon::parse($rec->ends_on)->format('M j');
            $msg = $who . ' ' . __('away from') . ' ' . $from . ' ' . __('to') . ' ' . $to . '. ';
            $msg .= $rec->started_at
                ? ($r['moved'] == 1 ? __('1 file was handed to') : $r['moved'] . ' ' . __('files were handed to')) . ' ' . optional($delegate)->getFullName() . '.'
                : __('Files are handed over on the first day.');
            return ['away_id' => $rec->id, 'moved' => $r['moved'], 'msg' => $msg];
        });
    }

    /** End an away period now: files go back at once. The person or an admin may do it. */
    public function awayClear($id)
    {
        $actor = auth()->user();
        $rec = \Modules\ClientFiles\Services\Away::find($id);
        if (!$rec) {
            abort(404);
        }
        if ((int) $rec->user_id !== (int) $actor->id && !$actor->isAdmin()) {
            abort(403);
        }
        $back = \Modules\ClientFiles\Services\Away::clear($rec, $actor);
        $msg = __('Away cleared.') . ' ' . ($back == 1 ? __('1 file went back.') : $back . ' ' . __('files went back.'));
        return response()->json(['status' => 'ok', 'back' => $back, 'msg' => $msg]);
    }

    const SORT_STAGE = 'stage';
    const SORT_DUE = 'due';
    const SORT_DAYS = 'days';

    /** Card orders on the board: value => label. */
    public static function sorts()
    {
        return [
            self::SORT_STAGE => __('Stage order'),
            self::SORT_DUE => __('Due date, soonest first'),
            self::SORT_DAYS => __('Days in stage, most first'),
        ];
    }

    /**
     * Order the cards. Stage order is the order files entered their stage
     * (first in, first shown). Due date puts the soonest first and files
     * without one last. Days in stage puts the longest waiting first. Ties
     * keep stage order.
     */
    public static function sortFiles($files, $sort)
    {
        $files = $files->values();
        if ($sort === self::SORT_STAGE) {
            return $files;
        }
        $rank = $files->keys()->combine($files->pluck('id'))->flip();
        $key = function ($f) use ($sort, $rank) {
            if ($sort === self::SORT_DUE) {
                $due = \Modules\ClientFiles\Services\DueDates::dateOf($f);
                return [$due ? 0 : 1, $due ? $due->format('Y-m-d') : '', $rank[$f->id]];
            }
            return [-$f->daysInStage(), $rank[$f->id]];
        };
        return $files->sort(function ($a, $b) use ($key) {
            return $key($a) <=> $key($b);
        })->values();
    }

    public function stages()
    {
        $this->adminOnly();
        // Files (open or completed) at each stage: such a stage cannot be deleted.
        $in_use = ClientFile::groupBy('stage_id')->select('stage_id', \DB::raw('count(*) as n'))->pluck('n', 'stage_id');
        return view('clientfiles::stages', [
            'stages' => Stage::ordered(), 'users' => \App\User::nonDeleted()->get(), 'in_use' => $in_use,
            'due_rule' => \Modules\ClientFiles\Services\DueDates::defaultRule(),
        ]);
    }

    /** Admin setting: the due date new files get (none, or a month and day). */
    public function saveDueDefault(Request $request)
    {
        $this->adminOnly();
        $kind = $this->str($request, 'due_default', 'none');
        if ($kind === 'none') {
            \Modules\ClientFiles\Services\DueDates::setDefaultRule(null, null);
            \Session::flash('flash_success_floating', __('New files get no due date.'));
            return redirect()->route('clientfiles.stages');
        }
        $month = $this->str($request, 'due_month', '');
        $day = $this->str($request, 'due_day', '');
        if ($kind !== 'fixed' || !ctype_digit($month) || !ctype_digit($day)
            || !\Modules\ClientFiles\Services\DueDates::setDefaultRule((int) $month, (int) $day)) {
            \Session::flash('flash_error_floating', __('Pick a month and a day that exist every year. February 29 is not allowed.'));
            return redirect()->route('clientfiles.stages');
        }
        $date = \Modules\ClientFiles\Services\DueDates::defaultDate();
        \Session::flash('flash_success_floating', self::flashSafe(__('New files will be due :date.', ['date' => $date->format('F j, Y')])));
        return redirect()->route('clientfiles.stages');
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
                } else {
                    $notes[] = '"' . ($name !== '' ? $name : optional(Stage::find($row['id']))->name) . '" was not deleted because files are at that stage';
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
                'prefer_previous_owner' => !empty($row['prefer_previous_owner']) ? 1 : 0,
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
            \Session::flash('flash_warning_floating', self::flashSafe('Stages saved. ' . implode('. ', $notes) . '.'));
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

    /** Set or clear the file's due date. An empty due_date clears it. */
    public function dueDate(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        $value = $this->str($request, 'due_date', '');
        return $this->attempt(function () use ($file, $value) {
            $changed = FileService::setDueDate($file, $value, auth()->user());
            $file = $file->fresh();
            $date = \Modules\ClientFiles\Services\DueDates::dateOf($file);
            return [
                'changed' => $changed,
                'due_date' => $date ? $date->format('Y-m-d') : null,
                'date_text' => $date ? $date->format('M j, Y') : null,
                'state' => FileService::dueState($file),
                'label' => \Modules\ClientFiles\Services\DueDates::label($file),
            ];
        });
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

    /** Blocks already printed, per request: [request object id => [key => true]]. */
    protected static $printed = [];

    /**
     * True the first time it is called with $key during this request. The
     * shared style block and script helpers are printed once per page even
     * when the bar and the customer sidebar both render.
     */
    public static function once($key)
    {
        $rid = spl_object_id(request());
        if (!empty(self::$printed[$rid][$key])) {
            return false;
        }
        self::$printed = [$rid => (self::$printed[$rid] ?? []) + [$key => true]];
        return true;
    }

    /** Forget what was printed (tests reuse one request object). */
    public static function resetOnce()
    {
        self::$printed = [];
    }

    /** Initials for an owner chip: "Ivy Intake" gives "II". Plain text, escape on output. */
    public static function initials($name)
    {
        $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '?';
        }
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last);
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
            'templates' => $file && !$locked ? Checklist::templates() : collect(),
            'away' => $file && !$locked ? \Modules\ClientFiles\Services\Away::current() : [],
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

    /** Admin page: the checklist templates, one shown at a time (?template=id, default first). */
    public function checklistDefaults(?Request $request = null)
    {
        $this->adminOnly();
        $request = $request ?: request();
        $id = $this->str($request, 'template', '');
        $current = ($id !== '' && ctype_digit($id)) ? Checklist::template($id) : null;
        $current = $current ?: Checklist::defaultTemplate();
        $templates = Checklist::templates();
        $in_use = ClientFile::whereNull('closed_at')->where('template_id', $current->id)->count();
        return view('clientfiles::checklist', [
            'templates' => $templates, 'current' => $current, 'defaults' => Checklist::defaults($current), 'in_use' => $in_use,
        ]);
    }

    /** Save one template: its items (one per line), its name, and whether new files get it. */
    public function saveChecklistDefaults(Request $request)
    {
        $this->adminOnly();
        $names = preg_split('/\r\n|\r|\n/', $this->str($request, 'names', ''));
        $tid = $this->str($request, 'template_id', '');
        if ($tid !== '' && !ctype_digit($tid)) {
            abort(422, 'Invalid template_id');
        }
        $template = $tid !== '' ? Checklist::template($tid) : Checklist::defaultTemplate();
        if (!$template) {
            abort(404);
        }
        $name = $this->str($request, 'name', null);
        $make_default = $this->flag($request, 'is_default');
        if ($name !== null && trim($name) !== $template->name) {
            try {
                Checklist::renameTemplate($template, $name);
            } catch (\DomainException $e) {
                \Session::flash('flash_error_floating', self::flashSafe($e->getMessage() . ' Nothing was saved.'));
                return redirect()->route('clientfiles.checklist', ['template' => $template->id]);
            }
            $template = Checklist::template($template->id);
        }
        $saved = Checklist::saveDefaults($names, $template);
        if ($make_default) {
            Checklist::setDefaultTemplate($template);
        }
        \Session::flash('flash_success_floating', self::flashSafe('Saved "' . $template->name . '" with ' . count($saved) . ' '
            . (count($saved) == 1 ? 'item' : 'items') . ($make_default ? '. New files get this checklist.' : '')));
        return redirect()->route('clientfiles.checklist', ['template' => $template->id]);
    }

    public function templateCreate(Request $request)
    {
        $this->adminOnly();
        $name = $this->str($request, 'name', '');
        try {
            $template = Checklist::createTemplate($name);
        } catch (\DomainException $e) {
            \Session::flash('flash_error_floating', self::flashSafe($e->getMessage()));
            return redirect()->route('clientfiles.checklist');
        }
        \Session::flash('flash_success_floating', self::flashSafe('Checklist "' . $template->name . '" added. Add its items below.'));
        return redirect()->route('clientfiles.checklist', ['template' => $template->id]);
    }

    public function templateDelete($id)
    {
        $this->adminOnly();
        $template = Checklist::template($id);
        if (!$template) {
            abort(404);
        }
        try {
            Checklist::deleteTemplate($template);
        } catch (\DomainException $e) {
            \Session::flash('flash_error_floating', self::flashSafe($e->getMessage()));
            return redirect()->route('clientfiles.checklist', ['template' => $template->id]);
        }
        \Session::flash('flash_success_floating', self::flashSafe('Checklist "' . $template->name . '" deleted. Files that used it keep their items.'));
        return redirect()->route('clientfiles.checklist');
    }

    /** Change a file's return type; never throws work away (see Checklist::setReturnType). */
    public function returnType(Request $request, $id)
    {
        $file = $this->accessibleFile($id);
        $template = Checklist::template($this->id($request, 'template_id'));
        if (!$template) {
            abort(404);
        }
        $r = Checklist::setReturnType($file, $template, auth()->user());
        return response()->json([
            'status' => 'ok',
            'changed' => $r['changed'],
            'replaced' => $r['replaced'],
            'added' => $r['added'],
            'msg' => self::returnTypeMessage($template, $r),
        ]);
    }

    /** Plain text for the person who changed the return type. Print it as text, never as HTML. */
    public static function returnTypeMessage($template, array $r)
    {
        if (!$r['changed']) {
            return __('The return type was already :type.', ['type' => $template->name]);
        }
        $msg = __('Return type set to :type.', ['type' => $template->name]) . ' ';
        if ($r['replaced']) {
            return $msg . __('The checklist now has the :type items.', ['type' => $template->name]);
        }
        $msg .= __('The checklist already had work on it, so nothing was removed.') . ' ';
        if (!$r['added']) {
            return $msg . __('Nothing needed adding.');
        }
        $n = count($r['added']);
        return $msg . ($n == 1 ? __('Added 1 item: :items.', ['items' => $r['added'][0]])
            : __('Added :n items:', ['n' => $n]) . ' ' . implode(', ', $r['added']) . '.');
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
            foreach (['id', 'name', 'delete', 'owner_user_id', 'assign_mode', 'is_final', 'prefer_previous_owner'] as $k) {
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

    /** Text that is safe in a floating flash message: core's JS turns [text](url) into a link, so neutralise that too. */
    public static function flashSafe($text)
    {
        return str_replace(['[', ']', '(', ')'], ['&#91;', '&#93;', '&#40;', '&#41;'], e((string) $text));
    }

    protected function adminOnly()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }
    }
}
