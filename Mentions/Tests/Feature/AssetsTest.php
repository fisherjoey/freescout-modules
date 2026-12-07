<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests\Feature;

use Devfactory\Minify\Exceptions\FileNotExistException;
use Modules\Mentions\Tests\TestCase;

/**
 * The module's JS and CSS are served from public/modules/mentions, a symlink
 * that only `freescout:module-install` (or Manage > Modules) creates. Core's
 * Minify throws for a missing file and the layout then prints no script tag
 * for the whole bundle, jQuery included. These tests point core's public path
 * at a scratch directory, so the real install is never touched.
 */
class AssetsTest extends TestCase
{
    private $old_public;
    private $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->old_public = $this->app->make('path.public');
        $this->tmp = sys_get_temp_dir() . '/mentions-assets-' . bin2hex(random_bytes(6));
        foreach (['/js', '/css'] as $dir) {
            mkdir($this->tmp . $dir, 0777, true);
        }
        file_put_contents($this->tmp . '/js/jquery.js', '/* core */');
        file_put_contents($this->tmp . '/css/style.css', '/* core */');
        $this->app->instance('path.public', $this->tmp);
    }

    protected function tearDown(): void
    {
        $this->app->instance('path.public', $this->old_public);
        $this->rmdir($this->tmp);
        parent::tearDown();
    }

    private function rmdir($dir)
    {
        if (is_link($dir) || is_file($dir)) {
            unlink($dir);

            return;
        }
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $f) {
            $this->rmdir($dir . '/' . $f);
        }
        rmdir($dir);
    }

    private function installPublicFiles()
    {
        mkdir($this->tmp . '/modules/mentions/js', 0777, true);
        mkdir($this->tmp . '/modules/mentions/css', 0777, true);
        file_put_contents($this->tmp . '/modules/mentions/js/mentions.js', '/* m */');
        file_put_contents($this->tmp . '/modules/mentions/css/mentions.css', '/* m */');
    }

    public function test_core_drops_the_whole_bundle_when_one_listed_file_is_missing()
    {
        // The failure mode the guard exists for, shown on core's own code.
        $this->expectException(FileNotExistException::class);
        (string) \Minify::javascript(['/js/jquery.js', '/modules/not-installed/js/x.js']);
    }

    public function test_assets_are_listed_when_the_public_files_are_reachable()
    {
        $this->installPublicFiles();

        $this->assertContains('/modules/mentions/js/mentions.js', \Eventy::filter('javascripts', ['/js/jquery.js']));
        $this->assertContains('/modules/mentions/css/mentions.css', \Eventy::filter('stylesheets', ['/css/style.css']));
    }

    public function test_a_missing_public_link_leaves_core_scripts_and_styles_intact()
    {
        $js = \Eventy::filter('javascripts', ['/js/jquery.js']);
        $css = \Eventy::filter('stylesheets', ['/css/style.css']);

        $this->assertNotContains('/modules/mentions/js/mentions.js', $js);
        $this->assertNotContains('/modules/mentions/css/mentions.css', $css);
        // What layouts/app.blade.php does with the lists: must not throw.
        $this->assertStringContainsString('/js/jquery.js', (string) \Minify::javascript($js));
        $this->assertStringContainsString('/css/style.css', (string) \Minify::stylesheet($css));
    }

    public function test_a_dangling_public_link_counts_as_missing()
    {
        mkdir($this->tmp . '/modules', 0777, true);
        symlink($this->tmp . '/nowhere', $this->tmp . '/modules/mentions');

        $this->assertNotContains('/modules/mentions/js/mentions.js', \Eventy::filter('javascripts', ['/js/jquery.js']));
    }
}
