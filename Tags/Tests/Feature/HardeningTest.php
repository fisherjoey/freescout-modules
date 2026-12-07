<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Tags\Entities\Tag;
use Modules\Tags\Http\Controllers\TagsController;
use Modules\Tags\Services\TagException;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

/** Malformed request parameters, and concurrent attaches. */
class HardeningTest extends TestCase
{
    protected function tearDown(): void
    {
        \Eventy::removeAllActions(TagService::HOOK_BEFORE_LINK_INSERT);
        parent::tearDown();
    }

    private function ctl()
    {
        return $this->app->make(TagsController::class);
    }

    // L2: array-valued parameters.

    public function test_array_query_on_suggest_is_a_422_not_a_crash()
    {
        \Auth::login($this->makeUser(true));
        TagService::findOrCreate('a tag');
        $res = $this->ctl()->suggest(Request::create('/tags/suggest', 'GET', ['q' => ['a']]));
        $this->assertSame(422, $res->getStatusCode());
        $this->assertSame([], $res->getData(true)['tags']);
    }

    public function test_array_name_on_add_is_a_422()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        $res = $this->ctl()->add(Request::create('/', 'POST', ['name' => ['x' => 'y']]), $c->id);
        $this->assertSame(422, $res->getStatusCode());
        $this->assertSame([], $this->tagNames($c));
    }

    public function test_array_tag_id_on_remove_is_a_422_and_removes_nothing()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        $tag = TagService::attach($c, 'stays');
        // (int) of a non-empty array is 1, so a cast would pick some other tag.
        foreach ([[$tag->id], 'abc', '1e3', ''] as $bad) {
            $res = $this->ctl()->remove(Request::create('/', 'POST', ['tag_id' => $bad]), $c->id);
            $this->assertSame(422, $res->getStatusCode(), json_encode($bad));
        }
        $this->assertSame(['stays'], $this->tagNames($c));
    }

    public function test_array_into_id_on_merge_is_refused()
    {
        \Auth::login($this->makeUser(true));
        $from = TagService::findOrCreate('from');
        $into = TagService::findOrCreate('into');
        $res = $this->ctl()->merge(Request::create('/', 'POST', ['into_id' => [$into->id]]), $from->id);
        $this->assertSame(302, $res->getStatusCode());
        $this->assertNotNull(session('flash_error_floating'));
        $this->assertNotNull(Tag::find($from->id));
    }

    public function test_array_name_or_colour_on_update_is_refused()
    {
        \Auth::login($this->makeUser(true));
        $tag = TagService::findOrCreate('keep');
        $this->ctl()->update(Request::create('/', 'POST', ['name' => ['x']]), $tag->id);
        $this->ctl()->update(Request::create('/', 'POST', ['color' => ['red']]), $tag->id);
        $this->assertSame(['keep', null], [$tag->fresh()->name, $tag->fresh()->color]);
    }

    public function test_array_tag_search_filter_is_dropped_by_the_hook()
    {
        $filters = \Eventy::filter('search.filters', ['tag' => ['a']], \App\Conversation::SEARCH_MODE_CONV, null);
        $this->assertArrayNotHasKey('tag', $filters);
    }

    // L6: concurrent attaches.

    public function test_attach_is_idempotent_when_another_request_links_the_tag_first()
    {
        $c = $this->conversation();
        $tag = TagService::findOrCreate('raced');
        // Another request inserts the same link between our check and our insert.
        \Eventy::addAction(TagService::HOOK_BEFORE_LINK_INSERT, function ($conversation, $t) {
            \DB::table(TagService::LINK_TABLE)->insert([
                'conversation_id' => $conversation->id, 'tag_id' => $t->id, 'user_id' => null, 'created_at' => now(),
            ]);
        }, 20, 2);

        $result = TagService::attach($c, 'Raced');

        $this->assertSame($tag->id, $result->id);
        $this->assertSame(['raced'], $this->tagNames($c));
        // The other request wrote its own line item; we do not add a second one.
        $this->assertCount(0, $this->lineItems($c));
        // The connection is still usable afterwards.
        $this->assertSame(1, \DB::table(TagService::LINK_TABLE)->where('conversation_id', $c->id)->count());
    }

    public function test_attach_through_the_controller_survives_the_race()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));
        \Eventy::addAction(TagService::HOOK_BEFORE_LINK_INSERT, function ($conversation, $t) {
            \DB::table(TagService::LINK_TABLE)->insert([
                'conversation_id' => $conversation->id, 'tag_id' => $t->id, 'user_id' => null, 'created_at' => now(),
            ]);
        }, 20, 2);
        $res = $this->ctl()->add(Request::create('/', 'POST', ['name' => 'brand new']), $c->id);
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame(['brand new'], array_column($res->getData(true)['tags'], 'name'));
    }

    public function test_attaching_twice_never_throws()
    {
        $c = $this->conversation();
        TagService::attach($c, 'twice');
        TagService::attach($c, 'twice');
        $this->assertSame(['twice'], $this->tagNames($c));
    }

    public function test_cap_boundary()
    {
        $c = $this->conversation();
        for ($i = 1; $i < Tag::MAX_PER_CONVERSATION; $i++) {
            TagService::attach($c, 'tag' . $i);
        }
        // The last free slot can be used.
        TagService::attach($c, 'last');
        $this->assertCount(Tag::MAX_PER_CONVERSATION, $this->tagNames($c));
        try {
            TagService::attach($c, 'over');
            $this->fail('accepted a tag over the limit');
        } catch (TagException $e) {
        }
        $this->assertCount(Tag::MAX_PER_CONVERSATION, $this->tagNames($c));
        $this->assertNull(Tag::findByName('over'));
    }

    public function test_cap_is_checked_while_holding_a_lock_on_the_conversation()
    {
        $c = $this->conversation();
        $prefix = \DB::getTablePrefix();
        \DB::enableQueryLog();
        \DB::flushQueryLog();
        TagService::attach($c, 'locked');
        $log = array_column(\DB::getQueryLog(), 'query');
        \DB::disableQueryLog();

        $lock = null;
        $count = null;
        $insert = null;
        foreach ($log as $i => $sql) {
            $s = strtolower($sql);
            if ($lock === null && preg_match('/from [`"]?' . $prefix . 'conversations[`"]? .*for update/', $s)) {
                $lock = $i;
            }
            // The authoritative read of the conversation's links: a locking one.
            if ($count === null && strpos($s, 'select') === 0 && strpos($s, 'tg_conversation_tag') !== false && strpos($s, 'for update') !== false) {
                $count = $i;
            }
            if ($insert === null && strpos($s, 'insert into') === 0 && strpos($s, 'tg_conversation_tag') !== false) {
                $insert = $i;
            }
        }
        $this->assertNotNull($lock, "no row lock on the conversation:\n" . implode("\n", $log));
        $this->assertNotNull($count);
        $this->assertNotNull($insert);
        $this->assertLessThan($count, $lock, 'lock taken after the count');
        $this->assertLessThan($insert, $count);
    }

    public function test_cap_counts_links_added_by_another_request()
    {
        $c = $this->conversation();
        for ($i = 1; $i < Tag::MAX_PER_CONVERSATION; $i++) {
            TagService::attach($c, 'tag' . $i);
        }
        $other = TagService::findOrCreate('slipped in');
        // A link that lands after our first look but before we take the lock
        // must still count against the limit.
        \Eventy::addAction(TagService::HOOK_BEFORE_LOCK, function ($conversation) use ($other) {
            \DB::table(TagService::LINK_TABLE)->insert([
                'conversation_id' => $conversation->id, 'tag_id' => $other->id, 'user_id' => null, 'created_at' => now(),
            ]);
        }, 20, 1);
        try {
            TagService::attach($c, 'one more');
            $this->fail('the limit was exceeded');
        } catch (TagException $e) {
        } finally {
            \Eventy::removeAllActions(TagService::HOOK_BEFORE_LOCK);
        }
        $this->assertCount(Tag::MAX_PER_CONVERSATION, $this->tagNames($c));
    }
}
