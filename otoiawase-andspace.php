<?php
/**
 * Plugin Name:       OTOIAWASE ANDSPACE
 * Description:       Build forms in the block editor, with a confirmation step, thank-you page and email notifications.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Arashi Kawaratani
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       otoiawase-andspace
 */

if (!defined('ABSPATH')) {
	exit;
}

define('OTOIAWASE_VERSION', '1.0.0');
define('OTOIAWASE_FILE', __FILE__);

require_once __DIR__ . '/includes/post-type.php';
require_once __DIR__ . '/includes/shortcode.php';
require_once __DIR__ . '/includes/block-helpers.php';
require_once __DIR__ . '/includes/class-otoiawase-validator.php';
require_once __DIR__ . '/includes/file-upload.php';
require_once __DIR__ . '/includes/mail-settings.php';
require_once __DIR__ . '/includes/mail-sender.php';
require_once __DIR__ . '/includes/captcha.php';
require_once __DIR__ . '/includes/akismet.php';
require_once __DIR__ . '/includes/entries.php';
require_once __DIR__ . '/includes/privacy.php';
require_once __DIR__ . '/includes/rest-api.php';
require_once __DIR__ . '/includes/admin-assets.php';

add_action('init', 'otoiawase_register_blocks');
function otoiawase_register_blocks() {
	foreach (glob(__DIR__ . '/build/block/*/block.json') as $block_json) {
		register_block_type(dirname($block_json));
	}
}

// block.jsonの属性の初期値は翻訳できないため、ボタンの文言など画面に出る初期値はここで翻訳する。
// エディタもサーバー側で登録した属性の定義を使うため、ここで変えればエディタの初期値も変わる
add_filter('block_type_metadata', 'otoiawase_translate_attribute_defaults');
function otoiawase_translate_attribute_defaults($metadata) {
	$defaults = [
		'otoiawase/back-button' => __('Back', 'otoiawase-andspace'),
		'otoiawase/confirm-button' => __('Review your entries', 'otoiawase-andspace'),
		'otoiawase/submit-button' => __('Send', 'otoiawase-andspace'),
		'otoiawase/privacy-check' => __('I agree to the privacy policy', 'otoiawase-andspace'),
	];
	$name = $metadata['name'] ?? '';
	if (isset($defaults[$name], $metadata['attributes']['label'])) {
		$metadata['attributes']['label']['default'] = $defaults[$name];
	}
	return $metadata;
}
