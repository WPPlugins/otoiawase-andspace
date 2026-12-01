<?php
if (!defined('ABSPATH')) {
	exit;
}

/**
 * otoiawase_form投稿のブロック構造（name/required/fieldType等）をもとに、
 * 送信されたフォームデータをブロック名ごとのルールで検証する。
 */
class Otoiawase_Validator {
	// field-textのvalidationRule属性で選べるプリセット。エラーメッセージは翻訳するためrule_message()に置く。
	// html_patternはHTML5のpattern属性用（JS正規表現構文、デリミタ/フラグなし）。
	const TEXT_RULES = [
		'tel_hyphen' => [
			'php_pattern' => '/^0\d{1,4}-\d{1,4}-\d{4}$/',
			'html_pattern' => '0\d{1,4}-\d{1,4}-\d{4}',
		],
		'tel' => [
			'php_pattern' => '/^[0-9\+() ]+$/',
			'html_pattern' => '[0-9\+() ]+',
		],
		'postal_code_hyphen' => [
			'php_pattern' => '/^\d{3}-\d{4}$/',
			'html_pattern' => '\d{3}-\d{4}',
		],
		'postal_code' => [
			'php_pattern' => '/^\d{3}?\d{4}$/',
			'html_pattern' => '\d{3}?\d{4}',
		],
		'alnum' => [
			'php_pattern' => '/^[a-zA-Z0-9]+$/',
			'html_pattern' => '[a-zA-Z0-9]+',
		],
		'name' => [
			'php_pattern' => '/^[\p{L}\p{Zs}ー々]+$/u',
			'html_pattern' => '[一-龠々ぁ-んァ-ヶーa-zA-Zａ-ｚＡ-Ｚ\s]+',
		],
		'furigana' => [
			'php_pattern' => '/^[ぁ-んァ-ヶー\s]+$/u',
			'html_pattern' => '[ぁ-んァ-ヶー\s]+',
		],
	];

	public static function html_pattern_for_rule($rule) {
		return self::TEXT_RULES[$rule]['html_pattern'] ?? null;
	}

	// 定数には翻訳関数を書けないため、TEXT_RULESの各ルールのエラーメッセージはここで返す
	private static function rule_message($rule) {
		switch ($rule) {
			case 'tel_hyphen':
				return __('Enter a phone number with hyphens (e.g. 090-1234-5678).', 'otoiawase-andspace');
			case 'tel':
				return __('Enter a phone number without hyphens.', 'otoiawase-andspace');
			case 'postal_code_hyphen':
				return __('Enter a postal code with a hyphen (e.g. 123-4567).', 'otoiawase-andspace');
			case 'postal_code':
				return __('Enter a postal code without a hyphen (e.g. 1234567).', 'otoiawase-andspace');
			case 'alnum':
				return __('Use only half-width letters and numbers.', 'otoiawase-andspace');
			case 'furigana':
				return __('Enter in hiragana or katakana.', 'otoiawase-andspace');
			default:
				return __('Enter a valid value.', 'otoiawase-andspace');
		}
	}

	private $submitted;
	private $files;
	private $errors = [];
	private $uploaded_files = [];

	// $files: otoiawase_normalize_uploaded_files()で、name属性ごとにまとめた送信ファイル
	public function __construct(array $submitted, array $files = []) {
		$this->submitted = $submitted;
		$this->files = $files;
	}

	/**
	 * 入力チェックを通ったファイル添付フィールドのファイル。validate_post()でエラーが無かった場合に使う。
	 * 非表示にした欄は含まない。ファイルを選ばなかった欄も、送信値を空にするため含む
	 *
	 * @return array [name属性 => ['multiple' => 複数添付の欄か, 'files' => otoiawase_check_uploaded_file()の'file'の一覧]]
	 */
	public function get_uploaded_files() {
		return $this->uploaded_files;
	}

	public function validate_post($form_id) {
		$form_post = get_post($form_id);
		// 下書きのフォームはショートコードに置いても表示されないが、nonceを入手できれば送信できてしまうため公開済みに限る
		if (!$form_post || $form_post->post_type !== 'otoiawase_form' || $form_post->post_status !== 'publish') {
			return ['_form' => __('The form could not be found.', 'otoiawase-andspace')];
		}
		$this->walk(parse_blocks($form_post->post_content));
		return $this->errors;
	}

	private function walk(array $blocks) {
		foreach ($blocks as $block) {
			// 非表示の入力欄は入力できないため、必須でも検証しない
			if (otoiawase_is_block_hidden($block)) {
				continue;
			}
			$this->validate_block($block['blockName'] ?? '', $block['attrs'] ?? []);
			if (!empty($block['innerBlocks'])) {
				$this->walk($block['innerBlocks']);
			}
		}
	}

