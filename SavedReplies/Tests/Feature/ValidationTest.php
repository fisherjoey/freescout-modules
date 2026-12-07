<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\SavedReplies\Tests\Feature;

use Modules\SavedReplies\Services\SavedReplyService as S;
use Modules\SavedReplies\Tests\TestCase;

class ValidationTest extends TestCase
{
    public function test_valid_personal_input_passes_and_is_cleaned()
    {
        list($errors, $data) = S::validate(['name' => '  Hello  ', 'body' => '<p>Hi</p><script>x()</script>', 'mailbox_id' => ''], $this->makeUser());
        $this->assertSame([], $errors);
        $this->assertSame('Hello', $data['name']);
        $this->assertNull($data['mailbox_id']);
        $this->assertStringNotContainsString('script', $data['body']);
    }

    public function test_name_is_required()
    {
        list($errors) = S::validate(['name' => '   ', 'body' => '<p>x</p>'], $this->makeUser());
        $this->assertArrayHasKey('name', $errors);
    }

    public function test_name_has_a_length_limit()
    {
        list($errors) = S::validate(['name' => str_repeat('a', 151), 'body' => '<p>x</p>'], $this->makeUser());
        $this->assertArrayHasKey('name', $errors);
        list($errors) = S::validate(['name' => str_repeat('a', 150), 'body' => '<p>x</p>'], $this->makeUser());
        $this->assertArrayNotHasKey('name', $errors);
    }

    public function test_body_that_is_empty_after_cleaning_is_rejected()
    {
        list($errors) = S::validate(['name' => 'n', 'body' => '<div><br></div><script>alert(1)</script>'], $this->makeUser());
        $this->assertArrayHasKey('body', $errors);
    }

    public function test_body_has_a_length_limit()
    {
        list($errors) = S::validate(['name' => 'n', 'body' => '<p>' . str_repeat('a', 65001) . '</p>'], $this->makeUser());
        $this->assertArrayHasKey('body', $errors);
    }

    public function test_unknown_or_malformed_mailbox_is_rejected()
    {
        $admin = $this->makeUser(true);
        list($errors) = S::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => 999999], $admin);
        $this->assertArrayHasKey('mailbox_id', $errors);
        list($errors) = S::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => '1 or 1=1'], $admin);
        $this->assertArrayHasKey('mailbox_id', $errors);
    }

    public function test_shared_reply_needs_mailbox_access()
    {
        $mb = $this->makeMailbox();
        $u = $this->allowEditing($this->makeUser());
        list($errors) = S::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => $mb->id], $u);
        $this->assertArrayHasKey('mailbox_id', $errors);

        $this->grant($u, $mb);
        list($errors, $data) = S::validate(['name' => 'n', 'body' => 'x', 'mailbox_id' => (string) $mb->id], $u);
        $this->assertSame([], $errors);
        $this->assertSame($mb->id, $data['mailbox_id']);
    }
}
