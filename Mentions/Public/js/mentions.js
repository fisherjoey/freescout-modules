/* SPDX-License-Identifier: AGPL-3.0-or-later */
/*
 * @mention autocomplete for the conversation editor (Summernote hint module).
 * Only active while writing a note. The server re-checks every mention when
 * the note is saved, so nothing here is trusted.
 */
(function () {
	if (typeof fsAddFilter !== 'function') {
		return;
	}

	var request_seq = 0;
	var dismissed = null;
	// Answers from the server for this page, per conversation/mailbox and search.
	// A list shorter than the server's limit is complete, so longer searches
	// that start with the same letters are filtered here without a request.
	// That keeps the list from blinking while someone types.
	var cache = {};
	// Set by the module in core's page script, which runs after this file.
	function limit() {
		return typeof fs_mentions_limit === 'number' && fs_mentions_limit > 0 ? fs_mentions_limit : 10;
	}
	function text(key) {
		var t = (typeof fs_mentions_text === 'object' && fs_mentions_text) ? fs_mentions_text : {};
		return t[key] || {none: 'No matching colleague', hint: 'Colleagues who can open this conversation'}[key];
	}

	function mentionsAllowed() {
		if (typeof fs_mentions_users_url === 'undefined') {
			return false;
		}
		// Notes only: never in a reply or a forward.
		if (typeof isNote !== 'function' || !isNote()) {
			return false;
		}
		if ($('.conv-reply-block.conv-forward-block').length) {
			return false;
		}
		return true;
	}

	function initials(name) {
		var parts = String(name || '').split(/\s+/);
		var out = '';
		for (var i = 0; i < parts.length && out.length < 2; i++) {
			if (parts[i]) {
				out += parts[i].charAt(0).toUpperCase();
			}
		}
		return out;
	}

	function scope() {
		return (getGlobalAttr('conversation_id') || '') + ':' + (getGlobalAttr('mailbox_id') || '');
	}

	// Same rule as the server: the search starts the first name, the last name or the full name.
	function matches(user, q) {
		if (q === '') {
			return true;
		}
		var name = String(user.name || '').toLowerCase();
		if (name.indexOf(q) === 0) {
			return true;
		}
		var words = name.split(/\s+/);
		for (var i = 1; i < words.length; i++) {
			if (words[i].indexOf(q) === 0) {
				return true;
			}
		}
		return false;
	}

	function fromCache(q) {
		var s = scope();
		for (var len = q.length; len >= 0; len--) {
			var hit = cache[s + '|' + q.substr(0, len)];
			if (hit && (len === q.length || hit.length < limit())) {
				return $.grep(hit, function (u) { return matches(u, q); });
			}
		}
		return null;
	}

	function decorate() {
		var $popover = $('.note-hint-popover:visible');
		var $group = $popover.find('.note-hint-group');
		$group.attr('role', 'listbox').attr('aria-label', text('hint'));
		$group.find('.note-hint-item').attr('role', 'option').each(function () {
			$(this).attr('aria-selected', $(this).hasClass('active') ? 'true' : 'false');
		});
	}

	function answer(users, callback) {
		// An empty list would make Summernote hide the popover, which reads as
		// "nothing happened". Show one row that says so instead.
		callback(users.length ? users : [{empty: true}]);
		setTimeout(decorate, 0);
	}

	var hint = {
		// The current word: "@" followed by up to 30 name characters.
		match: /^@([^\s@<>&"']{0,30})$/,
		search: function (keyword, callback) {
			if (!mentionsAllowed()) {
				callback([]);
				return;
			}
			// Escape closed the list for this word: keep it closed until the word changes.
			if (dismissed !== null && hint.lastWord === dismissed) {
				callback([]);
				return;
			}
			dismissed = null;
			var q = String(keyword || '').toLowerCase();
			var cached = fromCache(q);
			if (cached) {
				answer(cached, callback);
				return;
			}
			var seq = ++request_seq;
			var s = scope();
			$.ajax({
				url: fs_mentions_users_url,
				method: 'GET',
				dataType: 'json',
				data: {
					q: keyword,
					conversation_id: getGlobalAttr('conversation_id') || '',
					mailbox_id: getGlobalAttr('mailbox_id') || ''
				}
			}).done(function (response) {
				if (!response || !$.isArray(response.users)) {
					return;
				}
				cache[s + '|' + q] = response.users;
				// Ignore answers to keystrokes that have been superseded.
				if (seq !== request_seq) {
					return;
				}
				answer(response.users, callback);
			});
		},
		template: function (user) {
			var $row = $('<span class="fs-mention-hint"></span>');
			if (user.empty) {
				return $('<span class="fs-mention-empty"></span>').text(text('none'));
			}
			if (user.photo) {
				$row.append($('<img alt="">').attr('src', user.photo));
			} else {
				$row.append($('<span class="fs-mention-initials" aria-hidden="true"></span>').text(initials(user.name)));
			}
			$row.append($('<span class="fs-mention-hint-name"></span>').text(user.name));
			return $row;
		},
		content: function (user) {
			if (user.empty) {
				// Choosing the "no match" row keeps what was typed.
				return document.createTextNode(hint.lastWord || '@');
			}
			var el = document.createElement('span');
			el.className = 'fs-mention';
			el.setAttribute('data-mention-id', String(parseInt(user.id, 10)));
			el.setAttribute('contenteditable', 'false');
			el.textContent = '@' + user.name;

			// Put a space after the mention and the caret after the space.
			setTimeout(function () {
				if (!el.parentNode) {
					return;
				}
				// A no-break space: a plain trailing space collapses in the
				// editor and the next word ends up glued to the mention.
				var space = document.createTextNode('\u00a0');
				el.parentNode.insertBefore(space, el.nextSibling);
				var range = document.createRange();
				range.setStartAfter(space);
				range.collapse(true);
				var sel = window.getSelection();
				sel.removeAllRanges();
				sel.addRange(range);
				$('#body').summernote('editor.saveRange');
			}, 0);
			return el;
		}
	};

	// Remember the typed word so the "no match" row can put it back unchanged.
	var origMatch = hint.match;
	hint.match = {
		test: function (word) {
			var ok = origMatch.test(word);
			if (ok) {
				hint.lastWord = word;
			}
			return ok;
		},
		exec: function (word) {
			return origMatch.exec(word);
		}
	};

	fsAddFilter('editor.options', function (options) {
		var hints = options.hint ? ($.isArray(options.hint) ? options.hint : [options.hint]) : [];
		hints.push(hint);
		options.hint = hints;
		return options;
	});

	function hidePopover() {
		$('.note-hint-popover').hide();
	}

	// Keep aria-selected in step with the arrow keys.
	$(document).on('keyup', '.note-editable', function (e) {
		if (e.keyCode === 38 || e.keyCode === 40) {
			decorate();
		}
	});

	// Escape closes the list.
	$(document).on('keydown', '.note-editable', function (e) {
		if (e.keyCode === 27 && $('.note-hint-popover:visible').length) {
			dismissed = hint.lastWord || null;
			hidePopover();
		}
	});

	// Leaving the editor closes the list. A click on the list itself keeps
	// focus in the editor (mousedown is cancelled), so choosing still works.
	$(document).on('mousedown', '.note-hint-popover', function (e) {
		e.preventDefault();
	});
	$(document).on('blur', '.note-editable', function () {
		setTimeout(function () {
			if (!$(document.activeElement).closest('.note-editable, .note-hint-popover').length) {
				hidePopover();
			}
		}, 150);
	});
})();
