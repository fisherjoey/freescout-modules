{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $j = function ($v) { return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); };
@endphp
/* SavedReplies: toolbar button and picker for the conversation editor. */
(function () {
    if (typeof fsAddFilter !== 'function' || typeof fs_conv_editor_buttons === 'undefined') {
        return;
    }
    var srCfg = {
        picker: {!! $j($picker_url) !!},
        render: {!! $j($render_url) !!},
        manage: {!! $j($manage_url) !!},
        t: {
            title: {!! $j(__('Saved Replies')) !!},
            search: {!! $j(__('Search by name')) !!},
            none: {!! $j(__('No saved replies yet.')) !!},
            nomatch: {!! $j(__('Nothing matches.')) !!},
            manage: {!! $j(__('Manage saved replies')) !!},
            shared: {!! $j(__('shared')) !!},
            error: {!! $j(__('Could not load saved replies.')) !!}
        }
    };
    var srContext = null;
    var srItems = [];

    function srSelectionInside($editable) {
        var sel = window.getSelection();
        if (!sel || !sel.rangeCount) {
            return false;
        }
        var node = sel.getRangeAt(0).commonAncestorContainer;
        return node === $editable[0] || $.contains($editable[0], node);
    }

    function srModal() {
        var $m = $('#sr-picker-modal');
        if ($m.length) {
            return $m;
        }
        $m = $('<div class="modal fade" id="sr-picker-modal" tabindex="-1" role="dialog">' +
            '<div class="modal-dialog" role="document"><div class="modal-content">' +
            '<div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button><h4 class="modal-title"></h4></div>' +
            '<div class="modal-body"><input type="text" class="form-control sr-search" autocomplete="off">' +
            '<div class="list-group sr-list" style="max-height:360px;overflow-y:auto;margin:10px 0 8px"></div>' +
            '<a class="sr-manage small" target="_blank"></a></div>' +
            '</div></div></div>');
        $m.find('.modal-title').text(srCfg.t.title);
        $m.find('.sr-search').attr('placeholder', srCfg.t.search);
        $m.find('.sr-manage').attr('href', srCfg.manage).text(srCfg.t.manage);
        $m.on('input', '.sr-search', function () {
            srFilter($(this).val());
        });
        $m.on('keydown', '.sr-search', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                var $first = $m.find('.sr-item:visible:first');
                if ($first.length) {
                    $first.trigger('click');
                }
            }
        });
        $m.on('click', '.sr-item', function (e) {
            e.preventDefault();
            srPick($(this).attr('data-id'));
        });
        $m.on('shown.bs.modal', function () {
            $m.find('.sr-search').trigger('focus');
        });
        $('body').append($m);
        return $m;
    }

    function srRenderList() {
        var $list = srModal().find('.sr-list').empty();
        if (!srItems.length) {
            $list.append($('<div class="text-muted sr-empty"></div>').text(srCfg.t.none));
            return;
        }
        $.each(srItems, function (i, item) {
            var $a = $('<a href="#" class="list-group-item sr-item"></a>').attr('data-id', item.id);
            var $name = $('<strong class="sr-name"></strong>').text(item.name);
            $a.append($name);
            if (item.shared) {
                $a.append(' ').append($('<span class="label label-default"></span>').text(srCfg.t.shared));
            }
            $a.append($('<div class="text-muted small"></div>').text(item.preview));
            $list.append($a);
        });
        srFilter(srModal().find('.sr-search').val());
    }

    function srFilter(q) {
        q = $.trim(q || '').toLowerCase();
        var $m = srModal();
        var shown = 0;
        $m.find('.sr-item').each(function () {
            var match = !q || $(this).find('.sr-name').text().toLowerCase().indexOf(q) !== -1;
            $(this).toggle(match);
            if (match) {
                shown++;
            }
        });
        $m.find('.sr-nomatch').remove();
        if (srItems.length && !shown) {
            $m.find('.sr-list').append($('<div class="text-muted sr-nomatch"></div>').text(srCfg.t.nomatch));
        }
    }

    function srOpen(context) {
        srContext = context;
        var $editable = context.layoutInfo.editable;
        if (srSelectionInside($editable)) {
            context.invoke('editor.saveRange');
        }
        var $m = srModal();
        $m.find('.sr-search').val('');
        $m.find('.sr-list').empty();
        $m.modal('show');
        $.ajax({
            url: srCfg.picker,
            data: {mailbox_id: getGlobalAttr('mailbox_id')},
            dataType: 'json'
        }).done(function (resp) {
            srItems = (resp && resp.replies) ? resp.replies : [];
            srRenderList();
        }).fail(function () {
            $m.find('.sr-list').empty().append($('<div class="text-danger"></div>').text(srCfg.t.error));
        });
    }

    function srInsert(html) {
        var context = srContext;
        if (!context) {
            return;
        }
        var $editable = context.layoutInfo.editable;
        context.invoke('editor.restoreRange');
        if (!srSelectionInside($editable)) {
            $editable.trigger('focus');
            var r = document.createRange();
            r.selectNodeContents($editable[0]);
            r.collapse(false);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(r);
        }
        context.invoke('editor.pasteHTML', html);
        context.invoke('editor.saveRange');
        if (typeof onReplyChange === 'function') {
            onReplyChange();
        }
    }

    function srPick(id) {
        var $m = srModal();
        $.ajax({
            url: srCfg.render + '/' + encodeURIComponent(id) + '/render',
            data: {conversation_id: getGlobalAttr('conversation_id') || '', mailbox_id: getGlobalAttr('mailbox_id')},
            dataType: 'json'
        }).done(function (resp) {
            if (!resp || typeof resp.html !== 'string') {
                return;
            }
            $m.one('hidden.bs.modal', function () {
                srInsert(resp.html);
            });
            $m.modal('hide');
        }).fail(function () {
            alert(srCfg.t.error);
        });
    }

    // Prefixed key: the plain module name may be taken by FreeScout's official module.
    fs_conv_editor_buttons.sr_replies = function (context) {
        var ui = $.summernote.ui;
        return ui.button({
            contents: '<i class="glyphicon glyphicon-comment"></i>',
            tooltip: srCfg.t.title,
            container: 'body',
            className: 'sr-editor-btn',
            click: function () {
                srOpen(context);
            }
        }).render();
    };

    fsAddFilter('conversation.editor_toolbar', function (toolbar) {
        var out = [];
        var added = false;
        for (var i = 0; i < toolbar.length; i++) {
            if (toolbar[i][0] === 'style' && !added) {
                out.push([toolbar[i][0], toolbar[i][1].concat(['sr_replies'])]);
                added = true;
            } else {
                out.push(toolbar[i]);
            }
        }
        if (!added) {
            out.push(['sr_replies', ['sr_replies']]);
        }
        return out;
    });
})();
