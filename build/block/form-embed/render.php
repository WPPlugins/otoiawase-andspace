<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// 表示しない条件（下書き・ゴミ箱のフォーム）や、カスタムフィールドの値を取り出す投稿はショートコードと同じ
$output = otoiawase_render_form(absint($attributes['formId'] ?? 0));
if ($output === '') {
	return; // 余白の設定だけが残った空の要素を出さない
}
?>
<div <?php echo wp_kses_data(get_block_wrapper_attributes()); ?>>
	<?php echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- フォームの各ブロックのrender.phpでエスケープ済みのHTML ?>
</div>
