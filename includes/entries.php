<?php
if (!defined('ABSPATH')) {
	exit;
}

// フォームブロックで「お問い合わせ内容を保存する」(is_savepost)をオンにしたフォームのみ、送信内容をotoiawase_entryとして保存する。
// 個人情報を含むため閲覧・削除は管理者(manage_options)に限定し、管理画面からの新規作成・編集はさせない。

add_action('init', 'otoiawase_register_entry_post_type');
function otoiawase_register_entry_post_type() {
	register_post_type('otoiawase_entry', [
		'labels' => [
			'name' => _x('Submissions', 'post type general name', 'otoiawase-andspace'),
			'singular_name' => _x('Submission', 'post type singular name', 'otoiawase-andspace'),
			'all_items' => __('Submissions', 'otoiawase-andspace'),
			'edit_item' => __('Submission Details', 'otoiawase-andspace'),
			'search_items' => __('Search Submissions', 'otoiawase-andspace'),
			'not_found' => __('No submissions found.', 'otoiawase-andspace'),
			'not_found_in_trash' => __('No submissions found in Trash.', 'otoiawase-andspace'),
		],
		'public' => false,
		'show_ui' => true,
		'show_in_menu' => 'edit.php?post_type=otoiawase_form',
		'show_in_rest' => false,
		'supports' => false,
		'rewrite' => false,
		'query_var' => false,
		'map_meta_cap' => false,
		'capabilities' => [
			'edit_post' => 'manage_options',
			'read_post' => 'manage_options',
			'delete_post' => 'manage_options',
			'edit_posts' => 'manage_options',
			'edit_others_posts' => 'manage_options',
			'delete_posts' => 'manage_options',
			'publish_posts' => 'manage_options',
			'read_private_posts' => 'manage_options',
			'create_posts' => 'do_not_allow',
		],
	]);
}

// 送信処理から、メール送信の後に呼ばれる。メール失敗時も保存する（メールが届かなかった問い合わせを管理画面で確認できるように）。
// $fieldsはotoiawase_collect_entry_fields()の結果、$filesは保存先に移した添付ファイル（otoiawase_move_uploaded_files()の結果）。
// 保存したIDを返し、保存しないフォームでは0を返す
function otoiawase_save_entry($form_id, array $fields, $mail_sent, array $files = []) {
	$attrs = otoiawase_get_form_block_attrs($form_id);
	if (empty($attrs['is_savepost'])) {
		return 0;
	}

	$form_post = get_post($form_id);
	$content = implode("\n\n", array_map(function ($field) {
		return '【' . $field['label'] . '】' . "\n" . otoiawase_format_entry_value($field['value']);
	}, $fields));

	// 表示にはメタの値を使う。post_contentにも入れているのは一覧画面の検索で入力内容を探せるようにするため
	// wp_insert_post・update_post_metaは内部でunslashするため、入力値のバックスラッシュが消えないようslashしておく
	// 非公開の投稿タイプだが、全投稿タイプを対象にする他プラグイン（検索・サイトマップ等）から公開済みとして扱われないよう、
	// 閲覧権限のある管理者にしか見えない「非公開」で保存する
	$meta = [
		'otoiawase_entry_fields' => $fields,
		'otoiawase_entry_mail_sent' => $mail_sent ? '1' : '',
	];
	if ($files) {
		$meta['otoiawase_entry_files'] = otoiawase_entry_files_meta($files);
	}
	return (int) wp_insert_post(wp_slash([
		'post_type' => 'otoiawase_entry',
		'post_status' => 'private',
		'post_title' => $form_post->post_title,
		'post_content' => $content,
		'post_parent' => $form_id,
		'meta_input' => $meta,
	]));
}

