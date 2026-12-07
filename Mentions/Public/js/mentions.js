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

	function activateFirst() {
		var $content = $('.note-hint-popover:visible .note-hint-group');
		if ($content.length && !$content.find('.note-hint-item.active').length) {
			$content.find('.note-hint-item:first').addClass('active');
		}
	}

	var hint = {
		// The current word: "@" followed by up to 30 name characters.
		match: /^@([^\s@<>&"']{0,30})$/,
		search: function (keyword, callback) {
			if (!mentionsAllowed()) {
				callback([]);
				return;
			}
			var seq = ++request_seq;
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
				// Ignore answers to keystrokes that have been superseded.
				if (seq !== request_seq || !response || !$.isArray(response.users)) {
					return;
				}
				callback(response.users);
				activateFirst();
			});
		},
		template: function (user) {
			var $row = $('<span class="fs-mention-hint"></span>');
			if (user.photo) {
				$row.append($('<img alt="">').attr('src', user.photo));
			} else {
				$row.append($('<span class="fs-mention-initials"></span>').text(initials(user.name)));
			}
			$row.append($('<span></span>').text(user.name));
			return $row;
		},
		content: function (user) {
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
				var space = document.createTextNode(' ');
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

	fsAddFilter('editor.options', function (options) {
		var hints = options.hint ? ($.isArray(options.hint) ? options.hint : [options.hint]) : [];
		hints.push(hint);
		options.hint = hints;
		return options;
	});

	// Escape closes the list.
	$(document).on('keydown', '.note-editable', function (e) {
		if (e.keyCode === 27) {
			$('.note-hint-popover').hide();
		}
	});
})();
