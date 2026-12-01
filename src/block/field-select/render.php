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
$defaultEmpty = !empty($attributes['defaultEmpty']);
$ismultiple = !empty($attributes['ismultiple']);
$defaultdisabled = !empty($attributes['defaultdisabled']);
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成
?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <label for="<?php echo esc_attr($field_id); ?>" class="field-label">
    <span><?php echo esc_html($label); ?></span>
    <?php if ($required): ?><span class="status required"><?php esc_html_e('Required', 'otoiawase-andspace'); ?></span><?php endif; ?>
		<?php if ($optional): ?><span class="status optional"><?php esc_html_e('Optional', 'otoiawase-andspace'); ?></span><?php endif; ?>
  </label>
	<div class="myform_select_wrap">
		<select id="<?php echo esc_attr($field_id); ?>" name="<?php echo esc_attr($name); ?><?php if($ismultiple):?>[]<?php endif?>" <?php if($ismultiple):?>multiple<?php endif?> <?php echo $required ? 'required' : ''; ?>>
			<?php if (!$defaultEmpty):?>
				<option value="" <?php if($defaultdisabled):?> disabled <?php endif?> selected hidden><?php esc_html_e('Please select', 'otoiawase-andspace'); ?></option>
			<?php endif?>
			<?php
			$select_items = $attributes['select_item'] ?? [];
			for ($i=0; $i < count($select_items); $i++):
				$option_label = $select_items[$i]['label'] ?? '';
				$option_value = $select_items[$i]['value'] ?? '';
				$selected = ($defaultEmpty && $i == 0) ? 'selected' : '';
			?>
			<option value="<?php echo esc_attr($option_value); ?>" <?php echo esc_attr($selected); ?> <?php if ($defaultEmpty && $defaultdisabled && $i == 0):?>disabled<?php endif?>><?php echo esc_html($option_label); ?></option>
			<?php endfor;?>
		</select>
	</div>
</div>
