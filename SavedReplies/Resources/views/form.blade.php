{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')

@section('title', $reply->exists ? __('Edit saved reply') : __('New saved reply'))

@include('partials/editor')

@php
    $sr_user = auth()->user();
    $sr_first_box = $sr_user->mailboxesCanView()->first();
    // Sample values for the preview. Customer and conversation values are
    // invented; your own and the mailbox's are the real ones.
    $sr_sample = [
        'customer.fullName' => 'Alex Martin',
        'customer.firstName' => 'Alex',
        'customer.lastName' => 'Martin',
        'customer.email' => 'alex.martin@example.com',
        'customer.company' => 'Martin Consulting',
        'user.fullName' => $sr_user->getFullName(),
        'user.firstName' => (string) $sr_user->first_name,
        'user.lastName' => (string) $sr_user->last_name,
        'user.email' => (string) $sr_user->email,
        'user.phone' => (string) $sr_user->phone,
        'user.jobTitle' => (string) $sr_user->job_title,
        'user.photoUrl' => '',
        'conversation.number' => '1042',
        'subject' => __('Your 2025 tax return'),
    ];
    $sr_boxes = [];
    foreach ($mailboxes as $m) {
        $sr_boxes[(string) $m->id] = ['name' => $m->name, 'email' => $m->email];
    }
    $sr_default_box = $sr_first_box ? ['name' => $sr_first_box->name, 'email' => $sr_first_box->email] : ['name' => __('Your mailbox'), 'email' => 'mailbox@example.com'];
    $sr_vars = [
        __('Client') => [
            'customer.firstName' => __('First name'),
            'customer.lastName' => __('Last name'),
            'customer.fullName' => __('Full name'),
            'customer.email' => __('Email'),
            'customer.company' => __('Company'),
        ],
        __('You') => [
            'user.firstName' => __('First name'),
            'user.fullName' => __('Full name'),
            'user.email' => __('Email'),
            'user.phone' => __('Phone'),
            'user.jobTitle' => __('Job title'),
        ],
        __('Mailbox') => [
            'mailbox.name' => __('Name'),
            'mailbox.email' => __('Email'),
        ],
        __('Conversation') => [
            'conversation.number' => __('Number'),
            'subject' => __('Subject'),
        ],
    ];
    $sr_preview_cfg = [
        'sample' => $sr_sample,
        'boxes' => $sr_boxes,
        'defaultBox' => $sr_default_box,
        't' => [
            'personal' => __('Only you can see and insert this reply.'),
            'shared' => __('Everyone with access to :mailbox can see and insert this reply. Only admins, and people an admin allows to edit saved replies, can change it.'),
            'empty' => __('Start typing to see a preview.'),
            'image' => __('[image]'),
            'unknown' => __('Unknown variable. It will stay as typed.'),
        ],
    ];
    $sr_current = (string) old('mailbox_id', (string) $reply->mailbox_id);
@endphp

@section('content')
<div class="container sr-form-page sr-page">
    <div class="sr-head">
        <h2>{{ $reply->exists ? __('Edit saved reply') : __('New saved reply') }}</h2>
    </div>
    <div class="sr-form-grid">
    <form method="POST" class="sr-form" action="{{ $reply->exists ? route('sr_replies.update', ['id' => $reply->id]) : route('sr_replies.store') }}">
        {{ csrf_field() }}
        <div class="form-group{{ $errors->has('name') ? ' has-error' : '' }}">
            <label for="sr-name">{{ __('Name') }}</label>
            <input type="text" id="sr-name" name="name" class="form-control" maxlength="{{ config('sr_replies.name_max', 150) }}" value="{{ old('name', $reply->name) }}" required autofocus aria-describedby="sr-name-help">
            <p class="help-block" id="sr-name-help">{{ __('Shown in the list when you insert a reply. For example: Documents we need.') }}</p>
            @include('partials/field_error', ['field' => 'name'])
        </div>
        <div class="form-group{{ $errors->has('mailbox_id') ? ' has-error' : '' }}">
            <label for="sr-mailbox">{{ __('Visible to') }}</label>
            <select id="sr-mailbox" name="mailbox_id" class="form-control" aria-describedby="sr-scope-hint">
                <option value="">{{ __('Only me (personal)') }}</option>
                @foreach ($mailboxes as $m)
                    <option value="{{ $m->id }}" @if ($sr_current === (string) $m->id) selected @endif>{{ __('Everyone in mailbox') }}: {{ $m->name }}</option>
                @endforeach
            </select>
            <div class="sr-scope-hint" id="sr-scope-hint"><span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span><span class="sr-scope-text"></span></div>
            @if (!count($mailboxes))
                <p class="help-block">{{ __('You can make personal replies only. To share a reply with a mailbox, ask an admin.') }}</p>
            @endif
            @include('partials/field_error', ['field' => 'mailbox_id'])
        </div>
        <div class="form-group{{ $errors->has('body') ? ' has-error' : '' }}">
            <div class="sr-text-label">
                <label for="sr-body">{{ __('Text') }}</label>
                <div class="dropdown">
                    <button type="button" class="btn btn-default btn-sm dropdown-toggle sr-vars-btn" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><span class="glyphicon glyphicon-plus" aria-hidden="true"></span> {{ __('Insert variable') }} <span class="caret"></span></button>
                    <ul class="dropdown-menu dropdown-menu-right sr-vars-menu">
                        @foreach ($sr_vars as $group => $items)
                            <li class="dropdown-header">{{ $group }}</li>
                            @foreach ($items as $var => $label)
                                <li><a href="#" class="sr-var" data-var="{{ $var }}">{{ $label }}<code>{{ '{%' . $var . '%}' }}</code></a></li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            </div>
            <textarea id="sr-body" name="body" class="form-control" rows="10">{{ old('body', $reply->body) }}</textarea>
            @include('partials/field_error', ['field' => 'body'])
            <p class="help-block">{{ __('Variables like the client\'s first name are filled in when you insert the reply into a conversation.') }}</p>
        </div>
        <div class="sr-form-actions">
            <button type="submit" class="btn btn-primary">{{ $reply->exists ? __('Save changes') : __('Create saved reply') }}</button>
            <a href="{{ route('sr_replies.index') }}" class="btn btn-link">{{ __('Cancel') }}</a>
        </div>
    </form>
    <aside class="sr-preview-panel" aria-labelledby="sr-preview-title">
        <h3 id="sr-preview-title">{{ __('Preview') }}</h3>
        <p class="sr-preview-note">{{ __('With a sample client, Alex Martin. Real values are filled in when you insert the reply.') }}</p>
        <div class="sr-preview-body" aria-live="polite"></div>
    </aside>
    </div>
</div>
@endsection

@section('javascript')
    @parent
    summernoteInit('#sr-body', {
        disableDragAndDrop: true,
        toolbar: [
            ['style', ['bold', 'italic', 'underline', 'color', 'lists', 'removeformat', 'link', 'codeview']]
        ]
    });
    (function () {
        var cfg = {!! json_encode($sr_preview_cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
        var $body = $('#sr-body'), $select = $('#sr-mailbox'), out = $('.sr-preview-body')[0];
        var ALLOWED = {P: 1, DIV: 1, BR: 1, B: 1, STRONG: 1, I: 1, EM: 1, U: 1, UL: 1, OL: 1, LI: 1, A: 1, SPAN: 1, BLOCKQUOTE: 1, H1: 1, H2: 1, H3: 1, H4: 1, PRE: 1, CODE: 1, HR: 1, TABLE: 1, TBODY: 1, TR: 1, TD: 1, TH: 1, FONT: 1};
        function box() {
            return cfg.boxes[$select.val()] || cfg.defaultBox;
        }
        function value(name) {
            if (name === 'mailbox.name' || name === 'mailbox.fromName') { return box().name; }
            if (name === 'mailbox.email') { return box().email; }
            return Object.prototype.hasOwnProperty.call(cfg.sample, name) ? cfg.sample[name] : null;
        }
        // Text with {%var%} and {%var,fallback=x%} filled in. Values are text, never HTML.
        function fillText(text, parent) {
            var re = /\{%([a-zA-Z.]+)(?:,fallback=([^%]*))?%\}/g, last = 0, m;
            while ((m = re.exec(text))) {
                parent.appendChild(document.createTextNode(text.slice(last, m.index)));
                var v = value(m[1]);
                if (v === null) {
                    var mark = document.createElement('mark');
                    mark.className = 'sr-unknown';
                    mark.title = cfg.t.unknown;
                    mark.textContent = m[0];
                    parent.appendChild(mark);
                } else {
                    parent.appendChild(document.createTextNode(v !== '' ? v : (m[2] || '')));
                }
                last = re.lastIndex;
            }
            parent.appendChild(document.createTextNode(text.slice(last)));
        }
        // Copy the editor's HTML into the preview through an allow-list: known
        // tags only, no attributes except safe link targets, images as a label.
        function copy(src, dest) {
            Array.prototype.forEach.call(src.childNodes, function (n) {
                if (n.nodeType === 3) { fillText(n.nodeValue, dest); return; }
                if (n.nodeType !== 1) { return; }
                if (n.tagName === 'IMG') {
                    var s = document.createElement('span');
                    s.className = 'sr-image';
                    s.textContent = cfg.t.image;
                    dest.appendChild(s);
                    return;
                }
                if (!ALLOWED[n.tagName]) { copy(n, dest); return; }
                var el = document.createElement(n.tagName === 'FONT' ? 'span' : n.tagName.toLowerCase());
                if (n.tagName === 'A') {
                    var href = n.getAttribute('href') || '';
                    if (/^(https?:|mailto:)/i.test(href)) { el.setAttribute('href', href); el.setAttribute('target', '_blank'); el.setAttribute('rel', 'noopener noreferrer'); }
                }
                copy(n, el);
                dest.appendChild(el);
            });
        }
        function render() {
            var html = $body.summernote('code') || '';
            var doc = new DOMParser().parseFromString('<!DOCTYPE html><body>' + html, 'text/html');
            while (out.firstChild) { out.removeChild(out.firstChild); }
            if (!$.trim(doc.body.textContent) && !doc.body.querySelector('img')) {
                var p = document.createElement('p');
                p.className = 'sr-preview-empty';
                p.textContent = cfg.t.empty;
                out.appendChild(p);
                return;
            }
            copy(doc.body, out);
        }
        function scopeHint() {
            var id = $select.val();
            $('.sr-scope-text').text(id ? cfg.t.shared.replace(':mailbox', function () { return box().name; }) : cfg.t.personal);
        }
        var timer = null;
        $body.on('summernote.change', function () { clearTimeout(timer); timer = setTimeout(render, 150); });
        $body.on('summernote.blur', function () { $body.summernote('editor.saveRange'); });
        $select.on('change', function () { scopeHint(); render(); });
        $('.sr-vars-menu').on('click', '.sr-var', function (e) {
            e.preventDefault();
            $body.summernote('editor.restoreRange');
            $body.summernote('editor.focus');
            $body.summernote('editor.insertText', '{%' + $(this).attr('data-var') + '%}');
            render();
        });
        scopeHint();
        render();
    })();
@endsection
