<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Turnstileのウィジェットは確認画面でも隠れないよう、入力欄の間ではなくボタンの直前に出す。
// reCAPTCHA v3は画面右下のバッジのみで表示領域は不要
$captcha = !empty($block->context['otoiawase/captcha']) ? otoiawase_get_captcha_provider() : '';
$wrapper_attrs = get_block_wrapper_attributes(['class' => 'myform_block_row']);
?>
<?php if ($captcha === 'turnstile'): ?>
<div class="myform_block_row otoiawase-captcha">
  <div class="cf-turnstile" data-sitekey="<?php echo esc_attr(otoiawase_get_captcha_settings()['site_key']); ?>"></div>
</div>
<?php endif; ?>
<div <?php echo wp_kses_data($wrapper_attrs); ?>>
  <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 子ブロック（確認/戻る/送信ボタン）のrender.phpでエスケープ済みのHTML ?>
</div>
