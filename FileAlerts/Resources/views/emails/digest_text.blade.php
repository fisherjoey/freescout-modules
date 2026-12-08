{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Plain text part (text/plain): values are printed as they are, as in core's own text emails. --}}
@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $c = $p['counts'] ?? ['late' => 0, 'due_soon' => 0, 'stuck' => 0];
@endphp
@if (!empty($p['test'])){!! __('This is a test sent from the File alerts page. It shows what your daily list looks like today.') !!}

@endif
{!! __('Your files today') !!}

@if (!empty($p['total'])){!! ($T::t(':late late, :due due soon, :stuck stuck or waiting too long. Most urgent first.', ['late' => (int) $c['late'], 'due' => (int) $c['due_soon'], 'stuck' => (int) $c['stuck']])) !!}
@else{!! __('You have no late, due soon or stuck files today. On a normal day you would not get an email.') !!}
@endif

@foreach ($p['items'] ?? [] as $i)
* {!! $i['client'] !!} ({!! $i['label'] !!}), {!! $i['stage_name'] !!}: {!! implode('. ', \Modules\FileAlerts\Services\Digest::reasons($i)) !!}
  {!! $i['url'] !!}
@endforeach
@if (!empty($p['more']))
{!! $T::t('And :n more on the Files board.', ['n' => (int) $p['more']]) !!}
@endif

{!! __('Open my files on the Files board') !!}: {!! $p['board_url'] ?? '' !!}

-----------------------------------------------------------
{!! __('You get this list on weekday mornings when one of your files is late, due soon or stuck. To stop these emails, untick "My daily list of late, due soon and stuck files" on your Notifications page.') !!}
{!! __('This email was sent automatically. Replies are not read.') !!} {!! __('Reference:') !!} {!! $ref ?? '' !!}
