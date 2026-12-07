{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title_full', __('Closures').' - '.$mailbox->name)

@section('sidebar')
    @include('partials/sidebar_menu_toggle')
    @include('mailboxes/sidebar_menu')
@endsection

@section('content')

    <div class="section-heading">
        {{ __('Closures and closed notice') }}
    </div>

    @include('partials/flash_messages')

    <div class="row-container">
        <div class="row">
            <div class="col-xs-12">
                @include('closurereply::partials.form')
            </div>
        </div>
    </div>
@endsection