// あとでフォームを編集しても保存済みの表示が変わらないよう、値と一緒に送信時点の項目名も保存する
function otoiawase_collect_entry_fields(array $blocks, array $submitted) {
	$field_blocks = otoiawase_get_field_blocks();
	$registry = WP_Block_Type_Registry::get_instance();
	$fields = [];

	foreach ($blocks as $block) {
		if (otoiawase_is_block_hidden($block)) {
			continue;
		}
		$block_name = $block['blockName'] ?? '';
		$block_type = $registry->get_registered($block_name);
		if ($block_type && in_array($block_name, $field_blocks, true)) {
			$attrs = $block_type->prepare_attributes_for_render($block['attrs'] ?? []);
			$name = $attrs['name'] ?? '';
			// 確認用フィールドは本欄と同じ値になるため除外する
			if ($name !== '' && ($attrs['validationRule'] ?? '') !== 'match_field') {
				// 独自の入力欄ブロックとカスタムフィールドの値は複数行かどうか分からないため、改行を残す
				$multiline = in_array($block_name, ['otoiawase/field-textarea', 'otoiawase/get-custom-field'], true) || otoiawase_is_custom_field_block($block_name);
				$fields[] = [
					'name' => $name,
					'label' => wp_strip_all_tags($attrs['label'] ?? '') ?: $name,
					'value' => otoiawase_sanitize_entry_value($submitted[$name] ?? '', $multiline),
				];
			}
		}
		if (!empty($block['innerBlocks'])) {
			$fields = array_merge($fields, otoiawase_collect_entry_fields($block['innerBlocks'], $submitted));
		}
	}
	return $fields;
}

// チェックボックス・複数選択のプルダウンはname[]で配列が送られてくるため配列のまま保存する
function otoiawase_sanitize_entry_value($value, $multiline) {
	if (is_array($value)) {
		return array_values(array_filter(array_map('sanitize_text_field', $value), fn($v) => $v !== ''));
	}
	return $multiline ? sanitize_textarea_field($value) : sanitize_text_field($value);
}

// メール本文の{{name}}と同じく、配列は区切り文字（日本語では「、」）でつなぐ
function otoiawase_format_entry_value($value) {
	return is_array($value) ? implode(otoiawase_value_separator(), $value) : (string) $value;
}

function otoiawase_get_entry_fields($post_id) {
	$fields = get_post_meta($post_id, 'otoiawase_entry_fields', true);
	return is_array($fields) ? $fields : [];
}

add_filter('manage_edit-otoiawase_entry_columns', 'otoiawase_entry_column_header');
function otoiawase_entry_column_header($columns) {
	return [
		'cb' => $columns['cb'],
		'title' => __('Form', 'otoiawase-andspace'),
		'summary' => __('Summary', 'otoiawase-andspace'),
		'mail' => __('Email Status', 'otoiawase-andspace'),
		'received' => __('Received', 'otoiawase-andspace'),
	];
}

add_filter('manage_edit-otoiawase_entry_sortable_columns', 'otoiawase_entry_sortable_columns');
function otoiawase_entry_sortable_columns($columns) {
	$columns['received'] = ['date', true];
	return $columns;
}

