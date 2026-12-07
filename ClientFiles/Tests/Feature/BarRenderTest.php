<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Tests\Feature;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Tests\TestCase;

class BarRenderTest extends TestCase
{
    private function bar($conversation)
    {
        $file = ClientFile::fileFor($conversation->id);
        return view('clientfiles::partials.bar', [
            'conversation' => $conversation,
            'file' => $file,
            'files' => ClientFile::where('customer_id', $conversation->customer_id)->get(),
            'stages' => Stage::ordered(),
        ])->render();
    }

    public function test_inline_script_carries_the_csp_nonce()
    {
        // Core sends a Content-Security-Policy with a per-request nonce. An inline
        // script without it never runs, which silently disables every control.
        \Auth::login($this->makeUser(true));
        $conv = $this->incoming($this->makeMailbox(), $this->makeCustomer());

        $html = $this->bar($conv);

        $this->assertMatchesRegularExpression('/<script\s+nonce="[^"]+"/', $html);
        $this->assertSame(substr_count($html, '<script'), preg_match_all('/<script\s+nonce="[^"]+"/', $html));
    }

    public function test_file_label_is_escaped()
    {
        \Auth::login($this->makeUser(true));
        $conv = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($conv->id);
        $file->label = '<img src=x onerror=alert(1)>';
        $file->save();

        $html = $this->bar($conv->fresh());

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
    }

    public function test_every_inline_script_of_the_module_carries_the_nonce()
    {
        // Bar with checklist and household, the household section on the
        // customer page, and the stage editor: each has its own inline script.
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $conv = $this->incoming($mb, $cust);
        \Modules\ClientFiles\Services\Households::create('Family', $cust, null);
        \Auth::login($this->makeUser(true));

        $pages = [];
        $pages['bar'] = \Modules\ClientFiles\Http\Controllers\ClientFilesController::barHtml($conv);
        ob_start();
        \Eventy::action('customer.profile.extra', $cust, '');
        $pages['profile'] = ob_get_clean();
        $this->bindRequest(\Illuminate\Http\Request::create('/client-files/stages', 'GET'), 'clientfiles.stages');
        $editor = $this->app->make(\Modules\ClientFiles\Http\Controllers\ClientFilesController::class)->stages()->render();
        $from = strpos($editor, 'cf-stages-form');
        $pages['editor'] = substr($editor, $from, strpos($editor, '</script>', $from) - $from + 9);

        foreach ($pages as $name => $html) {
            $this->assertGreaterThan(0, substr_count($html, '<script'), $name);
            $this->assertSame(substr_count($html, '<script'), preg_match_all('/<script\s+nonce="[^"]+"/', $html), $name);
        }
    }

    public function test_bar_values_in_scripts_are_json_encoded()
    {
        \Auth::login($this->makeUser(true));
        $conv = $this->incoming($this->makeMailbox(), $this->makeCustomer());

        $html = \Modules\ClientFiles\Http\Controllers\ClientFilesController::barHtml($conv);

        // CLI tests have no session token, so it may be null; either way a JSON literal.
        $this->assertMatchesRegularExpression('/var token = (null|"[^"]+");/', $html);
        $this->assertMatchesRegularExpression('/var base = "[^"]+";/', $html);
    }
}
