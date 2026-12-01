<?php
if (!defined('ABSPATH')) {
	exit;
}

// 「ツール > 個人データのエクスポート / 個人データの消去」で、保存したお問い合わせデータを扱えるようにする

add_action('admin_init', 'otoiawase_add_privacy_policy_content');
function otoiawase_add_privacy_policy_content() {
	$content = '<p>' . __('Information submitted through forms is sent by email to the site administrator. For forms with auto-reply enabled, it is also sent to the email address entered in the form.', 'otoiawase-andspace') . '</p>'
		. '<p>' . __('For forms with "Save submissions" enabled, the submitted information is stored in this site\'s database. Only administrators can view it, and it can be deleted from the admin screen.', 'otoiawase-andspace') . '</p>'
		. '<p>' . __('Files attached through forms are attached to the email sent to the site administrator. For forms with "Save submissions" enabled, they are also stored on this site\'s server and deleted together with the submission.', 'otoiawase-andspace') . '</p>'
		. '<p>' . __('To protect against spam, the following external services may be used depending on each form\'s settings. Cloudflare Turnstile and Google reCAPTCHA v3 receive information about the visitor\'s browser and device, and Akismet receives the submitted information, IP address and user agent.', 'otoiawase-andspace') . '</p>';
	wp_add_privacy_policy_content('OTOIAWASE ANDSPACE', wp_kses_post($content));
}

add_filter('wp_privacy_personal_data_exporters', 'otoiawase_register_privacy_exporter');
function otoiawase_register_privacy_exporter($exporters) {
	$exporters['otoiawase-andspace'] = [
		'exporter_friendly_name' => __('OTOIAWASE ANDSPACE Submissions', 'otoiawase-andspace'),
		'callback' => 'otoiawase_privacy_exporter',
	];
	return $exporters;
}

add_filter('wp_privacy_personal_data_erasers', 'otoiawase_register_privacy_eraser');
function otoiawase_register_privacy_eraser($erasers) {
	$erasers['otoiawase-andspace'] = [
		'eraser_friendly_name' => __('OTOIAWASE ANDSPACE Submissions', 'otoiawase-andspace'),
		'callback' => 'otoiawase_privacy_eraser',
	];
	return $erasers;
}

// 1回の呼び出しで処理する件数。WP本体はdoneがtrueになるまで$pageを増やして呼び直す
const OTOIAWASE_PRIVACY_BATCH = 50;

function otoiawase_privacy_exporter($email_address, $page = 1) {
	$entry_ids = otoiawase_find_entry_ids_by_email($email_address);
	$batch = array_slice($entry_ids, ($page - 1) * OTOIAWASE_PRIVACY_BATCH, OTOIAWASE_PRIVACY_BATCH);

	$data = [];
	foreach ($batch as $entry_id) {
		$entry = get_post($entry_id);
		$items = [
			['name' => __('Form', 'otoiawase-andspace'), 'value' => $entry->post_title],
			['name' => __('Received', 'otoiawase-andspace'), 'value' => $entry->post_date],
		];
		foreach (otoiawase_get_entry_fields($entry_id) as $field) {
			$items[] = ['name' => $field['label'], 'value' => otoiawase_format_entry_value($field['value'])];
		}
		$data[] = [
			'group_id' => 'otoiawase-entries',
			'group_label' => __('Submissions', 'otoiawase-andspace'),
			'group_description' => __('Messages sent through forms and saved on this site.', 'otoiawase-andspace'),
			'item_id' => 'otoiawase-entry-' . $entry_id,
			'data' => $items,
		];
	}

	return [
		'data' => $data,
		'done' => count($entry_ids) <= $page * OTOIAWASE_PRIVACY_BATCH,
	];
}

// お問い合わせデータは内容全体がその人の個人データのため、匿名化せずデータごと削除する
function otoiawase_privacy_eraser($email_address, $page = 1) {
	// 削除した分は次の呼び出しで検索結果から消えるため、$pageは使わず毎回先頭から処理する
	$entry_ids = otoiawase_find_entry_ids_by_email($email_address);
	$removed = false;
	foreach (array_slice($entry_ids, 0, OTOIAWASE_PRIVACY_BATCH) as $entry_id) {
		if (wp_delete_post($entry_id, true)) {
			$removed = true;
		}
	}

	return [
		'items_removed' => $removed,
		'items_retained' => false,
		'messages' => [],
		'done' => count($entry_ids) <= OTOIAWASE_PRIVACY_BATCH,
	];
}

// いずれかの項目の値がメールアドレスと一致するお問い合わせデータのIDを返す（ゴミ箱内も含む）。
// メールアドレスの入力欄が「メール」タイプでないフォームもあるため、項目の種類ではなく値で判定する
function otoiawase_find_entry_ids_by_email($email_address) {
	$email = strtolower(trim($email_address));
	if (!is_email($email)) {
		return [];
	}

	// post_contentに入力内容をテキストで入れているため、検索で候補を絞ってから値の完全一致で確かめる。
	// 先頭が「-」だとWPの検索で除外キーワードとして扱われるため外す（部分一致なので候補からは漏れない）
	$candidate_ids = get_posts([
		'post_type' => 'otoiawase_entry',
		'post_status' => array_merge(otoiawase_entry_statuses(), ['trash']),
		'posts_per_page' => -1,
		'fields' => 'ids',
		'orderby' => 'ID',
		'order' => 'ASC',
		's' => ltrim($email, '-'),
		'sentence' => true,
		'search_columns' => ['post_content'],
	]);
	update_meta_cache('post', $candidate_ids);

	return array_values(array_filter($candidate_ids, function ($entry_id) use ($email) {
		foreach (otoiawase_get_entry_fields($entry_id) as $field) {
			foreach ((array) $field['value'] as $value) {
				if (strtolower(trim($value)) === $email) {
					return true;
				}
			}
		}
		return false;
	}));
}
