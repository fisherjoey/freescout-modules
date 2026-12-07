<?php

namespace Modules\ClientFiles\Tests\Feature;

use Modules\ClientFiles\Entities\ClientFile;
use Modules\ClientFiles\Entities\Stage;
use Modules\ClientFiles\Services\FileService;
use Modules\ClientFiles\Tests\TestCase;

class FileLifecycleTest extends TestCase
{
    public function test_first_email_opens_a_file_at_the_first_stage()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $file = ClientFile::fileFor($c->id);

        $this->assertNotNull($file);
        $this->assertSame(Stage::first_stage()->id, $file->stage_id);
        $this->assertNull($file->closed_at);
        $this->assertSame(1, $file->conversationIds()->count());
    }

    public function test_second_email_from_same_customer_joins_the_open_file()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $a = $this->incoming($mb, $cust, 'one');
        $b = $this->incoming($mb, $cust, 'two');

        $this->assertSame(ClientFile::fileFor($a->id)->id, ClientFile::fileFor($b->id)->id);
        $this->assertSame(1, ClientFile::where('customer_id', $cust->id)->count());
    }

    public function test_different_customers_get_different_files()
    {
        $mb = $this->makeMailbox();
        $a = $this->incoming($mb, $this->makeCustomer());
        $b = $this->incoming($mb, $this->makeCustomer());

        $this->assertNotSame(ClientFile::fileFor($a->id)->id, ClientFile::fileFor($b->id)->id);
    }

    public function test_email_after_completion_opens_a_new_file()
    {
        $mb = $this->makeMailbox();
        $cust = $this->makeCustomer();
        $admin = $this->makeUser(true);
        $first = $this->incoming($mb, $cust);
        FileService::moveStage(ClientFile::fileFor($first->id), Stage::where('is_final', 1)->first(), $admin);

        $second = $this->incoming($mb, $cust, 'next year');

        $this->assertNotSame(ClientFile::fileFor($first->id)->id, ClientFile::fileFor($second->id)->id);
        $this->assertNotNull(ClientFile::fileFor($first->id)->fresh()->closed_at);
    }

    public function test_attaching_twice_does_not_duplicate_the_link()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        FileService::attach($c, $c->customer);

        $this->assertSame(1, \DB::table('cf_file_conversations')->where('conversation_id', $c->id)->count());
    }

    public function test_a_conversation_without_a_customer_is_ignored()
    {
        $this->assertNull(FileService::attach(new \App\Conversation(), null));
    }

    public function test_opening_a_file_is_logged()
    {
        $c = $this->incoming($this->makeMailbox(), $this->makeCustomer());
        $events = ClientFile::fileFor($c->id)->events();

        $this->assertCount(1, $events);
        $this->assertStringContainsString('File opened', $events[0]->text);
    }
}
