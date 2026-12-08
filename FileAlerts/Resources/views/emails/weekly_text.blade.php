{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Plain text part (text/plain): values are printed as they are, as in core's own text emails. --}}
@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $t = $p['totals'] ?? ['open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0, 'flagged' => 0];
@endphp
@if (!empty($p['test'])){!! __('This is a test sent from the File alerts page. Admins get this summary on Monday mornings.') !!}

@endif
{!! __('Weekly file summary') !!}

{!! ($T::t(':open open files. :late late, :due due soon, :stuck stuck or waiting too long.', ['open' => (int) $t['open'], 'late' => (int) $t['late'], 'due' => (int) $t['due_soon'], 'stuck' => (int) $t['stuck']])) !!}
{!! __('Each file is counted once, under its most urgent reason.') !!}

{!! __('By stage') !!} ({!! __('open, late, due soon, stuck') !!})
@foreach ($p['stages'] ?? [] as $r)
* {!! $r['name'] !!}: {{ (int) $r['open'] }}, {{ (int) $r['late'] }}, {{ (int) $r['due_soon'] }}, {{ (int) $r['stuck'] }}
@endforeach

{!! __('By owner') !!} ({!! __('open, late, due soon, stuck') !!})
@foreach ($p['owners'] ?? [] as $r)
* {!! $r['name'] !!}: {{ (int) $r['open'] }}, {{ (int) $r['late'] }}, {{ (int) $r['due_soon'] }}, {{ (int) $r['stuck'] }}
@endforeach
@if (!empty($p['worst']))

{!! $T::t('The :n most urgent files', ['n' => count($p['worst'])]) !!}
@foreach ($p['worst'] as $i)
* {!! $i['client'] !!} ({!! $i['label'] !!}), {!! $i['stage_name'] !!}, {!! $i['owner'] !== '' ? $i['owner'] : __('Unassigned') !!}: {!! implode('. ', \Modules\FileAlerts\Services\Digest::reasons($i)) !!}
  {!! $i['url'] !!}
@endforeach
@endif

{!! __('Open the Files board') !!}: {!! $p['board_url'] ?? '' !!}

-----------------------------------------------------------
{!! __('This email was sent automatically. Replies are not read.') !!} {!! __('Reference:') !!} {!! $ref ?? '' !!}
