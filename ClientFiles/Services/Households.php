<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\ClientFiles\Services;

use Modules\ClientFiles\Entities\ClientFile;

/**
 * Households: named groups of customers (spouses, family) who share files.
 *
 * Rules:
 * - A customer is in at most one household (primary key on customer_id).
 * - A household file is any file whose primary customer is a member.
 * - Adding a customer who is in another household is refused; households are
 *   never merged implicitly.
 * - Removing a member, or deleting the household, never moves conversations
 *   or changes files. Open household files are noted in their history.
 */
class Households
{
    const MAX_NAME = 150;

    public static function find($id)
    {
        return \DB::table('cf_households')->where('id', (int) $id)->first();
    }

    public static function ofCustomer($customer_id)
    {
        $hid = \DB::table('cf_household_members')->where('customer_id', (int) $customer_id)->value('household_id');
        return $hid ? self::find($hid) : null;
    }

    public static function memberIds($household_id)
    {
        return \DB::table('cf_household_members')->where('household_id', (int) $household_id)
            ->orderBy('customer_id')->pluck('customer_id')->map(function ($id) {
                return (int) $id;
            })->all();
    }

    public static function members($household_id)
    {
        $ids = self::memberIds($household_id);
        return $ids ? \App\Customer::whereIn('id', $ids)->orderBy('first_name')->orderBy('id')->get() : collect();
    }

    /** The customer plus everyone in their household. */
    public static function relatedCustomerIds($customer_id)
    {
        $customer_id = (int) $customer_id;
        $hid = \DB::table('cf_household_members')->where('customer_id', $customer_id)->value('household_id');
        if (!$hid) {
            return [$customer_id];
        }
        return array_values(array_unique(array_merge([$customer_id], self::memberIds($hid))));
    }

    /** [customer_id => household name] for the given customers. */
    public static function namesFor(array $customer_ids)
    {
        if (!$customer_ids) {
            return collect();
        }
        return \DB::table('cf_household_members as m')->join('cf_households as h', 'h.id', '=', 'm.household_id')
            ->whereIn('m.customer_id', $customer_ids)->pluck('h.name', 'm.customer_id');
    }

