<?php
if (!defined('ABSPATH')) {
	exit;
}

add_action('wp_enqueue_scripts', 'otoiawase_localize_rest_nonce');
function otoiawase_localize_rest_nonce() {
	// X-WP-Nonceが無いと、ログイン中の来訪者からのRESTリクエストはWPコア側で
	// 強制的に未ログイン扱い(wp_set_current_user(0))にされ、otoiawase_nonceの検証がズレて403になる。
	// '/wp-json/'を直書きするとサブディレクトリ設置やパーマリンク「基本」の環境で送信できないため、URLはrest_url()から渡す
	wp_localize_script('otoiawase-form-view-script', 'otoiawaseSettings', [
		'confirmUrl' => esc_url_raw(rest_url('otoiawase/v1/confirm')),
		'submitUrl' => esc_url_raw(rest_url('otoiawase/v1/submit')),
		'nonce' => wp_create_nonce('wp_rest'),
	]);
}

add_action('rest_api_init', 'otoiawase_register_routes');
function otoiawase_register_routes() {
	$permission_callback = '__return_true'; // 未ログインの一般来訪者が送信するフォームのため
	register_rest_route('otoiawase/v1', '/confirm', [
		'methods' => 'POST',
		'callback' => 'otoiawase_handle_confirm_request',
		'permission_callback' => $permission_callback,
	]);
	register_rest_route('otoiawase/v1', '/submit', [
		'methods' => 'POST',
		'callback' => 'otoiawase_handle_submit_request',
		'permission_callback' => $permission_callback,
	]);
	// カスタムフィールド取得ブロックの設定で選ぶ一覧。フォームを編集でき、かつ指定した投稿タイプの投稿も編集できるユーザーだけが使う
	register_rest_route('otoiawase/v1', '/meta-keys', [
		'methods' => 'GET',
		'callback' => 'otoiawase_handle_meta_keys_request',
		'permission_callback' => 'otoiawase_can_list_meta_keys',
		'args' => [
			'post_type' => ['type' => 'string', 'required' => true],
		],
	]);
	// フォーム埋め込みブロックの設定で選ぶ一覧。ショートコードは投稿を書ける人なら誰でも貼れるため、投稿者・寄稿者にも返す。
	// WP標準のREST（/wp/v2/otoiawase_form）は本文にnonceを含むため編集者以上に限っているが、こちらはIDとタイトルだけを返す
	register_rest_route('otoiawase/v1', '/forms', [
		'methods' => 'GET',
		'callback' => 'otoiawase_handle_forms_request',
		'permission_callback' => fn() => current_user_can('edit_posts'),
	]);
}



