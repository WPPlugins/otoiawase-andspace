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
$defaultValue = !empty($attributes['defaultValue']) ? (int) $attributes['defaultValue'] : 1;
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成
?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <?php // 設問名は1つの入力欄のラベルではないため、label要素ではなくradiogroupのaria-labelledbyで選択肢のグループと紐付ける ?>
  <span id="<?php echo esc_attr($field_id); ?>-label" class="field-label">
    <?php echo esc_html($label); ?>
    <?php if ($required): ?><span class="status required"><?php esc_html_e('Required', 'otoiawase-andspace'); ?></span><?php endif; ?>
		<?php if ($optional): ?><span class="status optional"><?php esc_html_e('Optional', 'otoiawase-andspace'); ?></span><?php endif; ?>
  </span>
	<div class="myform_inputradio_wrap" role="radiogroup" aria-labelledby="<?php echo esc_attr($field_id); ?>-label">
		<?php if (!empty($attributes['radioitem']) && is_array($attributes['radioitem'])): ?>
			<?php foreach ($attributes['radioitem'] as $index => $item): ?>
				<label class="myform_inputradio_label">
					<input
						type="radio"
						id="<?php echo esc_attr($field_id . '-' . $index); ?>"
						name="<?php echo esc_attr($name); ?>"
						value="<?php echo esc_attr($item['value'] ?? ''); ?>"
						<?php echo $required ? 'required' : ''; ?>
						<?php echo $defaultValue === $index + 1 ? 'checked' : ''; ?>
					>
					<span class="radio_itemname"><?php echo esc_html($item['label'] ?? ''); ?></span>
				</label>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
</div>
