<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClosureReply\Tests\Feature;

use Modules\ClosureReply\Entities\ClosurePeriod;
use Modules\ClosureReply\Entities\Setting;
use Modules\ClosureReply\Services\Settings;
use Modules\ClosureReply\Tests\TestCase;

class SettingsTest extends TestCase
{
    private function errors(array $over)
    {
        list($errors) = Settings::validate($this->input($over));
        return implode("\n", $errors);
    }

    public function test_valid_settings_are_stored_and_load_back()
    {
        $mb = $this->configure($this->makeMailbox());
        $cfg = Settings::load($mb->id);
        $this->assertTrue($cfg['enabled']);
        $this->assertTrue($cfg['hours_enabled']);
        $this->assertSame([['start' => '2026-12-24', 'end' => '2027-01-05', 'label' => 'Winter break']], $cfg['closures']);
        $this->assertSame(['10:00', '16:00'], $cfg['hours'][1]);
        $this->assertNull($cfg['hours'][6]);
        $this->assertSame('Closed until {reopen_date}', $cfg['subject']);
        $this->assertNotNull(Settings::active($mb->id));
    }

    public function test_end_before_start_is_rejected_and_nothing_is_saved()
    {
        $mb = $this->makeMailbox();
        $errors = Settings::save($mb->id, $this->input(['closures' => [['start' => '2026-12-24', 'end' => '2026-12-20', 'label' => '']]]));
        $this->assertSame(['Closure 1: the end date is before the start date.'], $errors);
        $this->assertNull(Setting::find($mb->id));
        $this->assertSame(0, ClosurePeriod::where('mailbox_id', $mb->id)->count());
    }

    public function test_invalid_and_missing_dates_are_rejected()
    {
        $e = $this->errors(['closures' => [
            ['start' => '2026-02-30', 'end' => '2026-03-02', 'label' => ''],
            ['start' => '12/24/2026', 'end' => '', 'label' => 'x'],
        ]]);
        $this->assertStringContainsString('Closure 1: the start date is missing or not a valid date', $e);
        $this->assertStringContainsString('Closure 2: the start date is missing', $e);
        $this->assertStringContainsString('Closure 2: the end date is missing', $e);
    }

    public function test_blank_rows_are_ignored_and_overlaps_are_accepted()
    {
        $mb = $this->configure($this->makeMailbox(), ['closures' => [
            ['start' => '', 'end' => '', 'label' => ''],
            ['start' => '2026-12-24', 'end' => '2026-12-31', 'label' => 'A'],
            ['start' => '2026-12-28', 'end' => '2027-01-05', 'label' => 'B'],
            ['start' => '', 'end' => '', 'label' => '   '],
        ]]);
        $this->assertCount(2, Settings::closures($mb->id));
    }

    public function test_range_length_and_label_limits()
    {
        $this->assertStringContainsString('at most 366 days', $this->errors(['closures' => [['start' => '2026-01-01', 'end' => '2027-01-02', 'label' => '']]]));
        $this->assertSame('', $this->errors(['closures' => [['start' => '2026-01-01', 'end' => '2027-01-01', 'label' => '']]]));
        $this->assertStringContainsString('between 2000 and 2100', $this->errors(['closures' => [['start' => '1999-12-31', 'end' => '2000-01-01', 'label' => '']]]));
        $this->assertStringContainsString('longer than 100 characters', $this->errors(['closures' => [['start' => '2026-12-24', 'end' => '2026-12-24', 'label' => str_repeat('x', 101)]]]));
    }

    public function test_label_control_characters_are_removed()
    {
        $mb = $this->configure($this->makeMailbox(), ['closures' => [['start' => '2026-12-24', 'end' => '2026-12-24', 'label' => "Staff\r\nday\x07"]]]);
        $this->assertSame('Staff day', Settings::closures($mb->id)[0]['label']);
    }

    public function test_hours_are_validated_only_when_on()
    {
        $in = $this->input();
        $in['hours'][1] = ['open' => '1', 'from' => '22:00', 'to' => '02:00'];
        $in['hours'][2] = ['open' => '1', 'from' => '9', 'to' => '16:00'];
        list($errors) = Settings::validate($in);
        $this->assertContains('Monday: the closing time must be after the opening time. Hours cannot cross midnight.', $errors);
        $this->assertContains('Tuesday: opening and closing times must be valid times (HH:MM).', $errors);

        // Off: bad rows are dropped instead of blocking the save.
        $in['hours_enabled'] = '';
        list($errors, $cfg) = Settings::validate($in);
        $this->assertSame([], $errors);
        $this->assertNull($cfg['hours'][1]);
        $this->assertSame(['10:00', '16:00'], $cfg['hours'][3]);
    }

