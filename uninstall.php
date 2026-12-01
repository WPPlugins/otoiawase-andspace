<?php
// プラグインの「削除」時にだけ実行される（無効化では実行されない）。
// フォーム・お問い合わせデータ（メール設定やSMTPパスワードなどの投稿メタを含む）・添付ファイルとスパム対策設定を削除する

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

function otoiawase_uninstall_site() {
	$post_ids = get_posts([
		'post_type' => ['otoiawase_form', 'otoiawase_entry'],
		'post_status' => array_keys(get_post_stati()),
		'posts_per_page' => -1,
		'fields' => 'ids',
	]);
	foreach ($post_ids as $post_id) {
		wp_delete_post($post_id, true);
	}
	delete_option('otoiawase_captcha');
	// プラグイン本体は読み込まれず、お問い合わせデータの削除時に添付ファイルを消すフックも動かないため、保存先ごと削除する
	otoiawase_uninstall_delete_dir(trailingslashit(wp_upload_dir(null, false)['basedir']) . 'otoiawase-andspace');
}

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- 保存先はプラグインが作ったフォルダで、WP_Filesystemの接続方法によってはパスが変わるため直接消す
function otoiawase_uninstall_delete_dir($dir) {
	if (!is_dir($dir) || is_link($dir)) {
		return;
	}
	foreach (array_diff(scandir($dir), ['.', '..']) as $item) {
		$path = $dir . '/' . $item;
		if (is_dir($path) && !is_link($path)) {
			otoiawase_uninstall_delete_dir($path);
		} else {
			wp_delete_file($path);
		}
	}
	rmdir($dir);
}
// phpcs:enable

if (is_multisite()) {
	foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $otoiawase_site_id) {
		switch_to_blog($otoiawase_site_id);
		otoiawase_uninstall_site();
		restore_current_blog();
	}
} else {
	otoiawase_uninstall_site();
}
