<?php
if (!defined('ABSPATH')) {
	exit;
}

// サイトキー・シークレットキーはドメイン単位で発行されるため、フォームごとではなくサイト全体の設定として持つ。
// フォームごとの有効/無効はフォームブロックのcaptcha属性で切り替える。

function otoiawase_captcha_providers() {
	return [
		'turnstile' => 'Cloudflare Turnstile',
		'recaptcha' => 'Google reCAPTCHA v3',
	];
}

function otoiawase_get_captcha_settings() {
	return wp_parse_args((array) get_option('otoiawase_captcha', []), [
		'provider' => '',
		'site_key' => '',
		'secret_key' => '',
		'recaptcha_threshold' => 0.5,
	]);
}

// サービスとキーが揃っている場合のみサービス名を返す。未設定の場合は''（フォーム側で有効にしていてもCAPTCHAは使わない）
function otoiawase_get_captcha_provider() {
	$settings = otoiawase_get_captcha_settings();
	if (!isset(otoiawase_captcha_providers()[$settings['provider']]) || $settings['site_key'] === '' || $settings['secret_key'] === '') {
		return '';
	}
	return $settings['provider'];
}

add_action('admin_menu', 'otoiawase_add_captcha_settings_page');
function otoiawase_add_captcha_settings_page() {
	add_submenu_page(
		'edit.php?post_type=otoiawase_form',
		__('Spam Protection', 'otoiawase-andspace'),
		__('Spam Protection', 'otoiawase-andspace'),
		'manage_options',
		'otoiawase-captcha',
		'otoiawase_render_captcha_settings_page'
	);
}

add_action('admin_init', 'otoiawase_register_captcha_setting');
function otoiawase_register_captcha_setting() {
	register_setting('otoiawase_captcha', 'otoiawase_captcha', [
		'type' => 'array',
		'sanitize_callback' => 'otoiawase_sanitize_captcha_settings',
		'default' => [],
	]);
}

// options.php側でwp_unslash済みの値が渡される
function otoiawase_sanitize_captcha_settings($input) {
	$input = (array) $input;
	$provider = sanitize_key($input['provider'] ?? '');
	$threshold = (float) ($input['recaptcha_threshold'] ?? 0.5);
	return [
		'provider' => isset(otoiawase_captcha_providers()[$provider]) ? $provider : '',
		'site_key' => sanitize_text_field($input['site_key'] ?? ''),
		'secret_key' => sanitize_text_field($input['secret_key'] ?? ''),
		'recaptcha_threshold' => min(1, max(0, $threshold)),
	];
}

