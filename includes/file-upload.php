<?php
if (!defined('ABSPATH')) {
	exit;
}

// ファイル添付フィールド（field-file）の、ファイルの受け取り・メール添付・保存・ダウンロード。
// ファイルは確認画面のリクエストと送信のリクエストの両方で送られてくる（入力欄に選んだまま残っているため）。
// 確認画面では入力チェックだけ行い、サーバーには残さない

// 複数添付をオンにした欄で、1回に添付できるファイルの数。メールに添付するため、多すぎると送信先のサーバーで受け取れなくなる
const OTOIAWASE_FILE_MAX_COUNT = 5;

// WP本体やフィルターで許可されていても必ず外す拡張子。サーバーで実行されうるもの、開くとスクリプトが動きうるもの（HTML・SVG・CSS・XMLなど）、
// 開いた人のPCで実行されるもの。後者はGmailなどが受け取りを拒否するため、管理者メールも届かなくなる
const OTOIAWASE_FILE_BLOCKED_EXTENSIONS = [
	'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'rb', 'sh', 'asp', 'aspx', 'jsp', 'htaccess',
	'html', 'htm', 'xhtml', 'xht', 'shtml', 'svg', 'svgz', 'js', 'mjs', 'jse', 'swf', 'css', 'xml', 'xsl', 'xslt',
	'exe', 'com', 'bat', 'cmd', 'scr', 'pif', 'msi', 'msp', 'dll', 'cpl', 'vb', 'vbs', 'vbe', 'wsf', 'wsh', 'wsc', 'ps1', 'hta', 'lnk', 'jar', 'reg', 'sct', 'iso', 'img', 'dmg', 'apk',
];

/**
 * ブロックの設定で選べるファイルの種類（block.jsonのfile_types）。フィルターで足した種類も、ブロックの設定にチェックボックスとして出る。
 * 戻り値はフィルターの結果を整えたもの: WP本体の許可リスト（get_allowed_mime_types()）に無い拡張子・MIMEタイプ、
 * 危ない拡張子（OTOIAWASE_FILE_BLOCKED_EXTENSIONS）、英数字以外の拡張子を外し、MIMEタイプは常に配列にする。
 * このプラグインはWPの許可リストに形式を足さない。標準に無い形式を受け付けたいサイトは、upload_mimesフィルターで許可してから足す
 *
 * @return array [種類のキー => ['label' => 表示名, 'mimes' => ['jpg|jpeg' => ['image/jpeg'], ...]], ...]
 */
