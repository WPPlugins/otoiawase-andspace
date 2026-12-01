<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$confirm_mode = $block->context['otoiawase/confirmMode'] ?? 'none';
if ($confirm_mode === 'none') {
  return;
}
$label = $attributes['label'] ?? '';
$bg_style = otoiawase_bg_color_css_var($attributes);
$wrapper_attrs = get_block_wrapper_attributes(array_filter([
  'class' => 'myform_confirm_button',
  'style' => $bg_style,
]));
?>

<button type="button" <?php echo wp_kses_data($wrapper_attrs); ?>>
  <span><?php echo wp_kses_post($label); ?></span>
</button>
