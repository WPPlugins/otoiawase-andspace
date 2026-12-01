<?php
if (!defined('ABSPATH')) {
	exit;
}

// フォームブロックのakismet属性がオンで、Akismetプラグインが有効かつAPIキー設定済みの場合のみ判定する。
// APIキーはAkismetプラグイン側の設定を使うため、このプラグインでは持たない

function otoiawase_is_akismet_available() {
	return class_exists('Akismet') && is_callable(['Akismet', 'get_api_key']) && is_callable(['Akismet', 'http_post']) && Akismet::get_api_key();
}

// Akismetに接続できない・応答が不正な場合はスパムとみなさない。
// CAPTCHAと違い補助的な判定のため、Akismet側の障害で正規の問い合わせまで送れなくなるのを避ける
function otoiawase_is_akismet_spam($form_id, array $submitted) {
	$attrs = otoiawase_get_form_block_attrs($form_id);
	if (empty($attrs['akismet']) || !otoiawase_is_akismet_available()) {
		return false;
	}

	$values = array_map(function ($field) {
		return otoiawase_format_entry_value($field['value']);
	}, otoiawase_collect_entry_fields(parse_blocks(get_post($form_id)->post_content), $submitted));
	// メールアドレスの入力欄が「メール」タイプでないフォームもあるため、値がメールアドレスの最初の項目を送信者のメールとする
	$author_email = current(array_filter($values, 'is_email')) ?: '';

	// Cookieは送信者の認証情報を含みうるため送らない
	$query = [
		'blog' => home_url(),
		'blog_lang' => get_locale(),
		'blog_charset' => get_option('blog_charset'),
		'user_ip' => sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '')),
		'user_agent' => sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')),
		'referrer' => esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'] ?? '')),
		'permalink' => esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'] ?? '')), // RESTで送信するため、フォームを置いたページはリファラーから取る
		'comment_type' => 'contact-form',
		'comment_author_email' => $author_email,
		'comment_content' => implode("\n", array_filter($values, fn($v) => $v !== '' && $v !== $author_email)),
	];
	// Akismetプラグイン本体と同じく、AKISMET_TEST_MODE定義時はテスト送信として扱わせる（判定の学習に使われない）
	if (is_callable(['Akismet', 'is_test_mode']) && Akismet::is_test_mode()) {
		$query['is_test'] = 'true';
	}

	// WPのbuild_query()は値をURLエンコードしないため、Akismetプラグイン本体と同じくhttp_build_queryを使う
	$response = Akismet::http_post(http_build_query($query, '', '&'), 'comment-check');
	return ($response[1] ?? '') === 'true';
}
