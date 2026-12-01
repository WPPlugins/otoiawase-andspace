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
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成
?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <div class="privacy_check_block">
    <label class="privacy_label" for="<?php echo esc_attr($field_id); ?>">
      <input
        type="checkbox"
        id="<?php echo esc_attr($field_id); ?>"
        name="<?php echo esc_attr($name); ?>"
        value="1"
        <?php echo $required ? 'required' : ''; ?>
      >
      <span class="check_itemname"><?php echo wp_kses_post($label); ?></span>
      <?php if ($required): ?><span class="status required"><?php esc_html_e('Required', 'otoiawase-andspace'); ?></span><?php endif; ?>
      <?php if ($optional): ?><span class="status optional"><?php esc_html_e('Optional', 'otoiawase-andspace'); ?></span><?php endif; ?>
    </label>
  </div>
</div>
