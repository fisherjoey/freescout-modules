{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- A table of flagged files. $items: rows from Digest::slim(); $show_owner: add the owner column. --}}
@php
    $font = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;";
    $tags = ['late' => ['#fdecea', '#9b1f1b', __('Late')], 'due_soon' => ['#fff4d9', '#6f4700', __('Due soon')], 'stuck' => ['#eef2f5', '#34495a', __('Stuck')]];
@endphp
<table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;{{ $font }}font-size:13px;line-height:19px;color:#2a3b47">
    <tr>
        <th align="left" style="padding:6px 8px 6px 0;border-bottom:1px solid #cdd6de;color:#566675;font-weight:600">{{ __('Client') }}</th>
        <th align="left" style="padding:6px 8px;border-bottom:1px solid #cdd6de;color:#566675;font-weight:600">{{ __('Stage') }}</th>
        @if (!empty($show_owner))<th align="left" style="padding:6px 8px;border-bottom:1px solid #cdd6de;color:#566675;font-weight:600">{{ __('Owner') }}</th>@endif
        <th align="left" style="padding:6px 0 6px 8px;border-bottom:1px solid #cdd6de;color:#566675;font-weight:600">{{ __('Why it is listed') }}</th>
    </tr>
    @foreach ($items as $i)
        @php $tag = $tags[$i['primary']] ?? $tags['stuck']; @endphp
        <tr>
            <td valign="top" style="padding:7px 8px 7px 0;border-bottom:1px solid #edf1f4">
                <a href="{{ $i['url'] }}" style="color:#0068bd;text-decoration:none;font-weight:600">{{ $i['client'] }}</a>
                <div style="color:#72808e;font-size:12px">{{ $i['label'] }}@if (!empty($i['due'])) · {{ __('due :date', ['date' => $i['due']]) }}@endif</div>
            </td>
            <td valign="top" style="padding:7px 8px;border-bottom:1px solid #edf1f4">{{ $i['stage_name'] }}</td>
            @if (!empty($show_owner))<td valign="top" style="padding:7px 8px;border-bottom:1px solid #edf1f4">{{ $i['owner'] !== '' ? $i['owner'] : __('Unassigned') }}</td>@endif
            <td valign="top" style="padding:7px 0 7px 8px;border-bottom:1px solid #edf1f4">
                <span style="display:inline-block;background:{{ $tag[0] }};color:{{ $tag[1] }};border-radius:9px;padding:0 7px;font-size:11.5px;font-weight:600">{{ $tag[2] }}</span>
                {{ implode('. ', \Modules\FileAlerts\Services\Digest::reasons($i)) }}
            </td>
        </tr>
    @endforeach
</table>
