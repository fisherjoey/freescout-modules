{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<h1 class="au-page-title">{{ __('Audit') }}</h1>
<ul class="nav nav-tabs">
    <li class="{{ $tab === 'log' ? 'active' : '' }}"><a href="{{ route('audit.log') }}" @if ($tab === 'log') aria-current="page" @endif>{{ __('Access log') }}</a></li>
    <li class="{{ $tab === 'retention' ? 'active' : '' }}"><a href="{{ route('audit.retention') }}" @if ($tab === 'retention') aria-current="page" @endif>{{ __('Retention') }}</a></li>
</ul>
@include('partials/flash_messages')
