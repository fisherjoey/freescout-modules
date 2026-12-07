{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', 'Default checklist')

@section('content')
<div class="container" style="max-width:700px">
    <h2>Default checklist</h2>
    <p class="text-muted">Every new file gets a copy of these items, all marked outstanding. One item per line, in order. Files that already exist are not changed; staff can add or remove items on any file from the bar under a conversation's subject.</p>
    <form method="POST" action="{{ route('clientfiles.checklist.save') }}">
        {{ csrf_field() }}
        <textarea class="form-control cf-defaults" name="names" rows="10">{{ $defaults->pluck('name')->implode("\n") }}</textarea>
        <p style="margin-top:10px"><button class="btn btn-primary">Save</button> <a href="{{ route('clientfiles.board') }}" class="btn btn-link">Back to board</a></p>
    </form>
</div>
@endsection
