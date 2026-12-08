<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\TicketNumber\Http\Controllers;

use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\TicketNumber\Services\Formatter;
use Modules\TicketNumber\Services\TicketNumbers;

class TicketNumberController extends Controller
{
    public function settings($id)
    {
        $this->adminOnly();
        $mailbox = Mailbox::findOrFail($id);
        $setting = TicketNumbers::settings($mailbox->id);
        $now = TicketNumbers::now();

        return view('ticketnumber::settings', [
            'mailbox' => $mailbox,
            'format' => $setting ? (string) $setting->format : '',
            'customer_subject' => $setting ? $setting->customer_subject : true,
            'match_subject' => $setting ? $setting->match_subject : false,
            'next_number' => TicketNumbers::effectiveNextNumber($mailbox->id),
            'preview' => TicketNumbers::preview($mailbox->id),
            'max_format_length' => Formatter::MAX_FORMAT_LENGTH,
            'max_number' => TicketNumbers::MAX_NUMBER,
            // For the live preview in the browser; the server still renders and checks the real one.
            'date_parts' => ['YYYY' => $now->format('Y'), 'YY' => $now->format('y'), 'MM' => $now->format('m')],
        ]);
    }

    public function save(Request $request, $id)
    {
        $this->adminOnly();
        $mailbox = Mailbox::findOrFail($id);

        $errors = TicketNumbers::saveSettings($mailbox->id, [
            'format' => $request->input('format'),
            'next_number' => $request->input('next_number'),
            'customer_subject' => $request->input('customer_subject'),
            'match_subject' => $request->input('match_subject'),
        ]);

        $redirect = redirect()->route('ticketnumber.settings', ['id' => $mailbox->id]);
        if ($errors) {
            return $redirect->withErrors(['ticketnumber' => $errors])->withInput();
        }
        \Modules\TicketNumber\Hooks::reset();
        \Session::flash('flash_success_floating', __('Settings saved'));
        return $redirect;
    }

    protected function adminOnly()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }
    }
}