function otoiawase_get_file_type_groups() {
	$groups = [
		'image' => [
			'label' => __('Images', 'otoiawase-andspace'),
			'mimes' => ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'],
		],
		'pdf' => [
			'label' => 'PDF',
			'mimes' => ['pdf' => 'application/pdf'],
		],
		'office' => [
			'label' => 'Word / Excel / PowerPoint',
			'mimes' => [
				'doc' => 'application/msword',
				'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'xls' => 'application/vnd.ms-excel',
				'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'ppt' => 'application/vnd.ms-powerpoint',
				'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			],
		],
		'text' => [
			'label' => __('Text / CSV', 'otoiawase-andspace'),
			'mimes' => ['txt' => 'text/plain', 'csv' => 'text/csv'],
		],
		'zip' => [
			'label' => 'ZIP',
			'mimes' => ['zip' => 'application/zip'],
		],
	];

	/**
	 * ファイル添付フィールドで選べるファイルの種類を足す・外す。足した種類はブロックの設定に出て、フォームごとにオンにできる。
	 * MIMEタイプは、サーバーがファイルの中身から判定するもの（finfo）に合わせる。形式によって判定が分かれる場合は配列で複数書く。
	 * 拡張子・MIMEタイプは、WP本体の許可リスト（get_allowed_mime_types()）にあるものだけが使われる
	 *
	 * @param array $groups [種類のキー => ['label' => 表示名, 'mimes' => [拡張子（|区切りで複数） => MIMEタイプ、またはその配列]]]
	 */
	$groups = apply_filters('otoiawase_file_type_groups', $groups);

	// WP本体の許可リスト（upload_mimesフィルターを通したもの）にある拡張子とMIMEタイプ
	$allowed_mimes = get_allowed_mime_types();
	$allowed_extensions = otoiawase_mimes_to_extensions($allowed_mimes);
	$allowed_types = array_values($allowed_mimes);

	$valid = [];
	foreach ((array) $groups as $key => $group) {
		if (!is_string($key) || !is_array($group)) {
			continue;
		}
		$mimes = [];
		foreach ((array) ($group['mimes'] ?? []) as $pattern => $types) {
			$extensions = array_filter(
				explode('|', strtolower((string) $pattern)),
				fn($ext) => preg_match('/^[a-z0-9]+$/', $ext)
					&& !in_array($ext, OTOIAWASE_FILE_BLOCKED_EXTENSIONS, true)
					&& in_array($ext, $allowed_extensions, true)
			);
			$types = array_values(array_filter((array) $types, fn($type) => is_string($type) && in_array($type, $allowed_types, true)));
			if ($extensions && $types) {
				$mimes[implode('|', $extensions)] = $types;
			}
		}
		if ($mimes) {
			$valid[$key] = ['label' => is_string($group['label'] ?? null) ? $group['label'] : $key, 'mimes' => $mimes];
		}
	}
	return $valid;
}

// 欄で許可するファイルの種類（拡張子 => MIMEタイプの配列）。何も選ばれていない・不明な種類だけの場合はblock.jsonの初期値（画像・PDF）にする
function otoiawase_get_file_mimes(array $attrs) {
	$groups = otoiawase_get_file_type_groups();
	$selected = array_intersect_key($groups, array_flip(array_filter((array) ($attrs['file_types'] ?? []), 'is_string')));
	if (!$selected) {
		$selected = array_intersect_key($groups, array_flip(['image', 'pdf']));
	}
	$mimes = [];
	foreach ($selected as $group) {
		$mimes += $group['mimes'];
	}
	return $mimes;
}

// 欄で許可する拡張子の一覧（accept属性と案内文に使う）
function otoiawase_get_file_extensions(array $attrs) {
	return otoiawase_mimes_to_extensions(otoiawase_get_file_mimes($attrs));
}

// 拡張子 => MIMEタイプの一覧から、拡張子だけを並べる（'jpg|jpeg' => ['jpg', 'jpeg']）
function otoiawase_mimes_to_extensions(array $mimes) {
	return explode('|', implode('|', array_keys($mimes)));
}

/**
 * 拡張子と中身の両方からファイルの種類を判定する（拡張子を変えただけの別形式のファイルを通さないように）。
 * 各拡張子の1つめのMIMEタイプで判定し、通らなければ、ファイルの拡張子に書かれた他のMIMEタイプでも判定し直す（.aiのPDF形式・PostScript形式など）。
 * 形式はotoiawase_get_file_type_groups()でWP本体の許可リストにあるものに絞ってあるため、upload_mimesには何も足さない
 *
 * @param string $tmp_name ファイルのパス
 * @param string $name     ファイル名
 * @param array  $mimes    otoiawase_get_file_mimes()
 * @return array|null wp_check_filetype_and_ext()の結果。種類が合わなければnull
 */
function otoiawase_check_file_type($tmp_name, $name, array $mimes) {
	$primary = array_map(fn($types) => $types[0], $mimes);
	$attempts = [$primary];
	foreach ($mimes as $pattern => $types) {
		if (preg_match('/\.(' . $pattern . ')$/i', $name)) {
			foreach (array_slice($types, 1) as $type) {
				$attempts[] = array_merge($primary, [$pattern => $type]);
			}
			break;
		}
	}

	foreach ($attempts as $attempt) {
		$checked = wp_check_filetype_and_ext($tmp_name, $name, $attempt);
		if (!empty($checked['ext']) && !empty($checked['type'])) {
			return $checked;
		}
	}
	return null;
}

// 1ファイルの上限（バイト）。サーバーの上限（upload_max_filesize・post_max_size）を超えた値は送れないため、サーバーの上限で切り詰める
const OTOIAWASE_FILE_MAX_SIZE_MB = 25;

function otoiawase_get_file_max_size(array $attrs) {
	$megabytes = min(max(1, (int) ($attrs['maximum_file_size'] ?? 0)), OTOIAWASE_FILE_MAX_SIZE_MB);
	return min($megabytes * MB_IN_BYTES, wp_max_upload_size());
}
// 送信されたファイル（WP_REST_Request::get_file_params()）を、name属性ごとのファイルの一覧にする。
// name="xxx[]"（複数添付）は項目ごとに配列が並ぶ形で来るため、1ファイルずつの配列に組み直す。
// ファイルを選ばなかった欄（UPLOAD_ERR_NO_FILE）と、name="xxx[a][b]"のように入れ子にされたものは除く
function otoiawase_normalize_uploaded_files(array $file_params) {
	$files = [];
	foreach ($file_params as $name => $param) {
		if (!is_array($param) || !isset($param['name'], $param['tmp_name'], $param['error'], $param['size'])) {
			continue;
		}
		$list = [];
		foreach ((array) $param['name'] as $i => $original_name) {
			$file = [
				'name' => $original_name,
				'tmp_name' => is_array($param['tmp_name']) ? ($param['tmp_name'][$i] ?? null) : $param['tmp_name'],
				'error' => is_array($param['error']) ? ($param['error'][$i] ?? null) : $param['error'],
				'size' => is_array($param['size']) ? ($param['size'][$i] ?? null) : $param['size'],
			];
			if (!is_string($file['name']) || !is_string($file['tmp_name']) || !is_int($file['error']) || !is_int($file['size'])) {
				continue;
			}
			if ($file['error'] === UPLOAD_ERR_NO_FILE) {
				continue;
			}
			$list[] = $file;
		}
		$files[$name] = $list;
	}
	return $files;
}

/**
 * 送信された1ファイルを確かめる。問題があればエラー文を、なければ保存・添付に使う形のファイルを返す。
 *
 * @param array $file      otoiawase_normalize_uploaded_files()の1ファイル
 * @param int   $max_size  1ファイルの上限（バイト）
 * @param array $mimes     許可するファイルの種類（otoiawase_get_file_mimes()）
 * @return array ['error' => エラー文] または ['file' => ['name' => ファイル名, 'tmp_name' => 一時ファイル, 'size' => バイト数]]
 */
function otoiawase_check_uploaded_file(array $file, $max_size, array $mimes) {
	$original_name = sanitize_text_field(wp_basename($file['name']));

	if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > $max_size) {
		/* translators: 1: File name. 2: Maximum file size, e.g. "5 MB". */
		return ['error' => sprintf(__('"%1$s" is larger than %2$s.', 'otoiawase-andspace'), $original_name, size_format($max_size))];
	}
	// is_uploaded_file()は、一時ファイルの場所がこのリクエストで受け取ったファイル以外（サーバー上の別のファイル）を指していないかの確認
	if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
		return ['error' => __('The file could not be uploaded. Please try again.', 'otoiawase-andspace')];
	}

	// 画像の拡張子が中身と違う場合（PNGの中身で.jpgなど）は、正しい拡張子に直したファイル名が返る
	$checked = otoiawase_check_file_type($file['tmp_name'], $original_name, $mimes);
	if (!$checked) {
		return ['error' => sprintf(
			/* translators: 1: File name. 2: Allowed file extensions, e.g. "jpg, png, pdf". */
			__('"%1$s" is not an allowed file type (allowed: %2$s).', 'otoiawase-andspace'),
			$original_name,
			implode(', ', otoiawase_mimes_to_extensions($mimes))
		)];
	}

	return ['file' => [
		'name' => otoiawase_sanitize_upload_name($checked['proper_filename'] ?: $original_name, $checked['ext']),
		'tmp_name' => $file['tmp_name'],
		'size' => $file['size'],
	]];
}

