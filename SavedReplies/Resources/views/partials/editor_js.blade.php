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
        create: {!! $j($create_url) !!},
        t: {
            title: {!! $j(__('Insert a saved reply')) !!},
            button: {!! $j(__('Saved replies')) !!},
            search: {!! $j(__('Search by name')) !!},
            list: {!! $j(__('Saved replies')) !!},
            personal: {!! $j(__('Your replies')) !!},
            shared: {!! $j(__('Shared with this mailbox')) !!},
            personalScope: {!! $j(__('Personal, only you see it')) !!},
            sharedScope: {!! $j(__('Shared with everyone in this mailbox')) !!},
            none: {!! $j(__('No saved replies yet.')) !!},
            create: {!! $j(__('Create a saved reply')) !!},
            nomatch: {!! $j(__('No saved replies match your search.')) !!},
            manage: {!! $j(__('Manage saved replies')) !!},
            insert: {!! $j(__('Insert reply')) !!},
            cancel: {!! $j(__('Cancel')) !!},
            close: {!! $j(__('Close')) !!},
            loading: {!! $j(__('Loading')) !!},
            choose: {!! $j(__('Choose a reply on the left to see it here.')) !!},
            keys: {!! $j(__('Arrow keys to choose, Enter to insert')) !!},
            error: {!! $j(__('Could not load saved replies. Check your connection and try again.')) !!},
            previewError: {!! $j(__('Could not load this reply. Choose it again to retry.')) !!},
            retry: {!! $j(__('Try again')) !!}
        }
    };
    var srContext = null;
    var srItems = [];
    var srVisible = [];
    var srActive = -1;
    var srCache = {};
    var srPreviewTimer = null;
    var srLoadSeq = 0;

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
        $m = $('<div class="modal fade sr-picker" id="sr-picker-modal" tabindex="-1" role="dialog" aria-labelledby="sr-picker-title">' +
            '<div class="modal-dialog" role="document"><div class="modal-content">' +
            '<div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="sr-picker-title"></h4></div>' +
            '<div class="modal-body"><div class="sr-picker-grid">' +
            '<div class="sr-picker-left"><div class="sr-picker-search"><span class="glyphicon glyphicon-search" aria-hidden="true"></span><input type="text" class="form-control sr-search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="sr-list"></div>' +
            '<ul class="sr-list" id="sr-list" role="listbox"></ul></div>' +
            '<div class="sr-picker-right"><h5 class="sr-preview-name"></h5><div class="sr-picker-scope"></div><div class="sr-picker-preview" aria-live="polite"></div></div>' +
            '</div></div>' +
            '<div class="modal-footer"><a class="sr-manage" target="_blank" rel="noopener"></a><span class="sr-picker-keys"></span>' +
            '<button type="button" class="btn btn-link sr-cancel" data-dismiss="modal"></button><button type="button" class="btn btn-primary sr-insert" disabled></button></div>' +
            '</div></div></div>');
        $m.find('.modal-title').text(srCfg.t.title);
        $m.find('.close').attr('aria-label', srCfg.t.close);
        $m.find('.sr-search').attr('placeholder', srCfg.t.search).attr('aria-label', srCfg.t.search);
        $m.find('.sr-list').attr('aria-label', srCfg.t.list);
        $m.find('.sr-manage').attr('href', srCfg.manage).text(srCfg.t.manage);
        $m.find('.sr-picker-keys').text(srCfg.t.keys);
        $m.find('.sr-cancel').text(srCfg.t.cancel);
        $m.find('.sr-insert').text(srCfg.t.insert);
        $m.on('input', '.sr-search', function () {
            srFilter($(this).val());
        });
        $m.on('keydown', '.sr-search', function (e) {
            if (e.which === 40 || e.which === 38) {
                e.preventDefault();
                srMove(e.which === 40 ? 1 : -1);
            } else if (e.which === 13) {
                e.preventDefault();
                if (srActive >= 0) {
                    srPick(srVisible[srActive].id);
                }
            }
        });
        $m.on('mousedown', '.sr-item', function (e) {
            e.preventDefault();
        });
        $m.on('click', '.sr-item', function () {
            srSetActive(srVisible.indexOf(srById($(this).attr('data-id'))));
            $m.find('.sr-search').trigger('focus');
        });
        $m.on('dblclick', '.sr-item', function () {
            srPick($(this).attr('data-id'));
        });
        $m.on('click', '.sr-insert', function () {
            if (srActive >= 0) {
                srPick(srVisible[srActive].id);
            }
        });
        $m.on('click', '.sr-retry', function () {
            srLoad();
        });
        $m.on('shown.bs.modal', function () {
            $m.find('.sr-search').trigger('focus');
        });
        $('body').append($m);
        return $m;
    }

    function srById(id) {
        for (var i = 0; i < srItems.length; i++) {
            if (String(srItems[i].id) === String(id)) {
                return srItems[i];
            }
        }
        return null;
    }

    function srState($where, text, cls) {
        $where.empty().append($('<div class="sr-picker-state"></div>').addClass(cls || '').text(text));
    }

    // Build the list for the current search: personal replies first, then shared.
    function srFilter(q) {
        q = $.trim(q || '').toLowerCase();
        var $m = srModal();
        var $list = $m.find('.sr-list').empty();
        if (!srItems.length) {
            var $note = $('<li class="sr-list-note" role="presentation"></li>').text(srCfg.t.none);
            $note.append('<br>').append($('<a target="_blank" rel="noopener"></a>').attr('href', srCfg.create).text(srCfg.t.create));
            $list.append($note);
            srVisible = [];
            srSetActive(-1);
            return;
        }
        srVisible = [];
        $.each([false, true], function (n, shared) {
            var group = $.grep(srItems, function (item) {
                return !!item.shared === shared && (!q || String(item.name).toLowerCase().indexOf(q) !== -1);
            });
            if (!group.length) {
                return;
            }
            $list.append($('<li class="sr-group" role="presentation"></li>').text(shared ? srCfg.t.shared : srCfg.t.personal));
            $.each(group, function (i, item) {
                var $li = $('<li class="sr-item" role="option" aria-selected="false"></li>')
                    .attr('id', 'sr-opt-' + item.id).attr('data-id', item.id);
                $li.append($('<span class="sr-item-name"></span>').text(item.name));
                $li.append($('<span class="sr-item-preview"></span>').text(item.preview));
                $list.append($li);
                srVisible.push(item);
            });
        });
        if (!srVisible.length) {
            $list.append($('<li class="sr-list-note" role="presentation"></li>').text(srCfg.t.nomatch));
        }
        srSetActive(srVisible.length ? 0 : -1);
    }

    function srMove(d) {
        var n = srVisible.length;
        if (!n) {
            return;
        }
        srSetActive(srActive < 0 ? 0 : (srActive + d + n) % n);
    }

    function srSetActive(i) {
        var $m = srModal();
        srActive = i;
        $m.find('.sr-item').attr('aria-selected', 'false');
        var $search = $m.find('.sr-search');
        $m.find('.sr-insert').prop('disabled', i < 0);
        if (i < 0) {
            $search.removeAttr('aria-activedescendant');
            $m.find('.sr-preview-name, .sr-picker-scope').text('');
            srState($m.find('.sr-picker-preview'), srItems.length ? srCfg.t.choose : '');
            return;
        }
        var item = srVisible[i];
        var $li = $m.find('#sr-opt-' + item.id).attr('aria-selected', 'true');
        $search.attr('aria-activedescendant', 'sr-opt-' + item.id);
        if ($li.length) {
            var box = $m.find('.sr-list')[0], el = $li[0];
            if (el.offsetTop < box.scrollTop) {
                box.scrollTop = el.offsetTop - 30;
            } else if (el.offsetTop + el.offsetHeight > box.scrollTop + box.clientHeight) {
                box.scrollTop = el.offsetTop + el.offsetHeight - box.clientHeight;
            }
        }
        $m.find('.sr-preview-name').text(item.name);
        $m.find('.sr-picker-scope').text(item.shared ? srCfg.t.sharedScope : srCfg.t.personalScope);
        clearTimeout(srPreviewTimer);
        if (srCache[item.id] !== undefined) {
            srShowPreview(item.id);
        } else {
            srState($m.find('.sr-picker-preview'), srCfg.t.loading);
            srPreviewTimer = setTimeout(function () {
                srFetch(item.id).then(function () {
                    srShowPreview(item.id);
                }, function () {
                    if (srActive >= 0 && srVisible[srActive] && srVisible[srActive].id === item.id) {
                        srState(srModal().find('.sr-picker-preview'), srCfg.t.previewError, 'text-danger');
                    }
                });
            }, 120);
        }
    }

    // Shows the filled-in reply, exactly the HTML that Insert puts in the editor.
    function srShowPreview(id) {
        if (srActive < 0 || String(srVisible[srActive].id) !== String(id)) {
            return;
        }
        srModal().find('.sr-picker-preview').empty().html(srCache[id]);
    }

    function srFetch(id) {
        if (srCache[id] !== undefined) {
            return $.Deferred().resolve(srCache[id]).promise();
        }
        return $.ajax({
            url: srCfg.render + '/' + encodeURIComponent(id) + '/render',
            data: {conversation_id: getGlobalAttr('conversation_id') || '', mailbox_id: getGlobalAttr('mailbox_id')},
            dataType: 'json'
        }).then(function (resp) {
            if (!resp || typeof resp.html !== 'string') {
                return $.Deferred().reject().promise();
            }
            srCache[id] = resp.html;
            return resp.html;
        });
    }

    function srLoad() {
        var $m = srModal();
        var seq = ++srLoadSeq;
        srItems = [];
        srVisible = [];
        srActive = -1;
        $m.find('.sr-insert').prop('disabled', true);
        $m.find('.sr-preview-name, .sr-picker-scope').text('');
        $m.find('.sr-picker-preview').empty();
        $m.find('.sr-list').empty().append($('<li class="sr-list-note" role="presentation"></li>').text(srCfg.t.loading));
        $.ajax({
            url: srCfg.picker,
            data: {mailbox_id: getGlobalAttr('mailbox_id')},
            dataType: 'json'
        }).done(function (resp) {
            if (seq !== srLoadSeq) {
                return;
            }
            srItems = (resp && resp.replies) ? resp.replies : [];
            srFilter($m.find('.sr-search').val());
        }).fail(function () {
            if (seq !== srLoadSeq) {
                return;
            }
            var $note = $('<li class="sr-list-note text-danger" role="presentation"></li>').text(srCfg.t.error);
            $note.append('<br>').append($('<button type="button" class="btn btn-default btn-xs sr-retry"></button>').text(srCfg.t.retry));
            $m.find('.sr-list').empty().append($note);
        });
    }

    function srOpen(context) {
        srContext = context;
        var $editable = context.layoutInfo.editable;
        if (srSelectionInside($editable)) {
            context.invoke('editor.saveRange');
        }
        var $m = srModal();
        $m.find('.sr-search').val('');
        srCache = {};
        $m.modal('show');
        srLoad();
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
        $m.find('.sr-insert').prop('disabled', true);
        srFetch(id).then(function (html) {
            $m.one('hidden.bs.modal', function () {
                srInsert(html);
            });
            $m.modal('hide');
        }, function () {
            $m.find('.sr-insert').prop('disabled', false);
            srState($m.find('.sr-picker-preview'), srCfg.t.previewError, 'text-danger');
        });
    }

    // Prefixed key: the plain module name may be taken by FreeScout's official module.
    fs_conv_editor_buttons.sr_replies = function (context) {
        var ui = $.summernote.ui;
        var $btn = ui.button({
            contents: '<i class="glyphicon glyphicon-comment"></i>',
            tooltip: srCfg.t.button,
            container: 'body',
            className: 'sr-editor-btn',
            click: function () {
                srOpen(context);
            }
        }).render();
        $btn.attr('aria-label', srCfg.t.button);
        return $btn;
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
