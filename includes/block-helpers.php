<?php
if (!defined('ABSPATH')) {
	exit;
}

/**
 * ブロックの背景色（カスタム色 or テーマパレット）を --myform-bg-color として
 * CSS カスタムプロパティに変換する。contrast-color() で参照するために使う。
 */
function otoiawase_bg_color_css_var($attributes) {
	$custom = $attributes['style']['color']['background'] ?? null;
	if ($custom) {
		return "--myform-bg-color:{$custom};";
	}

	$preset = $attributes['backgroundColor'] ?? null;
	if ($preset) {
		return "--myform-bg-color:var(--wp--preset--color--{$preset});";
	}

	return '';
}

/**
 * ブロックがWP本体の「非表示」(WP 6.9以降)で隠されているか。画面に出ない入力欄は、
 * 入力チェック・保存・メール本文の対象からも外すために使う。
 * 判定はWP本体（wp_render_block_visibility_support）と同じく、値がfalseのときのみ非表示とする。
 * 画面幅ごとの非表示（配列）は、入力欄自体は出力されCSSで隠れるだけのため対象外。
 */
function otoiawase_is_block_hidden(array $block) {
	return false === ($block['attrs']['metadata']['blockVisibility'] ?? null);
}

// プラグイン本体の入力欄ブロック
const OTOIAWASE_BUILTIN_FIELD_BLOCKS = [
	'otoiawase/field-text',
	'otoiawase/field-textarea',
	'otoiawase/field-select',
	'otoiawase/field-radio',
	'otoiawase/field-checkbox',
	'otoiawase/field-hidden',
	'otoiawase/field-file',
	'otoiawase/get-custom-field',
];

/**
 * 入力欄として扱うブロック名の一覧。お問い合わせデータの保存・otoiawase_after_submitの$fields・
 * 「入力項目から本文を作成」の対象になる。
 * 独自の入力欄ブロックはotoiawase_field_blocksフィルターで足す。足したブロックは属性にname・labelを持つこと。
 */
function otoiawase_get_field_blocks() {
	return array_values(array_unique((array) apply_filters('otoiawase_field_blocks', OTOIAWASE_BUILTIN_FIELD_BLOCKS)));
}

// otoiawase_field_blocksフィルターで足した独自の入力欄ブロックか
function otoiawase_is_custom_field_block($block_name) {
	return !in_array($block_name, OTOIAWASE_BUILTIN_FIELD_BLOCKS, true) && in_array($block_name, otoiawase_get_field_blocks(), true);
}

// フォームを置いた投稿（フォーム埋め込みブロック・ショートコードを置いた投稿）のID。フォームの描画中はグローバルの$postがフォームの投稿に
// 入れ替わっているため、otoiawase_render_form()が入れ替える前の投稿を$GLOBALS['otoiawase_source_post']に残している
function otoiawase_get_source_post_id() {
	$post = $GLOBALS['otoiawase_source_post'] ?? null;
	return $post instanceof WP_Post ? $post->ID : 0;
}

/**
 * カスタムフィールド取得ブロックの値。フォームを置いた投稿が、ブロックで選んだ投稿タイプの公開中の投稿のときだけ値を返す。
 * 送信時は投稿IDがリクエストから来るため、下書き・非公開・パスワード保護の投稿の値を取り出させないよう公開中に限る
 */
function otoiawase_get_custom_field_value(array $attrs, $post_id) {
	$meta_key = $attrs['metaKey'] ?? '';
	$post = $post_id ? get_post($post_id) : null;
	if ($meta_key === '' || !$post || $post->post_type !== ($attrs['postType'] ?? '') || !is_post_publicly_viewable($post) || $post->post_password !== '') {
		return '';
	}

	$value = function_exists('get_field') ? get_field($meta_key, $post->ID) : get_post_meta($post->ID, $meta_key, true);
	if (is_array($value)) {
		// 値の並び（ACFのチェックボックスなど）は、複数選択の項目と同じく区切り文字でつなぐ。
		// キーと値の組（画像・ファイル・リンクの「配列」形式など）は、つなぐと意味のない文字列になるため空にする
		$value = array_values($value) === $value ? implode(otoiawase_value_separator(), array_filter($value, 'is_scalar')) : '';
	}
	$value = is_scalar($value) ? (string) $value : '';

	/**
	 * カスタムフィールド取得ブロックの値を書き換える。
	 * フォームの表示時と送信時の両方で呼ばれ、送信時の値がメール・お問い合わせデータに入る
	 *
	 * @param string $value    値（配列で保存された値は区切り文字でつないだもの）
	 * @param int    $post_id  フォームを置いた投稿のID
	 * @param string $meta_key カスタムフィールドの名前
	 * @param array  $attrs    ブロックの属性
	 */
	$value = apply_filters('otoiawase_custom_field_value', $value, $post->ID, $meta_key, $attrs);
	return is_scalar($value) ? (string) $value : '';
}

// 複数選択の値をつなぐ区切り文字。日本語では「、」、英語では「, 」のように言語で変わるため翻訳できるようにする
function otoiawase_value_separator() {
	/* translators: Separator between multiple selected values, e.g. "Apple, Orange". */
	return _x(', ', 'separator between selected values', 'otoiawase-andspace');
}