add_action('manage_otoiawase_entry_posts_custom_column', 'otoiawase_entry_column_content', 10, 2);
function otoiawase_entry_column_content($column_name, $post_id) {
	if ($column_name === 'summary') {
		// 一覧で問い合わせを見分けられるよう、入力のある先頭2項目だけ表示する
		$values = array_filter(array_map(function ($field) {
			return otoiawase_format_entry_value($field['value']);
		}, otoiawase_get_entry_fields($post_id)), fn($v) => $v !== '');
		echo esc_html(wp_html_excerpt(implode(' / ', array_slice($values, 0, 2)), 60, '…'));
	} elseif ($column_name === 'mail') {
		echo otoiawase_entry_mail_status_html($post_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 関数内でエスケープ済み
	} elseif ($column_name === 'received') {
		echo esc_html(get_the_date('', $post_id) . ' ' . get_the_time('', $post_id));
	}
}

function otoiawase_is_entry_mail_sent($post_id) {
	return get_post_meta($post_id, 'otoiawase_entry_mail_sent', true) === '1';
}

// 一覧と詳細画面で使う、メール送信の結果の表示（失敗は目立つよう赤字）
function otoiawase_entry_mail_status_html($post_id) {
	if (otoiawase_is_entry_mail_sent($post_id)) {
		return esc_html__('OK', 'otoiawase-andspace');
	}
	return '<span style="color:#d63638;">' . esc_html__('Failed', 'otoiawase-andspace') . '</span>';
}

// 内容は編集させないため、クイック編集・一括編集を外し、編集リンクは詳細表示として出す
add_filter('post_row_actions', 'otoiawase_entry_row_actions', 10, 2);
function otoiawase_entry_row_actions($actions, $post) {
	if ($post->post_type !== 'otoiawase_entry') {
		return $actions;
	}
	unset($actions['inline hide-if-no-js']);
	if (isset($actions['edit'])) {
		$actions['edit'] = sprintf('<a href="%s">%s</a>', esc_url(get_edit_post_link($post->ID)), esc_html__('Details', 'otoiawase-andspace'));
	}
	return $actions;
}

add_filter('bulk_actions-edit-otoiawase_entry', 'otoiawase_entry_bulk_actions');
function otoiawase_entry_bulk_actions($actions) {
	unset($actions['edit']);
	return $actions;
}

// 一覧の絞り込みとCSV出力で同じ条件を使う。m(月)・s(検索)は一覧ではWP本体が処理する
function otoiawase_get_entry_filters() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 絞り込み条件を読むだけでデータは変更しない（CSV出力側は呼び出し前にnonceを検証している）
	return [
		'form_id' => absint($_GET['otoiawase_form_id'] ?? 0),
		'm' => preg_replace('/\D/', '', sanitize_text_field(wp_unslash($_GET['m'] ?? ''))),
		's' => sanitize_text_field(wp_unslash($_GET['s'] ?? '')),
	];
	// phpcs:enable
}