// メール・保存・画面に出すファイル名。パスや記号を除き（sanitize_file_name）、
// macOSから送られる濁点が分かれた形（NFD）の日本語は、Windowsのメールソフトでも読めるよう合わせた形（NFC）にする
function otoiawase_sanitize_upload_name($name, $ext) {
	if (class_exists('Normalizer')) {
		$name = Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
	}
	$name = sanitize_file_name($name);
	// 記号だけの名前は空や拡張子だけになるため、拡張子だけ残して名前を付け直す
	if (otoiawase_split_file_name($name)[0] === '') {
		$name = 'file.' . $ext;
	}
	return $name;
}

// ファイル名を拡張子の前後に分ける。pathinfo()は環境のロケールによって日本語のファイル名を壊すことがあるため使わない
function otoiawase_split_file_name($name) {
	$pos = strrpos($name, '.');
	return $pos === false ? [$name, ''] : [substr($name, 0, $pos), substr($name, $pos + 1)];
}

// 同じ送信の中で同じ名前のファイル（スマホの写真の「image.jpg」など）は、後のものに番号を付けて名前を分ける。
// メール本文・添付・保存のファイル名をそろえるため、入力チェックの直後に付け直す。
// 大文字・小文字だけが違う名前も、区別しないファイルシステムでは同じファイルになるため番号を付ける
function otoiawase_unique_upload_names(array $uploads) {
	$used = [];
	foreach ($uploads as $field => $upload) {
		foreach ($upload['files'] as $i => $file) {
			[$base, $ext] = otoiawase_split_file_name($file['name']);
			$name = $file['name'];
			for ($n = 2; isset($used[strtolower($name)]); $n++) {
				$name = $base . '-' . $n . '.' . $ext;
			}
			$used[strtolower($name)] = true;
			$uploads[$field]['files'][$i]['name'] = $name;
		}
	}
	return $uploads;
}

