<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Modules\SavedReplies\Entities\SavedReply;
use Modules\SavedReplies\Tests\TestCase;

/**
 * FreeScout's official Saved Replies module stores its replies in a table
 * called `saved_replies` (core's 2026_10_16 attachment-token migration
 * updates `saved_replies.text`). This module must not use that table or the
 * other names that module is likely to use.
 */
class NamingTest extends TestCase
{
    public function test_uses_its_own_table()
    {
        $this->assertSame('sr_replies', (new SavedReply())->getTable());
        $this->assertTrue(Schema::hasTable('sr_replies'));
        $this->assertFalse(Schema::hasTable('saved_replies'));
    }

    public function test_migration_class_name_is_distinct()
    {
        $files = glob(__DIR__ . '/../../Database/Migrations/*.php');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('class CreateSrRepliesTable', file_get_contents($files[0]));
    }

    public function test_routes_urls_views_and_config_are_prefixed()
    {
        $names = [];
        foreach (app('router')->getRoutes() as $route) {
            $action = $route->getActionName();
            if (strpos($action, 'Modules\\SavedReplies\\') === 0) {
                $names[] = $route->getName();
                $this->assertStringStartsWith('sr/saved-replies', ltrim(preg_replace('#^' . preg_quote(trim(\Helper::getSubdirectory(), '/'), '#') . '#', '', $route->uri()), '/'));
            }
        }
        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertStringStartsWith('sr_replies.', $name);
        }
        $this->assertFalse(app('router')->has('savedreplies.index'));

        $this->assertTrue(view()->exists('sr_replies::index'));
        $this->assertFalse(view()->exists('savedreplies::index'));
        // (A "savedreplies" config key may still sit in a config cache built
        // before the rename, so only the new key is checked.)
        $this->assertSame(150, config('sr_replies.name_max'));
    }

    public function test_editor_button_uses_a_prefixed_key()
    {
        \Auth::login($this->makeUser());
        $js = \Modules\SavedReplies\Providers\SavedRepliesServiceProvider::editorScript();

        $this->assertStringContainsString('fs_conv_editor_buttons.sr_replies', $js);
        $this->assertStringNotContainsString('fs_conv_editor_buttons.savedreplies', $js);
        $this->assertStringNotContainsString("'savedreplies'", $js);
    }
}