	private function validate_block($block_name, array $attrs) {
		switch ($block_name) {
			case 'otoiawase/field-text':
				$this->rule_text($attrs);
				break;
			case 'otoiawase/field-textarea':
				$this->rule_required_text($attrs);
				break;
			case 'otoiawase/field-radio':
				$this->rule_choice($attrs, 'radioitem');
				break;
			case 'otoiawase/field-select':
				$this->rule_choice($attrs, 'select_item', !empty($attrs['ismultiple']));
				break;
			case 'otoiawase/field-checkbox':
				$this->rule_choice($attrs, 'checkitem', true);
				break;
			case 'otoiawase/privacy-check':
				$this->rule_checkbox($attrs);
				break;
			case 'otoiawase/field-file':
				$this->rule_file($attrs);
				break;
			default:
				if (otoiawase_is_custom_field_block($block_name)) {
					$this->rule_custom($block_name, $attrs);
				}
		}
	}

	// 入力欄に上限が無いと、巨大な値をメール送信・データベース保存させられるため文字数を制限する
	const TEXT_MAX_LENGTH = 1000;
	const TEXTAREA_MAX_LENGTH = 10000;

	private function value_for($name) {
		return $this->submitted[$name] ?? '';
	}

	// 1行テキスト・複数行テキストの値を返す。配列で送られてきた（name[]に改ざんされた）場合と、
	// 文字数の上限を超えた場合はエラーを登録してnullを返す
	private function text_value_for($name, $max_length) {
		$value = $this->value_for($name);
		if (!is_string($value)) {
			$this->errors[$name] = __('Invalid value.', 'otoiawase-andspace');
			return null;
		}
		$value = trim($value);
		if (mb_strlen($value) > $max_length) {
			/* translators: %d: Maximum number of characters. */
			$this->errors[$name] = sprintf(__('Enter %d characters or fewer.', 'otoiawase-andspace'), $max_length);
			return null;
		}
		return $value;
	}

	private function rule_text(array $attrs) {
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$value = $this->text_value_for($name, self::TEXT_MAX_LENGTH);
		if ($value === null) {
			return;
		}
		$required = !empty($attrs['required']);

		if ($required && $value === '') {
			$this->errors[$name] = __('This field is required.', 'otoiawase-andspace');
			return;
		}
		if ($value === '') {
			return;
		}

		$rule = $attrs['validationRule'] ?? '';
		// 検証ルールが未指定でも、フィールドタイプがメール・数値ならその形式かを確認する
		if ($rule === '' && in_array($attrs['fieldType'] ?? '', ['email', 'number'], true)) {
			$rule = $attrs['fieldType'];
		}
		if ($rule === 'email') {
			if (!is_email($value)) {
				$this->errors[$name] = __('Enter a valid email address.', 'otoiawase-andspace');
			}
			return;
		}
		if ($rule === 'match_field') {
			$target_name = $attrs['matchTarget'] ?? '';
			$target_value = $this->value_for($target_name);
			if (!is_string($target_value) || $value !== trim($target_value)) {
				$this->errors[$name] = __('The values do not match.', 'otoiawase-andspace');
			}
			return;
		}

		if ($rule === 'number') {
			if (!is_numeric($value)) {
				$this->errors[$name] = __('Enter a number.', 'otoiawase-andspace');
			}
			return;
		}

		$def = self::TEXT_RULES[$rule] ?? null;
		if ($def && !preg_match($def['php_pattern'], $value)) {
			$this->errors[$name] = self::rule_message($rule);
		}
	}

	private function rule_required_text(array $attrs) {
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$value = $this->text_value_for($name, self::TEXTAREA_MAX_LENGTH);
		if ($value === null) {
			return;
		}
		$required = !empty($attrs['required']);
		if ($required && $value === '') {
			$this->errors[$name] = __('This field is required.', 'otoiawase-andspace');
		}
	}

	// $multiple: チェックボックス・複数選択のプルダウンのように、name[]で配列が送られてくる項目
	private function rule_choice(array $attrs, $items_key, $multiple = false) {
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$required = !empty($attrs['required']);
		$value = $this->value_for($name);

		if (!$multiple && is_array($value)) {
			$this->errors[$name] = __('Invalid selection.', 'otoiawase-andspace');
			return;
		}
		$values = array_filter((array) $value, fn($v) => $v !== '');

		if ($required && empty($values)) {
			$this->errors[$name] = __('Please select an option.', 'otoiawase-andspace');
			return;
		}

		$allowed = array_column($attrs[$items_key] ?? [], 'value');
		foreach ($values as $v) {
			if (!in_array($v, $allowed, true)) {
				$this->errors[$name] = __('Invalid selection.', 'otoiawase-andspace');
				return;
			}
		}
	}

