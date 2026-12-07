{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<ul class="nav nav-tabs" style="margin-bottom:15px">
    <li class="{{ $tab === 'log' ? 'active' : '' }}"><a href="{{ route('audit.log') }}">{{ __('Access log') }}</a></li>
    <li class="{{ $tab === 'retention' ? 'active' : '' }}"><a href="{{ route('audit.retention') }}">{{ __('Retention') }}</a></li>
</ul>
@include('partials/flash_messages')
