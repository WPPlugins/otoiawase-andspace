<?php
if (!defined('ABSPATH')) {
	exit;
}

add_shortcode('otoiawase_form', 'otoiawase_render_shortcode');
function otoiawase_render_shortcode($atts) {
	$atts = shortcode_atts(['id' => 0], $atts);
	return otoiawase_render_form((int) $atts['id']);
}

// フォームのHTML。ショートコードとフォーム埋め込みブロック（form-embed）で共通
function otoiawase_render_form($form_id) {
	// フォームの中ではフォームを描画しない（HTMLのformは入れ子にできず、同じフォームを埋め込むと描画が終わらなくなるため）
	static $is_rendering = false;
	// get_post(0)は表示中の投稿を返すため、IDが無いときは呼ばない
	$form_post = $form_id ? get_post($form_id) : null;

	// 下書き・ゴミ箱のフォームは送信も受け付けないため表示しない
	if ($is_rendering || !$form_post || $form_post->post_type !== 'otoiawase_form' || $form_post->post_status !== 'publish') {
		return '';
	}
	$is_rendering = true;

	global $post, $otoiawase_source_post;
	$original_post = $post;
	// カスタムフィールド取得ブロックが値を取り出す投稿（otoiawase_get_source_post_id()）
	$otoiawase_source_post = $original_post;
	$post = $form_post;
	setup_postdata($post);

	// the_contentを通すと他プラグインがthe_contentに足した要素（SNSボタン等）までフォーム内に入るため、ブロックの描画だけ行う
	$output = do_blocks($post->post_content);

	$post = $original_post;
	$otoiawase_source_post = null;
	wp_reset_postdata();
	$is_rendering = false;

	return $output;
}

function otoiawase_shortcode_column_header( $columns ){
    $columns['shortcode'] = __('Shortcode', 'otoiawase-andspace');
    return $columns;
}
add_filter( "manage_edit-otoiawase_form_columns", 'otoiawase_shortcode_column_header', 10);

function otoiawase_shortcode_column_content( $column_name, $post_id ){
	if ($column_name === 'shortcode') {
		$shortcode = sprintf('[otoiawase_form id="%d"]', $post_id);
		echo '<input type="text" readonly value="' . esc_attr($shortcode) . '" class="otoiawase-shortcode-input" style="width:100%;" />';
	}
}
add_action( "manage_otoiawase_form_posts_custom_column", 'otoiawase_shortcode_column_content', 10, 2);


add_action('add_meta_boxes', 'otoiawase_add_shortcode_metabox');
function otoiawase_add_shortcode_metabox() {
	add_meta_box(
		'otoiawase_shortcode',
		__('Shortcode', 'otoiawase-andspace'),
		'otoiawase_render_shortcode_metabox',
		'otoiawase_form',
		'side',
		'high'
	);
}

function otoiawase_render_shortcode_metabox($post) {
	$shortcode = sprintf('[otoiawase_form id="%d"]', $post->ID);
	?>
	<p>
		<input type="text" readonly value="<?php echo esc_attr($shortcode); ?>" id="otoiawase-shortcode-input" class="otoiawase-shortcode-input" style="width:100%;" />
	</p>
	<button type="button" class="button" id="otoiawase-shortcode-copy"><?php esc_html_e('Copy', 'otoiawase-andspace'); ?></button>
	<span id="otoiawase-shortcode-copied" style="display:none; color:#008a20; margin-left:8px;"><?php esc_html_e('Copied!', 'otoiawase-andspace'); ?></span>
	<?php
}
