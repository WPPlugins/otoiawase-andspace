<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$label = $attributes['label'] ?? '';
$name = $attributes['name'] ?? '';
$field_id = wp_unique_id('otoiawase-field-'); // nameをidにすると、同じページに同じフォームを2つ置いた時に重複するため
$required = !empty($attributes['required']);
$optional = !empty($attributes['optional']);
$placeholder = $attributes['placeholder'] ?? '';
$myRangeValue = $attributes['myRangeValue'] ?? '5';
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成
?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <label for="<?php echo esc_attr($field_id); ?>" class="field-label">
    <span><?php echo esc_html($label); ?></span>
    <?php if ($required): ?><span class="status required"><?php esc_html_e('Required', 'otoiawase-andspace'); ?></span><?php endif; ?>
		<?php if ($optional): ?><span class="status optional"><?php esc_html_e('Optional', 'otoiawase-andspace'); ?></span><?php endif; ?>
  </label>
	<div class="myform_inputarea_wrap">
		<textarea
			id="<?php echo esc_attr($field_id); ?>"
			name="<?php echo esc_attr($name); ?>"
			rows="<?php echo esc_attr($myRangeValue); ?>"
			<?php echo $required ? 'required' : ''; ?>
			placeholder="<?php echo esc_attr($placeholder); ?>"
		></textarea>
	</div>
</div>
