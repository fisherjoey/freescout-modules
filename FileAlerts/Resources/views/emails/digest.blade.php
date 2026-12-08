{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('emails/user/layouts/system')

@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $font = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;";
    $c = $p['counts'] ?? ['late' => 0, 'due_soon' => 0, 'stuck' => 0];
@endphp

@section('content')
    @if (!empty($p['test']))
        <p style="{{ $font }}font-size:13px;background:#fff4d9;color:#6f4700;padding:8px 12px;border-radius:3px;margin:0 0 14px">{{ __('This is a test sent from the File alerts page. It shows what your daily list looks like today.') }}</p>
    @endif
    <div style="color:#2a3b47;font:500 20px/26px 'Helvetica Neue',Helvetica,Arial,sans-serif">{{ __('Your files today') }}</div>
    <p style="color:#3c4a56;{{ $font }}font-size:15px;line-height:24px;margin:10px 0 16px">
        @if (!empty($p['total']))
            {{ ($T::t(':late late, :due due soon, :stuck stuck or waiting too long. Most urgent first.', ['late' => (int) $c['late'], 'due' => (int) $c['due_soon'], 'stuck' => (int) $c['stuck']])) }}
        @else
            {{ __('You have no late, due soon or stuck files today. On a normal day you would not get an email.') }}
        @endif
    </p>
    @if (!empty($p['items']))
        @include('filealerts::emails._items', ['items' => $p['items'], 'show_owner' => false])
    @endif
    @if (!empty($p['more']))
        <p style="{{ $font }}font-size:13px;color:#566675;margin:10px 0 0">{{ $T::t('And :n more on the Files board.', ['n' => (int) $p['more']]) }}</p>
    @endif
    <p style="{{ $font }}font-size:14px;margin:18px 0 0"><a href="{{ $p['board_url'] ?? '' }}" style="color:#0068bd">{{ __('Open my files on the Files board') }}</a></p>
@endsection

@section('footer')
    {{ __('You get this list on weekday mornings when one of your files is late, due soon or stuck. To stop these emails, untick "My daily list of late, due soon and stuck files" on your Notifications page.') }}
    @include('filealerts::emails._auto')
@endsection
