<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Http\Controllers;

trait AdminOnly
{
    /** Every page and action of this module is for administrators only. */
    protected function requireAdmin()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }
        return $user;
    }
}
