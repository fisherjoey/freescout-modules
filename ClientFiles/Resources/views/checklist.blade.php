{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', __('Checklists'))

@section('content')
@include('clientfiles::partials.style')
<div class="container cf-admin cf-ui" style="max-width:860px">
    <h1>{{ __('Checklists') }}</h1>
    <p class="cf-lead">{{ __('Keep one checklist per return type. A new file gets the default checklist, all items outstanding. On a file, staff pick the return type in the bar under a conversation\'s subject, and can still add or remove items.') }}</p>
    <div class="cf-tpl-bar">
        <nav class="cf-tpl-tabs" aria-label="{{ __('Checklists') }}">
            @foreach ($templates as $t)
                <a href="{{ route('clientfiles.checklist', ['template' => $t->id]) }}" class="cf-tpl-tab @if ($t->id == $current->id) is-current @endif" @if ($t->id == $current->id) aria-current="page" @endif>{{ $t->name }}@if ($t->is_default) <span class="cf-chip cf-chip-blue cf-tpl-default">{{ __('Default') }}</span>@endif</a>
            @endforeach
        </nav>
    </div>
    <form method="POST" action="{{ route('clientfiles.checklist.save') }}" class="cf-defaults-form cf-setting">
        {{ csrf_field() }}
        <input type="hidden" name="template_id" value="{{ $current->id }}">
        <div class="cf-tpl-head">
            <div>
                <label for="cf-tpl-name" class="cf-field-label">{{ __('Name') }}</label>
                <input type="text" class="form-control cf-tpl-name" id="cf-tpl-name" name="name" maxlength="100" value="{{ $current->name }}" required>
            </div>
            <label class="cf-tpl-isdefault">
                @if ($current->is_default)
                    <input type="checkbox" checked disabled> {{ __('New files get this checklist') }}
                    <input type="hidden" name="is_default" value="1">
                @else
                    <input type="checkbox" name="is_default" value="1"> {{ __('Make this the checklist new files get') }}
                @endif
            </label>
        </div>
        <ol class="cf-list-editor" hidden aria-label="{{ __('Checklist items') }}"></ol>
        <p class="cf-list-none cf-muted" hidden>{{ __('No items yet. Files of this type start with an empty checklist.') }}</p>
        <p class="cf-list-tools" hidden><button type="button" class="btn btn-default btn-sm cf-list-add"><span class="glyphicon glyphicon-plus" aria-hidden="true"></span> {{ __('Add item') }}</button></p>
        <div class="cf-defaults-raw">
            <label for="cf-defaults" class="cf-muted cf-small">{{ __('One item per line, in order') }}</label>
            <textarea class="form-control cf-defaults" id="cf-defaults" name="names" rows="10">{{ $defaults->pluck('name')->implode("\n") }}</textarea>
        </div>
        <div class="cf-savebar">
            <button class="btn btn-primary">{{ __('Save checklist') }}</button>
            <a href="{{ route('clientfiles.board') }}" class="btn btn-link">{{ __('Back to the board') }}</a>
            <span class="cf-help cf-dirty" aria-live="polite"></span>
        </div>
    </form>
    @if ($templates->count() > 1)
    <details class="cf-tpl-delete">
        <summary>{{ __('Delete this checklist') }}</summary>
        <form method="POST" action="{{ route('clientfiles.templates.delete', ['id' => $current->id]) }}">
            {{ csrf_field() }}
            <p>{{ __('Files that use it keep their items; their return type shows as not set.') }} @if ($in_use){{ $in_use == 1 ? __('1 open file uses it.') : __(':n open files use it.', ['n' => $in_use]) }}@endif @if ($current->is_default){{ __('Another checklist becomes the default.') }}@endif</p>
            <button class="btn btn-danger btn-sm">{{ __('Delete ":name"', ['name' => $current->name]) }}</button>
        </form>
    </details>
    @else
    <p class="cf-muted cf-small">{{ __('This is the only checklist, so it cannot be deleted. At least one must exist.') }}</p>
    @endif
    <form method="POST" action="{{ route('clientfiles.templates.create') }}" class="cf-tpl-new">
        <span class="cf-field-label">{{ __('Another return type?') }}</span>
        {{ csrf_field() }}
        <label class="cf-sr" for="cf-tpl-new-name">{{ __('Name of a new checklist') }}</label>
        <input type="text" class="form-control input-sm" id="cf-tpl-new-name" name="name" maxlength="100" placeholder="{{ __('New checklist, for example Students') }}" required>
        <button class="btn btn-default btn-sm"><span class="glyphicon glyphicon-plus" aria-hidden="true"></span> {{ __('Add checklist') }}</button>
    </form>
</div>
@php $cf_c = [
    'item' => __('Item :n'),
    'placeholder' => __('For example T4 slips'),
    'up' => __('Move :item up'),
    'down' => __('Move :item down'),
    'remove' => __('Remove :item'),
    'dirty' => __('You have changes that are not saved yet.'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
(function () {
    // A list editor on top of the plain textarea, which stays the source the form posts.
    var form = document.querySelector('.cf-defaults-form');
    var raw = form.querySelector('.cf-defaults');
    var list = form.querySelector('.cf-list-editor');
    var none = form.querySelector('.cf-list-none');
    var T = @json($cf_c);
    var dirty = form.querySelector('.cf-dirty');
    function label(input, n) { return input.value.trim() || T.item.replace(':n', n); }
    function btn(icon, cls) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'cf-icon-btn ' + cls;
        b.innerHTML = '<span class="glyphicon ' + icon + '" aria-hidden="true"></span>';
        return b;
    }
    function renumber() {
        var lis = list.children;
        for (var i = 0; i < lis.length; i++) {
            var input = lis[i].querySelector('input'), name = label(input, i + 1);
            lis[i].querySelector('.cf-num').textContent = (i + 1) + '.';
            input.setAttribute('aria-label', T.item.replace(':n', i + 1));
            lis[i].querySelector('.cf-up').setAttribute('aria-label', T.up.replace(':item', function () { return name; }));
            lis[i].querySelector('.cf-down').setAttribute('aria-label', T.down.replace(':item', function () { return name; }));
            lis[i].querySelector('.cf-del').setAttribute('aria-label', T.remove.replace(':item', function () { return name; }));
            lis[i].querySelector('.cf-up').disabled = i === 0;
            lis[i].querySelector('.cf-down').disabled = i === lis.length - 1;
        }
        none.hidden = lis.length > 0;
    }
    function add(value, focus) {
        var li = document.createElement('li');
        var num = document.createElement('span'); num.className = 'cf-num';
        var input = document.createElement('input');
        input.type = 'text'; input.className = 'form-control'; input.maxLength = 150; input.value = value; input.placeholder = T.placeholder;
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); add('', true); }
        });
        var tools = document.createElement('span'); tools.className = 'cf-row-tools';
        var up = btn('glyphicon-chevron-up', 'cf-up'), down = btn('glyphicon-chevron-down', 'cf-down'), del = btn('glyphicon-trash', 'cf-del');
        up.onclick = function () { if (li.previousElementSibling) { list.insertBefore(li, li.previousElementSibling); renumber(); up.focus(); changed(); } };
        down.onclick = function () { if (li.nextElementSibling) { list.insertBefore(li.nextElementSibling, li); renumber(); down.focus(); changed(); } };
        del.onclick = function () {
            var next = li.nextElementSibling || li.previousElementSibling;
            li.remove(); renumber(); changed();
            (next ? next.querySelector('input') : form.querySelector('.cf-list-add')).focus();
        };
        tools.appendChild(up); tools.appendChild(down); tools.appendChild(del);
        li.appendChild(num); li.appendChild(input); li.appendChild(tools);
        list.appendChild(li);
        renumber();
        if (focus) { input.focus(); changed(); }
    }
    function changed() { dirty.textContent = T.dirty; }
    raw.value.split(/\r\n|\r|\n/).forEach(function (v) { if (v.trim()) { add(v, false); } });
    list.hidden = false;
    form.querySelector('.cf-list-tools').hidden = false;
    form.querySelector('.cf-defaults-raw').hidden = true;
    renumber();
    form.querySelector('.cf-list-add').onclick = function () { add('', true); };
    list.addEventListener('input', changed);
    form.addEventListener('submit', function () {
        raw.value = Array.prototype.map.call(list.querySelectorAll('input'), function (i) { return i.value; }).join('\n');
    });
})();
</script>
@endsection
