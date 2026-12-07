<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Modules\Tags\Entities\Tag;
use Modules\Tags\Services\TagException;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

class TaggingTest extends TestCase
{
    public function test_attach_creates_the_tag_and_links_it()
    {
        $c = $this->conversation();
        $tag = TagService::attach($c, ' T1 2026 ', $this->makeUser(true));

        $this->assertSame('T1 2026', $tag->name);
        $this->assertSame(['T1 2026'], $this->tagNames($c));
    }

    public function test_attach_reuses_an_existing_tag_whatever_the_case()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        $t1 = TagService::attach($a, 'Payroll');
        $t2 = TagService::attach($b, 'PAYROLL');

        $this->assertSame($t1->id, $t2->id);
        $this->assertSame(['Payroll'], $this->tagNames($b));
    }

    public function test_attaching_the_same_tag_twice_is_a_no_op()
    {
        $c = $this->conversation();
        TagService::attach($c, 'x');
        TagService::attach($c, 'X');

        $this->assertSame(['x'], $this->tagNames($c));
        $this->assertCount(1, $this->lineItems($c));
    }

    public function test_at_most_twenty_tags_per_conversation()
    {
        $c = $this->conversation();
        for ($i = 1; $i <= Tag::MAX_PER_CONVERSATION; $i++) {
            TagService::attach($c, 'tag' . $i);
        }
        try {
            TagService::attach($c, 'one too many');
            $this->fail('21st tag was accepted');
        } catch (TagException $e) {
            $this->assertStringContainsString('20', $e->getMessage());
        }
        $this->assertCount(20, $this->tagNames($c));
        // The refused tag was not created either.
        $this->assertNull(Tag::findByName('one too many'));
    }

    public function test_re_adding_an_existing_tag_at_the_limit_is_fine()
    {
        $c = $this->conversation();
        for ($i = 1; $i <= Tag::MAX_PER_CONVERSATION; $i++) {
            TagService::attach($c, 'tag' . $i);
        }
        $this->assertSame('tag5', TagService::attach($c, 'TAG5')->name);
    }

    public function test_invalid_names_do_not_create_anything()
    {
        $c = $this->conversation();
        foreach (['', '   ', str_repeat('x', 51)] as $bad) {
            try {
                TagService::attach($c, $bad);
                $this->fail('accepted ' . $bad);
            } catch (TagException $e) {
            }
        }
        $this->assertSame(0, Tag::count());
        $this->assertSame([], $this->tagNames($c));
    }

    public function test_detach_removes_only_that_conversations_link()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        $tag = TagService::attach($a, 'shared');
        TagService::attach($b, 'shared');

        $this->assertTrue(TagService::detach($a, $tag));
        $this->assertFalse(TagService::detach($a, $tag));

        $this->assertSame([], $this->tagNames($a));
        $this->assertSame(['shared'], $this->tagNames($b));
        $this->assertNotNull(Tag::find($tag->id));
    }

    public function test_adding_and_removing_leave_line_items()
    {
        $user = $this->makeUser(true, 'Ann');
        $c = $this->conversation();
        $tag = TagService::attach($c, 'Missing T4', $user);
        TagService::detach($c, $tag, $user);

        $items = $this->lineItems($c);
        $this->assertCount(2, $items);
        $this->assertSame(TagService::ACTION_TAG_ADDED, (int) $items[0]->action_type);
        $this->assertSame(TagService::ACTION_TAG_REMOVED, (int) $items[1]->action_type);
        $this->assertSame('Missing T4', $items[0]->action_data);
        $this->assertSame($user->id, $items[0]->created_by_user_id);
    }

    public function test_line_item_text_through_core()
    {
        $user = $this->makeUser(true, 'Ann');
        $c = $this->conversation();
        TagService::attach($c, 'Missing T4', $user);
        $thread = $this->lineItems($c)->first();

        $html = $thread->getActionText('', true, false, null, 'Ann');
        $this->assertSame('Ann added the tag <strong>Missing T4</strong>', $html);

        $text = $thread->getActionText('7', false, true, null, 'Ann');
        $this->assertSame('Ann added the tag "Missing T4" to conversation #7', $text);
    }

    public function test_line_item_text_is_escaped()
    {
        $c = $this->conversation();
        TagService::attach($c, '<img src=x onerror=alert(1)>:person');
        $html = $this->lineItems($c)->first()->getActionText('', true, false, null, 'Ann');

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;&#58;person', $html);
    }

    public function test_line_items_do_not_change_the_preview_or_thread_count()
    {
        $c = $this->conversation();
        $before = [$c->preview, $c->threads_count];
        TagService::attach($c, 'quiet');
        $c = $c->fresh();
        $this->assertSame($before, [$c->preview, $c->threads_count]);
    }

    public function test_other_line_items_are_left_alone()
    {
        $thread = new \App\Thread();
        $thread->type = \App\Thread::TYPE_LINEITEM;
        $thread->action_type = \App\Thread::ACTION_TYPE_STATUS_CHANGED;
        $this->assertSame('unchanged', TagService::actionText('unchanged', $thread, '', true));
    }

    public function test_tags_are_listed_alphabetically_ignoring_case()
    {
        $c = $this->conversation();
        TagService::attach($c, 'beta');
        TagService::attach($c, 'Alpha');
        TagService::attach($c, 'gamma');
        $this->assertSame(['Alpha', 'beta', 'gamma'], $this->tagNames($c));
    }

    public function test_tags_for_many_conversations_in_one_go()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        $n = $this->conversation();
        TagService::attach($a, 'one');
        TagService::attach($b, 'one');
        TagService::attach($b, 'two');

        $map = TagService::tagsForMany([$a->id, $b->id, $n->id]);
        $this->assertSame(['one'], $map[$a->id]->pluck('name')->all());
        $this->assertSame(['one', 'two'], $map[$b->id]->pluck('name')->all());
        $this->assertArrayNotHasKey($n->id, $map);
    }

    public function test_core_merge_carries_tags_to_the_surviving_conversation()
    {
        $user = $this->makeUser(true);
        $mb = $this->makeMailbox();
        $first = $this->conversation('first', $mb);
        $second = $this->conversation('second', $mb);
        TagService::attach($first, 'kept');
        TagService::attach($second, 'kept');
        TagService::attach($second, 'moved');

        $first->mergeConversations($second, $user);

        $this->assertSame(['kept', 'moved'], $this->tagNames($first));
    }

    public function test_deleting_a_conversation_forever_removes_its_links()
    {
        $c = $this->conversation();
        $tag = TagService::attach($c, 'gone');
        \App\Conversation::deleteConversationsForever([$c->id]);

        $this->assertSame(0, \DB::table('tg_conversation_tag')->where('tag_id', $tag->id)->count());
        $this->assertNotNull(Tag::find($tag->id));
    }

    public function test_suggest_prefers_prefix_matches_and_escapes_like_wildcards()
    {
        TagService::findOrCreate('return filed');
        TagService::findOrCreate('T1 return');
        TagService::findOrCreate('Retainer');
        TagService::findOrCreate('100% done');

        $admin = $this->makeUser(true);
        $this->assertSame(['Retainer', 'return filed', 'T1 return'], TagService::suggest('RET', $admin)->pluck('name')->all());
        $this->assertSame(['100% done'], TagService::suggest('%', $admin)->pluck('name')->all());
        $this->assertSame([], TagService::suggest('_', $admin)->pluck('name')->all());
        // No user, no suggestions.
        $this->assertSame([], TagService::suggest('RET', null)->pluck('name')->all());
    }
}
