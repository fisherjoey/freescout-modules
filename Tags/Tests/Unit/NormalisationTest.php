<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Unit;

use Modules\Tags\Entities\Tag;
use Modules\Tags\Services\TagException;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;

class NormalisationTest extends TestCase
{
    public function test_names_are_trimmed_and_inner_whitespace_collapsed()
    {
        $this->assertSame('tax return 2026', TagService::normalize("  tax \t return\n 2026  "));
    }

    public function test_control_characters_are_removed()
    {
        $this->assertSame('a b', TagService::normalize("a\x00\x07b"));
        // Zero-width and direction-override characters are format characters.
        $this->assertSame('a b', TagService::normalize("a\u{200B}b"));
        $this->assertSame('ab', TagService::normalize("\u{202E}ab"));
    }

    public function test_non_strings_and_invalid_utf8_normalise_to_empty()
    {
        $this->assertSame('', TagService::normalize(['x']));
        $this->assertSame('', TagService::normalize(null));
        $this->assertSame('', TagService::normalize("\xC3\x28"));
        $this->assertSame('42', TagService::normalize(42));
    }

    public function test_empty_name_is_rejected()
    {
        $this->expectException(TagException::class);
        TagService::validName("   \n ");
    }

    public function test_fifty_characters_is_allowed_fifty_one_is_not()
    {
        $this->assertSame(str_repeat('é', 50), TagService::validName(str_repeat('é', 50)));
        $this->expectException(TagException::class);
        TagService::validName(str_repeat('é', 51));
    }

    public function test_length_is_checked_after_trimming()
    {
        $this->assertSame(str_repeat('a', 50), TagService::validName('   ' . str_repeat('a', 50) . '   '));
    }

    public function test_only_palette_colours_are_accepted()
    {
        $this->assertNull(TagService::validColor(''));
        $this->assertNull(TagService::validColor(null));
        $this->assertSame('green', TagService::validColor('green'));
        $this->expectException(TagException::class);
        TagService::validColor('#ff0000;background:url(x)');
    }

    public function test_hex_is_always_a_palette_value()
    {
        $tag = new Tag(['name' => 'x', 'name_key' => 'x', 'color' => 'blue']);
        $this->assertSame(Tag::$colors['blue'], $tag->hex());
        $tag->color = 'red;evil';
        $this->assertSame(Tag::DEFAULT_COLOR, $tag->hex());
        $tag->color = null;
        $this->assertSame(Tag::DEFAULT_COLOR, $tag->hex());
    }

    public function test_names_are_unique_ignoring_case()
    {
        $a = TagService::findOrCreate('Urgent');
        $b = TagService::findOrCreate('URGENT');
        $c = TagService::findOrCreate('  urgent ');
        $this->assertSame($a->id, $b->id);
        $this->assertSame($a->id, $c->id);
        $this->assertSame('Urgent', $b->name);
        $this->assertSame(1, Tag::count());
    }

    public function test_case_insensitive_for_non_ascii_letters()
    {
        $a = TagService::findOrCreate('ÉTÉ');
        $this->assertSame($a->id, TagService::findOrCreate('été')->id);
    }

    public function test_accented_and_plain_names_are_different_tags()
    {
        $a = TagService::findOrCreate('cafe');
        $b = TagService::findOrCreate('café');
        $this->assertNotSame($a->id, $b->id);
    }

    public function test_database_rejects_a_duplicate_key()
    {
        TagService::findOrCreate('dup');
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::transaction(function () {
            Tag::create(['name' => 'DUP', 'name_key' => 'dup']);
        });
    }
}
