/**
 * フォームの一覧画面・編集画面（メタボックス）用のスクリプト
 */
(function() {
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	// ショートコード欄はクリックで全選択する（一覧のカラムとメタボックス共通）
	function initShortcodeSelect() {
		document.addEventListener('click', function(e) {
			if (e.target.classList && e.target.classList.contains('otoiawase-shortcode-input')) {
				e.target.select();
			}
		});
	}

	function initShortcodeCopy() {
		var btn = document.getElementById('otoiawase-shortcode-copy');
		var input = document.getElementById('otoiawase-shortcode-input');
		var msg = document.getElementById('otoiawase-shortcode-copied');
		if (!btn || !input) {
			return;
		}
		btn.addEventListener('click', function() {
			input.select();
			input.setSelectionRange(0, 99999);
			navigator.clipboard.writeText(input.value).then(function() {
				msg.style.display = 'inline';
				setTimeout(function() { msg.style.display = 'none'; }, 1500);
			});
		});
	}

	function initMailTabs() {
		var tabs = document.querySelectorAll('#otoiawase-mail-tabs .otoiawase-mail-tab');
		tabs.forEach(function(tab) {
			tab.addEventListener('click', function(e) {
				e.preventDefault();
				tabs.forEach(function(t) { t.classList.remove('nav-tab-active'); });
				document.querySelectorAll('.otoiawase-mail-panel').forEach(function(panel) {
					panel.style.display = 'none';
				});
				tab.classList.add('nav-tab-active');
				document.getElementById(tab.dataset.target).style.display = '';
			});
		});
	}

	// 保存前に追加・変更したフィールドも反映されるよう、保存済みの内容ではなくエディタ上のブロックから読む
	// 入力欄として扱うブロックの一覧はPHP（otoiawase_get_field_blocks()）から受け取る
	var NAMED_BLOCKS = window.otoiawaseAdmin ? otoiawaseAdmin.fieldBlocks : [];

	function collectFields(blocks) {
		return blocks.reduce(function(fields, block) {
			var attrs = block.attributes || {};
			// WP本体の「非表示」にしたブロックは画面に出ず値も届かないため、本文にも入れない
			if (attrs.metadata && attrs.metadata.blockVisibility === false) {
				return fields;
			}
			// 確認用フィールドは本欄と同じ値になるため除外する
			if (NAMED_BLOCKS.indexOf(block.name) !== -1 && attrs.name && attrs.validationRule !== 'match_field') {
				fields.push({ label: attrs.label || attrs.name, name: attrs.name });
			}
			return fields.concat(collectFields(block.innerBlocks || []));
		}, []);
	}

	function initGenerateBody() {
		document.querySelectorAll('.otoiawase-generate-body').forEach(function(button) {
			button.addEventListener('click', function() {
				var editor = window.wp && wp.data && wp.data.select('core/block-editor');
				if (!editor) {
					return;
				}
				var fields = collectFields(editor.getBlocks());
				if (!fields.length) {
					alert(__('There are no fields with a name attribute.', 'otoiawase-andspace'));
					return;
				}
				var textarea = document.getElementById(button.dataset.target);
				if (textarea.value.trim() !== '' && !confirm(__('This will overwrite the current body. Continue?', 'otoiawase-andspace'))) {
					return;
				}
				textarea.value = fields.map(function(field) {
					// translators: %s: Field label. Heading for each field in the generated email body.
					return sprintf(__('[%s]', 'otoiawase-andspace'), field.label) + '\n{{' + field.name + '}}';
				}).join('\n\n');
			});
		});
	}

	wp.domReady(function() {
		initShortcodeSelect();
		initShortcodeCopy();
		initMailTabs();
		initGenerateBody();
	});
})();