    public function test_hours_on_with_every_day_closed_is_rejected()
    {
        $in = $this->input();
        foreach ($in['hours'] as $d => $h) {
            $in['hours'][$d]['open'] = '';
        }
        list($errors) = Settings::validate($in);
        $this->assertSame(['Office hours are on but every day is closed. Open at least one day or turn office hours off.'], $errors);
    }

    public function test_template_length_limits()
    {
        $this->assertStringContainsString('subject is longer than 128', $this->errors(['subject' => str_repeat('a', 129)]));
        $this->assertSame('', $this->errors(['subject' => str_repeat('a', 128)]));
        $this->assertStringContainsString('message is longer than 10000', $this->errors(['body' => '<p>' . str_repeat('a', 10000) . '</p>']));
    }

    public function test_unknown_variables_are_rejected_with_a_clear_message()
    {
        list($errors) = Settings::validate($this->input([
            'subject' => 'Closed {until}',
            'body' => '<p>{customer_name} {%customer.firstName%} {reopen_date}</p>',
        ]));
        $allowed = 'Allowed variables: {reopen_date}, {closure_label}, {customer_first_name}, {mailbox_name}.';
        $this->assertSame([
            'Unknown variable {until} in the subject. ' . $allowed,
            'Unknown variable {customer_name} in the message. ' . $allowed,
            'Unknown variable {%customer.firstName%} in the message. ' . $allowed,
        ], $errors);
    }

    public function test_enabled_needs_a_subject_and_a_message()
    {
        $e = $this->errors(['subject' => '  ', 'body' => '<p> </p><script>x</script>']);
        $this->assertStringContainsString('A subject is required', $e);
        $this->assertStringContainsString('A message is required', $e);
        // Off: an empty template may be saved.
        $this->assertSame('', $this->errors(['enabled' => '', 'subject' => '', 'body' => '']));
    }

    public function test_body_is_sanitised_on_save_and_subject_is_one_line()
    {
        $mb = $this->configure($this->makeMailbox(), [
            'subject' => "Closed\r\nBcc: x@example.test",
            'body' => '<p onmouseover="x()">Closed until {reopen_date}</p><script>alert(1)</script><iframe src="https://evil.test"></iframe>',
        ]);
        $s = Setting::find($mb->id);
        $this->assertSame('<p>Closed until {reopen_date}</p>', $s->body);
        $this->assertSame('Closed Bcc: x@example.test', $s->subject);
    }

    public function test_saving_replaces_the_closure_list()
    {
        $mb = $this->configure($this->makeMailbox());
        $this->configure($mb, ['closures' => [['start' => '2027-06-19', 'end' => '2027-06-19', 'label' => 'Staff day']]]);
        $this->assertSame([['start' => '2027-06-19', 'end' => '2027-06-19', 'label' => 'Staff day']], Settings::closures($mb->id));
    }

    public function test_active_is_null_when_off_empty_or_time_zone_invalid()
    {
        $mb = $this->configure($this->makeMailbox(), ['enabled' => '']);
        $this->assertNull(Settings::active($mb->id));

        $empty = $this->configure($this->makeMailbox(), ['closures' => [], 'hours_enabled' => '']);
        $this->assertNull(Settings::active($empty->id), 'no hours and no closures: the module does nothing');

        $ok = $this->configure($this->makeMailbox());
        $this->assertNotNull(Settings::active($ok->id));
        config(['app.timezone' => 'Mars/Olympus']);
        $this->assertNull(Settings::active($ok->id));
        $this->assertFalse(Settings::timezoneValid());

        $this->assertNull(Settings::active($this->makeMailbox()->id), 'never configured');
    }

    public function test_mailbox_deletion_removes_the_modules_rows()
    {
        $mb = $this->configure($this->makeMailbox());
        \Modules\ClosureReply\Hooks::mailboxDeleted($mb);
        $this->assertNull(Setting::find($mb->id));
        $this->assertSame(0, ClosurePeriod::where('mailbox_id', $mb->id)->count());
    }
}