// nonce検証とバリデーションのみ行い、確認画面・送信の両方から共通で使う
function otoiawase_validate_request(WP_REST_Request $request) {

	$params = $request->get_body_params();
	$form_id = absint($params['otoiawase_form_id'] ?? 0);
	$nonce = $params['otoiawase_nonce'] ?? '';

	// 送信の合計がpost_max_sizeを超えるとPHPが本文ごと捨てるため、nonceが無いことになる。
	// 「不正なリクエスト」ではなく、添付ファイルが大きすぎることを伝える
	if (empty($params) && absint($request->get_header('content_length')) > wp_convert_hr_to_bytes(ini_get('post_max_size'))) {
		return ['form_id' => 0, 'params' => $params, 'errors' => ['_form' => __('The attached files are too large.', 'otoiawase-andspace')], 'status' => 413];
	}

	// 配列で送られるとwp_verify_nonce内で文字列変換の警告が出て、JSONの応答が壊れるため先に弾く
	if (!$form_id || !is_string($nonce) || !wp_verify_nonce($nonce, 'otoiawase_submit_' . $form_id)) {
		return ['form_id' => 0, 'params' => $params, 'errors' => ['_form' => __('Invalid request.', 'otoiawase-andspace')], 'status' => 403];
	}

	if (otoiawase_is_honeypot_filled($form_id, $params)) {
		return ['form_id' => $form_id, 'params' => $params, 'errors' => ['_form' => __('Invalid request.', 'otoiawase-andspace')], 'status' => 403];
	}

	$validator = new Otoiawase_Validator($params, otoiawase_normalize_uploaded_files($request->get_file_params()));
	$errors = $validator->validate_post($form_id);

	if (!empty($errors)) {
		return ['form_id' => $form_id, 'params' => $params, 'errors' => $errors, 'status' => 400];
	}

	$params = otoiawase_apply_hidden_values(parse_blocks(get_post($form_id)->post_content), $params);
	$uploads = otoiawase_unique_upload_names($validator->get_uploaded_files());

	// 添付ファイルは管理者メールに付けるため、合計がメールで送れる大きさを超えないようにする（超えるとメールが届かず送信失敗になる）
	$total_size = array_sum(array_map(fn($upload) => array_sum(array_column($upload['files'], 'size')), $uploads));
	$max_total_size = OTOIAWASE_FILE_MAX_SIZE_MB * MB_IN_BYTES;
	if ($total_size > $max_total_size) {
		return [
			'form_id' => $form_id,
			'params' => $params,
			'errors' => ['_form' => sprintf(
				/* translators: %s: Maximum total file size, e.g. "25 MB". */
				__('The total size of attached files must be %s or less.', 'otoiawase-andspace'),
				size_format($max_total_size)
			)],
			'status' => 400,
		];
	}
	// 同じnameで送られてきた文字列は、ファイル名と偽ってメールに入れられないよう捨てる
	foreach ($uploads as $name => $upload) {
		$file_names = array_column($upload['files'], 'name');
		$params[$name] = $upload['multiple'] ? $file_names : ($file_names[0] ?? '');
	}
	return ['form_id' => $form_id, 'params' => $params, 'uploads' => $uploads, 'errors' => [], 'status' => 200];
}

// hiddenの値はフォームの設定で決まり、画面から変えることはないため、送信された値ではなく設定値を使う
// （書き換えられた値がメールや保存データに入り、管理者が本物の値と思い込むのを防ぐ）
function otoiawase_apply_hidden_values(array $blocks, array $params) {
	foreach ($blocks as $block) {
		// 非表示のhiddenは画面に出力されず送信もされないため、値を足さない
		if (otoiawase_is_block_hidden($block)) {
			continue;
		}
		$attrs = $block['attrs'] ?? [];
		$block_name = $block['blockName'] ?? '';
		if ($block_name === 'otoiawase/field-hidden' && ($attrs['name'] ?? '') !== '') {
			$params[$attrs['name']] = $attrs['value'] ?? '';
		}
		// カスタムフィールドの値も送信された値は使わず、フォームを置いた投稿から取り直す
		if ($block_name === 'otoiawase/get-custom-field' && ($attrs['name'] ?? '') !== '') {
			$post_id = $params['otoiawase_post_id'] ?? '';
			$params[$attrs['name']] = otoiawase_get_custom_field_value($attrs, is_string($post_id) ? absint($post_id) : 0);
		}
		if (!empty($block['innerBlocks'])) {
			$params = otoiawase_apply_hidden_values($block['innerBlocks'], $params);
		}
	}
	return $params;
}

function otoiawase_handle_confirm_request(WP_REST_Request $request) {
	$result = otoiawase_validate_request($request);
	if (!empty($result['errors'])) {
		return new WP_REST_Response(['success' => false, 'errors' => $result['errors']], $result['status']);
	}

	return new WP_REST_Response(['success' => true], 200);
}

