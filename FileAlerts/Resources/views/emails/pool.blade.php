{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('emails/user/layouts/system')

@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $font = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;";
@endphp

@section('content')
    <div style="color:#2a3b47;font:500 20px/26px 'Helvetica Neue',Helvetica,Arial,sans-serif">{{ __('A file is ready for you') }}</div>
    <p style="color:#3c4a56;{{ $font }}font-size:15px;line-height:24px;margin:14px 0">
        {{ $T::t('The file for :client is now in :stage and nobody has taken it yet.', ['client' => $p['client'] ?? '', 'stage' => $p['stage'] ?? '']) }}
    </p>
    <table cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;{{ $font }}font-size:14px;line-height:22px;color:#2a3b47;margin:0 0 18px">
        <tr><td style="padding:2px 16px 2px 0;color:#72808e">{{ __('Client') }}</td><td style="padding:2px 0">{{ $p['client'] ?? '' }}</td></tr>
        <tr><td style="padding:2px 16px 2px 0;color:#72808e">{{ __('File') }}</td><td style="padding:2px 0">{{ $p['label'] ?? '' }}</td></tr>
        <tr><td style="padding:2px 16px 2px 0;color:#72808e">{{ __('Stage') }}</td><td style="padding:2px 0">{{ $p['stage'] ?? '' }}</td></tr>
    </table>
    <p style="{{ $font }}font-size:14px;margin:0">
        @if (!empty($p['conversation_url']))
            <a href="{{ $p['conversation_url'] }}" style="display:inline-block;background:#0068bd;color:#ffffff;text-decoration:none;border-radius:3px;padding:8px 16px;font-weight:600">{{ __('Open the file') }}</a>
            &nbsp;
        @endif
        <a href="{{ $p['board_url'] ?? '' }}" style="color:#0068bd">{{ __('See the Files board') }}</a>
    </p>
@endsection

@section('footer')
    {{ __('You get this because you can take files in this stage. To stop these emails, untick "A file I can take lands in a pool stage" on your Notifications page. The bell still shows them.') }}
    @include('filealerts::emails._auto')
@endsection