add_action('restrict_manage_posts', 'otoiawase_render_entry_form_filter');
function otoiawase_render_entry_form_filter($post_type) {
	if ($post_type !== 'otoiawase_entry') {
		return;
	}
	$current = otoiawase_get_entry_filters()['form_id'];
	$forms = get_posts([
		'post_type' => 'otoiawase_form',
		'post_status' => 'any',
		'posts_per_page' => -1,
		'orderby' => 'title',
		'order' => 'ASC',
	]);
	?>
	<label for="otoiawase-filter-form" class="screen-reader-text"><?php esc_html_e('Filter by form', 'otoiawase-andspace'); ?></label>
	<select name="otoiawase_form_id" id="otoiawase-filter-form">
		<option value="0"><?php esc_html_e('All forms', 'otoiawase-andspace'); ?></option>
		<?php foreach ($forms as $form_post): ?>
			<option value="<?php echo esc_attr($form_post->ID); ?>" <?php selected($current, $form_post->ID); ?>><?php echo esc_html($form_post->post_title ?: __('(no title)', 'otoiawase-andspace')); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

// post_parentは管理画面のURLから直接指定できないため、独自パラメータから設定する
add_action('pre_get_posts', 'otoiawase_filter_entries_by_form');
function otoiawase_filter_entries_by_form($query) {
	global $pagenow;
	if (!is_admin() || !$query->is_main_query() || $pagenow !== 'edit.php' || $query->get('post_type') !== 'otoiawase_entry') {
		return;
	}
	$form_id = otoiawase_get_entry_filters()['form_id'];
	// post_parentに0を渡すと「親なし」で絞り込まれてしまうため、指定がある場合のみ設定する
	if ($form_id) {
		$query->set('post_parent', $form_id);
	}
}

// 「絞り込み」ボタンの隣に、今表示している絞り込み条件でCSVを出力するボタンを出す
add_action('manage_posts_extra_tablenav', 'otoiawase_render_entry_export_button');
function otoiawase_render_entry_export_button($which) {
	$screen = get_current_screen();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示中のタブを判定するだけ
	if ($which !== 'top' || !$screen || $screen->post_type !== 'otoiawase_entry' || sanitize_key(wp_unslash($_GET['post_status'] ?? '')) === 'trash') {
		return;
	}
	$filters = otoiawase_get_entry_filters();
	$url = add_query_arg(array_map('rawurlencode', array_filter([
		'action' => 'otoiawase_export_entries',
		'otoiawase_form_id' => $filters['form_id'],
		'm' => $filters['m'],
		's' => $filters['s'],
	])), admin_url('admin-post.php'));
	?>
	<div class="alignleft actions">
		<a href="<?php echo esc_url(wp_nonce_url($url, 'otoiawase_export_entries')); ?>" class="button"><?php esc_html_e('Download CSV', 'otoiawase-andspace'); ?></a>
	</div>
	<?php
}

add_action('admin_post_otoiawase_export_entries', 'otoiawase_export_entries_csv');
function otoiawase_export_entries_csv() {
	if (!current_user_can(get_post_type_object('otoiawase_entry')->cap->edit_posts)) {
		wp_die(esc_html__('Sorry, you are not allowed to export submissions.', 'otoiawase-andspace'), 403);
	}
	check_admin_referer('otoiawase_export_entries');

	$filters = otoiawase_get_entry_filters();
	$query_args = [
		'post_type' => 'otoiawase_entry',
		'post_status' => otoiawase_entry_statuses(),
		'posts_per_page' => -1,
		'orderby' => 'date',
		'order' => 'DESC',
		'm' => $filters['m'],
		's' => $filters['s'],
	];
	if ($filters['form_id']) {
		$query_args['post_parent'] = $filters['form_id'];
	}
	$entries = get_posts($query_args);

	// 複数フォームをまとめて出力する場合もあるため、列は項目のnameでまとめる。
	// 見出しは一覧と同じ新しい順で最初に見つかった項目名を使う
	$columns = [];
	foreach ($entries as $entry) {
		foreach (otoiawase_get_entry_fields($entry->ID) as $field) {
			if (!isset($columns[$field['name']])) {
				$columns[$field['name']] = $field['label'];
			}
		}
	}

	// フォームで絞り込んでいればフォーム名、全件なら「お問い合わせデータ」をファイル名にする。
	// 日本語名はfilename*（RFC 5987）で渡し、filenameには未対応の環境向けに英数字だけの名前を入れる
	$timestamp = wp_date('Ymd-His');
	$form_post = $filters['form_id'] ? get_post($filters['form_id']) : null;
	$basename = sanitize_file_name($form_post ? $form_post->post_title : '') ?: __('Submissions', 'otoiawase-andspace');
	$fallback = 'otoiawase-entries' . ($filters['form_id'] ? '-form' . $filters['form_id'] : '') . '-' . $timestamp . '.csv';
	nocache_headers();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($basename . '_' . $timestamp . '.csv'));

	// phpcs:disable WordPress.WP.AlternativeFunctions -- ファイルではなくphp://outputへの書き出しのため
	$handle = fopen('php://output', 'w');
	fwrite($handle, "\xEF\xBB\xBF"); // ExcelでUTF-8として開かれるようBOMを付ける
	otoiawase_put_entry_csv_row($handle, array_merge([__('Received', 'otoiawase-andspace'), __('Form', 'otoiawase-andspace'), __('Email Status', 'otoiawase-andspace')], array_values($columns)));
	foreach ($entries as $entry) {
		$values = array_column(otoiawase_get_entry_fields($entry->ID), 'value', 'name');
		$row = [$entry->post_date, $entry->post_title, otoiawase_is_entry_mail_sent($entry->ID) ? __('OK', 'otoiawase-andspace') : __('Failed', 'otoiawase-andspace')];
		foreach (array_keys($columns) as $name) {
			$row[] = otoiawase_format_entry_value($values[$name] ?? '');
		}
		otoiawase_put_entry_csv_row($handle, $row);
	}
	fclose($handle);
	// phpcs:enable
	exit;
}