// お問い合わせデータの添付ファイルを保存する場所。アップロードフォルダの中だが、URLを直接開けないようにする（下記）
function otoiawase_entry_files_basedir() {
	return trailingslashit(wp_upload_dir(null, false)['basedir']) . 'otoiawase-andspace';
}

// 保存先を作り、URLを直接開けないようにする。Apacheは.htaccessで拒否する。
// .htaccessが効かないサーバー（nginxなど）向けに、送信ごとのフォルダ名を推測できない文字列にしている（otoiawase_move_uploaded_files()）
function otoiawase_prepare_entry_files_basedir() {
	$basedir = otoiawase_entry_files_basedir();
	if (!wp_mkdir_p($basedir)) {
		return null;
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions -- 送信者のリクエスト中に書くため、認証情報を求めることがあるWP_Filesystemは使えない
	if (!file_exists($basedir . '/.htaccess')) {
		file_put_contents($basedir . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n");
	}
	if (!file_exists($basedir . '/index.php')) {
		file_put_contents($basedir . '/index.php', "<?php\n// Silence is golden.\n");
	}
	// phpcs:enable
	return $basedir;
}

/**
 * 入力チェックを通ったファイルを、付け直したファイル名で送信ごとのフォルダに移す。
 * 一時ファイルのパスには拡張子が無く、そのまま添付するとメールでファイルの種類が分からないため、メール送信の前に移す。
 * お問い合わせデータを保存するフォームはアップロードフォルダ内の保存先へ（そのまま保存する）、保存しないフォームはサーバーの一時フォルダへ移す。
 * 移せなかったファイルは除く
 *
 * @param array $uploads Otoiawase_Validator::get_uploaded_files()（otoiawase_unique_upload_names()を通したもの）
 * @param bool  $keep    お問い合わせデータとして保存するか
 * @return array [name属性 => [['name' => ファイル名, 'path' => 絶対パス, 'size' => バイト数], ...]]
 */
function otoiawase_move_uploaded_files(array $uploads, $keep) {
	$uploads = array_filter($uploads, fn($upload) => !empty($upload['files']));
	if (!$uploads) {
		return [];
	}
	$basedir = $keep ? otoiawase_prepare_entry_files_basedir() : untrailingslashit(get_temp_dir());
	$dir = $basedir . '/' . ($keep ? '' : 'otoiawase-') . wp_generate_password(32, false);
	if (!$basedir || !wp_mkdir_p($dir)) {
		return [];
	}

	if (!function_exists('wp_handle_upload')) {
		require_once ABSPATH . 'wp-admin/includes/file.php'; // RESTのリクエストでは読み込まれていない
	}
	// wp_handle_upload()は保存先をwp_upload_dir()で決めるため、この間だけ送信ごとのフォルダに向ける。
	// URLは使わない（保存先はURLで開けないようにしている）
	$to_dir = fn($upload_dir) => array_merge($upload_dir, ['path' => $dir, 'url' => '', 'subdir' => '', 'error' => false]);
	add_filter('upload_dir', $to_dir, PHP_INT_MAX);

	$moved = [];
	try {
		foreach ($uploads as $name => $upload) {
			foreach ($upload['files'] as $file) {
				$upload_file = ['name' => $file['name'], 'tmp_name' => $file['tmp_name'], 'size' => $file['size'], 'error' => UPLOAD_ERR_OK];
				// actionを独自の名前にして、他プラグインのwp_handle_upload_prefilter（ファイル名の付け替えなど）を動かさない。
				// メール本文のファイル名は移す前に決めているため、名前が変わると添付ファイルと合わなくなる。
				// 種類（otoiawase_check_file_type()）とis_uploaded_file()は入力チェックで確かめ済み。
				// 権限はWP本体がアップロードフォルダの通常のファイルと同じにする（一時ファイルは他のユーザーから読めない権限のことがある）
				$handled = wp_handle_upload($upload_file, [
					'action' => 'otoiawase_upload',
					'test_form' => false,
					'test_type' => false,
				]);
				if (empty($handled['file'])) {
					continue;
				}
				// wp_handle_uploadフィルターで他プラグインが画像を変換・縮小した場合も、実際のファイルに合わせる
				$path = $handled['file'];
				$moved[$name][] = ['name' => wp_basename($path), 'path' => $path, 'size' => (int) filesize($path)];
			}
		}
	} finally {
		remove_filter('upload_dir', $to_dir, PHP_INT_MAX);
	}
	if (!$moved) {
		@rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	return $moved;
}

// 管理者メールに添付するファイルのパス（otoiawase_move_uploaded_files()の結果から）
function otoiawase_get_mail_attachments(array $files) {
	return array_merge([], ...array_map(fn($list) => array_column($list, 'path'), array_values($files)));
}

// お問い合わせデータとして保存しなかった（保存しないフォーム・保存に失敗した）添付ファイルを消す
function otoiawase_delete_moved_files(array $files) {
	$dirs = [];
	foreach ($files as $list) {
		foreach ($list as $file) {
			wp_delete_file($file['path']);
			$dirs[dirname($file['path'])] = true;
		}
	}
	foreach (array_keys($dirs) as $dir) {
		@rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}

// お問い合わせデータのメタに入れる添付ファイル。パスは保存先からの相対パスにする（サイトの移転でパスが変わっても開けるように）
function otoiawase_entry_files_meta(array $files) {
	$basedir = otoiawase_entry_files_basedir();
	$meta = [];
	foreach ($files as $name => $list) {
		foreach ($list as $file) {
			$meta[$name][] = ['name' => $file['name'], 'file' => substr($file['path'], strlen($basedir) + 1), 'size' => $file['size']];
		}
	}
	return $meta;
}

function otoiawase_get_entry_files($entry_id) {
	$files = get_post_meta($entry_id, 'otoiawase_entry_files', true);
	return is_array($files) ? $files : [];
}

// 保存した添付ファイルの絶対パス。メタの値が保存先の外を指している場合はnull
function otoiawase_get_entry_file_path(array $file) {
	$basedir = realpath(otoiawase_entry_files_basedir());
	$path = realpath(otoiawase_entry_files_basedir() . '/' . ($file['file'] ?? ''));
	if (!$basedir || !$path || !is_file($path) || strpos($path, $basedir . DIRECTORY_SEPARATOR) !== 0) {
		return null;
	}
	return $path;
}

// お問い合わせデータの詳細画面のダウンロードリンク
function otoiawase_get_entry_file_download_url($entry_id, $name, $index) {
	return wp_nonce_url(add_query_arg([
		'action' => 'otoiawase_download_entry_file',
		'entry' => $entry_id,
		'field' => rawurlencode($name),
		'index' => $index,
	], admin_url('admin-post.php')), 'otoiawase_download_entry_file_' . $entry_id);
}

add_action('admin_post_otoiawase_download_entry_file', 'otoiawase_download_entry_file');
function otoiawase_download_entry_file() {
	if (!current_user_can(get_post_type_object('otoiawase_entry')->cap->edit_posts)) {
		wp_die(esc_html__('Sorry, you are not allowed to download this file.', 'otoiawase-andspace'), 403);
	}
	$entry_id = absint($_GET['entry'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonceのactionにIDを含めるため、先に読んで次の行で検証する
	check_admin_referer('otoiawase_download_entry_file_' . $entry_id);

	$name = sanitize_text_field(wp_unslash($_GET['field'] ?? ''));
	$index = absint($_GET['index'] ?? 0);
	$file = get_post_type($entry_id) === 'otoiawase_entry' ? (otoiawase_get_entry_files($entry_id)[$name][$index] ?? null) : null;
	$path = $file ? otoiawase_get_entry_file_path($file) : null;
	if (!$path) {
		wp_die(esc_html__('The file could not be found.', 'otoiawase-andspace'), 404);
	}

	// 送信者が用意したファイルのため、ブラウザで開かず必ずダウンロードさせる（管理画面のドメインで中身を解釈させない）。
	// 日本語名はfilename*（RFC 5987）で渡し、filenameには未対応の環境向けに英数字だけの名前を入れる
	$filename = $file['name'];
	$fallback = 'otoiawase-file-' . $entry_id . '-' . ($index + 1) . '.' . otoiawase_split_file_name($filename)[1];
	nocache_headers();
	header('Content-Type: application/octet-stream');
	header('X-Content-Type-Options: nosniff');
	header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
	header('Content-Length: ' . filesize($path));
	readfile($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	exit;
}

// お問い合わせデータを完全に削除したとき（ゴミ箱を空にする・個人データの消去）に、添付ファイルも削除する
add_action('before_delete_post', 'otoiawase_delete_entry_files', 10, 2);
function otoiawase_delete_entry_files($post_id, $post) {
	if (!$post || $post->post_type !== 'otoiawase_entry') {
		return;
	}
	$dirs = [];
	foreach (otoiawase_get_entry_files($post_id) as $files) {
		foreach ($files as $file) {
			$path = otoiawase_get_entry_file_path($file);
			if ($path) {
				wp_delete_file($path);
				$dirs[dirname($path)] = true;
			}
		}
	}
	foreach (array_keys($dirs) as $dir) {
		@rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- 空でなければ（他のファイルが置かれていれば）消さずに残す
	}
}

// エディタのブロックの設定に使う値。「最大ファイルサイズ」の上限は、このサーバーで受け取れるサイズにする
add_action('enqueue_block_editor_assets', 'otoiawase_localize_file_field_settings');
function otoiawase_localize_file_field_settings() {
	$groups = otoiawase_get_file_type_groups();
	wp_add_inline_script(
		generate_block_asset_handle('otoiawase/field-file', 'editorScript'),
		'var otoiawaseFileField = ' . wp_json_encode([
			'maxUploadSize' => wp_max_upload_size(),
			'maxFileCount' => OTOIAWASE_FILE_MAX_COUNT,
			'maxFileSizeMb' => OTOIAWASE_FILE_MAX_SIZE_MB,
			'fileTypes' => array_map(fn($key, $group) => [
				'value' => $key,
				'label' => $group['label'],
				'extensions' => otoiawase_mimes_to_extensions($group['mimes']),
			], array_keys($groups), $groups),
		]) . ';',
		'before'
	);
}