function otoiawase_handle_submit_request(WP_REST_Request $request) {
	$result = otoiawase_validate_request($request);
	if (!empty($result['errors'])) {
		return new WP_REST_Response(['success' => false, 'errors' => $result['errors']], $result['status']);
	}

	// CAPTCHAのトークンは1回しか検証できないため、確認画面のリクエストでは検証せず送信時のみ行う。
	// 入力エラーで再送信になる場合にトークンを無駄にしないよう、バリデーション通過後に検証する
	if (!otoiawase_is_captcha_passed($result['form_id'], $result['params'])) {
		return new WP_REST_Response([
			'success' => false,
			'errors' => ['_form' => __('The spam check failed. Please submit the form again.', 'otoiawase-andspace')],
		], 403);
	}

	// CAPTCHAと同じく外部サービスへの問い合わせになるため、送信時のみ判定する
	if (otoiawase_is_akismet_spam($result['form_id'], $result['params'])) {
		return new WP_REST_Response([
			'success' => false,
			'errors' => ['_form' => __('Your message could not be sent because it was identified as spam.', 'otoiawase-andspace')],
		], 403);
	}

	// 添付ファイルはメールに正しいファイル名・種類で付くよう先に移す
	$files = otoiawase_move_uploaded_files($result['uploads'], !empty(otoiawase_get_form_block_attrs($result['form_id'])['is_savepost']));
	$mail_sent = otoiawase_send_mails($result['form_id'], $result['params'], otoiawase_get_mail_attachments($files));
	$fields = otoiawase_collect_entry_fields(parse_blocks(get_post($result['form_id'])->post_content), $result['params']);
	$entry_id = otoiawase_save_entry($result['form_id'], $fields, $mail_sent, $files);


	// 以下のフックはメール失敗時も実行する（メールが届かなかった時の保険に使えるように）。
	// otoiawase_submittedはリクエストの値（nonce等も含む）をそのまま渡す。通常はotoiawase_after_submitを使う
	do_action('otoiawase_submitted', $result['form_id'], $result['params'], $mail_sent);

	/**
	 * 送信後（メール送信・お問い合わせデータの保存の後）に実行する。スプレッドシートなど外部サービスとの連携に使う。
	 * ここでの処理が終わるまで送信者に応答が返らないため、外部APIの呼び出しはwp_schedule_single_event()などで後回しにすること。
	 *
	 * @param int   $form_id フォームの投稿ID
	 * @param array $fields  [['name' => NAME属性, 'label' => 項目名, 'value' => 値（複数選択の項目は配列）], ...]
	 *                       保存データと同じ内容で、サニタイズ済み。非表示の欄・確認用の欄は含まない
	 * @param array $context ['mail_sent' => 管理者メールを送れたか, 'entry_id' => 保存したお問い合わせデータのID（保存しないフォームは0）]
	 */
	try {
		do_action('otoiawase_after_submit', $result['form_id'], $fields, ['mail_sent' => $mail_sent, 'entry_id' => $entry_id, 'files' => $files]);
	}
	finally{
		//お問い合わせデータとして保存しなかった分はここで消す
		if (!$entry_id) {
			otoiawase_delete_moved_files($files);
		}
	}

	if (!$mail_sent) {
		return new WP_REST_Response([
			'success' => false,
			'errors' => ['_form' => __('The email could not be sent. Please try again later.', 'otoiawase-andspace')],
		], 500);
	}

	return new WP_REST_Response([
		'success' => true,
		'redirect' => otoiawase_get_thanks_url($result['form_id']),
	], 200);
}

// 投稿タイプの投稿に保存されているカスタムフィールドの名前と、register_meta()で登録された名前の一覧。
// WP本体の「カスタムフィールド」欄と同じく、「_」で始まる内部用のもの（_edit_lock・ACFの参照用など）は除く
// 一覧を出せる投稿タイプ。カスタムフィールドの値はフォームを置いたページ（サイトで表示される投稿）から取るため、
// 表示できる投稿タイプ（非公開の投稿タイプ・メディアは除く）に限る
function otoiawase_get_meta_keys_post_type($post_type) {
	$object = is_string($post_type) ? get_post_type_object($post_type) : null;
	if (!$object || $object->name === 'attachment' || !is_post_type_viewable($object)) {
		return null;
	}
	return $object;
}

