<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Tags\Entities\Tag;
use Modules\Tags\Services\TagException;
use Modules\Tags\Services\TagService;

class TagsController extends Controller
{
    /** POST: add a tag (by name) to a conversation. */
    public function add(Request $request, $conv)
    {
        $conversation = $this->viewableConversation($conv);
        try {
            $tag = TagService::attach($conversation, (string) $this->stringInput($request, 'name'), auth()->user());
        } catch (TagException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }
        return response()->json(['status' => 'ok', 'tag' => $this->tagJson($tag), 'tags' => $this->tagsJson($conversation)]);
    }

    /**
     * POST: remove a tag from a conversation. The answer is the same whether
     * or not a tag with that id exists, so ids cannot be probed.
     */
    public function remove(Request $request, $conv)
    {
        $conversation = $this->viewableConversation($conv);
        $tag_id = $this->idInput($request, 'tag_id');
        if ($tag_id === null) {
            return response()->json(['status' => 'error', 'message' => __('Unknown tag.')], 422);
        }
        $tag = Tag::find($tag_id);
        if ($tag) {
            TagService::detach($conversation, $tag, auth()->user());
        }
        return response()->json(['status' => 'ok', 'tags' => $this->tagsJson($conversation)]);
    }

    /** GET: names for the autocomplete, limited to tags the user may see. */
    public function suggest(Request $request)
    {
        $q = $this->stringInput($request, 'q');
        if ($q === null) {
            return response()->json(['status' => 'error', 'tags' => []], 422);
        }
        $tags = TagService::suggest($q, auth()->user(), 10);
        return response()->json(['tags' => $tags->map(function ($t) {
            return $this->tagJson($t);
        })->values()]);
    }

    /** GET: manage page (admins). */
    public function manage()
    {
        $this->adminOnly();
        return view('tags::manage', [
            'tags' => TagService::allWithCounts(),
            'colors' => Tag::$colors,
        ]);
    }

    /** POST: rename and/or recolour (admins). */
    public function update(Request $request, $id)
    {
        $this->adminOnly();
        $tag = Tag::findOrFail($id);
        try {
            if ($request->has('name')) {
                TagService::rename($tag, $request->input('name'));
            }
            if ($request->has('color')) {
                TagService::setColor($tag, $request->input('color'));
            }
        } catch (TagException $e) {
            return $this->back($e->getMessage(), false);
        }
        return $this->back(__('Tag saved.'));
    }

    /** POST: merge this tag into another (admins). */
    public function merge(Request $request, $id)
    {
        $this->adminOnly();
        $from = Tag::findOrFail($id);
        $into_id = $this->idInput($request, 'into_id');
        if ($into_id === null) {
            return $this->back(__('Choose a tag to merge into.'), false);
        }
        $into = Tag::findOrFail($into_id);
        try {
            TagService::merge($from, $into);
        } catch (TagException $e) {
            return $this->back($e->getMessage(), false);
        }
        return $this->back(__('Merged ":from" into ":into".', ['from' => $from->name, 'into' => $into->name]));
    }

    /** POST: delete a tag (admins). */
    public function delete($id)
    {
        $this->adminOnly();
        $tag = Tag::findOrFail($id);
        TagService::delete($tag);
        return $this->back(__('Deleted the tag ":name".', ['name' => $tag->name]));
    }

    /**
     * A request parameter as a string: '' when missing, null when it is not
     * a plain value (an array, for example).
     */
    protected function stringInput(Request $request, $key)
    {
        $value = $request->input($key, '');
        if ($value === null) {
            return '';
        }
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return null;
    }

    /** A request parameter as a positive id, or null. */
    protected function idInput(Request $request, $key)
    {
        $value = $request->input($key);
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value) && (int) $value <= 4294967295) {
            return (int) $value;
        }
        return null;
    }

    protected function viewableConversation($id)
    {
        $conversation = \App\Conversation::findOrFail($id);
        if (!auth()->user()->can('view', $conversation)) {
            abort(403);
        }
        return $conversation;
    }

    protected function adminOnly()
    {
        if (!auth()->user() || !auth()->user()->isAdmin()) {
            abort(403);
        }
    }

    /** Text that is safe to put in a floating flash message (HTML escaped, link syntax disabled). */
    public static function flashSafe($text)
    {
        return str_replace(['[', ']', '(', ')'], ['&#91;', '&#93;', '&#40;', '&#41;'], e((string) $text));
    }

    protected function back($message, $ok = true)
    {
        // Core prints floating flash messages as raw HTML, and its JavaScript also turns
        // [text](url) into a link, so a tag name like "[x](javascript:...)" would become a
        // clickable link. Escape the HTML and turn the link characters into entities.
        \Session::flash($ok ? 'flash_success_floating' : 'flash_error_floating', self::flashSafe($message));
        return redirect()->route('tags.manage');
    }

    protected function tagJson(Tag $tag)
    {
        return ['id' => $tag->id, 'name' => $tag->name, 'color' => $tag->hex(), 'url' => $tag->searchUrl()];
    }

    protected function tagsJson($conversation)
    {
        return TagService::tagsFor($conversation->id)->map(function ($t) {
            return $this->tagJson($t);
        })->values();
    }
}
