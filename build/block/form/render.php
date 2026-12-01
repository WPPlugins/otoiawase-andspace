<?php
if (!defined('ABSPATH')) {
	exit;
}

// register_block_type()のrender_callback内でrequireされるため、ここでの変数はグローバルではなくローカルスコープ
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$honey_pot = !empty($attributes['honeypot']);
$captcha = !empty($attributes['captcha']) ? otoiawase_get_captcha_provider() : '';
if ($captcha !== '') {
  otoiawase_enqueue_captcha_script();
}
$form_id = wp_generate_uuid4();
$source_post_id = otoiawase_get_source_post_id();
?>
<div class="myform_size_container">
  <form
    class="myform-form alignfull"
    method="post"
    novalidate
    data-form-id="<?php echo esc_attr($form_id); ?>"
    data-confirm-mode="<?php echo esc_attr($attributes['confirmMode'] ?? 'none'); ?>"
    <?php if ($captcha !== ''): ?>
      data-captcha="<?php echo esc_attr($captcha); ?>"
      data-captcha-sitekey="<?php echo esc_attr(otoiawase_get_captcha_settings()['site_key']); ?>"
    <?php endif; ?>
  >
    <?php wp_nonce_field('otoiawase_submit_' . get_the_ID(), 'otoiawase_nonce'); ?>
    <input type="hidden" name="otoiawase_form_id" value="<?php echo esc_attr(get_the_ID()); ?>">
    <?php if ($source_post_id): // 送信時にカスタムフィールド取得ブロックの値を取り直す投稿 ?>
      <input type="hidden" name="otoiawase_post_id" value="<?php echo esc_attr($source_post_id); ?>">
    <?php endif; ?>
    <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 子ブロックのrender.phpでエスケープ済みのHTML ?>

    <?php if($honey_pot):?>
      <input type="text" name="otoiawase_website" class="otoiawase-honeypot" value="" tabindex="-1" autocomplete="off" aria-label="hidden">
    <?php endif?>

  </form>
</div>
