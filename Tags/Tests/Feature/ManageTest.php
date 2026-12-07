<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Modules\Tags\Entities\Tag;
use Modules\Tags\Services\TagException;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

class ManageTest extends TestCase
{
    public function test_rename_changes_the_name_everywhere()
    {
        $c = $this->conversation();
        $tag = TagService::attach($c, 'old');
        TagService::rename($tag, '  New name ');

        $this->assertSame(['New name'], $this->tagNames($c));
        $this->assertNull(Tag::findByName('old'));
        $this->assertSame($tag->id, Tag::findByName('NEW NAME')->id);
    }

    public function test_rename_may_change_only_the_case()
    {
        $tag = TagService::findOrCreate('vip');
        TagService::rename($tag, 'VIP');
        $this->assertSame('VIP', $tag->fresh()->name);
    }

    public function test_rename_to_another_tags_name_is_refused()
    {
        $a = TagService::findOrCreate('alpha');
        TagService::findOrCreate('Beta');
        try {
            TagService::rename($a, 'BETA');
            $this->fail('rename onto an existing name was accepted');
        } catch (TagException $e) {
            $this->assertStringContainsString('Merge', $e->getMessage());
        }
        $this->assertSame('alpha', $a->fresh()->name);
    }

    public function test_rename_respects_the_name_rules()
    {
        $a = TagService::findOrCreate('alpha');
        $this->expectException(TagException::class);
        TagService::rename($a, '   ');
    }

    public function test_recolour_and_reset_to_grey()
    {
        $tag = TagService::findOrCreate('c');
        TagService::setColor($tag, 'purple');
        $this->assertSame('purple', $tag->fresh()->color);
        TagService::setColor($tag, '');
        $this->assertNull($tag->fresh()->color);
    }

    public function test_merge_moves_every_conversation_and_deletes_the_source()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        $both = $this->conversation();
        $from = TagService::attach($a, 'T1');
        TagService::attach($b, 'T1');
        TagService::attach($both, 'T1');
        $into = TagService::attach($both, 'T1 slip');

        $moved = TagService::merge($from, $into);

        $this->assertSame(2, $moved);
        $this->assertNull(Tag::find($from->id));
        $this->assertSame(['T1 slip'], $this->tagNames($a));
        $this->assertSame(['T1 slip'], $this->tagNames($b));
        $this->assertSame(['T1 slip'], $this->tagNames($both));
        $this->assertSame(3, $into->conversationsCount());
        $this->assertSame(0, \DB::table('tg_conversation_tag')->where('tag_id', $from->id)->count());
    }

    public function test_merge_into_itself_is_refused()
    {
        $tag = TagService::findOrCreate('x');
        $this->expectException(TagException::class);
        TagService::merge($tag, $tag);
    }

    public function test_merge_keeps_other_tags()
    {
        $c = $this->conversation();
        $from = TagService::attach($c, 'a');
        TagService::attach($c, 'other');
        $into = TagService::findOrCreate('b');

        TagService::merge($from, $into);

        $this->assertSame(['b', 'other'], $this->tagNames($c));
    }

    public function test_delete_removes_the_tag_from_every_conversation()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        $tag = TagService::attach($a, 'doomed');
        TagService::attach($b, 'doomed');
        TagService::attach($b, 'stays');

        TagService::delete($tag);

        $this->assertNull(Tag::find($tag->id));
        $this->assertSame([], $this->tagNames($a));
        $this->assertSame(['stays'], $this->tagNames($b));
    }

    public function test_counts_on_the_manage_list()
    {
        $a = $this->conversation();
        $b = $this->conversation();
        TagService::attach($a, 'two');
        TagService::attach($b, 'two');
        TagService::attach($a, 'one');
        TagService::findOrCreate('zero');

        $counts = TagService::allWithCounts()->pluck('conversations_count', 'name')->all();
        $this->assertSame(['one' => 1, 'two' => 2, 'zero' => 0], $counts);
    }
}
