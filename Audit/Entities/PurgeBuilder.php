<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Entities;

use Illuminate\Database\Eloquent\Builder;

/** Query builder for purge records: mass updates and deletes are refused. */
class PurgeBuilder extends Builder
{
    private function refuse()
    {
        throw new \LogicException('Purge records are append-only.');
    }

    public function update(array $values)
    {
        $this->refuse();
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->refuse();
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->refuse();
    }

    public function delete()
    {
        $this->refuse();
    }

    public function forceDelete()
    {
        $this->refuse();
    }

    public function truncate()
    {
        $this->refuse();
    }
}