function otoiawase_put_entry_csv_row($handle, array $row) {
	$row = array_map(function ($value) {
		// 保存時のサニタイズで<が&lt;になっているため、表計算ソフトで見たままの文字に戻す
		$value = wp_specialchars_decode((string) $value, ENT_NOQUOTES);
		// 送信者の入力がExcel等で数式として実行されないよう、数式とみなされる記号で始まる値は先頭に'を付ける。
		// 日本語版Excelは全角の＝＋－＠で始まる値も数式に変換することがあるため、念のため全角も対象にする
		return preg_match('/^[=+\-@\t\r＝＋－＠]/u', $value) ? "'" . $value : $value;
	}, $row);
	// PHP 8.4以降はescape引数の省略が非推奨のため明示する（''はRFC 4180どおり"の二重化のみでエスケープする）
	fputcsv($handle, $row, ',', '"', ''); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

// ゴミ箱以外のお問い合わせデータの状態。以前は公開済みで保存していたため両方を対象にする
function otoiawase_entry_statuses() {
	return ['private', 'publish'];
}

// 公開状態の概念がないため「公開済み」「非公開」「自分」の絞り込みは出さない
add_filter('views_edit-otoiawase_entry', 'otoiawase_entry_views');
function otoiawase_entry_views($views) {
	unset($views['publish'], $views['private'], $views['mine']);
	return $views;
}

// 一覧のタイトル横に出る「非公開」の表示も同じ理由で出さない
add_filter('display_post_states', 'otoiawase_entry_post_states', 10, 2);
function otoiawase_entry_post_states($states, $post) {
	if ($post->post_type === 'otoiawase_entry') {
		unset($states['private']);
	}
	return $states;
}

add_action('add_meta_boxes_otoiawase_entry', 'otoiawase_add_entry_metaboxes');
function otoiawase_add_entry_metaboxes() {
	// 更新ボタンのある「公開」ボックスの代わりに、受信情報と削除リンクだけのボックスを出す
	remove_meta_box('submitdiv', 'otoiawase_entry', 'side');
	add_meta_box('otoiawase_entry_fields', __('Submitted Content', 'otoiawase-andspace'), 'otoiawase_render_entry_fields_metabox', 'otoiawase_entry', 'normal', 'high');
	add_meta_box('otoiawase_entry_info', __('Submission Info', 'otoiawase-andspace'), 'otoiawase_render_entry_info_metabox', 'otoiawase_entry', 'side', 'high');
}

function otoiawase_render_entry_fields_metabox($post) {
	$fields = otoiawase_get_entry_fields($post->ID);
	$files = otoiawase_get_entry_files($post->ID);
	?>
	<table class="form-table" role="presentation">
		<?php foreach ($fields as $field): ?>
			<tr>
				<th scope="row"><?php echo esc_html($field['label']); ?></th>
				<td>
					<?php if (!empty($files[$field['name']])): // 保存した添付ファイルはダウンロードできるようにする ?>
						<ul style="margin:0;">
							<?php foreach ($files[$field['name']] as $index => $file): ?>
								<li>
									<a href="<?php echo esc_url(otoiawase_get_entry_file_download_url($post->ID, $field['name'], $index)); ?>"><?php echo esc_html($file['name']); ?></a>
									(<?php echo esc_html(size_format($file['size'])); ?>)
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else: ?>
						<?php echo nl2br(esc_html(otoiawase_format_entry_value($field['value']))); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	<?php
}

function otoiawase_render_entry_info_metabox($post) {
	$form_post = get_post($post->post_parent);
	?>
	<p>
		<strong><?php esc_html_e('Received', 'otoiawase-andspace'); ?></strong><br>
		<?php echo esc_html(get_the_date('', $post) . ' ' . get_the_time('', $post)); ?>
	</p>
	<p>
		<strong><?php esc_html_e('Form', 'otoiawase-andspace'); ?></strong><br>
		<?php if ($form_post && $form_post->post_type === 'otoiawase_form' && current_user_can('edit_post', $form_post->ID)): ?>
			<a href="<?php echo esc_url(get_edit_post_link($form_post->ID)); ?>"><?php echo esc_html($form_post->post_title); ?></a>
		<?php else: ?>
			<?php echo esc_html($post->post_title); // フォームが削除済みの場合は送信時点のフォーム名を出す ?>
		<?php endif; ?>
	</p>
	<p>
		<strong><?php esc_html_e('Email Status', 'otoiawase-andspace'); ?></strong><br>
		<?php echo otoiawase_entry_mail_status_html($post->ID); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 関数内でエスケープ済み ?>
	</p>
	<p>
		<a class="submitdelete deletion" href="<?php echo esc_url(get_delete_post_link($post->ID)); ?>"><?php esc_html_e('Move to Trash', 'otoiawase-andspace'); ?></a>
	</p>
	<?php
}
