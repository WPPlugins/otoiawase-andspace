<?php
if (!defined('ABSPATH')) {
	exit;
}

add_action('add_meta_boxes', 'otoiawase_add_mail_settings_metabox');
function otoiawase_add_mail_settings_metabox() {
	add_meta_box(
		'otoiawase_mail_settings',
		__('Email Settings', 'otoiawase-andspace'),
		'otoiawase_render_mail_settings_metabox',
		'otoiawase_form',
		'normal',
		'high'
	);
}

// タブごとのメタキー・デフォルト値の定義
function otoiawase_mail_profiles() {
	return [
		'admin' => [
			'label' => __('Admin Email', 'otoiawase-andspace'),
			'default_enabled' => true,
		],
		'autoreply' => [
			'label' => __('Auto-reply Email', 'otoiawase-andspace'),
			'default_enabled' => false,
		],
	];
}

function otoiawase_get_mail_setting($post_id, $profile, $key) {
	$meta_key = "otoiawase_mail_{$profile}_{$key}";
	return get_post_meta($post_id, $meta_key, true);
}

function otoiawase_is_mail_enabled($post_id, $profile) {
	$meta_key = "otoiawase_mail_{$profile}_enabled";
	if (!metadata_exists('post', $post_id, $meta_key)) {
		return otoiawase_mail_profiles()[$profile]['default_enabled'];
	}
	return get_post_meta($post_id, $meta_key, true) === '1';
}

// タブナビゲーションに表示する全タブ（メールプロファイル + SMTP設定）のラベル
function otoiawase_mail_tab_labels() {
	$labels = [];
	foreach (otoiawase_mail_profiles() as $key => $profile) {
		$labels[$key] = $profile['label'];
	}
	// SMTPは接続先・認証情報を扱い、任意のホストへ接続させることもできるため管理者のみに見せる
	if (current_user_can('manage_options')) {
		$labels['smtp'] = __('SMTP Settings', 'otoiawase-andspace');
	}
	return $labels;
}

function otoiawase_render_mail_settings_metabox($post) {
	$tabs = otoiawase_mail_tab_labels();
	$first_key = array_key_first($tabs);
	wp_nonce_field('otoiawase_save_mail_settings', 'otoiawase_mail_settings_nonce');
	?>
	<h2 class="nav-tab-wrapper" id="otoiawase-mail-tabs" style="padding-bottom:0px;">
		<?php foreach ($tabs as $key => $label): ?>
			<a href="#" class="nav-tab otoiawase-mail-tab<?php echo $key === $first_key ? ' nav-tab-active' : ''; ?>" data-target="otoiawase-mail-panel-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></a>
		<?php endforeach; ?>
	</h2>

	<?php foreach ($tabs as $key => $label): ?>
		<div class="otoiawase-mail-panel" id="otoiawase-mail-panel-<?php echo esc_attr($key); ?>" style="<?php echo $key === $first_key ? '' : 'display:none;'; ?> padding-top:15px;">
			<?php if ($key === 'smtp'): ?>
				<?php otoiawase_render_smtp_fields($post); ?>
			<?php else: ?>
				<?php otoiawase_render_mail_fields($post, $key); ?>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<?php
}

