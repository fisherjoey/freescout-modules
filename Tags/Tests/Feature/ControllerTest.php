<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Tags\Entities\Tag;
use Modules\Tags\Http\Controllers\TagsController;
use Modules\Tags\Services\TagService;
use Modules\Tags\Tests\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ControllerTest extends TestCase
{
    private function ctl()
    {
        return $this->app->make(TagsController::class);
    }

    private function post(array $data = [])
    {
        return Request::create('/', 'POST', $data);
    }

    private function assertForbidden(callable $fn)
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            return;
        }
        $this->fail('Expected a 403');
    }

    public function test_member_can_tag_and_untag_a_conversation_in_their_mailbox()
    {
        $c = $this->conversation();
        \Auth::login($this->memberOf($c));

        $res = $this->ctl()->add($this->post(['name' => 'From portal']), $c->id);
        $this->assertSame(200, $res->getStatusCode());
        $data = $res->getData(true);
        $this->assertSame('From portal', $data['tag']['name']);
        $this->assertSame(['From portal'], array_column($data['tags'], 'name'));

        $this->ctl()->remove($this->post(['tag_id' => $data['tag']['id']]), $c->id);
        $this->assertSame([], $this->tagNames($c));
    }

    public function test_cannot_tag_a_conversation_you_cannot_view()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(false));

        $this->assertForbidden(function () use ($c) {
            $this->ctl()->add($this->post(['name' => 'sneaky']), $c->id);
        });
        $this->assertSame([], $this->tagNames($c));
        $this->assertNull(Tag::findByName('sneaky'));
    }

    public function test_cannot_untag_a_conversation_you_cannot_view()
    {
        $c = $this->conversation();
        $tag = TagService::attach($c, 'keep');
        \Auth::login($this->makeUser(false));

        $this->assertForbidden(function () use ($c, $tag) {
            $this->ctl()->remove($this->post(['tag_id' => $tag->id]), $c->id);
        });
        $this->assertSame(['keep'], $this->tagNames($c));
    }

    public function test_validation_errors_come_back_as_422_json()
    {
        $c = $this->conversation();
        \Auth::login($this->makeUser(true));

        $res = $this->ctl()->add($this->post(['name' => str_repeat('a', 51)]), $c->id);
        $this->assertSame(422, $res->getStatusCode());
        $this->assertSame('error', $res->getData(true)['status']);

        $res = $this->ctl()->add($this->post(['name' => ['array']]), $c->id);
        $this->assertSame(422, $res->getStatusCode());
    }

    public function test_suggest_returns_matching_names()
    {
        // Non-admins only get tags that are on a conversation they can open.
        $c = $this->conversation();
        \Auth::login($this->memberOf($c));
        TagService::attach($c, 'Prep done');
        TagService::attach($c, 'Review');

        $data = $this->ctl()->suggest(Request::create('/', 'GET', ['q' => 'pre']))->getData(true);
        $this->assertSame(['Prep done'], array_column($data['tags'], 'name'));
    }

    public function test_manage_actions_are_admin_only()
    {
        $tag = TagService::findOrCreate('locked');
        $other = TagService::findOrCreate('other');
        \Auth::login($this->makeUser(false));

        $this->assertForbidden(function () {
            $this->ctl()->manage();
        });
        $this->assertForbidden(function () use ($tag) {
            $this->ctl()->update($this->post(['name' => 'renamed']), $tag->id);
        });
        $this->assertForbidden(function () use ($tag, $other) {
            $this->ctl()->merge($this->post(['into_id' => $other->id]), $tag->id);
        });
        $this->assertForbidden(function () use ($tag) {
            $this->ctl()->delete($tag->id);
        });

        $this->assertSame('locked', $tag->fresh()->name);
        $this->assertNotNull(Tag::find($other->id));
    }

    public function test_admin_can_rename_recolour_merge_and_delete()
    {
        \Auth::login($this->makeUser(true));
        $c = $this->conversation();
        $a = TagService::attach($c, 'a');
        $b = TagService::findOrCreate('b');
        $d = TagService::findOrCreate('d');

        $this->ctl()->update($this->post(['name' => 'A1', 'color' => 'red']), $a->id);
        $this->assertSame(['A1', 'red'], [$a->fresh()->name, $a->fresh()->color]);

        $this->ctl()->merge($this->post(['into_id' => $b->id]), $a->id);
        $this->assertSame(['b'], $this->tagNames($c));

        $this->ctl()->delete($d->id);
        $this->assertNull(Tag::find($d->id));
    }

    public function test_flash_text_cannot_form_a_markdown_link()
    {
        // Core's floating alert turns [text](url) into <a href="url">, so user text must not keep those characters.
        $safe = \Modules\Tags\Http\Controllers\TagsController::flashSafe('[click](javascript:alert(1)) <b>x</b>');

        $this->assertStringNotContainsString('](', $safe);
        $this->assertStringNotContainsString('[', $safe);
        $this->assertStringNotContainsString('(', $safe);
        $this->assertStringNotContainsString('<b>', $safe);
        $this->assertStringContainsString('&#91;click&#93;&#40;javascript:alert&#40;1&#41;&#41;', $safe);
    }

    public function test_bad_colour_is_refused_with_an_escaped_flash()
    {
        \Auth::login($this->makeUser(true));
        $tag = TagService::findOrCreate('t');
        TagService::findOrCreate('<b>taken</b>');

        $this->ctl()->update($this->post(['color' => 'url(evil)']), $tag->id);
        $this->assertNull($tag->fresh()->color);

        $this->ctl()->update($this->post(['name' => '<B>TAKEN</B>']), $tag->id);
        $flash = session('flash_error_floating');
        $this->assertStringContainsString('&lt;b&gt;taken&lt;/b&gt;', $flash);
        $this->assertStringNotContainsString('<b>', $flash);
    }

    public function test_manage_page_lists_counts_and_escapes_names()
    {
        \Auth::login($this->makeUser(true));
        $c = $this->conversation();
        TagService::attach($c, '<script>alert(1)</script>');

        $this->bindRequest(Request::create('/tags', 'GET'), 'tags.manage');
        $html = $this->ctl()->manage()->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertMatchesRegularExpression('/<td>1<\/td>/', $html);
    }

    public function test_manage_page_uses_modals_not_browser_dialogs()
    {
        \Auth::login($this->makeUser(true));
        $c = $this->conversation();
        TagService::attach($c, 'one');
        TagService::attach($c, '<i>two</i>');

        $this->bindRequest(Request::create('/tags', 'GET'), 'tags.manage');
        $html = $this->ctl()->manage()->render();

        $this->assertStringNotContainsString('confirm(', $html);
        $this->assertStringContainsString('id="tg-merge-modal"', $html);
        $this->assertStringContainsString('id="tg-delete-modal"', $html);
        // The count the delete dialog states comes from the server.
        $this->assertStringContainsString('data-count="1"', $html);
        // Names reach attributes escaped.
        $this->assertStringContainsString('data-name="&lt;i&gt;two&lt;/i&gt;"', $html);
        $this->assertStringNotContainsString('<i>two</i>', $html);
        $this->assertStringContainsString('<script nonce="' . \Helper::cspNonce() . '">', $html);
        // Every colour is offered as a submit button of the update form.
        $this->assertSame(2 * (count(Tag::$colors) + 1), substr_count($html, 'class="tg-swatch"'));
    }

    public function test_manage_page_empty_state()
    {
        \Auth::login($this->makeUser(true));
        $this->bindRequest(Request::create('/tags', 'GET'), 'tags.manage');
        $html = $this->ctl()->manage()->render();
        $this->assertStringContainsString('No tags yet', $html);
        $this->assertStringNotContainsString('id="tg-merge-modal"', $html);
    }
}
