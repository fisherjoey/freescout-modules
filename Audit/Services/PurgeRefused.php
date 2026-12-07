<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Audit\Services;

/** A purge check failed; nothing was deleted. The message is for the admin. */
class PurgeRefused extends \RuntimeException
{
}
