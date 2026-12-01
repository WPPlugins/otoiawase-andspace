<?php
if (!defined('ABSPATH')) {
	exit;
}

// 管理者メールの結果を送信の成否とする。
// 自動返信だけ失敗しても問い合わせ自体は届いているため成功扱い（失敗表示で再送されると重複するため）。
// 管理者メールが失敗した場合は、届いていない問い合わせへの受付メールを送らないよう自動返信も止める。
// 添付ファイル（パスの配列）は管理者メールにだけ付ける。自動返信の宛先は入力値のため、
// 付けると任意のアドレスへ任意のファイルを送らせる踏み台にされる
function otoiawase_send_mails($form_id, array $submitted, array $attachments = []) {
	if (otoiawase_send_mail_profile($form_id, 'admin', $submitted, $attachments) === false) {
		return false;
	}
	otoiawase_send_mail_profile($form_id, 'autoreply', $submitted);
	return true;
}

// 送信した場合はwp_mailの結果(bool)、送信対象外の場合はnullを返す
function otoiawase_send_mail_profile($form_id, $profile, array $submitted, array $attachments = []) {
	if (!otoiawase_is_mail_enabled($form_id, $profile)) {
		return null;
	}

	$to = otoiawase_resolve_mail_recipients($form_id, $profile, $submitted);
	$subject = otoiawase_replace_placeholders(otoiawase_get_mail_setting($form_id, $profile, 'subject'), $submitted);
	$body = otoiawase_replace_placeholders(otoiawase_get_mail_setting($form_id, $profile, 'body'), $submitted);

	$from_name = otoiawase_get_mail_setting($form_id, $profile, 'from_name') ?: get_bloginfo('name');
	$from_email = otoiawase_get_mail_setting($form_id, $profile, 'from_email') ?: get_option('admin_email');
	$headers = [sprintf('From: %s <%s>', $from_name, $from_email)];
	if ($profile === 'admin') {
		$reply_to = otoiawase_get_submitted_email($submitted, otoiawase_get_mail_setting($form_id, 'admin', 'reply_to_field'));
		if ($reply_to !== '') {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
	}

	/**
	 * 送信直前のメール内容を書き換える。選択内容による送信先の振り分け、CCの追加、件名の変更などに使う。
	 * $submittedは入力チェック済みの送信値で、セレクト・ラジオ・チェックボックスは許可した選択肢の値しか入らない。
	 * 入力値をそのまま宛先にすると誰宛てにも送れてしまうため、宛先は決まった選択肢の値から割り当てること。
	 *
	 * @param array  $mail      ['to' => string[], 'subject' => string, 'body' => string, 'headers' => string[], 'attachments' => string[]（ファイルのパス）]
	 *                          attachmentsは管理者メールのファイル添付フィールドのファイル（自動返信は空）
	 * @param int    $form_id   フォームの投稿ID
	 * @param string $profile   'admin'（管理者メール）または 'autoreply'（自動返信メール）
	 * @param array  $submitted 送信値（NAME属性 => 値。複数選択の項目は配列）
	 */
	$mail = (array) apply_filters('otoiawase_mail', compact('to', 'subject', 'body', 'headers', 'attachments'), $form_id, $profile, $submitted);
	$to = (array) ($mail['to'] ?? []);
	if (empty($to)) {
		// 管理者メールが有効なのに宛先が無いのは設定ミスで、問い合わせがどこにも届かないため失敗とする
		return $profile === 'admin' ? false : null;
	}

	// 本文は入力値をそのまま埋め込んだプレーンテキストのため、他プラグインがHTMLメールを強制していても
	// 入力されたHTML（偽のリンク等）が解釈されないよう、このメールに限りtext/plainにする
	$force_plain_text = fn() => 'text/plain';
	add_filter('wp_mail_content_type', $force_plain_text, PHP_INT_MAX);
	$smtp_configurator = otoiawase_maybe_apply_smtp($form_id);
	$sent = wp_mail($to, (string) ($mail['subject'] ?? ''), (string) ($mail['body'] ?? ''), (array) ($mail['headers'] ?? []), (array) ($mail['attachments'] ?? []));
	if ($smtp_configurator) {
		remove_action('phpmailer_init', $smtp_configurator);
		otoiawase_reset_smtp();
	}
	remove_filter('wp_mail_content_type', $force_plain_text, PHP_INT_MAX);
	return $sent;
}

// SMTPが有効な場合のみ、このメール送信1回分に限りPHPMailerへSMTP接続情報を適用する
function otoiawase_maybe_apply_smtp($form_id) {
	if (get_post_meta($form_id, 'otoiawase_smtp_enabled', true) !== '1') {
		return null;
	}

	$host = get_post_meta($form_id, 'otoiawase_smtp_host', true);
	$port = get_post_meta($form_id, 'otoiawase_smtp_port', true);
	$encryption = get_post_meta($form_id, 'otoiawase_smtp_encryption', true);
	$username = get_post_meta($form_id, 'otoiawase_smtp_username', true);
	$password = get_post_meta($form_id, 'otoiawase_smtp_password', true);

	$configurator = function ($phpmailer) use ($host, $port, $encryption, $username, $password) {
		$phpmailer->isSMTP();
		$phpmailer->Host = $host;
		$phpmailer->Port = $port ?: 587;
		$phpmailer->SMTPSecure = in_array($encryption, ['ssl', 'tls'], true) ? $encryption : '';
		if ($username !== '') {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $username;
			$phpmailer->Password = $password;
		}
	};

	add_action('phpmailer_init', $configurator);
	return $configurator;
}

// wp_mail()はPHPMailerのインスタンスを使い回すため、フックを外すだけではSMTPの接続先や認証情報が残る。
// このフォームの設定が後に送られる他のメール（他のフォーム・他のプラグイン）に引き継がれないよう、PHPMailerの初期値に戻す
function otoiawase_reset_smtp() {
	global $phpmailer;
	if (!($phpmailer instanceof PHPMailer\PHPMailer\PHPMailer)) {
		return;
	}
	$phpmailer->smtpClose();
	$phpmailer->isMail();
	$phpmailer->Host = 'localhost';
	$phpmailer->Port = 25;
	$phpmailer->SMTPSecure = '';
	$phpmailer->SMTPAutoTLS = true;
	$phpmailer->SMTPAuth = false;
	$phpmailer->Username = '';
	$phpmailer->Password = '';
}

function otoiawase_resolve_mail_recipients($form_id, $profile, array $submitted) {
	if ($profile === 'admin') {
		$recipient = get_post_meta($form_id, 'otoiawase_recipient_email', true);
		$emails = array_map('trim', explode(',', (string) $recipient));
		return array_values(array_filter($emails, 'is_email'));
	}

	if ($profile === 'autoreply') {
		$email = otoiawase_get_submitted_email($submitted, otoiawase_get_mail_setting($form_id, 'autoreply', 'target_field'));
		return $email !== '' ? [$email] : [];
	}

	return [];
}

// 指定したNAME属性の入力値が正しいメールアドレスならその値を、それ以外は''を返す。
// is_emailは改行を通さないため、ヘッダーに入れてもヘッダーインジェクションにならない
function otoiawase_get_submitted_email(array $submitted, $field) {
	$value = $submitted[$field] ?? '';
	if (!is_string($value)) {
		return '';
	}
	$value = trim($value);
	return is_email($value) ? $value : '';
}

// 本文・件名内の {{name属性}} を送信された値に置き換える
function otoiawase_replace_placeholders($text, array $submitted) {
	return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_\-]+)\s*\}\}/', function ($matches) use ($submitted) {
		$value = $submitted[$matches[1]] ?? '';
		if (is_array($value)) {
			$value = implode(otoiawase_value_separator(), $value);
		}
		return (string) $value;
	}, (string) $text);
}