    public static function create($name, $customer, $user)
    {
        $name = self::cleanName($name);
        if ($existing = self::ofCustomer($customer->id)) {
            throw new \DomainException(self::customerName($customer) . ' is already in the household "' . $existing->name . '".');
        }
        $id = \DB::table('cf_households')->insertGetId([
            'name' => $name, 'created_by_user_id' => $user ? $user->id : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        self::addMember(self::find($id), $customer, $user);
        return self::find($id);
    }

    public static function rename($household, $name, $user)
    {
        $name = self::cleanName($name);
        \DB::table('cf_households')->where('id', $household->id)->update(['name' => $name, 'updated_at' => now()]);
    }

    /**
     * Add a customer. Already a member: nothing happens. In another household:
     * refused, because that would merge two households.
     */
    public static function addMember($household, $customer, $user)
    {
        $current = self::ofCustomer($customer->id);
        if ($current && $current->id == $household->id) {
            return false;
        }
        if ($current) {
            throw new \DomainException(self::customerName($customer) . ' is already in the household "' . $current->name
                . '". Households cannot be merged: remove them from "' . $current->name . '" first.');
        }
        try {
            \DB::table('cf_household_members')->insert([
                'customer_id' => $customer->id, 'household_id' => $household->id,
                'added_by_user_id' => $user ? $user->id : null, 'created_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Lost a race with another request adding the same customer.
            throw new \DomainException(self::customerName($customer) . ' was just added to another household.');
        }
        self::logOpenFiles($household->id, $user, self::customerName($customer) . ' joined household "' . $household->name . '"');
        return true;
    }

    /**
     * Remove a customer. Their files and conversations stay where they are; their
     * next email goes to their own newest open file or opens a new one.
     */
    public static function removeMember($household, $customer_id, $user)
    {
        $deleted = \DB::table('cf_household_members')->where('household_id', $household->id)
            ->where('customer_id', (int) $customer_id)->delete();
        if ($deleted) {
            $c = \App\Customer::find($customer_id);
            $text = ($c ? self::customerName($c) : 'Customer #' . (int) $customer_id) . ' left household "' . $household->name . '"';
            // Log on the household's open files and the leaver's own open files.
            self::logOpenFiles($household->id, $user, $text, [(int) $customer_id]);
        }
        return (bool) $deleted;
    }

    /** Delete the household. Members become single customers again; files are untouched. */
    public static function delete($household, $user)
    {
        self::logOpenFiles($household->id, $user, 'Household "' . $household->name . '" deleted');
        \DB::table('cf_household_members')->where('household_id', $household->id)->delete();
        \DB::table('cf_households')->where('id', $household->id)->delete();
    }

    /**
     * Core merged $merged into $survivor (customer.merged runs before $merged is
     * deleted). Files follow the conversations to the survivor. Household:
     * - only $merged was in one: the survivor takes its place;
     * - both in the same one: the merged row goes;
     * - in different ones: the survivor keeps theirs and $merged's row goes
     *   (households are never merged implicitly). This is logged.
     */
    public static function onCustomerMerged($survivor, $merged, $user = null)
    {
        $moved = ClientFile::where('customer_id', $merged->id)->get();
        if (count($moved)) {
            ClientFile::where('customer_id', $merged->id)->update(['customer_id' => $survivor->id]);
            foreach ($moved as $f) {
                if (!$f->closed_at) {
                    FileService::log($f, $user, 'Customer #' . $merged->id . ' merged into ' . self::customerName($survivor));
                }
            }
        }
        $hm = self::ofCustomer($merged->id);
        if (!$hm) {
            return;
        }
        $hs = self::ofCustomer($survivor->id);
        if (!$hs) {
            \DB::table('cf_household_members')->where('customer_id', $merged->id)->update(['customer_id' => $survivor->id]);
            return;
        }
        \DB::table('cf_household_members')->where('customer_id', $merged->id)->delete();
        if ($hs->id != $hm->id) {
            self::logOpenFiles($hm->id, $user, 'Customer #' . $merged->id . ' merged into ' . self::customerName($survivor)
                . ', who stays in household "' . $hs->name . '"; removed from "' . $hm->name . '"');
        }
    }

    /** Core is deleting a customer: drop their membership. */
    public static function onCustomerDeleting($customer)
    {
        \DB::table('cf_household_members')->where('customer_id', $customer->id)->delete();
    }

    /**
     * Customers matching $q by name or email, at most $limit. Each result says
     * which household the customer is in, if any.
     */
    public static function search($q, $limit = 10)
    {
        $q = trim((string) $q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $ids = \DB::table('customers as c')->leftJoin('emails as e', 'e.customer_id', '=', 'c.id')
            ->where(function ($w) use ($like) {
                $w->where('c.first_name', 'like', $like)->orWhere('c.last_name', 'like', $like)
                    ->orWhere(\DB::raw("concat(coalesce(c.first_name,''),' ',coalesce(c.last_name,''))"), 'like', $like)
                    ->orWhere('e.email', 'like', $like);
            })->distinct()->orderBy('c.id')->limit($limit)->pluck('c.id')->all();
        $names = self::namesFor($ids);
        return \App\Customer::whereIn('id', $ids)->orderBy('id')->get()->map(function ($c) use ($names) {
            return [
                'id' => $c->id,
                'name' => $c->getFullName(true),
                'email' => $c->getMainEmail(),
                'household' => $names[$c->id] ?? null,
            ];
        })->values()->all();
    }

    protected static function logOpenFiles($household_id, $user, $text, array $extra_customers = [])
    {
        $ids = array_merge(self::memberIds($household_id), $extra_customers);
        if (!$ids) {
            return;
        }
        foreach (ClientFile::whereIn('customer_id', $ids)->whereNull('closed_at')->get() as $f) {
            FileService::log($f, $user, $text);
        }
    }

    protected static function cleanName($name)
    {
        $name = mb_substr(trim((string) $name), 0, self::MAX_NAME);
        if ($name === '') {
            throw new \DomainException('Give the household a name.');
        }
        return $name;
    }

    public static function customerName($customer)
    {
        return $customer->getFullName(true) ?: ('Customer #' . $customer->id);
    }
}
