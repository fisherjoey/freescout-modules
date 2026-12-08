{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('emails/user/layouts/system')

@php
    $T = \Modules\FileAlerts\Services\Text::class;
    $font = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;";
    $t = $p['totals'] ?? ['open' => 0, 'late' => 0, 'due_soon' => 0, 'stuck' => 0, 'flagged' => 0];
    $th = 'padding:6px 8px;border-bottom:1px solid #cdd6de;color:#566675;font-weight:600';
    $td = 'padding:6px 8px;border-bottom:1px solid #edf1f4';
@endphp

@section('content')
    @if (!empty($p['test']))
        <p style="{{ $font }}font-size:13px;background:#fff4d9;color:#6f4700;padding:8px 12px;border-radius:3px;margin:0 0 14px">{{ __('This is a test sent from the File alerts page. Admins get this summary on Monday mornings.') }}</p>
    @endif
    <div style="color:#2a3b47;font:500 20px/26px 'Helvetica Neue',Helvetica,Arial,sans-serif">{{ __('Weekly file summary') }}</div>
    <p style="color:#3c4a56;{{ $font }}font-size:15px;line-height:24px;margin:10px 0 16px">
        {{ ($T::t(':open open files. :late late, :due due soon, :stuck stuck or waiting too long.', ['open' => (int) $t['open'], 'late' => (int) $t['late'], 'due' => (int) $t['due_soon'], 'stuck' => (int) $t['stuck']])) }}
        {{ __('Each file is counted once, under its most urgent reason.') }}
    </p>

    @foreach ([['stages', __('By stage'), __('Stage')], ['owners', __('By owner'), __('Owner')]] as $part)
        <div style="{{ $font }}font-size:15px;font-weight:600;color:#2a3b47;margin:18px 0 6px">{{ $part[1] }}</div>
        <table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;{{ $font }}font-size:13px;line-height:19px;color:#2a3b47">
            <tr>
                <th align="left" style="{{ $th }};padding-left:0">{{ $part[2] }}</th>
                <th align="right" style="{{ $th }}">{{ __('Open') }}</th>
                <th align="right" style="{{ $th }}">{{ __('Late') }}</th>
                <th align="right" style="{{ $th }}">{{ __('Due soon') }}</th>
                <th align="right" style="{{ $th }};padding-right:0">{{ __('Stuck') }}</th>
            </tr>
            @foreach ($p[$part[0]] ?? [] as $r)
                <tr>
                    <td style="{{ $td }};padding-left:0">{{ $r['name'] }}</td>
                    <td align="right" style="{{ $td }}">{{ (int) $r['open'] }}</td>
                    <td align="right" style="{{ $td }}">{{ (int) $r['late'] }}</td>
                    <td align="right" style="{{ $td }}">{{ (int) $r['due_soon'] }}</td>
                    <td align="right" style="{{ $td }};padding-right:0">{{ (int) $r['stuck'] }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    @if (!empty($p['worst']))
        <div style="{{ $font }}font-size:15px;font-weight:600;color:#2a3b47;margin:20px 0 6px">{{ $T::t('The :n most urgent files', ['n' => count($p['worst'])]) }}</div>
        @include('filealerts::emails._items', ['items' => $p['worst'], 'show_owner' => true])
    @endif
    <p style="{{ $font }}font-size:14px;margin:18px 0 0"><a href="{{ $p['board_url'] ?? '' }}" style="color:#0068bd">{{ __('Open the Files board') }}</a></p>
@endsection

@section('footer')
    {{ __('Admins get this summary on Monday mornings. An admin can turn it off on the File alerts page.') }}
    @include('filealerts::emails._auto')
@endsection