// フォームを編集でき、かつ指定した投稿タイプの投稿を編集できるユーザーだけに返す（編集できない投稿タイプのキーを見せないため）
function otoiawase_can_list_meta_keys(WP_REST_Request $request) {
	if (!current_user_can(get_post_type_object('otoiawase_form')->cap->edit_posts)) {
		return false;
	}
	$object = otoiawase_get_meta_keys_post_type($request->get_param('post_type'));
	// 投稿タイプが不正な場合は、コールバックで400を返すためここでは通す
	return !$object || current_user_can($object->cap->edit_posts);
}

function otoiawase_handle_meta_keys_request(WP_REST_Request $request) {
	global $wpdb;
	$object = otoiawase_get_meta_keys_post_type($request->get_param('post_type'));
	if (!$object) {
		return new WP_Error('rest_invalid_param', __('Invalid post type.', 'otoiawase-andspace'), ['status' => 400]);
	}
	$post_type = $object->name;

	// 公開済みの投稿だけを見る（下書き・非公開の投稿のカスタムフィールド名を、その投稿を見られない人に見せないため）
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 投稿タイプごとのメタキーの一覧を取るWPの関数が無いため。エディタの設定画面でしか使わない
	$keys = $wpdb->get_col($wpdb->prepare(
		"SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key NOT LIKE %s ORDER BY pm.meta_key LIMIT 500",
		$post_type,
		$wpdb->esc_like('_') . '%'
	));
	$keys = array_merge($keys, array_keys(get_registered_meta_keys('post', $post_type)), array_keys(get_registered_meta_keys('post')));
	$keys = array_filter(array_unique($keys), fn($key) => !is_protected_meta($key, 'post'));
	sort($keys);
	return rest_ensure_response(array_values($keys));
}

// 公開中のフォームの一覧（表示できるのは公開中のフォームだけのため）。並び順はフォームの一覧画面と同じく新しい順。
// 編集画面のURLは、そのフォームを編集できるユーザーにだけ入れる（get_edit_post_link()が権限の無いユーザーにはnullを返す）
function otoiawase_handle_forms_request() {
	$forms = get_posts([
		'post_type' => 'otoiawase_form',
		'post_status' => 'publish',
		'numberposts' => -1,
	]);
	return rest_ensure_response(array_map(fn($form) => [
		'id' => $form->ID,
		'title' => $form->post_title,
		'editUrl' => get_edit_post_link($form, 'raw'),
	], $forms));
}

// ハニーポット(人には見えない入力欄)に値が入っていればボットとみなす。
// ハニーポット無効のフォームでは、利用者がname="otoiawase_website"の項目を作っている可能性があるため判定しない
function otoiawase_is_honeypot_filled($form_id, array $params) {
	$attrs = otoiawase_get_form_block_attrs($form_id);
	if (empty($attrs['honeypot'])) {
		return false;
	}
	// 配列で送られてきた場合も「値あり」として弾く
	return ($params['otoiawase_website'] ?? '') !== '';
}

// CAPTCHA無効のフォーム、またはスパム対策設定でキーが未設定の場合は判定せず通す
function otoiawase_is_captcha_passed($form_id, array $params) {
	$attrs = otoiawase_get_form_block_attrs($form_id);
	if (empty($attrs['captcha']) || otoiawase_get_captcha_provider() === '') {
		return true;
	}
	return otoiawase_verify_captcha($params);
}

// フォームブロックのthanksPageIdから完了ページのURLを返す。未設定・非公開の場合はnull
function otoiawase_get_thanks_url($form_id) {
	$attrs = otoiawase_get_form_block_attrs($form_id);
	$page_id = absint($attrs['thanksPageId'] ?? 0);
	if ($page_id && get_post_status($page_id) === 'publish') {
		return get_permalink($page_id);
	}
	return null;
}

// フォーム投稿内のotoiawase/formブロックの属性を返す。見つからない場合はnull
function otoiawase_get_form_block_attrs($form_id) {
	$form_post = get_post($form_id);
	if (!$form_post) {
		return null;
	}
	foreach (parse_blocks($form_post->post_content) as $block) {
		if (($block['blockName'] ?? '') === 'otoiawase/form') {
			return $block['attrs'] ?? [];
		}
	}
	return null;
}
