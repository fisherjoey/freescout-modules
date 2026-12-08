{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $tg_strings = [
        'mergeOne' => __('The one conversation tagged :from will be tagged :into instead, and :from will be deleted.'),
        'mergeMany' => __('All :count conversations tagged :from will be tagged :into instead, and :from will be deleted.'),
        'mergeNone' => __(':from is not on any conversation. It will be deleted.'),
        'deleteOne' => __('The tag :name will be removed from 1 conversation.'),
        'deleteMany' => __('The tag :name will be removed from :count conversations.'),
        'deleteNone' => __('The tag :name is not on any conversation.'),
    ];
@endphp
<script{!! \Helper::cspNonceAttr() !!}>
// Runs from core's script block, once jQuery and Bootstrap are loaded.
function tgManageInit() {
    var t = @json($tg_strings);
    var $ = window.jQuery;
    function fill(s, map) {
        return s.replace(/:(\w+)/g, function (m, k) { return Object.prototype.hasOwnProperty.call(map, k) ? String(map[k]) : m; });
    }
    // A sentence with tag names in bold. Names are inserted as text nodes.
    function sentence(el, tpl, map) {
        el.textContent = '';
        tpl.split(/(:\w+)/).forEach(function (part) {
            var k = part.charAt(0) === ':' ? part.slice(1) : null;
            if (k && Object.prototype.hasOwnProperty.call(map, k)) {
                if (k === 'count') { el.appendChild(document.createTextNode(String(map[k]))); }
                else { var b = document.createElement('strong'); b.textContent = map[k]; el.appendChild(b); }
            } else {
                el.appendChild(document.createTextNode(part));
            }
        });
    }
    function chip(name, style) {
        var s = document.createElement('span');
        s.className = 'fs-tag tg-chip';
        s.setAttribute('style', style || '');
        var n = document.createElement('span');
        n.className = 'fs-tag-name';
        n.textContent = name;
        s.appendChild(n);
        return s;
    }
    function put(sel, root, node) {
        $(root).find(sel).each(function () { this.textContent = ''; this.appendChild(node.cloneNode(true)); });
    }
    function rowOf(btn) { return $(btn).closest('tr')[0]; }

    // Rename in place.
    $('.tg-manage').on('click', '.tg-rename', function () {
        var tr = rowOf(this), form = tr.querySelector('.tg-rename-form');
        tr.querySelector('.tg-name-view').hidden = true;
        form.hidden = false;
        var input = form.querySelector('input[name=name]');
        input.focus();
        input.select();
    });
    function cancelRename(tr) {
        var form = tr.querySelector('.tg-rename-form');
        form.hidden = true;
        form.querySelector('input[name=name]').value = tr.getAttribute('data-name');
        tr.querySelector('.tg-name-view').hidden = false;
        tr.querySelector('.tg-rename').focus();
    }
    $('.tg-manage').on('click', '.tg-rename-cancel', function () { cancelRename(rowOf(this)); });
    $('.tg-manage').on('keydown', '.tg-rename-form input', function (e) {
        if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); cancelRename(rowOf(this)); }
    });

    // Merge: step 1 choose, step 2 confirm.
    var $merge = $('#tg-merge-modal'), mergeRow = null;
    function mergeStep(n) {
        $merge.find('.tg-step-1').prop('hidden', n !== 1);
        $merge.find('.tg-step-2').prop('hidden', n !== 2);
    }
    $('.tg-manage').on('click', '.tg-merge', function () {
        mergeRow = rowOf(this);
        var form = $merge.find('form')[0];
        form.action = mergeRow.getAttribute('data-merge-url');
        var id = mergeRow.getAttribute('data-tag-id');
        var select = $merge.find('select')[0];
        select.value = '';
        $(select).find('option').each(function () { this.hidden = this.disabled = this.value === id; });
        $merge.find('.tg-merge-error').prop('hidden', true);
        put('.tg-from', $merge, chip(mergeRow.getAttribute('data-name'), mergeRow.getAttribute('data-chip-style')));
        mergeStep(1);
        $merge.modal('show');
    });
    $merge.on('shown.bs.modal', function () { $merge.find('select').trigger('focus'); });
    $merge.on('hidden.bs.modal', function () { if (mergeRow) { $(mergeRow).find('.tg-merge').trigger('focus'); } });
    function mergeNext() {
        var select = $merge.find('select')[0], opt = select.options[select.selectedIndex];
        if (!select.value) {
            $merge.find('.tg-merge-error').prop('hidden', false);
            select.focus();
            return;
        }
        var from = mergeRow.getAttribute('data-name'), count = parseInt(mergeRow.getAttribute('data-count'), 10) || 0;
        put('.tg-into', $merge, chip(opt.textContent, opt.getAttribute('data-chip-style')));
        sentence($merge.find('.tg-merge-summary')[0], count === 0 ? t.mergeNone : (count === 1 ? t.mergeOne : t.mergeMany), {from: from, into: opt.textContent, count: count});
        mergeStep(2);
        $merge.find('button[type=submit]').trigger('focus');
    }
    $merge.on('click', '.tg-merge-next', mergeNext);
    $merge.on('change', 'select', function () { $merge.find('.tg-merge-error').prop('hidden', true); });
    $merge.on('keydown', 'select', function (e) { if (e.key === 'Enter') { e.preventDefault(); mergeNext(); } });
    $merge.on('click', '.tg-merge-back', function () { mergeStep(1); $merge.find('select').trigger('focus'); });
    $merge.on('submit', 'form', function (e) {
        // Enter in step 1 goes to the confirmation, never straight to merging.
        if (!$merge.find('.tg-step-2').first().prop('hidden')) { return; }
        e.preventDefault();
        mergeNext();
    });

    // Delete with the number of conversations affected.
    var $del = $('#tg-delete-modal'), delRow = null;
    $('.tg-manage').on('click', '.tg-delete', function () {
        delRow = rowOf(this);
        var name = delRow.getAttribute('data-name'), count = parseInt(delRow.getAttribute('data-count'), 10) || 0;
        $del.find('form')[0].action = delRow.getAttribute('data-delete-url');
        put('.tg-from', $del, chip(name, delRow.getAttribute('data-chip-style')));
        sentence($del.find('.tg-delete-summary')[0], count === 0 ? t.deleteNone : (count === 1 ? t.deleteOne : t.deleteMany), {name: name, count: count});
        $del.modal('show');
    });
    $del.on('shown.bs.modal', function () { $del.find('.btn-link').trigger('focus'); });
    $del.on('hidden.bs.modal', function () { if (delRow) { $(delRow).find('.tg-delete').trigger('focus'); } });
}
</script>
