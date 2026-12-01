<?php
if (!defined('ABSPATH')) {
	exit;
}

// フォームの一覧画面と編集画面でのみ管理画面用スクリプトを読み込む
add_action('admin_enqueue_scripts', 'otoiawase_enqueue_admin_assets');
function otoiawase_enqueue_admin_assets() {
	$screen = get_current_screen();
	if (!$screen || $screen->post_type !== 'otoiawase_form' || !in_array($screen->base, ['post', 'edit'], true)) {
		return;
	}
	wp_enqueue_script(
		'otoiawase-admin',
		// 「admin.js」だと翻訳用JSONを作るWP-CLIのmake-jsonが「.min.js」と誤認してファイル名が壊れるため、…min.jsで終わらない名前にしている
		plugins_url('assets/js/admin-screen.js', OTOIAWASE_FILE),
		['wp-dom-ready', 'wp-data', 'wp-i18n'],
		// プラグインのバージョンを上げずにスクリプトを変えた時も、ブラウザに古いキャッシュを使わせないよう更新日時を付ける
		OTOIAWASE_VERSION . '.' . filemtime(plugin_dir_path(OTOIAWASE_FILE) . 'assets/js/admin-screen.js'),
		true
	);
	wp_set_script_translations('otoiawase-admin', 'otoiawase-andspace');
	// 「入力項目から本文を作成」の対象。otoiawase_field_blocksフィルターで足した独自ブロックも含める
	wp_add_inline_script('otoiawase-admin', 'var otoiawaseAdmin = ' . wp_json_encode(['fieldBlocks' => otoiawase_get_field_blocks()]) . ';', 'before');
}