	// 独自の入力欄ブロック（otoiawase_field_blocksで足したブロック）は送られる値の形が分からないため、
	// 最低限として「文字列か文字列の配列か」・文字数の上限・必須だけ確認し、それ以外はフィルターに任せる
	private function rule_custom($block_name, array $attrs) {
		// parse_blocks()の属性には初期値が入らないため、block.jsonの初期値（required: trueなど）を反映する
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered($block_name);
		if ($block_type) {
			$attrs = $block_type->prepare_attributes_for_render($attrs);
		}
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$value = $this->value_for($name);
		$values = (array) $value;
		foreach ($values as $v) {
			if (!is_string($v)) {
				$this->errors[$name] = __('Invalid value.', 'otoiawase-andspace');
				return;
			}
		}
		$values = array_map('trim', $values);
		if (mb_strlen(implode('', $values)) > self::TEXTAREA_MAX_LENGTH) {
			/* translators: %d: Maximum number of characters. */
			$this->errors[$name] = sprintf(__('Enter %d characters or fewer.', 'otoiawase-andspace'), self::TEXTAREA_MAX_LENGTH);
			return;
		}
		if (!empty($attrs['required']) && implode('', $values) === '') {
			$this->errors[$name] = __('This field is required.', 'otoiawase-andspace');
			return;
		}

		/**
		 * 独自の入力欄ブロックの入力チェック。エラーがあればエラー文を返す。
		 * 形（文字列か文字列の配列か）・文字数の上限・必須の確認を通った値だけが来る。未入力でも呼ばれる
		 *
		 * @param string|null  $error      エラー文。エラーが無ければnullのまま返す
		 * @param string|array $value      送信値（name[]で送る項目は配列）。前後の空白は除いていない
		 * @param string       $block_name ブロック名
		 * @param array        $attrs      ブロックの属性（block.jsonの初期値を反映済み）
		 * @param array        $submitted  送信値すべて（他の項目と比べる場合に使う）
		 */
		$error = apply_filters('otoiawase_validate_field', null, $value, $block_name, $attrs, $this->submitted);
		if (is_string($error) && $error !== '') {
			$this->errors[$name] = $error;
		}
	}

	// ファイルは送信値（$submitted）ではなく$filesから見る。同じnameの文字列が送られてきても使わない
	private function rule_file(array $attrs) {
		// parse_blocks()の属性には初期値が入らないため、block.jsonの初期値（ファイルの種類・サイズ）を反映する
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered('otoiawase/field-file');
		if ($block_type) {
			$attrs = $block_type->prepare_attributes_for_render($attrs);
		}
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$multiple = !empty($attrs['is_multiple']);
		$files = $this->files[$name] ?? [];
		$this->uploaded_files[$name] = ['multiple' => $multiple, 'files' => []];

		if (empty($files)) {
			if (!empty($attrs['required'])) {
				$this->errors[$name] = __('Please attach a file.', 'otoiawase-andspace');
			}
			return;
		}
		if (!$multiple && count($files) > 1) {
			$this->errors[$name] = __('Attach only one file.', 'otoiawase-andspace');
			return;
		}
		if (count($files) > OTOIAWASE_FILE_MAX_COUNT) {
			/* translators: %d: Maximum number of files. */
			$this->errors[$name] = sprintf(__('You can attach up to %d files.', 'otoiawase-andspace'), OTOIAWASE_FILE_MAX_COUNT);
			return;
		}

		$max_size = otoiawase_get_file_max_size($attrs);
		$mimes = otoiawase_get_file_mimes($attrs);
		foreach ($files as $file) {
			$result = otoiawase_check_uploaded_file($file, $max_size, $mimes);
			if (isset($result['error'])) {
				$this->errors[$name] = $result['error'];
				return;
			}
			$this->uploaded_files[$name]['files'][] = $result['file'];
		}
	}

	private function rule_checkbox(array $attrs) {
		$name = $attrs['name'] ?? '';
		if ($name === '') {
			return;
		}
		$required = !empty($attrs['required']);
		if (!$required) {
			return;
		}
		$values = array_filter((array) $this->value_for($name), fn($v) => $v !== '');
		if (empty($values)) {
			$this->errors[$name] = __('Please select an option.', 'otoiawase-andspace');
		}
	}
}
