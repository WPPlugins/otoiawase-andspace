<?php
if (!defined('ABSPATH')) {
	exit;
}

add_action('init', 'otoiawase_register_post_type');
function otoiawase_register_post_type() {
	register_post_type('otoiawase_form', [
		'labels' => [
			'name' => _x('Forms', 'post type general name', 'otoiawase-andspace'),
			'singular_name' => _x('Form', 'post type singular name', 'otoiawase-andspace'),
			'add_new_item' => __('Add New Form', 'otoiawase-andspace'),
			'edit_item' => __('Edit Form', 'otoiawase-andspace'),
			'all_items' => __('All Forms', 'otoiawase-andspace'),
			'not_found' => __('No forms found.', 'otoiawase-andspace'),
		],
		'public' => false,
		'show_ui' => true,
		'show_in_menu' => true,
		'show_in_rest' => true,
		'menu_icon' => 'dashicons-email-alt2',
		'supports' => ['title', 'editor'],
		'template' => [['otoiawase/form']],
		'template_lock' => 'insert',
		// フォームでは送信先・送信元のメールアドレスを自由に設定でき、サイトから任意のメールを送らせられるため、
		// 投稿と同じ権限（寄稿者・投稿者も作れる）ではなく固定ページと同じ権限（編集者以上）にする
		'capability_type' => 'page',
		'map_meta_cap' => true,
	]);
}

// 公開済みのフォームは未ログインでもRESTで一覧・本文（送信用のnonce入り）を取得できてしまい、
// ページに置いていないフォームまで見つけられるため、フォームを編集できるユーザー（ブロックエディタ）以外には返さない
add_filter('rest_pre_dispatch', 'otoiawase_restrict_form_rest_access', 10, 3);
function otoiawase_restrict_form_rest_access($result, $server, $request) {
	if ($result !== null || !preg_match('#^/wp/v2/otoiawase_form(/|$)#', $request->get_route())) {
		return $result;
	}
	if (!current_user_can(get_post_type_object('otoiawase_form')->cap->edit_posts)) {
		return new WP_Error('rest_forbidden', __('Sorry, you are not allowed to do that.', 'otoiawase-andspace'), ['status' => rest_authorization_required_code()]);
	}
	return $result;
}