function otoiawase_render_mail_fields($post, $profile) {
	$enabled = otoiawase_is_mail_enabled($post->ID, $profile);
	$from_name = otoiawase_get_mail_setting($post->ID, $profile, 'from_name');
	$from_email = otoiawase_get_mail_setting($post->ID, $profile, 'from_email');
	$subject = otoiawase_get_mail_setting($post->ID, $profile, 'subject');
	$body = otoiawase_get_mail_setting($post->ID, $profile, 'body');
	?>
	<p>
		<label>
			<input type="checkbox" name="otoiawase_mail_<?php echo esc_attr($profile); ?>_enabled" value="1" <?php checked($enabled); ?>>
			<?php esc_html_e('Send this email', 'otoiawase-andspace'); ?>
		</label>
	</p>

	<?php if ($profile === 'admin'): ?>
		<p>
			<label for="otoiawase-recipient-email"><strong><?php esc_html_e('Recipient email address', 'otoiawase-andspace'); ?></strong></label><br>
			<input
				type="text"
				id="otoiawase-recipient-email"
				name="otoiawase_recipient_email"
				value="<?php echo esc_attr(get_post_meta($post->ID, 'otoiawase_recipient_email', true)); ?>"
				style="width:100%;"
				placeholder="example@example.com"
			>
			<span class="description"><?php esc_html_e('Separate multiple addresses with commas.', 'otoiawase-andspace'); ?></span>
		</p>
		<p>
			<label for="otoiawase-mail-admin-reply-to-field"><strong><?php esc_html_e('Reply-To field name', 'otoiawase-andspace'); ?></strong></label><br>
			<input
				type="text"
				id="otoiawase-mail-admin-reply-to-field"
				name="otoiawase_mail_admin_reply_to_field"
				value="<?php echo esc_attr(otoiawase_get_mail_setting($post->ID, 'admin', 'reply_to_field')); ?>"
				style="width:100%;"
				placeholder="your-email"
			>
			<span class="description"><?php esc_html_e('The value of the field with this name is used as the Reply-To address, so replies go to the person who sent the message.', 'otoiawase-andspace'); ?></span>
		</p>
	<?php else: ?>
		<p>
			<label for="otoiawase-autoreply-target-field"><strong><?php esc_html_e('Recipient field name', 'otoiawase-andspace'); ?></strong></label><br>
			<input
				type="text"
				id="otoiawase-autoreply-target-field"
				name="otoiawase_mail_autoreply_target_field"
				value="<?php echo esc_attr(otoiawase_get_mail_setting($post->ID, 'autoreply', 'target_field')); ?>"
				style="width:100%;"
				placeholder="your-email"
			>
			<span class="description"><?php esc_html_e('The value of the field with this name in the submitted form is used as the recipient.', 'otoiawase-andspace'); ?></span>
		</p>
	<?php endif; ?>

	<p>
		<label for="otoiawase-mail-<?php echo esc_attr($profile); ?>-from-name"><strong><?php esc_html_e('From name', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-mail-<?php echo esc_attr($profile); ?>-from-name"
			name="otoiawase_mail_<?php echo esc_attr($profile); ?>_from_name"
			value="<?php echo esc_attr($from_name); ?>"
			style="width:100%;"
			placeholder="<?php bloginfo('name'); ?>"
		>
		<span class="description"><?php esc_html_e('If left blank, the site default is used.', 'otoiawase-andspace'); ?></span>
	</p>

	<p>
		<label for="otoiawase-mail-<?php echo esc_attr($profile); ?>-from-email"><strong><?php esc_html_e('From email address', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-mail-<?php echo esc_attr($profile); ?>-from-email"
			name="otoiawase_mail_<?php echo esc_attr($profile); ?>_from_email"
			value="<?php echo esc_attr($from_email); ?>"
			style="width:100%;"
			placeholder="<?php echo esc_attr(get_option('admin_email')); ?>"
		>
		<span class="description"><?php esc_html_e('If left blank, the site default is used.', 'otoiawase-andspace'); ?></span>
	</p>

	<p>
		<label for="otoiawase-mail-<?php echo esc_attr($profile); ?>-subject"><strong><?php esc_html_e('Subject', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-mail-<?php echo esc_attr($profile); ?>-subject"
			name="otoiawase_mail_<?php echo esc_attr($profile); ?>_subject"
			value="<?php echo esc_attr($subject); ?>"
			style="width:100%;"
		>
	</p>

	<p>
		<label for="otoiawase-mail-<?php echo esc_attr($profile); ?>-body"><strong><?php esc_html_e('Body', 'otoiawase-andspace'); ?></strong></label>
		<button type="button" class="button button-small otoiawase-generate-body" data-target="otoiawase-mail-<?php echo esc_attr($profile); ?>-body" style="margin-left:8px;"><?php esc_html_e('Generate body from fields', 'otoiawase-andspace'); ?></button><br>
		<textarea
			id="otoiawase-mail-<?php echo esc_attr($profile); ?>-body"
			name="otoiawase_mail_<?php echo esc_attr($profile); ?>_body"
			rows="8"
			style="width:100%; margin-top:4px;"
		><?php echo esc_textarea($body); ?></textarea>
		<span class="description">
			<?php
			printf(
				/* translators: %s: Placeholder syntax, e.g. {{field name}}. */
				esc_html__('Write %s in the body to insert the submitted value of that field.', 'otoiawase-andspace'),
				'<code>{{' . esc_html__('field name', 'otoiawase-andspace') . '}}</code>'
			);
			?>
		</span>
	</p>
	<?php
}

function otoiawase_render_smtp_fields($post) {
	$enabled = get_post_meta($post->ID, 'otoiawase_smtp_enabled', true) === '1';
	$host = get_post_meta($post->ID, 'otoiawase_smtp_host', true);
	$port = get_post_meta($post->ID, 'otoiawase_smtp_port', true);
	$encryption = get_post_meta($post->ID, 'otoiawase_smtp_encryption', true);
	$username = get_post_meta($post->ID, 'otoiawase_smtp_username', true);
	$has_password = get_post_meta($post->ID, 'otoiawase_smtp_password', true) !== '';
	?>
	<p>
		<label>
			<input type="checkbox" name="otoiawase_smtp_enabled" value="1" <?php checked($enabled); ?>>
			<?php esc_html_e('Send email via SMTP', 'otoiawase-andspace'); ?>
		</label>
		<br><span class="description"><?php esc_html_e('If unchecked, the default mail function of the server is used.', 'otoiawase-andspace'); ?></span>
	</p>

	<p>
		<label for="otoiawase-smtp-host"><strong><?php esc_html_e('SMTP host', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-smtp-host"
			name="otoiawase_smtp_host"
			value="<?php echo esc_attr($host); ?>"
			style="width:100%;"
			placeholder="smtp.example.com"
		>
	</p>

	<p>
		<label for="otoiawase-smtp-port"><strong><?php esc_html_e('Port', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-smtp-port"
			name="otoiawase_smtp_port"
			value="<?php echo esc_attr($port); ?>"
			style="width:100%;"
			placeholder="587"
		>
	</p>

	<p>
		<label for="otoiawase-smtp-encryption"><strong><?php esc_html_e('Encryption', 'otoiawase-andspace'); ?></strong></label><br>
		<select id="otoiawase-smtp-encryption" name="otoiawase_smtp_encryption">
			<?php foreach (['none' => _x('None', 'SMTP encryption', 'otoiawase-andspace'), 'ssl' => 'SSL', 'tls' => 'TLS'] as $value => $label): ?>
				<option value="<?php echo esc_attr($value); ?>" <?php selected($encryption, $value); ?>><?php echo esc_html($label); ?></option>
			<?php endforeach; ?>
		</select>
	</p>

	<p>
		<label for="otoiawase-smtp-username"><strong><?php esc_html_e('Username', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="text"
			id="otoiawase-smtp-username"
			name="otoiawase_smtp_username"
			value="<?php echo esc_attr($username); ?>"
			style="width:100%;"
			autocomplete="off"
		>
	</p>

	<p>
		<label for="otoiawase-smtp-password"><strong><?php esc_html_e('Password', 'otoiawase-andspace'); ?></strong></label><br>
		<input
			type="password"
			id="otoiawase-smtp-password"
			name="otoiawase_smtp_password"
			value=""
			style="width:100%;"
			autocomplete="new-password"
			<?php if ($has_password): ?>placeholder="<?php esc_attr_e('Saved (enter only to change)', 'otoiawase-andspace'); ?>"<?php endif; ?>
		>
		<?php // ページのソースから読み取られないよう、保存済みのパスワードは画面に出さない ?>
		<span class="description"><?php esc_html_e('The saved password is not shown. Leave this blank to keep the current password. Clearing the username also deletes the password.', 'otoiawase-andspace'); ?></span>
	</p>
	<?php
}

add_action('save_post_otoiawase_form', 'otoiawase_save_mail_settings');
function otoiawase_save_mail_settings($post_id) {
	if (!isset($_POST['otoiawase_mail_settings_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['otoiawase_mail_settings_nonce'])), 'otoiawase_save_mail_settings')) {
		return;
	}
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
		return;
	}
	if (!current_user_can('edit_post', $post_id)) {
		return;
	}

	$recipient_email = sanitize_text_field(wp_unslash($_POST['otoiawase_recipient_email'] ?? ''));
	update_post_meta($post_id, 'otoiawase_recipient_email', $recipient_email);

	foreach (array_keys(otoiawase_mail_profiles()) as $profile) {
		update_post_meta($post_id, "otoiawase_mail_{$profile}_enabled", isset($_POST["otoiawase_mail_{$profile}_enabled"]) ? '1' : '');
		update_post_meta($post_id, "otoiawase_mail_{$profile}_from_name", sanitize_text_field(wp_unslash($_POST["otoiawase_mail_{$profile}_from_name"] ?? '')));
		update_post_meta($post_id, "otoiawase_mail_{$profile}_from_email", sanitize_text_field(wp_unslash($_POST["otoiawase_mail_{$profile}_from_email"] ?? '')));
		update_post_meta($post_id, "otoiawase_mail_{$profile}_subject", sanitize_text_field(wp_unslash($_POST["otoiawase_mail_{$profile}_subject"] ?? '')));
		update_post_meta($post_id, "otoiawase_mail_{$profile}_body", sanitize_textarea_field(wp_unslash($_POST["otoiawase_mail_{$profile}_body"] ?? '')));
	}

	update_post_meta($post_id, 'otoiawase_mail_admin_reply_to_field', sanitize_text_field(wp_unslash($_POST['otoiawase_mail_admin_reply_to_field'] ?? '')));
	update_post_meta($post_id, 'otoiawase_mail_autoreply_target_field', sanitize_text_field(wp_unslash($_POST['otoiawase_mail_autoreply_target_field'] ?? '')));

	// SMTPタブは管理者にしか出していないため、それ以外のユーザーの保存では値が送られてこない。
	// ここで上書きすると管理者が設定したSMTPが消えるため、管理者以外の保存では触らない
	if (!current_user_can('manage_options')) {
		return;
	}
	update_post_meta($post_id, 'otoiawase_smtp_enabled', isset($_POST['otoiawase_smtp_enabled']) ? '1' : '');
	update_post_meta($post_id, 'otoiawase_smtp_host', sanitize_text_field(wp_unslash($_POST['otoiawase_smtp_host'] ?? '')));
	update_post_meta($post_id, 'otoiawase_smtp_port', absint($_POST['otoiawase_smtp_port'] ?? 0) ?: '');
	$encryption = sanitize_text_field(wp_unslash($_POST['otoiawase_smtp_encryption'] ?? 'none'));
	update_post_meta($post_id, 'otoiawase_smtp_encryption', in_array($encryption, ['none', 'ssl', 'tls'], true) ? $encryption : 'none');
	$username = sanitize_text_field(wp_unslash($_POST['otoiawase_smtp_username'] ?? ''));
	update_post_meta($post_id, 'otoiawase_smtp_username', $username);
	// sanitize_text_fieldは空白の連続や%xx・<を含む文字列を書き換えてしまい、正しいパスワードでも認証できなくなるためunslashのみ。
	// 値はSMTP認証にのみ使い、画面には出さない。
	$password = wp_unslash($_POST['otoiawase_smtp_password'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ($username === '') {
		// ユーザー名が無いと認証しないため、使われなくなったパスワードは残さない
		delete_post_meta($post_id, 'otoiawase_smtp_password');
	} elseif ($password !== '') {
		// update_post_metaは内部でもう一度unslashするため、\を含むパスワードが変わらないようslashして渡す
		update_post_meta($post_id, 'otoiawase_smtp_password', wp_slash($password));
	}
}
