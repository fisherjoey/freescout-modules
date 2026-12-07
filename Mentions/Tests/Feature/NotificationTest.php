<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Tests\Feature;

use App\Subscription;
use App\User;
use Modules\Mentions\Services\MentionService;
use Modules\Mentions\Tests\TestCase;

class NotificationTest extends TestCase
{
    private $mailbox;
    private $author;
    private $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailbox = $this->makeMailbox();
        $this->author = $this->member($this->mailbox, 'Author');
        $this->conversation = $this->conv($this->mailbox);
    }

    private function noteWith($body)
    {
        $note = $this->note($this->conversation, $this->author, $body);
        $this->process();

        return $note;
    }

    public function test_a_mentioned_member_gets_one_bell_notification_and_one_email()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $note = $this->noteWith('<p>Please check ' . $this->tag($b) . '</p>');

        $this->assertSame([$b->id], $this->emailedIds());
        $rows = $this->bell($b);
        $this->assertCount(1, $rows);
        $data = json_decode($rows[0]->data, true);
        $this->assertSame($note->id, $data['thread_id']);
        $this->assertSame($this->conversation->id, $data['conversation_id']);
    }

    public function test_a_note_without_mentions_notifies_nobody()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $this->noteWith('<p>Plain note for @Bea Test</p>');

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($b));
    }

    public function test_duplicate_mentions_notify_once()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $this->noteWith($this->tag($b) . ' and again ' . $this->tag($b) . ' <a href="#mention-' . $b->id . '">@Bea</a>');

        $this->assertSame([$b->id], $this->emailedIds());
        $this->assertCount(1, $this->bell($b));
    }

    public function test_several_users_are_each_notified_once()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $c = $this->member($this->mailbox, 'Cal');

        $this->noteWith($this->tag($b) . ' ' . $this->tag($c) . ' ' . $this->tag($b));

        $this->assertSame([$b->id, $c->id], $this->emailedIds());
        $this->assertCount(1, $this->bell($b));
        $this->assertCount(1, $this->bell($c));
    }

    public function test_mentioning_yourself_does_nothing()
    {
        $this->noteWith('Note to self ' . $this->tag($this->author));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($this->author));
    }

    public function test_an_unknown_user_id_is_ignored_and_removed_from_the_note()
    {
        $note = $this->noteWith('Hi ' . $this->tag(987654, 'Ghost'));

        $this->assertSame([], $this->emailedIds());
        $this->assertStringNotContainsString('mention', $note->body);
        $this->assertStringContainsString('@Ghost', $note->body);
    }

    public function test_a_user_without_mailbox_access_is_not_notified_and_not_marked()
    {
        $outsider = $this->makeUser(false, 'Outsider');

        $note = $this->noteWith('Hi ' . $this->tag($outsider));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($outsider));
        $this->assertStringNotContainsString('mention', $note->body);
    }

    public function test_a_user_from_another_mailbox_is_not_notified()
    {
        $other_box = $this->makeMailbox();
        $other = $this->member($other_box, 'Elsewhere');

        $this->noteWith('Hi ' . $this->tag($other));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($other));
    }

    public function test_disabled_and_deleted_users_are_not_notified()
    {
        $disabled = $this->member($this->mailbox, 'Dis');
        $disabled->status = User::STATUS_DISABLED;
        $disabled->save();
        $deleted = $this->member($this->mailbox, 'Del');
        $deleted->status = User::STATUS_DELETED;
        $deleted->save();

        $this->noteWith($this->tag($disabled) . ' ' . $this->tag($deleted));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($disabled));
        $this->assertCount(0, $this->bell($deleted));
    }

    public function test_an_admin_without_explicit_mailbox_membership_is_notified()
    {
        $admin = $this->makeUser(true, 'Boss');

        $this->noteWith('FYI ' . $this->tag($admin));

        $this->assertSame([$admin->id], $this->emailedIds());
        $this->assertCount(1, $this->bell($admin));
    }

    public function test_a_user_who_sees_only_assigned_conversations_is_not_notified_about_others()
    {
        $limited = $this->member($this->mailbox, 'Lim');
        $limited->permissions = [User::PERM_ONLY_ASSIGNED_TICKETS => true];
        $limited->save();

        $this->noteWith('See ' . $this->tag($limited));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($limited));
    }

    public function test_a_follower_who_is_also_mentioned_gets_one_email_and_one_bell_row()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $b->followConversation($this->conversation->id);

        $this->noteWith('Look ' . $this->tag($b));

        $this->assertSame([$b->id], $this->emailedIds());
        $this->assertCount(1, $this->bell($b));
    }

    public function test_the_filter_never_adds_a_user_twice_to_a_list()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $note = $this->note($this->conversation, $this->author, 'Look ' . $this->tag($b));
        // Core put Bea in the email list already (as a follower would be),
        // as a separately loaded model.
        $lists = [Subscription::MEDIUM_EMAIL => [User::find($b->id)]];

        $lists = MentionService::addMentionedUsers($lists, Subscription::EVENT_TYPE_USER_ADDED_NOTE, [], $note);

        $this->assertCount(1, $lists[Subscription::MEDIUM_EMAIL]);
        $this->assertCount(1, $lists[Subscription::MEDIUM_MENU]);
    }

    public function test_a_note_is_handed_to_core_only_once()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $note = $this->note($this->conversation, $this->author, 'Look ' . $this->tag($b));

        $first = MentionService::addMentionedUsers([], Subscription::EVENT_TYPE_USER_ADDED_NOTE, [], $note);
        $second = MentionService::addMentionedUsers([], Subscription::EVENT_TYPE_USER_ADDED_NOTE, [], $note);

        $this->assertCount(1, $first[Subscription::MEDIUM_MENU]);
        $this->assertSame([], $second);
    }

    public function test_other_event_types_are_left_alone()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $note = $this->note($this->conversation, $this->author, 'Look ' . $this->tag($b));

        foreach ([Subscription::EVENT_TYPE_USER_REPLIED, Subscription::EVENT_TYPE_UPDATED, Subscription::EVENT_TYPE_ASSIGNED] as $type) {
            $this->assertSame([], MentionService::addMentionedUsers([], $type, [], $note));
        }
    }

    public function test_opting_out_of_mention_emails_keeps_the_bell_notification()
    {
        $b = $this->member($this->mailbox, 'Bea');
        Subscription::where('user_id', $b->id)->where('event', MentionService::EVENT_MENTIONED)->delete();

        $this->noteWith('Look ' . $this->tag($b));

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(1, $this->bell($b));
    }

    public function test_new_users_are_subscribed_to_mention_emails_by_default()
    {
        $b = $this->makeUser(false, 'Fresh');
        $this->assertTrue(MentionService::wantsEmail($b));
    }

    public function test_a_reply_mentioning_a_user_notifies_nobody()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $this->reply($this->conversation, $this->author, '<p>Hello ' . $this->tag($b) . '</p>');
        $this->process();

        $this->assertNotContains($b->id, $this->emailedIds());
        $this->assertCount(0, $this->bell($b));
        $this->assertSame([], MentionService::$pending);
    }

    public function test_a_reply_never_carries_a_marker_to_the_customer()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $reply = $this->reply($this->conversation, $this->author,
            '<p>Hello <span class="fs-mention" data-mention-id="' . $b->id . '">@Bea Test</span> and <a href="#mention-' . $b->id . '" title="x">@B</a></p>');

        foreach ([$reply->body, $reply->getCleanBody(), $reply->getCleanBody('', true)] as $html) {
            $this->assertStringNotContainsString('mention', $html);
            $this->assertStringNotContainsString('data-', $html);
            $this->assertStringNotContainsString((string) $b->id . '"', $html);
        }
        $this->assertSame('<p>Hello @Bea Test and @B</p>', $reply->body);
    }

    public function test_a_marker_added_to_a_reply_later_is_also_stripped()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $reply = $this->reply($this->conversation, $this->author, '<p>Hello</p>');

        $reply->body = '<p>Hello ' . $this->tag($b) . '</p>';
        $reply->save();

        $this->assertStringNotContainsString('mention', $reply->fresh()->body);
    }

    public function test_the_note_is_stored_with_the_canonical_marker_and_server_name()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $note = $this->noteWith('<p>Hi ' . $this->tag($b, 'The CEO') . '</p>');

        $this->assertSame('<p>Hi <a href="#mention-' . $b->id . '">@Bea Test</a></p>', $note->body);
    }

    public function test_the_canonical_marker_survives_core_sanitising()
    {
        $b = $this->member($this->mailbox, 'Bea');

        $note = $this->noteWith('<p>Hi ' . $this->tag($b) . '</p>');

        $this->assertStringContainsString('<a href="#mention-' . $b->id . '">@Bea Test</a>', $note->getCleanBody());
    }

    public function test_an_edited_note_body_is_normalised_again()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $outsider = $this->makeUser(false, 'Out');
        $note = $this->noteWith('<p>first</p>');

        $note->body = '<p>' . $this->tag($b, 'x') . ' ' . $this->tag($outsider) . '</p>';
        $note->save();

        $this->assertSame('<p><a href="#mention-' . $b->id . '">@Bea Test</a> @Out Test</p>', $note->fresh()->body);
    }

    public function test_bell_text_says_mentioned_you_only_to_the_mentioned_user()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $c = $this->member($this->mailbox, 'Cal');
        $note = $this->noteWith('Look ' . $this->tag($b));
        $number = $this->conversation->number;

        $this->assertStringContainsString('mentioned you in conversation #' . $number, $note->getActionDescription($number, true, $b));
        $this->assertStringContainsString('added a note', $note->getActionDescription($number, true, $c));
    }

    public function test_bell_text_escapes_the_author_name()
    {
        $evil = $this->member($this->mailbox, '<img src=x onerror=alert(1)>');
        $b = $this->member($this->mailbox, 'Bea');
        $note = $this->note($this->conversation, $evil, 'Look ' . $this->tag($b));

        $html = $note->getActionDescription($this->conversation->number, true, $b);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('lt;img', $html);
        $this->assertStringContainsString('mentioned you', $html);
    }

    public function test_a_crafted_display_name_cannot_inject_html_into_the_rendered_note()
    {
        $evil = $this->member($this->mailbox, '<script>x');
        $note = $this->noteWith('Hi ' . $this->tag($evil));

        $html = \Eventy::filter('thread.body_output', $note->getBodyWithFormatedLinks(), $note, $this->conversation, $this->mailbox);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<span class="fs-mention" data-mention-id="' . $evil->id . '">@&lt;script&gt;x Test</span>', $html);
    }

    public function test_a_crafted_note_body_cannot_inject_html()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $body = '<p><a href="#mention-' . $b->id . '" onmouseover="alert(1)">@<img src=x onerror=alert(2)>x</a>'
            . '<a href="javascript:alert(3)" data-mention-id="' . $b->id . '">@y</a></p>';

        $note = $this->noteWith($body);
        $html = \Eventy::filter('thread.body_output', $note->getBodyWithFormatedLinks(), $note, $this->conversation, $this->mailbox);

        foreach (['onmouseover', 'onerror', 'javascript:', '<img'] as $bad) {
            $this->assertStringNotContainsString($bad, $note->body);
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_mentions_in_replies_are_not_styled_on_output()
    {
        $reply = $this->reply($this->conversation, $this->author, '<p>hi</p>');
        $html = '<p><a href="#mention-1">@x</a></p>';

        $this->assertSame($html, \Eventy::filter('thread.body_output', $html, $reply, $this->conversation, $this->mailbox));
    }

    public function test_two_notes_in_one_process_each_notify_only_their_own_mentions()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $c = $this->member($this->mailbox, 'Cal');

        $this->noteWith('First ' . $this->tag($b));
        $this->noteWith('Second ' . $this->tag($c));

        $this->assertSame([$b->id, $c->id], $this->emailedIds());
        $this->assertCount(1, $this->bell($b));
        $this->assertCount(1, $this->bell($c));
        $this->assertSame([], MentionService::$pending);
    }

    public function test_a_note_core_does_not_notify_about_is_not_carried_into_a_later_note()
    {
        // A forward note: core registers no notification event for it, so
        // the module must not keep it around for the next note on the
        // conversation in a long-running process.
        $b = $this->member($this->mailbox, 'Bea');
        $c = $this->member($this->mailbox, 'Cal');
        $fwd = new \App\Thread();
        $fwd->conversation_id = $this->conversation->id;
        $fwd->type = \App\Thread::TYPE_NOTE;
        $fwd->subtype = \App\Thread::SUBTYPE_FORWARD;
        $fwd->state = \App\Thread::STATE_PUBLISHED;
        $fwd->status = $this->conversation->status;
        $fwd->source_via = \App\Thread::PERSON_USER;
        $fwd->source_type = \App\Thread::SOURCE_TYPE_WEB;
        $fwd->created_by_user_id = $this->author->id;
        $fwd->body = 'Forwarding, see ' . $this->tag($b);
        $fwd->save();
        event(new \App\Events\UserAddedNote($this->conversation, $fwd));
        \Eventy::action('conversation.note_added', $this->conversation, $fwd);

        // Same batch, as in a worker that has not processed events yet.
        $this->noteWith('Later ' . $this->tag($c));

        $this->assertSame([$c->id], $this->emailedIds());
        $this->assertCount(0, $this->bell($b));
    }

    public function test_pending_notes_do_not_outlive_cores_event_batch()
    {
        $b = $this->member($this->mailbox, 'Bea');
        $this->note($this->conversation, $this->author, 'First ' . $this->tag($b));
        // Core finished a batch without handing this note to the filter
        // (for example because its event was dropped). Core empties its own
        // event list at that point; the module must do the same.
        Subscription::$occurred_events = [];
        \Eventy::action('subscription.process_events', []);

        $this->noteWith('Second note, no mentions');

        $this->assertSame([], $this->emailedIds());
        $this->assertCount(0, $this->bell($b));
        $this->assertSame([], MentionService::$pending);
    }
}
