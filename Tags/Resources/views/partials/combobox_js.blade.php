{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Plain JS, printed inside a nonce'd <script>. Builds every option with textContent, never as HTML. --}}
window.TgCombo = window.TgCombo || (function () {
    var seq = 0;
    function TgCombo(input, opts) {
        var self = this;
        this.input = input;
        this.opts = opts;
        this.items = [];
        this.active = -1;
        this.reqSeq = 0;
        var id = 'tg-listbox-' + (++seq);
        var list = document.createElement('ul');
        list.className = 'tg-listbox';
        list.id = id;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', opts.labels.list);
        list.hidden = true;
        input.parentNode.appendChild(list);
        this.list = list;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', id);
        input.setAttribute('autocomplete', 'off');
        var timer = null;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { self.refresh(); }, 120);
        });
        input.addEventListener('focus', function () { self.refresh(); });
        input.addEventListener('click', function () { if (list.hidden) { self.refresh(); } });
        input.addEventListener('blur', function () { setTimeout(function () { self.close(); }, 120); });
        input.addEventListener('keydown', function (e) { self.key(e); });
        list.addEventListener('mousedown', function (e) { e.preventDefault(); });
        list.addEventListener('click', function (e) {
            var li = e.target.closest ? e.target.closest('.tg-option') : null;
            if (li && li.hasAttribute('data-index')) {
                self.pick(parseInt(li.getAttribute('data-index'), 10));
            }
        });
    }
    TgCombo.prototype.refresh = function () {
        var self = this, q = this.input.value.replace(/\s+/g, ' ').trim();
        var mine = ++this.reqSeq;
        this.opts.source(q, function (tags) {
            if (mine !== self.reqSeq || document.activeElement !== self.input) { return; }
            self.render(q, tags || []);
        });
    };
    TgCombo.prototype.render = function (q, tags) {
        var opts = this.opts, list = this.list, items = [], lower = q.toLowerCase(), exact = false;
        var skip = opts.exclude ? opts.exclude() : {};
        tags.forEach(function (t) {
            var key = String(t.name).toLowerCase();
            if (key === lower) { exact = true; }
            if (!skip[key]) { items.push({tag: t}); }
        });
        if (opts.allowCreate && q !== '' && !exact) {
            items.push({create: q});
        }
        this.items = items;
        while (list.firstChild) { list.removeChild(list.firstChild); }
        var self = this;
        items.forEach(function (item, i) {
            var li = document.createElement('li');
            li.className = 'tg-option' + (item.create ? ' tg-option-create' : '');
            li.id = list.id + '-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('data-index', String(i));
            li.setAttribute('aria-selected', 'false');
            if (item.create) {
                var icon = document.createElement('span');
                icon.className = 'glyphicon glyphicon-plus';
                icon.setAttribute('aria-hidden', 'true');
                li.appendChild(icon);
                li.appendChild(document.createTextNode(opts.labels.create.replace(':name', function () { return item.create; })));
            } else {
                li.appendChild(self.chip(item.tag));
            }
            list.appendChild(li);
        });
        if (!items.length) {
            var note = document.createElement('li');
            note.className = 'tg-option-note';
            note.setAttribute('role', 'presentation');
            note.textContent = q === '' ? opts.labels.none : opts.labels.nomatch;
            list.appendChild(note);
        }
        this.active = items.length && (q !== '' || !opts.allowCreate) ? 0 : -1;
        if (q === '' && !tags.length && opts.allowCreate) {
            this.close();
            return;
        }
        this.open();
        this.highlight();
    };
    TgCombo.prototype.chip = function (t) {
        var span = document.createElement('span');
        span.className = 'fs-tag tg-chip';
        span.setAttribute('style', (this.opts.styles && this.opts.styles[t.color]) || '');
        var name = document.createElement('span');
        name.className = 'fs-tag-name';
        name.textContent = t.name;
        span.appendChild(name);
        return span;
    };
    TgCombo.prototype.open = function () {
        this.list.hidden = false;
        this.input.setAttribute('aria-expanded', 'true');
    };
    TgCombo.prototype.close = function () {
        this.list.hidden = true;
        this.input.setAttribute('aria-expanded', 'false');
        this.input.removeAttribute('aria-activedescendant');
        this.active = -1;
    };
    TgCombo.prototype.highlight = function () {
        var opts = this.list.querySelectorAll('.tg-option'), i;
        for (i = 0; i < opts.length; i++) {
            opts[i].setAttribute('aria-selected', i === this.active ? 'true' : 'false');
        }
        if (this.active >= 0 && opts[this.active]) {
            this.input.setAttribute('aria-activedescendant', opts[this.active].id);
            var li = opts[this.active], box = this.list;
            if (li.offsetTop < box.scrollTop) { box.scrollTop = li.offsetTop; }
            else if (li.offsetTop + li.offsetHeight > box.scrollTop + box.clientHeight) { box.scrollTop = li.offsetTop + li.offsetHeight - box.clientHeight; }
        } else {
            this.input.removeAttribute('aria-activedescendant');
        }
    };
    TgCombo.prototype.move = function (d) {
        if (this.list.hidden) { this.refresh(); return; }
        var n = this.items.length;
        if (!n) { return; }
        this.active = this.active < 0 ? (d > 0 ? 0 : n - 1) : (this.active + d + n) % n;
        this.highlight();
    };
    TgCombo.prototype.pick = function (i) {
        var item = this.items[i];
        this.close();
        if (item) { this.opts.onPick(item.create ? {create: item.create} : item.tag); }
    };
    TgCombo.prototype.key = function (e) {
        var k = e.key;
        if (k === 'ArrowDown' || k === 'Down') { e.preventDefault(); this.move(1); }
        else if (k === 'ArrowUp' || k === 'Up') { e.preventDefault(); this.move(-1); }
        else if (k === 'Enter') {
            if (!this.list.hidden && this.active >= 0) { e.preventDefault(); this.pick(this.active); }
            else if (this.opts.onEnter) { this.opts.onEnter(e); }
        } else if (k === 'Escape' || k === 'Esc') {
            if (!this.list.hidden) { e.preventDefault(); e.stopPropagation(); this.close(); }
            else if (this.input.value !== '') { e.preventDefault(); this.input.value = ''; }
        } else if (k === 'Tab') { this.close(); }
        else if (this.opts.onKey) { this.opts.onKey(e); }
    };
    return TgCombo;
})();