function otoiawase_render_captcha_settings_page() {
	if (!current_user_can('manage_options')) {
		return;
	}
	$settings = otoiawase_get_captcha_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e('Spam Protection', 'otoiawase-andspace'); ?></h1>
		<?php settings_errors(); // 「設定」メニュー配下のページ以外では保存完了の通知が自動で出ないため ?>
		<p>
			<?php esc_html_e('To use CAPTCHA on a form, turn on "Enable CAPTCHA" in the form block settings.', 'otoiawase-andspace'); ?><br>
			<?php esc_html_e('If the service or keys are not set, CAPTCHA is not used even when it is enabled on a form.', 'otoiawase-andspace'); ?>
		</p>

		<form method="post" action="options.php">
			<?php settings_fields('otoiawase_captcha'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="otoiawase-captcha-provider"><?php esc_html_e('Service', 'otoiawase-andspace'); ?></label></th>
					<td>
						<select id="otoiawase-captcha-provider" name="otoiawase_captcha[provider]">
							<option value="" <?php selected($settings['provider'], ''); ?>><?php esc_html_e('Do not use', 'otoiawase-andspace'); ?></option>
							<?php foreach (otoiawase_captcha_providers() as $value => $label): ?>
								<option value="<?php echo esc_attr($value); ?>" <?php selected($settings['provider'], $value); ?>><?php echo esc_html($label); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e('Register this site\'s domain in each service\'s dashboard to get the keys. Only reCAPTCHA v3 keys work (v2 keys do not).', 'otoiawase-andspace'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="otoiawase-captcha-site-key"><?php esc_html_e('Site key', 'otoiawase-andspace'); ?></label></th>
					<td>
						<input
							type="text"
							id="otoiawase-captcha-site-key"
							name="otoiawase_captcha[site_key]"
							value="<?php echo esc_attr($settings['site_key']); ?>"
							class="regular-text"
							autocomplete="off"
						>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="otoiawase-captcha-secret-key"><?php esc_html_e('Secret key', 'otoiawase-andspace'); ?></label></th>
					<td>
						<input
							type="password"
							id="otoiawase-captcha-secret-key"
							name="otoiawase_captcha[secret_key]"
							value="<?php echo esc_attr($settings['secret_key']); ?>"
							class="regular-text"
							autocomplete="new-password"
						>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="otoiawase-captcha-threshold"><?php esc_html_e('Score threshold', 'otoiawase-andspace'); ?></label></th>
					<td>
						<input
							type="number"
							id="otoiawase-captcha-threshold"
							name="otoiawase_captcha[recaptcha_threshold]"
							value="<?php echo esc_attr($settings['recaptcha_threshold']); ?>"
							min="0"
							max="1"
							step="0.1"
							class="small-text"
						>
						<p class="description"><?php esc_html_e('reCAPTCHA v3 only. Scores range from 0.0 (likely a bot) to 1.0 (likely a human). Submissions scoring below this value are rejected.', 'otoiawase-andspace'); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

// CAPTCHAを有効にしたフォームの描画時にだけ呼ぶ（不要なページで外部サービスのスクリプトを読み込まないため）
function otoiawase_enqueue_captcha_script() {
	$provider = otoiawase_get_captcha_provider();
	// api.jsはURLを変えると動かなくなる場合があるため、?ver=を付けないようバージョンはnullにする
	if ($provider === 'turnstile') {
		wp_enqueue_script('otoiawase-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, ['in_footer' => true, 'strategy' => 'defer']); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- CAPTCHAの各サービスはスクリプトを自社サーバーから読み込むことを求めており、自分のサーバーに置けない（readmeの「External services」に記載）
	} elseif ($provider === 'recaptcha') {
		$site_key = otoiawase_get_captcha_settings()['site_key'];
		wp_enqueue_script('otoiawase-recaptcha', add_query_arg('render', rawurlencode($site_key), 'https://www.google.com/recaptcha/api.js'), [], null, ['in_footer' => true, 'strategy' => 'defer']); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- CAPTCHAの各サービスはスクリプトを自社サーバーから読み込むことを求めており、自分のサーバーに置けない（readmeの「External services」に記載）
	}
}

// 送信されたトークンを各サービスのAPIで検証する。サービスに接続できない場合も、確認できないまま通すとボットも通るため失敗とする
function otoiawase_verify_captcha(array $params) {
	$provider = otoiawase_get_captcha_provider();
	$settings = otoiawase_get_captcha_settings();

	$token = $params[$provider === 'turnstile' ? 'cf-turnstile-response' : 'g-recaptcha-response'] ?? '';
	if (!is_string($token) || $token === '') {
		return false;
	}

	// サーバーからトークンを確認するAPIの宛先。ブラウザに読み込ませる外部ファイルではない
	$endpoint = $provider === 'turnstile'
		? 'https://challenges.cloudflare.com/turnstile/v0/siteverify' // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- サーバー間で呼ぶ検証APIのURL
		: 'https://www.google.com/recaptcha/api/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- サーバー間で呼ぶ検証APIのURL
	$response = wp_remote_post($endpoint, [
		'timeout' => 10,
		'body' => ['secret' => $settings['secret_key'], 'response' => $token],
	]);
	if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
		return false;
	}

	$result = json_decode(wp_remote_retrieve_body($response), true);
	if (empty($result['success'])) {
		return false;
	}
	if ($provider === 'recaptcha') {
		// 同じサイトキーを使う別の操作で発行されたトークンを弾くため、view.jsで指定したactionかも確認する
		return ($result['action'] ?? '') === 'submit' && (float) ($result['score'] ?? 0) >= (float) $settings['recaptcha_threshold'];
	}
	return true;
}
