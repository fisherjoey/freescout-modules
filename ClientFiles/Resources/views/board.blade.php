{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', 'Client files')

@section('content')
<div class="container" style="max-width:1200px">
    <div class="clearfix" style="margin:15px 0">
        <h2 class="pull-left" style="margin:0">Client files</h2>
        <div class="pull-right" style="margin-right:10px">
            <a href="{{ route('clientfiles.board') }}" class="btn btn-sm {{ $mine ? 'btn-default' : 'btn-primary' }}">All files</a>
            <a href="{{ route('clientfiles.board', ['mine' => 1]) }}" class="btn btn-sm {{ $mine ? 'btn-primary' : 'btn-default' }}">My files</a>
        </div>
        @if (auth()->user()->isAdmin())
            <a href="{{ route('clientfiles.stages') }}" class="btn btn-default btn-sm pull-right">Edit stages</a>
            <a href="{{ route('clientfiles.checklist') }}" class="btn btn-default btn-sm pull-right" style="margin-right:6px">Default checklist</a>
        @endif
    </div>
    <div class="row">
    @foreach ($stages as $stage)
        @if (!$stage->is_final)
        <div class="col-sm-3" style="margin-bottom:15px">
            <div class="panel panel-default">
                <div class="panel-heading"><span class="badge pull-right">{{ $files->where('stage_id', $stage->id)->count() }}</span><strong>{{ $stage->name }}</strong>
                    <div class="text-muted small cf-mode-label" style="line-height:1.4;margin-top:2px" title="How files entering this stage are assigned">{{ $stage->modeLabel() }}</div></div>
                <ul class="list-group">
                @forelse ($files->where('stage_id', $stage->id) as $f)
                    @php $cid = $newest[$f->id] ?? null; $name = optional($f->customer)->getFullName(true) ?: 'Customer #'.$f->customer_id; @endphp
                    <li class="list-group-item cf-card" data-file="{{ $f->id }}">
                        @if ($cid)<a href="{{ route('conversations.view', ['id' => $cid]) }}">{{ $name }}</a>@else<span title="No conversations left in this file">{{ $name }}</span>@endif
                        @if (isset($households[$f->customer_id]))<span class="label label-default cf-card-household" style="font-weight:normal" title="Household">{{ $households[$f->customer_id] }}</span>@endif<br>
                        <span class="text-muted small">{{ $f->label }} &middot; {{ $counts[$f->id] ?? 0 }} conv.</span><br>
                        @if (!empty($outstanding[$f->id]) || $f->waiting_since)
                            <span class="small">
                                @if ($f->waiting_since)@php $dw = $f->daysWaiting(); @endphp<span class="text-warning cf-card-waiting">waiting {{ $dw == 0 ? 'since today' : $dw . ' ' . ($dw == 1 ? 'day' : 'days') }}</span>@endif
                                @if ($f->waiting_since && !empty($outstanding[$f->id])) &middot; @endif
                                @if (!empty($outstanding[$f->id]))<span class="text-muted cf-card-outstanding">{{ $outstanding[$f->id] }} outstanding</span>@endif
                            </span><br>
                        @endif
                        @php $d = $f->daysInStage(); @endphp
                        <span class="small {{ $d >= 5 ? 'text-danger' : 'text-muted' }}">{{ $d == 0 ? 'moved today' : $d.' '.($d == 1 ? 'day' : 'days').' in stage' }}</span><br>
                        <span class="small">@if ($f->owner) {{ $f->owner->getFullName() }} @else <em class="text-warning">unassigned</em> @endif</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">Empty</li>
                @endforelse
                </ul>
            </div>
        </div>
        @endif
    @endforeach
    </div>
    @if ($closed->count())
        <h4>Recently completed</h4>
        <ul>@foreach ($closed as $f)<li>{{ optional($f->customer)->getFullName(true) ?: 'Customer #'.$f->customer_id }}: {{ $f->label }} ({{ $f->closed_at->format('M j') }})</li>@endforeach</ul>
    @endif
</div>
@endsection
