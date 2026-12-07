<?php

namespace FreeScoutModules\Harness;

use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected $app;
    private static $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = $GLOBALS['freescout_app'];
        \DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (\Auth::check()) {
            \Auth::logout();
        }
        \DB::rollBack();
        parent::tearDown();
    }

    protected function makeUser($admin = false, $name = null)
    {
        $n = ++self::$seq;
        $u = new \App\User();
        $u->first_name = $name ?: 'User' . $n;
        $u->last_name = 'Test';
        $u->email = "user{$n}@example.test";
        $u->password = bcrypt('x');
        $u->role = $admin ? \App\User::ROLE_ADMIN : \App\User::ROLE_USER;
        $u->status = \App\User::STATUS_ACTIVE;
        $u->save();
        return $u;
    }

    protected function makeMailbox()
    {
        $n = ++self::$seq;
        $mb = \App\Mailbox::create(['name' => 'Box' . $n, 'email' => "box{$n}@example.test"]);
        if (method_exists($mb, 'createFolders')) {
            $mb->createFolders();
        }
        return $mb;
    }

    protected function makeCustomer()
    {
        $n = ++self::$seq;
        return \App\Customer::create("cust{$n}@example.test", ['first_name' => 'Cust' . $n, 'last_name' => 'Test']);
    }

    /** A conversation arriving from a customer, going through the real hook. */
    protected function incoming($mailbox, $customer, $subject = 'Hello')
    {
        $folder = $mailbox->folders()->where('type', \App\Folder::TYPE_UNASSIGNED)->first();
        $c = new \App\Conversation();
        $c->type = \App\Conversation::TYPE_EMAIL;
        $c->subject = $subject;
        $c->mailbox_id = $mailbox->id;
        $c->folder_id = $folder->id;
        $c->customer_id = $customer->id;
        $c->customer_email = $customer->getMainEmail();
        $c->status = \App\Conversation::STATUS_ACTIVE;
        $c->state = \App\Conversation::STATE_PUBLISHED;
        $c->source_via = \App\Thread::PERSON_CUSTOMER;
        $c->source_type = \App\Conversation::SOURCE_TYPE_EMAIL;
        $c->save();
        \Eventy::action('conversation.created_by_customer', $c, new \App\Thread(), $customer);
        return $c->fresh();
    }
}
