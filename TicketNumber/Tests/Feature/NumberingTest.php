<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Tests\Feature;

use Modules\TicketNumber\Entities\MailboxSetting;
use Modules\TicketNumber\Entities\Reference;
use Modules\TicketNumber\Services\TicketNumbers;
use Modules\TicketNumber\Tests\TestCase;

class NumberingTest extends TestCase
{
    public function test_new_conversations_get_sequential_references()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number:5}');
        $a = $this->incoming($mb, $this->makeCustomer());
        $b = $this->incoming($mb, $this->makeCustomer());

        $this->assertSame('CC-00001', $this->ref($a));
        $this->assertSame('CC-00002', $this->ref($b));
    }

    public function test_each_mailbox_has_its_own_sequence()
    {
        $one = $this->makeMailbox();
        $two = $this->makeMailbox();
        $this->configure($one, 'A-{number}');
        $this->configure($two, 'B-{number}');

        $this->incoming($one, $this->makeCustomer());
        $this->incoming($one, $this->makeCustomer());
        $c = $this->incoming($two, $this->makeCustomer());

        $this->assertSame('B-1', $this->ref($c));
    }

    public function test_unconfigured_mailbox_issues_nothing_and_core_number_is_untouched()
    {
        $mb = $this->makeMailbox();
        $c = $this->incoming($mb, $this->makeCustomer());
        $this->assertNull($this->ref($c));
        $this->assertSame(0, Reference::count());
        $this->assertSame((int) \App\Conversation::max('number'), (int) \DB::table('conversations')->where('id', $c->id)->value('number'));
    }

    public function test_core_numbers_are_never_changed()
    {
        $mb = $this->makeMailbox();
        $old = $this->incoming($mb, $this->makeCustomer());
        $before = \DB::table('conversations')->pluck('number', 'id')->all();

        $this->configure($mb, 'CC-{number}', ['next_number' => 500]);
        $new = $this->incoming($mb, $this->makeCustomer());
        $old->status = \App\Conversation::STATUS_CLOSED;
        $old->save();

        $after = \DB::table('conversations')->pluck('number', 'id')->all();
        $this->assertSame($before[$old->id], $after[$old->id]);
        $this->assertSame((int) $before[$old->id] + 1, (int) $after[$new->id], 'core keeps its own sequence');
        $this->assertNull($this->ref($old), 'conversations from before the format get no reference later');
        $this->assertSame('CC-500', $this->ref($new));
    }

    public function test_drafts_get_a_reference_only_when_published()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $draft = $this->draft($mb, $this->makeCustomer());
        $this->assertNull($this->ref($draft));

        $other = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('CC-00001', $this->ref($other), 'an unpublished draft does not use a number');

        $draft->state = \App\Conversation::STATE_PUBLISHED;
        $draft->save();
        $this->assertSame('CC-00002', $this->ref($draft));
    }

    public function test_assign_is_idempotent()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer());
        TicketNumbers::assign($c);
        TicketNumbers::assign($c->fresh());
        $c->subject = 'changed';
        $c->save();

        $this->assertSame(1, Reference::where('mailbox_id', $mb->id)->count());
        $this->assertSame(2, MailboxSetting::find($mb->id)->next_number);
    }

    public function test_next_number_can_be_raised()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number}', ['next_number' => '1000']);
        $c = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('CC-1000', $this->ref($c));
        $this->assertSame(1001, TicketNumbers::effectiveNextNumber($mb->id));
    }

    public function test_next_number_can_never_be_lowered()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number}', ['next_number' => '100']);
        $this->incoming($mb, $this->makeCustomer());

        $errors = TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number}', 'next_number' => '50']);
        $this->assertNotEmpty($errors);
        $errors = TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number}', 'next_number' => '100']);
        $this->assertNotEmpty($errors, 'the number already issued cannot be reused');

        $c = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('CC-101', $this->ref($c));
    }

    public function test_next_number_cannot_go_below_a_raised_value_even_before_use()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number}', ['next_number' => '500']);
        $this->assertNotEmpty(TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number}', 'next_number' => '499']));
        $this->assertSame([], TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number}', 'next_number' => '500']));
        $this->assertSame(500, TicketNumbers::effectiveNextNumber($mb->id));
    }

    public function test_next_number_input_is_validated()
    {
        $mb = $this->makeMailbox();
        foreach (['-5', '1.5', 'abc', '1e3', '0x10', ' 12 3', (string) (TicketNumbers::MAX_NUMBER + 1), "7\n8", '99999999999'] as $bad) {
            $errors = TicketNumbers::saveSettings($mb->id, ['format' => 'CC-{number}', 'next_number' => $bad]);
            $this->assertNotEmpty($errors, json_encode($bad));
        }
        $this->assertNull(MailboxSetting::find($mb->id), 'nothing saved on error');
    }

    public function test_invalid_format_is_not_saved()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'CC-{number}');
        $errors = TicketNumbers::saveSettings($mb->id, ['format' => '<script>{number}', 'customer_subject' => 1]);
        $this->assertNotEmpty($errors);
        $this->assertSame('CC-{number}', MailboxSetting::find($mb->id)->format);
    }

    public function test_numbers_and_references_are_unique_at_database_level()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $c = $this->incoming($mb, $this->makeCustomer());
        $other = $this->incoming($this->makeMailbox(), $this->makeCustomer());

        foreach ([
            ['conversation_id' => $other->id, 'mailbox_id' => $mb->id, 'number' => 1, 'reference' => 'ZZ-1'],
            ['conversation_id' => $other->id, 'mailbox_id' => $mb->id, 'number' => 77, 'reference' => 'CC-00001'],
        ] as $row) {
            try {
                \DB::transaction(function () use ($row) {
                    \DB::table('tn_references')->insert($row);
                });
                $this->fail('Duplicate accepted: ' . json_encode($row));
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('Duplicate', $e->getMessage());
            }
        }
        $this->assertSame('CC-00001', $this->ref($c));
    }

    public function test_format_change_skips_numbers_whose_reference_already_exists()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, 'A1{number}', ['next_number' => '5']);
        $first = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('A15', $this->ref($first));

        $this->configure($mb, 'A{number}', ['next_number' => '15']);
        $second = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('A16', $this->ref($second));
        $this->assertSame('A15', $this->ref($first), 'existing references are frozen');
    }

    public function test_year_comes_from_the_issue_date_and_the_sequence_does_not_reset()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb, '{YYYY}-{number:4}');
        $this->clockAt('2026-12-31 23:59:59');
        $dec = $this->incoming($mb, $this->makeCustomer());
        $this->clockAt('2027-01-01 00:00:00');
        $jan = $this->incoming($mb, $this->makeCustomer());

        $this->assertSame('2026-0001', $this->ref($dec));
        $this->assertSame('2027-0002', $this->ref($jan));
    }

    public function test_clearing_the_format_stops_issuing_but_keeps_existing_references()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $a = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame([], TicketNumbers::saveSettings($mb->id, ['format' => '', 'match_subject' => 1]));
        $b = $this->incoming($mb, $this->makeCustomer());

        $this->assertSame('CC-00001', $this->ref($a));
        $this->assertNull($this->ref($b));
    }

    public function test_deleting_forever_frees_the_row_but_never_reuses_the_number()
    {
        $mb = $this->makeMailbox();
        $this->configure($mb);
        $a = $this->incoming($mb, $this->makeCustomer());
        \App\Conversation::deleteConversationsForever([$a->id]);
        $this->assertNull(Reference::find($a->id));

        $b = $this->incoming($mb, $this->makeCustomer());
        $this->assertSame('CC-00002', $this->ref($b));
    }
}
