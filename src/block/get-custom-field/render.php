<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$label = $attributes['label'] ?? '';
$name = $attributes['name'] ?? '';
// 送信時もここで出した値は使わず、フォームを置いた投稿から取り直す（otoiawase_apply_hidden_values()）
$value = otoiawase_get_custom_field_value($attributes, otoiawase_get_source_post_id());
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成
?>

<div <?php echo wp_kses_data($wrapper_attrs); ?>>
	<?php if (!empty($attributes['is_view_label']) && $value !== ''): ?>
		<div class="field-label">
			<span><?php echo esc_html($label); ?></span>
		</div>
	<?php endif; ?>
	<div class="myform_getfield_wrap">
		<?php if (!empty($attributes['is_view_label']) && $value !== ''): ?>
			<span class="myform_getfield_value"><?php echo esc_html($value); ?></span>
		<?php endif; ?>
		<input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
	</div>
</div>
