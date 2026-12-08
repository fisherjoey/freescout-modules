{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Plain text part (text/plain): values are printed as they are, as in core's own text emails. --}}
@php $T = \Modules\FileAlerts\Services\Text::class; @endphp
{!! __('A file is ready for you') !!}

{!! $T::t('The file for :client is now in :stage and nobody has taken it yet.', ['client' => $p['client'] ?? '', 'stage' => $p['stage'] ?? '']) !!}

{!! __('Client') !!}: {!! $p['client'] ?? '' !!}
{!! __('File') !!}: {!! $p['label'] ?? '' !!}
{!! __('Stage') !!}: {!! $p['stage'] ?? '' !!}

@if (!empty($p['conversation_url'])){!! __('Open the file') !!}: {!! $p['conversation_url'] !!}
@endif
{!! __('See the Files board') !!}: {!! $p['board_url'] ?? '' !!}

-----------------------------------------------------------
{!! __('You get this because you can take files in this stage. To stop these emails, untick "A file I can take lands in a pool stage" on your Notifications page. The bell still shows them.') !!}
{!! __('This email was sent automatically. Replies are not read.') !!} {!! __('Reference:') !!} {!! $ref ?? '' !!}
