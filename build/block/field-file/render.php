<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$label = $attributes['label'] ?? '';
$name = $attributes['name'] ?? '';
$field_id = wp_unique_id('otoiawase-field-'); // nameをidにすると、同じページに同じフォームを2つ置いた時に重複するため
$note_id = $field_id . '-note';
$required = !empty($attributes['required']);
$optional = !empty($attributes['optional']);
$multiple = !empty($attributes['is_multiple']);
$max_size = otoiawase_get_file_max_size($attributes);
$extensions = otoiawase_get_file_extensions($attributes);
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']); // supports設定を反映したclass/styleを自動生成

$notes = [
	/* translators: %s: Allowed file extensions, e.g. "jpg, png, pdf". */
	sprintf(__('File types: %s', 'otoiawase-andspace'), implode(', ', $extensions)),
	/* translators: %s: Maximum file size, e.g. "5 MB". */
	sprintf(__('Max file size: %s', 'otoiawase-andspace'), size_format($max_size)),
];
if ($multiple) {
	/* translators: %d: Maximum number of files. */
	$notes[] = sprintf(_n('Up to %d file', 'Up to %d files', OTOIAWASE_FILE_MAX_COUNT, 'otoiawase-andspace'), OTOIAWASE_FILE_MAX_COUNT);
}
?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <label for="<?php echo esc_attr($field_id); ?>" class="field-label">
   	<span><?php echo esc_html($label); ?></span>
    <?php if ($required): ?><span class="status required"><?php esc_html_e('Required', 'otoiawase-andspace'); ?></span><?php endif; ?>
		<?php if ($optional): ?><span class="status optional"><?php esc_html_e('Optional', 'otoiawase-andspace'); ?></span><?php endif; ?>
  </label>
	<div class="myform_inputfile_wrap">
		<?php // inputは透明にして欄全体に重ね、欄のどこをクリック・ドロップしても標準の動作でファイルを受け取る（style.scss） ?>
		<div class="myform_upload_area">
			<?php // data-describedby: エラー表示（view.js）でaria-describedbyを書き換えた後、案内文との紐付けに戻すため ?>
			<input
				type="file"
				id="<?php echo esc_attr($field_id); ?>"
				name="<?php echo esc_attr($name . ($multiple ? '[]' : '')); ?>"
				accept="<?php echo esc_attr('.' . implode(',.', $extensions)); ?>"
				data-max-size="<?php echo esc_attr($max_size); ?>"
				data-max-size-label="<?php echo esc_attr(size_format($max_size)); ?>"
				aria-describedby="<?php echo esc_attr($note_id); ?>"
				data-describedby="<?php echo esc_attr($note_id); ?>"
				<?php echo $multiple ? 'multiple' : ''; ?>
				<?php echo $required ? 'required' : ''; ?>
			>
			<?php // inputがラベルと共に「ファイルを選択」のボタンとして読み上げられるため、見た目用の案内文は読み上げない ?>
			<p class="myform_upload_text" aria-hidden="true">
				<span class="myform_upload_button"><?php echo esc_html($multiple ? __('Choose files', 'otoiawase-andspace') : __('Choose a file', 'otoiawase-andspace')); ?></span>
				<span><?php esc_html_e('or drag and drop here', 'otoiawase-andspace'); ?></span>
			</p>
		</div>
		<?php // 選んだファイルの一覧（.myform_file_list）は、ここにview.jsで追加する ?>
		<p class="myform_file_note" id="<?php echo esc_attr($note_id); ?>"><?php echo esc_html(implode(' / ', $notes)); ?></p>
	</div>
</div>
