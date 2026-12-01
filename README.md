# OTOIAWASE ANDSPACE

ブロックエディタでフォームを組み立てられる WordPress プラグイン。
WordPress.org 向けの説明は [readme.txt](readme.txt) を参照。

- 要件: WordPress 6.3 以上 / PHP 7.4 以上
- 文字列の原文は英語。日本語訳は translate.wordpress.org で配布する（下記「翻訳」）
- 送信内容はメールで送る。フォームの設定で「お問い合わせ内容を保存する」をオンにすると、データベースにも保存する

## 開発

```bash
yarn install
yarn start        # 開発用ビルド（監視）
yarn build        # 本番用ビルド（build/ に出力）
yarn plugin-zip   # 配布用zip（package.json の files に書いたものだけを含む）
```

ブロックのソースは `src/block/`、ビルド結果は `build/block/`。

### 翻訳

テキストドメインは `otoiawase-andspace`（WordPress.org のスラッグと同じ）。文字列は英語で書き、日本語訳は translate.wordpress.org で配布する。配布用 zip には翻訳ファイルを入れない（WordPress.org の審査で、同梱と `load_plugin_textdomain()` は不要と指摘されたため）。`languages/` の .pot・.po は、translate.wordpress.org へインポートするための元データとしてリポジトリにだけ置く。

| 場所 | 書き方 |
| --- | --- |
| PHP | `__()` / `esc_html__()` / `esc_html_e()` / `_x()` など。プレースホルダーを含む文字列には `/* translators: … */` コメントを付ける |
| ブロック（edit.js・view.js） | `@wordpress/i18n` の `__()` / `_x()`。block.json の `textdomain` により、ブロック名も翻訳対象になる |
| 管理画面のスクリプト（`assets/js/admin-screen.js`） | `wp.i18n.__()`（依存に `wp-i18n`） |
| block.json の属性の初期値（ボタンの文言・同意文） | block.json では翻訳できないため、`block_type_metadata` フィルター（[otoiawase-andspace.php](otoiawase-andspace.php) の `otoiawase_translate_attribute_defaults()`）で翻訳する。エディタもサーバー側の属性定義を使うため、エディタの初期値も変わる |

- 初期値のままの属性は投稿に保存されないため、ボタンの文言などはサイトの言語に合わせて表示が変わる（入力して変えた文言はそのまま）
- 複数選択の値をつなぐ区切り文字も翻訳する（`otoiawase_value_separator()`。日本語は「、」）
- 読み込み: WP 本体が言語パック（`wp-content/languages/plugins/`）から自動で読み込む。PHP の `load_plugin_textdomain()` は呼ばず、JS の `wp_set_script_translations()` もパスを指定しない

文字列を追加・変更したら、`yarn build` の後にリポジトリのルートで次を実行して .pot・.po を更新し、translate.wordpress.org にインポートする（wp-env の WP-CLI を使う）。

```bash
yarn wp-env run cli --env-cwd=wp-content/plugins/form-andspace wp i18n make-pot . languages/otoiawase-andspace.pot --domain=otoiawase-andspace --exclude=src,node_modules,.yarn,_backup
yarn wp-env run cli --env-cwd=wp-content/plugins/form-andspace wp i18n update-po languages/otoiawase-andspace.pot languages
# languages/*-ja.po で、増えた msgstr "" を訳してから translate.wordpress.org にインポートする
```

- `--exclude=src`: JS の文字列は build から抜き出す（translate.wordpress.org が作る JS 用の翻訳ファイルの名前が、配布するスクリプトのパスで決まるため）
- `make-json` は「…min.js」で終わるファイル名を `.min.js` と誤認する。管理画面のスクリプトを `admin-screen.js` にしているのはこのため。JS ファイルを追加するときも、この形の名前は避ける

## 仕様

### 使い方の流れ

1. 管理画面「フォーム」でフォームを作成する（フォームブロックが自動で入る）
2. フォームブロックの中にフィールドを並べ、ブロックの設定で name などを設定する
3. 編集画面下の「メール設定」で宛先・件名・本文を設定する
4. フォームを公開する（下書き・ゴミ箱のフォームは表示も送信もできない）
5. 投稿・固定ページ・テンプレートに「フォーム埋め込み」ブロックを置いてフォームを選ぶ（またはショートコード `[otoiawase_form id="123"]` を貼る）。カスタム投稿の全件に同じフォームを出す場合は、投稿ごとではなく、その投稿タイプの個別投稿テンプレートに1つ置く

### 管理画面

| 場所 | 内容 |
| --- | --- |
| 投稿タイプ `otoiawase_form`（メニュー「フォーム」） | 非公開。中身はフォームブロック1つで固定（`template_lock: insert`） |
| フォーム一覧 | 「ショートコード」列（クリックで全選択） |
| 編集画面のサイド | ショートコードとコピーボタン |
| 編集画面の下部 | 「メール設定」メタボックス（管理者メール / 自動返信メール / SMTP設定 のタブ。SMTP設定は管理者にだけ表示） |
| フォーム > お問い合わせデータ | 保存したお問い合わせの一覧・詳細・CSV出力（下記「お問い合わせデータ」） |
| フォーム > スパム対策設定 | CAPTCHA のサービス・キー・しきい値。サイト全体で1つ |

フォームの表示は、フォーム埋め込みブロック（`form-embed`）かショートコード。フォームブロックは `inserter: false` のため、通常の投稿・固定ページには直接挿入できない。
どちらも `otoiawase_render_form()` で描画し、フォームの本文は `the_content` を通さず `do_blocks()` でブロックだけを描画する（他プラグインが `the_content` に足す要素がフォーム内に入らないように）。

#### 権限

| 操作 | 必要な権限 | 理由 |
| --- | --- | --- |
| フォームの作成・編集 | 固定ページと同じ（`capability_type: page`。編集者以上） | フォームでは送信先・送信元のアドレスを自由に設定でき、サイトから任意のメールを送らせられるため。寄稿者・投稿者には触らせない |
| フォーム埋め込みブロックでのフォームの選択 | `edit_posts`（寄稿者以上） | ショートコードは投稿を書ける人なら誰でも貼れるため、同じにする。一覧（`GET /forms`）が返すのは公開中のフォームの ID・タイトルだけ |
| SMTP設定の表示・保存 | `manage_options`（管理者） | 接続先や認証情報を扱い、任意のホストへ接続させることもできるため。管理者以外がフォームを保存しても SMTP の設定は変わらない |
| お問い合わせデータの閲覧・削除・CSV出力 | `manage_options`（管理者） | 個人情報を含むため |
| スパム対策設定 | `manage_options`（管理者） | |

フォームの WP 標準 REST API（`/wp/v2/otoiawase_form`）は、フォームを編集できるユーザー（ブロックエディタ）にだけ返す。未ログインには 401 を返す（公開済みのフォームは、ページに置いていなくても一覧・本文（送信用の nonce 入り）を取れてしまうため）。フォーム埋め込みブロックは投稿者・寄稿者も使うため、一覧はこれではなく `GET /otoiawase/v1/forms`（本文を含まない）から取る。

### ブロック

```text
フォーム (form)
├─ 単行入力 / 複数入力 / プルダウン / ラジオ / チェックボックス / ファイル添付 / 非表示 / カスタムフィールドの値 / プライバシー同意
├─ core/paragraph, core/heading
└─ 送信ボタン群 (button-group)  ※中身は固定（templateLock: all）
   ├─ 確認ボタン  ※「確認画面を作る」がオンのときだけ出力
   ├─ 戻るボタン  ※同上
   └─ 送信ボタン
```

新規フォームの初期テンプレート: お名前（`your-name`、必須） / メールアドレス（`your-email`、必須） / お問い合わせ内容（`your-message`） / プライバシー同意 / 非表示フィールド（移動・削除不可） / 送信ボタン群

| ブロック（`otoiawase/…`） | 表示名 | 設定項目 |
| --- | --- | --- |
| `form` | フォーム | 確認画面を作る（`confirmMode`: `none` / `confirm`）、送信完了ページ（`thanksPageId`、公開中の投稿から選択。添付ファイル以外の公開されている投稿タイプすべてが対象で、投稿タイプごとにまとめて表示）、ハニーポット（`honeypot`）、CAPTCHA（`captcha`）、Akismet（`akismet`）、お問い合わせ内容を保存する（`is_savepost`） |
| `field-text` | 単行入力フィールド | ラベル、name、フィールドタイプ（text / email / tel / number）、検証ルール、比較対象の name、プレースホルダー、autocomplete、必須 / 任意表示 |
| `field-textarea` | 複数入力フィールド | ラベル、name、プレースホルダー、行数（2〜100、初期値10）、必須 / 任意表示 |
| `field-select` | プルダウンリスト | ラベル、name、選択肢（ラベル・値・並べ替え）、必須 / 任意表示、複数選択、初期の選択肢を空にする、初期の選択肢を選択不可にする |
| `field-radio` | ラジオボックス | ラベル、name、選択肢、デフォルト選択（1始まりの番号。必ずどれか1つが初期選択される）、必須 / 任意表示 |
| `field-checkbox` | チェックボックス | ラベル、name、選択肢、必須 / 任意表示 |
| `field-file` | ファイル添付フィールド | ラベル、name、複数のファイルを添付可能にする（`is_multiple`）、最大ファイルサイズ（`maximum_file_size`、MB、初期値5）、添付できるファイルの種類（`file_types`）、必須 / 任意表示（下記「ファイル添付」） |
| `field-hidden` | 非表示フィールド | name、値（固定値） |
| `get-custom-field` | カスタムフィールドの値 | 投稿タイプ（`postType`）、カスタムフィールド（`metaKey`）、ラベル、name、フォームに値を表示する（`is_view_label`、初期値オン） |
| `privacy-check` | プライバシーポリシーへの同意 | 文言（太字・斜体・リンク可）、name（初期値 `privacy-check`） |
| `button-group` | 送信ボタン群 | なし |
| `confirm-button` / `back-button` / `submit-button` | 確認 / 戻る / 送信ボタン | ラベル |

- 必須と任意表示は同時にオンにならない（片方をオンにするともう片方がオフになる）
- フィールド・ボタンは余白・文字サイズ・文字色 / 背景色を設定できる。ボタンの背景色は `--myform-bg-color` に変換して出力する（`contrast-color()` で参照するため）
- フォームブロックは `otoiawase/confirmMode` と `otoiawase/captcha` を子ブロックにコンテキストで渡す
- チェックボックス・複数選択のプルダウン・複数添付のファイル添付は `name="xxx[]"` で出力し、配列で送信される

#### フォーム埋め込み（`form-embed`）

フォームの外側（投稿・固定ページ・サイトエディタのテンプレートなど、ブロックを置ける場所）に置き、作ったフォームを表示するブロック。ショートコードをコピーして貼る代わりに使う。設定項目はフォーム（`formId`）だけで、配置（幅広・全幅）と外側の余白も設定できる。

- 選べるのは公開中のフォーム（`GET /forms`、新しい順）。表示する内容と、表示しない条件（下書き・ゴミ箱・削除済みのフォーム）はショートコードと同じ
- エディタでは選んだフォームを実際の HTML でプレビューする（`ServerSideRender`。入力・送信はできない）。ブロックの設定の「このフォームを編集」から、フォームの編集画面を開ける（フォームを編集できるユーザーのみ）
- 選んだフォームが公開されていない場合、フロントには何も出力せず（ブロックの外側の要素も出さない）、エディタでは案内とフォームの選択を表示する
- フォームの中には置けない（フォームブロックの子に入れられない。マークアップを直接書いても、フォームの描画中は別のフォームを描画しない）

#### カスタムフィールドの値（`get-custom-field`）

フォームを置いた投稿のカスタムフィールドの値を、送信内容に入れる。資料請求フォームを各資料のページに置いて資料名・資料 ID を一緒に送る、物件ごとの担当者のメールアドレスを自動返信の宛先にする、などに使う。

- 値を取り出すのは、フォーム埋め込みブロック・ショートコードを置いた投稿（フォームを描画する時点のグローバルの `$post`。テンプレートに置いた場合は表示中の投稿）。カスタム投稿の全件に出す場合は、その投稿タイプの個別投稿テンプレートに1つ置けば、投稿ごとに置かなくても表示中の投稿の値が入る（ブロックテーマでも、個別投稿のテンプレートは WP 本体がループの中で描画するため）
- `otoiawase_render_form()` はフォームを描画する間 `$post` をフォームの投稿に入れ替えるため、入れ替える前の投稿を `$GLOBALS['otoiawase_source_post']` に残し、`otoiawase_get_source_post_id()` で読む
- 値が入るのは、その投稿がブロックで選んだ投稿タイプで、かつ公開中（`is_post_publicly_viewable()`）でパスワード保護されていない場合だけ。それ以外のページでは空になる
- 値は、ACF（ACF 互換の Secure Custom Fields も）が有効なら `get_field()` で取り、ACF の「返り値のフォーマット」の設定を反映する（ファイル・画像の URL、選択肢のラベルなど）。ACF が無ければ `get_post_meta()` の保存値（ファイル・画像なら添付ファイルの ID）。同じ投稿でも ACF の有無で値が変わるため、運用中に ACF を入れたり外したりしない
- 取り出した値は次のように扱う

  | 値 | 送信内容に入る値 |
  | --- | --- |
  | 文字列・数値 | そのまま |
  | 真偽値（ACF の true_false） | オンは「1」、オフは空 |
  | 値の並び（チェックボックス、複数選択、投稿 ID の並びなど） | 「、」でつなぐ |
  | キーと値の組の配列（画像・ファイル・リンクの返り値のフォーマット「配列」など） | 空（つなぐと意味のない文字列になるため） |
  | それ以外（返り値のフォーマット「投稿オブジェクト」など） | 空 |

- ACF の画像・ファイル・リンクは返り値のフォーマットの初期設定が「配列」のため、そのままでは空になる。「URL」にする。投稿オブジェクト・リレーションシップは「投稿 ID」にする
- 同じ名前で複数行に保存する形式（Smart Custom Fields・Meta Box の複数選択など）は、1つ目の値しか取れない
- 設定で選べるカスタムフィールドは、その投稿タイプの投稿に保存されている名前と `register_meta()` で登録された名前（`GET /meta-keys`）。WP 本体の「カスタムフィールド」欄と同じく、`_` で始まる内部用の名前（`_edit_lock`、ACF の参照用 `_field_name` など）は出さない。name が空のままカスタムフィールドを選ぶと、その名前（英数字・`_`・`-` だけの場合）を name に入れる
- 「フォームに値を表示する」がオンで値がある場合は、ラベルと値を行として表示する（確認画面では他の欄と同じく `.myform_confirm_value` に値を出す）。オフ、または値が空の場合は `<input type="hidden">` だけを出力する
- フォームブロックは、フォームを置いた投稿の ID を `otoiawase_post_id` として一緒に送る。送信時は送られてきた値を使わず、この ID の投稿から値を取り直す（下記「入力チェック」）
- 値はフィルター `otoiawase_custom_field_value` で書き換えられる（「拡張・カスタマイズ」）

#### ファイル添付（`field-file`）

送信者がファイルを添付する欄。ファイルは管理者メールに添付し、「お問い合わせ内容を保存する」がオンのフォームではサーバーにも保存する。処理は [includes/file-upload.php](includes/file-upload.php)。

| `file_types` の値 | 表示名 | 拡張子 |
| --- | --- | --- |
| `image` | 画像 | jpg, jpeg, png, gif, webp |
| `pdf` | PDF | pdf |
| `office` | Word / Excel / PowerPoint | doc, docx, xls, xlsx, ppt, pptx |
| `text` | テキスト / CSV | txt, csv |
| `zip` | ZIP | zip |

- 初期値は画像と PDF。エディタでは最後の1つを外せない（属性が空・不明な値だけの場合も、サーバー側で初期値と同じに扱う）。HTML・SVG など、開くとスクリプトが動きうる形式は選べない（定義は `otoiawase_get_file_type_groups()`）
- 上の表にない形式（Jw_cad の図面・Illustrator のデータなど）は、案件ごとにフィルター `otoiawase_file_type_groups` で足せる（管理画面からは足せない。下記「拡張・カスタマイズ」）
- 複数添付の欄は1回に5ファイルまで（`OTOIAWASE_FILE_MAX_COUNT`）
- 最大ファイルサイズは1ファイルごとの上限。サーバーの上限（`wp_max_upload_size()`。`upload_max_filesize` と `post_max_size` の小さいほう）を超える値は、サーバーの上限に切り詰める。エディタで選べるのは1〜50MB（メールに添付するため。サーバーの上限が50MBより小さい場合はそこまで）
- 入力欄の下に案内文（対応形式・最大サイズ・複数添付なら添付できる数）を出し、`aria-describedby` で紐付ける。`accept` 属性で選べる拡張子を絞る（ファイル選択画面の絞り込みだけで、判定はサーバーで行う）
- ファイルは確認画面のリクエスト（/confirm）と送信のリクエスト（/submit）の両方で送る（入力欄に選んだまま残っているため、サーバーには一時保存しない）。/confirm では入力チェックだけ行う
- 欄にはファイルをドラッグ＆ドロップでも添付できる（ブラウザ標準の動作）。ドラッグして欄の上にある間は `.is-dragover` で色を変える。欄から外れた所に落としても、ブラウザがファイルを開いてページが移動しない（入力中の内容が消えない）よう、ファイルのドラッグに限り止めて「ドロップできない」カーソルを出す（ファイル添付の欄があるページだけ。テキストのドラッグと、他のプラグインのドロップエリアが受け取ったドラッグには触らない）
- 確認画面では、選んだファイルの名前を「、」でつないで表示する
- 送信値（メール本文の `{{name}}`・お問い合わせデータ・`otoiawase_after_submit` の `$fields`）はファイル名になる（複数添付の欄は配列）。同じ name で送られてきた文字列は捨てる（ファイル名と偽ってメールに入れられないように）
- ファイル名は `sanitize_file_name()` を通す（空白は `-` になる）。macOS から送られる濁点が分かれた形（NFD）の日本語は、Windows のメールソフトでも読めるよう合わせた形（NFC）にする。画像の拡張子が中身と違う場合（中身が PNG の `.jpg` など）は正しい拡張子に直す。同じ送信の中で同じ名前（大文字・小文字だけの違いも含む）のファイルは、後のものに `-2`・`-3` を付ける
- 管理者メールにだけ添付する。自動返信には添付しない（宛先が入力値のため、任意のアドレスへ任意のファイルを送らせる踏み台にされないように）
- メール送信の前に、ファイルを付け直した名前で送信ごとのフォルダへ移す（一時ファイルのパスには拡張子が無く、そのまま添付するとメールでファイルの種類が分からないため）。保存するフォームは保存先（下記「お問い合わせデータ」）へ、保存しないフォームはサーバーの一時フォルダへ移し、後者は送信処理の中で削除する

#### ブロックの非表示（WP 6.9 以降）

WP 本体の「非表示」（`metadata.blockVisibility` が `false`）にしたブロックは画面に出力されない。今は使わないが後で戻すかもしれない欄に使う。プラグイン側でも次の処理から外す（判定は `otoiawase_is_block_hidden()`）。

- 入力チェック（必須の欄を非表示にしても送信できる）
- お問い合わせデータの保存・CSV・`otoiawase_after_submit` の `$fields`
- 非表示フィールドの値の置き換え（下記「入力チェック」）
- 「入力項目から本文を作成」ボタン

WP 7.0 の画面幅ごとの非表示（スマホだけ非表示など）は、欄自体は出力され CSS で隠れるだけのため、上記の対象外（入力チェックも行う）。

### 入力チェック

検証はサーバー側（REST API）だけで行う（ファイル添付の最大サイズだけは、大きなファイルを送ってから断られないよう、送信前にブラウザでも確かめる。超えていればサーバーと同じエラーを出して送信しない）。フォームには `novalidate` を付けているため、HTML の `required` / `pattern` によるブラウザの検証は動かない。
検証の基準は、フォーム投稿に保存されたブロックの属性（`parse_blocks()` で読む）。name が空のフィールドと、非表示にしたブロックは検証しない。

| ブロック | チェック内容 |
| --- | --- |
| 単行入力 | 必須なら空欄で「入力してください」。値があれば検証ルールで判定。1,000文字まで |
| 複数入力 | 必須かどうか。10,000文字まで |
| ラジオ / プルダウン | 必須なら未選択で「選択してください」。選択肢にない値は「不正な選択値です」。単一選択の項目に配列が送られた場合も不正 |
| チェックボックス | 必須なら1つ以上。選択肢にない値が含まれていれば不正 |
| 非表示 | チェックしない。送信された値は捨て、フォームに設定した値に置き換える（画面から変えることはないため。書き換えられた値がメールや保存データに入らないように） |
| カスタムフィールドの値 | チェックしない。非表示と同じく送信された値は捨て、`otoiawase_post_id` の投稿から取り直す。投稿 ID は書き換えられるため、選んだ投稿タイプの公開中の投稿以外（下書き・非公開・パスワード保護・別の投稿タイプ）では空にする |
| プライバシー同意 | チェックしない（ブラウザ側でボタンを無効にするだけ。下記「送信の流れ」参照） |
| ファイル添付 | 必須なら未添付で「ファイルを添付してください」。複数添付でない欄に2つ以上は「添付できるファイルは1つです」、複数添付の欄は5つまで。1ファイルごとに、最大サイズ（「「ファイル名」のサイズが◯ MBを超えています」）と種類（拡張子と中身の両方を `wp_check_filetype_and_ext()` で判定。拡張子だけ変えた別形式のファイルも通さない。「「ファイル名」は添付できない形式です（添付できる形式: …）」）。アップロード自体の失敗と、`is_uploaded_file()` を通らないものは「ファイルをアップロードできませんでした。…」。ファイルは送信値ではなく `$_FILES`（`WP_REST_Request::get_file_params()`）から見る |
| 独自の入力欄ブロック | 文字列か文字列の配列か（違えば「不正な値です」）。合計10,000文字まで。属性 `required` が真なら空欄で「入力してください」。それ以外は `otoiawase_validate_field` フィルターで行う（下記「拡張・カスタマイズ」） |

- 単行入力・複数入力に配列（`name[]`）が送られた場合は「不正な値です」
- 文字数の上限（`TEXT_MAX_LENGTH` / `TEXTAREA_MAX_LENGTH`）は、巨大な値をメール送信・保存させられないようにするため。前後の空白を除いた文字数で判定し、超えると「◯文字以内で入力してください」
- フォームが公開済みでない（下書き・ゴミ箱・削除済み）場合は `_form` に「フォームが見つかりません」

単行入力の検証ルール:

| 値 | 表示名 | 判定 |
| --- | --- | --- |
| （空） | 指定なし | フィールドタイプが email / number の場合は、それぞれ `email` / `number` として判定する |
| `email` | メールアドレス | `is_email()` |
| `tel_hyphen` | 電話番号(ハイフンあり) | `0\d{1,4}-\d{1,4}-\d{4}` |
| `tel` | 電話番号(ハイフンなし) | 数字・`+`・`()`・空白のみ |
| `postal_code_hyphen` | 郵便番号(ハイフンあり) | `\d{3}-\d{4}` |
| `postal_code` | 郵便番号(ハイフンなし) | 7桁の数字 |
| `alnum` | 半角英数のみ | `[a-zA-Z0-9]+` |
| `number` | 数値 | `is_numeric()` |
| `name` | 名前(漢字OK) | 文字（漢字・かな・英字など）と空白、`ー`、`々` |
| `furigana` | ふりがな | ひらがな・カタカナ・`ー`・空白 |
| `match_field` | 確認用(別フィールドと一致) | 「比較対象の name」のフィールドと値が一致するか |

ルールの定義（正規表現とエラーメッセージ）と文字数の上限は [includes/class-otoiawase-validator.php](includes/class-otoiawase-validator.php)。

### 送信の流れ

#### 確認画面あり

1. 確認ボタン → `POST /confirm` で入力チェックのみ行う
2. 問題なければ同じページのまま確認表示に切り替える（フォームに `is-confirm-step` クラスを付け、入力欄を隠して入力値を表示する）
   - 先頭に案内文「以下の内容で送信します。内容をご確認ください。」を表示し、そこへフォーカスを移す（押した確認ボタンは非表示になるため）
   - 選択肢は値ではなくラベルで表示し、複数の値は「、」でつなぐ
   - ファイル添付はファイル名を表示する
   - プルダウンの「選択してください」（値が空の選択肢）と選択不可の選択肢は未選択として扱う
3. 戻るボタンで入力画面に戻り、最初の入力欄へフォーカスを移す。送信ボタン → `POST /submit`

**確認画面なし**: 送信ボタン → `POST /submit`

**サーバー側の処理順（/submit）**: nonce → ハニーポット → 入力チェック → 非表示フィールド・カスタムフィールドの値の置き換え → CAPTCHA → Akismet → 添付ファイルの移動 → メール送信 → お問い合わせデータの保存（保存しなかった添付ファイルは削除） → `otoiawase_submitted` → `otoiawase_after_submit`（フックの詳細は「拡張・カスタマイズ」）

**成功時**: 送信完了ページが設定済みかつ公開中ならそこへリダイレクト。それ以外はフォームを完了メッセージ（「送信が完了しました。お問い合わせいただきありがとうございます。」）に置き換える。

#### 失敗時

- エラーは該当フィールドの下に、`_form`（フィールドに対応しないエラー）はフォームの先頭に表示する
- フィールドのエラーは入力欄に `aria-invalid` を付け、`aria-describedby` でエラー文と紐付ける
- 最初のエラー（`_form` があればそのメッセージ）へフォーカスを移す
- 確認画面で /submit から入力エラーが返った場合は、入力画面に戻してから表示する
- サーバーから `errors` が返らない場合（通信エラー、nonce 切れなど）は「送信に失敗しました。…」を表示する（/confirm も同じ）
- 送信の合計がサーバーの上限を超えた場合（413。nginx の `client_max_body_size` など）は「添付ファイルのサイズが大きすぎます。」を表示する

**ボタンの制御**（フォームごと）

- プライバシー同意ブロックがあるフォームでは、チェックされるまで確認ボタン・送信ボタンを押せない。その間はチェックボックスの下に「チェックを入れると送信できるようになります。」を表示し、チェックボックスの `aria-describedby` にも設定する
- 送信中はすべてのボタンを押せない（二重送信でメールが重複しないように）。添付ファイルがあると応答まで時間がかかるため、/confirm の応答待ちの間も同じ

### アクセシビリティ

- 入力欄の id は `wp_unique_id()` で生成する（同じページに同じフォームを複数置いても重複しない）
- ラジオ・チェックボックスの設問名は、選択肢を囲む要素の `role="radiogroup"` / `role="group"` と `aria-labelledby` で紐付ける（`fieldset` / `legend` は「ラベル左・選択肢右」のレイアウトにできないため使わない）
- チェックボックスの必須は「1つ以上選択」の意味のため、各チェックボックスに `required` は付けず、設問名の「必須」で伝える
- チェックボックス・ラジオ・プライバシー同意はキーボード操作時に `--myform-field-focus-outline` の色でフォーカス枠を出す
- 初期値の色は、白背景で文字 4.5:1、入力欄の枠 3:1 以上のコントラスト比（WCAG AA）にしている

### REST API

名前空間 `otoiawase/v1`。/confirm・/submit は未ログインの来訪者が送信するため `permission_callback` は `__return_true`。

| エンドポイント | 内容 |
| --- | --- |
| `POST /confirm` | nonce・ハニーポット・入力チェックのみ（CAPTCHA・Akismet は判定しない） |
| `POST /submit` | 上記 + CAPTCHA + Akismet + メール送信 + お問い合わせデータの保存 + フックの実行 |
| `GET /meta-keys?post_type=…` | カスタムフィールドの値ブロックの設定で選ぶカスタムフィールドの名前の一覧（公開済みの投稿から最大500件 + 登録済みのもの）。フォームを編集でき、かつその投稿タイプの投稿を編集できるユーザーだけが使える。サイトで表示されない投稿タイプ（非公開の投稿タイプ・メディア）と存在しない投稿タイプは 400 |
| `GET /forms` | フォーム埋め込みブロックの設定で選ぶ、公開中のフォームの一覧（新しい順）。`[{ "id", "title", "editUrl" }]`。`editUrl` はそのフォームを編集できるユーザーにだけ入り、それ以外は `null`。`edit_posts` を持つユーザー（寄稿者以上）が使える |

リクエスト（`multipart/form-data`、フォームの内容をそのまま送る）:

- `otoiawase_form_id`: フォーム投稿の ID
- `otoiawase_nonce`: action `otoiawase_submit_{フォームID}` の nonce（文字列以外は不正）
- `otoiawase_post_id`: フォームを置いた投稿の ID（フォームを描画した時点でグローバルの `$post` がある場合のみ）。カスタムフィールドの値を取り直すのに使う
- ファイル添付の欄: name（複数添付の欄は `name[]`）でファイルを送る
- ヘッダー `X-WP-Nonce`: `wp_rest` の nonce。無いとログイン中の来訪者が未ログイン扱いになり、フォームの nonce 検証が失敗する

エンドポイントの URL と `wp_rest` の nonce は、`otoiawaseSettings`（`confirmUrl` / `submitUrl` / `nonce`）としてフロントのスクリプトに渡す。

| ステータス | レスポンス |
| --- | --- |
| 200 | `{ "success": true }`（/submit は `"redirect": 完了ページのURL または null` も返す） |
| 400 | 入力エラー `{ "success": false, "errors": { "name属性": "メッセージ" } }`。フォームが公開済みでない場合は `_form` に「フォームが見つかりません」 |
| 403 | nonce 不正・ハニーポットに値あり（「不正なリクエストです」）、CAPTCHA 失敗、Akismet でスパム判定 |
| 413 | 送信の合計が PHP の `post_max_size` を超えた（`_form` に「添付ファイルのサイズが大きすぎます。」）。PHP が本文ごと捨てて nonce も無くなるため、nonce の検証より先に判定する |
| 500 | 管理者メールの送信失敗 |

### メール

| | 管理者メール | 自動返信メール |
| --- | --- | --- |
| 初期状態 | 有効 | 無効 |
| 宛先 | 設定したアドレス（カンマ区切りで複数可） | 「宛先フィールドの NAME 属性」で指定したフィールドの入力値 |
| Reply-To | 「返信先(Reply-To)フィールドの NAME 属性」で指定したフィールドの入力値（届いたメールに返信すると問い合わせた人宛てになる） | なし |

- 共通の設定: 送信元名（空ならサイト名）、送信元アドレス（空なら管理者のメールアドレス）、件名、本文
- 件名・本文の `{{name属性}}` は送信値に置き換わる（配列の値は「、」でつなぐ。ファイル添付はファイル名）
- ファイル添付のファイルは管理者メールにだけ添付する（上記「ファイル添付」）
- 「入力項目から本文を作成」ボタンで、エディタ上のフィールドから `【ラベル】` + `{{name}}` の本文を作る（保存前のブロックも対象。確認用フィールドと非表示にしたブロックは除く）
- 入力値から宛先・Reply-To にするのは、`is_email()` を通った文字列だけ（改行を含む値や配列は使わない。ヘッダーインジェクション対策）
- このプラグインのメールは常に `text/plain` で送る。他プラグインが `wp_mail_content_type` で HTML メールを強制していても、このメール1通の間だけ `text/plain` に戻す（入力された HTML や偽のリンクが解釈されないように）
- 宛先・件名・本文・ヘッダーは、送信直前にフィルター `otoiawase_mail` で書き換えられる（「拡張・カスタマイズ」）

#### 送信の成否は管理者メールの結果で決まる

- 管理者メールが有効なのに宛先が空 → 失敗（問い合わせがどこにも届かないため）
- 管理者メールが失敗 → 自動返信は送らない
- 自動返信だけ失敗 → 成功扱い（失敗表示で再送されると問い合わせが重複するため）

#### SMTP（フォームごと、管理者のみ）

ホスト、ポート（空なら587）、暗号化（なし / SSL / TLS）、ユーザー名、パスワード。ユーザー名があれば SMTP 認証を行う。設定は `phpmailer_init` でそのフォームのメール送信1回分にだけ適用し、送信後は PHPMailer の接続先・認証情報を初期値に戻す（`wp_mail()` は PHPMailer を使い回すため、後に送られる他のメールに引き継がせない）。オフの場合はサーバー標準の `wp_mail()` で送る。

- 保存済みのパスワードは画面に出さない（ページのソースから読まれないように）。パスワード欄を空欄のまま保存すると今のパスワードを使い続け、ユーザー名を空にするとパスワードも削除する
- パスワードは `sanitize_text_field` を通さず保存する（空白の連続や `%xx`・`<` が書き換わり認証できなくなるため）。`update_post_meta()` は内部で unslash するため、`wp_slash()` してから渡す

### スパム対策

**ハニーポット**（フォームごと）: 画面に見えない入力欄 `otoiawase_website` を出力し、値が入っていれば 403 で拒否する。無効のフォームでは判定しない。

**CAPTCHA**（キーはサイト全体、使うかどうかはフォームごと）

| | Cloudflare Turnstile | Google reCAPTCHA v3 |
| --- | --- | --- |
| 表示 | 送信ボタン群の直前にウィジェット | 画面右下のバッジのみ |
| トークン | ウィジェットが発行。送信に失敗したらリセットする | 送信の直前に取得（action `submit`） |
| サーバーでの判定 | `success` | `success`、action が `submit`、スコアがしきい値（初期値0.5）以上 |

- サービスかキーが未設定の場合は、フォーム側でオンにしていても使わない
- 外部スクリプトは CAPTCHA を使うフォームを描画するページでだけ読み込む
- 検証 API に接続できない場合は失敗扱い
- トークンは1回しか検証できないため、/confirm では検証せず、/submit の入力チェック通過後に検証する

**Akismet**（フォームごと）: フォームブロックの `akismet` がオンで、Akismet プラグインが有効かつ API キーが設定されている場合に、`Akismet::http_post()` で `comment-check` を呼ぶ。API キーは Akismet プラグイン側の設定を使う。

| 送る項目 | 値 |
| --- | --- |
| `comment_type` | `contact-form` |
| `comment_author_email` | 値がメールアドレスになっている最初の項目 |
| `comment_content` | それ以外の項目の値を改行でつないだもの |
| `user_ip` / `user_agent` / `referrer` / `permalink` | 送信者の IP・ユーザーエージェント・リファラー（REST で送るため、フォームを置いたページはリファラーから取る） |
| `blog` / `blog_lang` / `blog_charset` | サイトの URL・言語・文字コード |
| `is_test` | `AKISMET_TEST_MODE` が定義されているときだけ `true`（Akismet プラグイン本体と同じ） |

- Cookie は送らない（送信者の認証情報を含みうるため）
- スパム判定なら 403。Akismet に接続できない・応答が不正な場合はスパムとみなさず通す（CAPTCHA と違い補助的な判定のため、Akismet の障害で正規の問い合わせまで送れなくならないように）
- CAPTCHA と同じく /submit のときだけ判定する

送信回数の制限（IP ごとの制限など）はしない。CDN の後ろなどで利用者が同じ IP に見えると正規の送信まで止めてしまうため。自動での大量送信は CAPTCHA（トークンは送信ごとに取り直しが必要）で防ぐ方針で、どの対策を有効にするかはサイトの構築者が決める。

### お問い合わせデータ

フォームブロックの「お問い合わせ内容を保存する」（`is_savepost`）をオンにしたフォームだけ、送信内容を投稿タイプ `otoiawase_entry` として保存する。管理者メールの送信に失敗した場合も保存する（メールが届かなかった問い合わせを管理画面で確認できるように）。

#### 保存する内容

- フォームの並び順で、各項目の name・送信時点のラベル・値（あとでフォームを編集しても、保存済みの表示が変わらないように）
- 対象は単行入力・複数入力・プルダウン・ラジオ・チェックボックス・ファイル添付（ファイル名）・非表示フィールド・カスタムフィールドの値。確認用（`match_field`）の欄、プライバシー同意、非表示にしたブロックは保存しない
- 値は `sanitize_text_field`（複数入力・カスタムフィールドの値は改行を残すため `sanitize_textarea_field`）を通す。複数選択の項目は配列のまま
- 状態は「非公開」（`private`）。投稿タイプ自体も非公開だが、全投稿タイプを対象にする他プラグイン（検索・サイトマップなど）から公開済みとして扱われないように。以前の版で保存した公開済み（`publish`）のデータも、一覧・CSV・個人データの対象に含める

#### 一覧（フォーム > お問い合わせデータ）

- 列: フォーム（送信時点のフォーム名）、内容（入力のある先頭2項目、60文字まで）、メール送信（OK / 失敗）、受信日時（並べ替え可）
- 絞り込み: フォーム（プルダウン）、月、検索。検索は `post_content` に入れた「【ラベル】値」のテキストを対象にする
- 管理画面から新規作成・編集はできない（`create_posts` は `do_not_allow`、クイック編集・一括編集なし）。行の操作は「詳細」と「ゴミ箱へ移動」
- 詳細画面: 「お問い合わせ内容」（項目と値の表）と「受信情報」（受信日時、フォームへのリンク、メール送信の結果、ゴミ箱へ移動）。ファイル添付はファイル名とサイズを出し、ファイル名からダウンロードできる（下記「添付ファイル」）

#### 添付ファイル

- 送信ごとに `wp-content/uploads/otoiawase-andspace/{推測できない32文字}/` に保存し、お問い合わせデータのメタ `otoiawase_entry_files` に記録する
- `otoiawase-andspace/` には `.htaccess`（Apache で直接のアクセスを拒否）と `index.php` を置く。`.htaccess` が効かないサーバー（nginx など）でも URL を推測して開けないよう、フォルダ名をランダムにしている。nginx では `location ^~ /wp-content/uploads/otoiawase-andspace/ { deny all; }` も設定するとよい
- ダウンロードは `admin-post.php?action=otoiawase_download_entry_file`（nonce と `manage_options` を確認）。送信者が用意したファイルを管理画面のドメインで開かせないよう、ブラウザで表示せず必ずダウンロードさせる（`Content-Type: application/octet-stream`・`X-Content-Type-Options: nosniff`）。日本語のファイル名は CSV と同じく `filename*` で渡す
- お問い合わせデータを完全に削除すると（ゴミ箱を空にする・個人データの消去）、添付ファイルも削除する。ゴミ箱に移しただけでは消えない

#### CSV ダウンロード

一覧の「絞り込み」ボタンの横に出す。

- 「絞り込み」で適用済みの条件（フォーム・月・検索）で出力する。ゴミ箱のデータは含まない
- 列: 受信日時、フォーム、メール送信、各項目。複数のフォームをまとめて出力する場合も、項目は name で同じ列にまとめ、見出しには新しい送信のラベルを使う
- 並び順は一覧と同じ新しい順。UTF-8（BOM 付き。Excel で文字化けしないように）。複数選択の値は「、」でつなぐ
- `= + - @`・タブ・CR（`\r`）と全角の `＝＋－＠` で始まる値は、先頭に `'` を付ける（送信者の入力が Excel で数式として実行されないように）。保存時に `&lt;` になった `<` は元に戻す
- ファイル名: `フォーム名_20261013-181509.csv`（フォームで絞り込んでいない場合・フォーム名が空の場合は `お問い合わせデータ_…`）。日本語名は `filename*`（RFC 5987）で送り、`filename` には英数字だけの `otoiawase-entries-form{ID}-….csv` を入れる
- 出力は `admin-post.php?action=otoiawase_export_entries`（nonce と `manage_options` を確認）

### 個人データ・アンインストール

#### 個人データのエクスポート・消去

ツール > 個人データのエクスポート / 個人データの消去 で扱えるようにする。

- どれかの項目の値がメールアドレスと完全に一致する（大文字・小文字は区別しない）お問い合わせデータを対象にする。メール形式でない入力欄に入っていても対象。ゴミ箱のデータも含む
- 候補は `post_content` の検索で絞り、項目の値で完全一致を確かめる（部分一致の別アドレスは対象外）
- エクスポート: フォーム名・受信日時と各項目。50件ずつ処理する
- 消去: お問い合わせデータは内容全体がその人の個人データのため、匿名化せずデータごと削除する（添付ファイルも削除する）

「設定 > プライバシー」のポリシーガイドに、保存する内容・添付ファイルの扱いと外部サービス（CAPTCHA・Akismet）についての例文を登録する。

#### アンインストール

プラグインを「削除」したときだけ、[uninstall.php](uninstall.php) でフォーム（全状態）・お問い合わせデータ・それらの投稿メタ（SMTP のパスワードを含む）・添付ファイル（`wp-content/uploads/otoiawase-andspace/` ごと）・オプション `otoiawase_captcha` を削除する。マルチサイトでは全サイト分を削除する。無効化ではデータは残る。

### データの保存先

#### 投稿メタ（フォーム投稿ごと）

| キー | 内容 |
| --- | --- |
| `otoiawase_recipient_email` | 管理者メールの宛先（カンマ区切り） |
| `otoiawase_mail_{admin\|autoreply}_enabled` | 送信するか（`'1'` / `''`。未保存なら初期状態に従う） |
| `otoiawase_mail_{admin\|autoreply}_from_name` | 送信元名 |
| `otoiawase_mail_{admin\|autoreply}_from_email` | 送信元アドレス |
| `otoiawase_mail_{admin\|autoreply}_subject` | 件名 |
| `otoiawase_mail_{admin\|autoreply}_body` | 本文 |
| `otoiawase_mail_admin_reply_to_field` | 管理者メールの Reply-To にするフィールドの name |
| `otoiawase_mail_autoreply_target_field` | 自動返信の宛先にするフィールドの name |
| `otoiawase_smtp_enabled` | SMTP を使うか（`'1'` / `''`） |
| `otoiawase_smtp_host` / `_port` / `_encryption` / `_username` / `_password` | SMTP の接続情報 |

#### お問い合わせデータ（投稿タイプ `otoiawase_entry`）

| 項目 | 内容 |
| --- | --- |
| `post_parent` | フォーム投稿の ID |
| `post_title` | 送信時点のフォーム名 |
| `post_content` | 「【ラベル】値」を並べたテキスト。一覧の検索と個人データの検索に使う（表示には使わない） |
| `post_status` | `private`（以前の版で保存したものは `publish`） |
| メタ `otoiawase_entry_fields` | `[['name' => …, 'label' => …, 'value' => 文字列または配列], ...]` |
| メタ `otoiawase_entry_mail_sent` | 送信が成功扱いになったか（`'1'` / `''`） |
| メタ `otoiawase_entry_files` | 保存した添付ファイル `[name => [['name' => ファイル名, 'file' => otoiawase/ からの相対パス, 'size' => バイト数], ...]]`。添付ファイルがある場合のみ |

**オプション** `otoiawase_captcha`: `provider`（`turnstile` / `recaptcha` / `''`）、`site_key`、`secret_key`、`recaptcha_threshold`（0〜1）

フォームの設定（確認画面・完了ページ・ハニーポット・CAPTCHA・Akismet・保存）とフィールドの定義は、フォーム投稿の本文にブロックの属性として保存される。

### 拡張・カスタマイズ

案件ごとのカスタマイズは、プラグイン本体を書き換えずに、テーマの `functions.php` か専用の小さなプラグインからフックで行う。

#### フック一覧

| 種類 | フック | 実行される場所 | 主な用途 |
| --- | --- | --- | --- |
| フィルター | `otoiawase_mail` | メール1通ごと、送信の直前 | 選択内容による送信先の振り分け、CC・BCC の追加、件名・本文の変更 |
| アクション | `otoiawase_after_submit` | 送信処理の最後（メール送信・保存の後） | スプレッドシート・CRM などへの連携 |
| アクション | `otoiawase_submitted` | `otoiawase_after_submit` の直前 | 送信されたリクエストの値をそのまま使いたい場合（通常は `otoiawase_after_submit` を使う） |
| フィルター | `otoiawase_field_blocks` | 入力チェック・保存・「入力項目から本文を作成」で入力欄を探すとき | 独自の入力欄ブロックを入力欄として扱わせる |
| フィルター | `otoiawase_validate_field` | 入力チェック（/confirm と /submit の両方） | 独自の入力欄ブロックの入力チェック |
| フィルター | `otoiawase_custom_field_value` | カスタムフィールドの値ブロックの値を出すとき（フォームの表示時と送信時） | ACF の返り値のフォーマットでは変えられない値の変換（真偽値を「はい」「いいえ」にするなど） |
| フィルター | `otoiawase_file_type_groups` | ファイル添付で選べるファイルの種類を出すとき（エディタ・表示・入力チェック） | まれにしか受け付けない形式（Jw_cad・ai・eps など）を足す、ZIP を選べなくする |
| JS イベント | `otoiawase:confirm` / `otoiawase:submitted` / `otoiawase:error` | フロントで確認画面への切り替え・送信完了・エラー表示のとき | GA4・GTM・広告のコンバージョン計測 |

`otoiawase_mail`・`otoiawase_after_submit`・`otoiawase_submitted` は、/submit で入力チェック・CAPTCHA・Akismet をすべて通った送信に対してだけ実行される（/confirm では実行されない）。

#### フィルター `otoiawase_mail`

```php
apply_filters('otoiawase_mail', $mail, $form_id, $profile, $submitted);
```

| 引数 | 内容 |
| --- | --- |
| `$mail` | `['to' => string[], 'subject' => string, 'body' => string, 'headers' => string[], 'attachments' => string[]]`。`headers` には `From:` と、設定していれば `Reply-To:` が入っている。`attachments` は添付するファイルのパス（管理者メールではファイル添付のファイル、自動返信では空） |
| `$form_id` | フォーム投稿の ID |
| `$profile` | `'admin'`（管理者メール）または `'autoreply'`（自動返信メール） |
| `$submitted` | 送信値（name => 値。複数選択の項目は配列）。入力チェック済みで、hidden はフォームに設定した値に、カスタムフィールドの値はフォームを置いた投稿から取り直した値に、ファイル添付はファイル名に置き換え済み。サニタイズはしていない |

- 有効になっているメールに対してだけ、管理者メール → 自動返信メールの順に呼ばれる。管理者メールが失敗すると自動返信は送らないため、2回目は呼ばれない
- 宛先が空かどうかはフィルターの後で判定する。設定画面の送信先を空欄にして、フィルターだけで宛先を決めてもよい。フィルターの結果も空なら、管理者メールは送信失敗（500）、自動返信は送らない
- このプラグインのメールは常に `text/plain` で送る（入力値の HTML が解釈されないように）。HTML メールにはできない
- 宛先は、セレクト・ラジオ・チェックボックスの値から割り当てる。これらは許可した選択肢の値しか通らない。テキスト入力の値をそのまま宛先にすると、誰宛てにも送れてしまう

```php
// 「お問い合わせ種別」で管理者メールの送信先を振り分ける
add_filter('otoiawase_mail', function ($mail, $form_id, $profile, $submitted) {
    if ($profile !== 'admin') {
        return $mail;
    }
    $recipients = [
        'recruit' => ['recruit@example.com'],
        'press'   => ['pr@example.com'],
    ];
    $type = $submitted['inquiry-type'] ?? '';
    if (isset($recipients[$type])) {
        $mail['to'] = $recipients[$type];
    }
    return $mail;
}, 10, 4);
```

#### アクション `otoiawase_after_submit`

```php
do_action('otoiawase_after_submit', $form_id, $fields, $context);
```

| 引数 | 内容 |
| --- | --- |
| `$form_id` | フォーム投稿の ID |
| `$fields` | `[['name' => 'your-name', 'label' => 'お名前', 'value' => '山田'], ...]`。フォームでの並び順。複数選択の項目の `value` は配列 |
| `$context` | `['mail_sent' => bool, 'entry_id' => int]`。`mail_sent` は送信が成功扱いになったか（管理者メールを送れた、または管理者メールが無効のフォーム）。`entry_id` は保存したお問い合わせデータの ID（保存しないフォームでは `0`） |

- 管理者メールの送信に失敗した場合も実行される（`mail_sent` が `false`。送信者には 500 のエラーが返る）。メールが届かなかったときの保険にも使える
- `$fields` はお問い合わせデータとして保存する内容と同じもの:
  - 非表示（WP 本体の「非表示」）にしたブロックと、確認用（`match_field`）の欄は含まない。プライバシー同意も含まない
  - 値はサニタイズ済み（`sanitize_text_field` / 複数入力は `sanitize_textarea_field`）。タグは除かれ、単独の `<` は `&lt;` になる
- 処理が終わるまで送信者に応答が返らない。外部 API の呼び出しは、`wp_schedule_single_event()` で後回しにする
  - WordPress は、同じフック名・同じ引数の予約が10分以内に重なると後のものを捨てる。同じ内容の問い合わせが続いても取りこぼさないよう、引数に一意な値を入れる
  - 予約したイベントは WP-Cron で動くため、次のページアクセスまで実行されない
- コールバックで例外や Fatal error が起きると、メールは送信済みなのに送信者には失敗と表示され、再送で問い合わせが重複する。後回しにしておけば、この影響も受けない

```php
// Google スプレッドシート（GAS のウェブアプリ）へ送る
add_action('otoiawase_after_submit', function ($form_id, $fields, $context) {
    wp_schedule_single_event(time(), 'my_send_to_sheet', [$form_id, $fields, wp_generate_uuid4()]);
}, 10, 3);

add_action('my_send_to_sheet', function ($form_id, $fields) {
    wp_remote_post('https://script.google.com/macros/s/デプロイID/exec', [
        'headers' => ['Content-Type' => 'application/json'],
        'body'    => wp_json_encode([
            'form_id' => $form_id,
            'values'  => array_column($fields, 'value', 'label'),
        ]),
    ]);
}, 10, 2);
```

#### アクション `otoiawase_submitted`

```php
do_action('otoiawase_submitted', $form_id, $params, $mail_sent);
```

- `$params` は送信されたリクエストの値をそのまま渡す。`otoiawase_nonce`・`otoiawase_form_id`・CAPTCHA のトークン・ハニーポットの値も入る
- フォームに無い name で送られた値も入る。この値は入力チェックされていないため、使う場合は自分で検証する
- 実行のタイミングは `otoiawase_after_submit` と同じ（メール失敗時も実行される）。項目名（ラベル）や保存データの ID が必要なら `otoiawase_after_submit` を使う

#### 独自の入力欄ブロック（`otoiawase_field_blocks` / `otoiawase_validate_field`）

日付欄・住所欄など、本体に無い入力欄を自作のブロックで追加する場合の決まり。

- **エディタ**: ブロックの block.json に `"parent": ["otoiawase/form"]` を書く。フォームブロックの許可リスト（edit.js の `ALLOWED_BLOCKS`）に無くても、子ブロックが親を指定していれば挿入できる
- **属性**: `name`（NAME属性）と `label`（項目名）を持つ。必須にできる欄は `required`（boolean）も持つ
- **HTML**: 行全体を `.myform_block_row`、ラベルを `.field-label`、入力部分を `.myform_custom_wrap` で囲む。確認画面では `.myform_custom_wrap` が隠れ、中の入力要素（`type="hidden"` 以外）の値が並んで表示される。セレクトは選択肢の表示名、チェックボックス・ラジオはチェックしたものの値
- **登録**: `otoiawase_field_blocks` フィルターでブロック名を足す。足すと次の対象になる
  - 入力チェック（必須・文字数の上限・値の形。下記のフィルターで追加のチェック）
  - お問い合わせデータの保存・CSV・`otoiawase_after_submit` の `$fields`（改行を残して `sanitize_textarea_field` でサニタイズ）
  - 「入力項目から本文を作成」
- メールの `{{name}}` は送信値をそのまま使うため、登録しなくても値は入る（ただし入力チェックされない値になる）

```php
apply_filters('otoiawase_field_blocks', $block_names);
apply_filters('otoiawase_validate_field', $error, $value, $block_name, $attrs, $submitted);
```

| 引数 | 内容 |
| --- | --- |
| `$block_names` | 入力欄として扱うブロック名の配列。本体の `field-*` が入っている |
| `$error` | エラー文。エラーが無ければ `null` のまま返す。文字列を返すとその欄のエラーになる |
| `$value` | 送信値（`name[]` で送る欄は配列）。前後の空白は除いていない |
| `$block_name` / `$attrs` | ブロック名と属性。属性は block.json の初期値を反映済み |
| `$submitted` | 送信値すべて（他の欄と比べる場合に使う） |

- `otoiawase_validate_field` は、値の形・文字数の上限・必須のチェックを通った欄だけで呼ばれる。未入力でも呼ばれるため、形式のチェックは値が空でないときだけ行う
- 本体の入力欄ブロックでは呼ばれない
- 非表示（WP 本体の「非表示」）にしたブロックはどちらの対象にもならない

```php
// 日付欄ブロック（my-theme/date）を入力欄として扱い、日付の形式をチェックする
add_filter('otoiawase_field_blocks', function ($block_names) {
    $block_names[] = 'my-theme/date';
    return $block_names;
});

add_filter('otoiawase_validate_field', function ($error, $value, $block_name) {
    if ($block_name !== 'my-theme/date' || !is_string($value) || trim($value) === '') {
        return $error;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value))) {
        return '日付を選択してください';
    }
    return $error;
}, 10, 3);
```

#### フィルター `otoiawase_custom_field_value`

```php
apply_filters('otoiawase_custom_field_value', $value, $post_id, $meta_key, $attrs);
```

| 引数 | 内容 |
| --- | --- |
| `$value` | 値（文字列）。ACF が有効なら返り値のフォーマットを反映した値、無ければ保存値。値の並びは「、」でつないだもの（扱いは上記「カスタムフィールドの値」） |
| `$post_id` | フォームを置いた投稿の ID |
| `$meta_key` | カスタムフィールドの名前 |
| `$attrs` | ブロックの属性（`postType`・`metaKey`・`name`・`label` など） |

- フォームの表示時（画面に出す値）と送信時（メール・お問い合わせデータに入る値）の両方で呼ばれる。両方で同じ値になるよう、送信者や時刻によって変わる値は返さない
- 投稿が選んだ投稿タイプの公開中の投稿でない場合は呼ばれない（値は空）
- 文字列・数値以外を返すと空になる

選択肢のラベル・ファイルの URL などは、ACF の返り値のフォーマットで変えられるため、フィルターは不要。

```php
// ACF の真偽値（true_false）は「1」か空になるため、「はい」「いいえ」にする
add_filter('otoiawase_custom_field_value', function ($value, $post_id, $meta_key) {
    if ($meta_key !== 'has_parking') {
        return $value;
    }
    return $value === '1' ? 'はい' : 'いいえ';
}, 10, 3);
```

#### フィルター `otoiawase_file_type_groups`

ファイル添付で選べるファイルの種類を足す・外す。足した種類はブロックの設定にチェックボックスとして出て、フォームごとにオンにできる。

```php
apply_filters('otoiawase_file_type_groups', $groups);
```

| 引数 | 内容 |
| --- | --- |
| `$groups` | `[種類のキー => ['label' => 表示名, 'mimes' => [拡張子 => MIMEタイプ]]]`。キーはブロックの属性 `file_types` に入る。拡張子は `\|` 区切りで複数書ける。MIME タイプは、形式によってサーバーの判定が分かれる場合は配列で複数書ける |

```php
add_filter('otoiawase_file_type_groups', function ($groups) {
    // Jw_cad の図面。中身から形式が分からないバイナリは application/octet-stream と判定される
    $groups['jwcad'] = [
        'label' => 'Jw_cad',
        'mimes' => ['jww|jwd' => 'application/octet-stream'],
    ];
    // 今の .ai は中身が PDF 形式、古い .ai は PostScript 形式。EPS はプレビュー画像付きだと image/x-eps と判定される
    $groups['design'] = [
        'label' => 'デザインデータ',
        'mimes' => [
            'ai'  => ['application/pdf', 'application/postscript'],
            'eps' => ['application/postscript', 'image/x-eps'],
        ],
    ];
    // サイト全体で ZIP を選べなくする
    unset($groups['zip']);
    return $groups;
});
```

- MIME タイプは、サーバーがファイルの中身から判定するもの（PHP の finfo）に合わせる。拡張子と中身の両方が合わないと通らない。各拡張子の1つめの MIME タイプで判定し、通らなければ同じ拡張子の他の MIME タイプで判定し直す
- 判定の結果はサーバーのライブラリ（libmagic）の版で変わることがある。足した形式は、その案件のサーバーで実際のファイルを使って確かめる
- `application/octet-stream` の種類でも、中身から別の形式と分かるファイルは弾く（`.jwd` にした exe・HTML・PHP・テキストは通らない）。ZIP は中身を判定できないため通る
- 足した形式が WP 本体の許可リストに無くても、このプラグインの判定の間だけ許可する（`upload_mimes` に一時的に足す）。メディアライブラリにアップロードできる形式は変わらない
- 次の拡張子は、フィルターで足しても外す（`OTOIAWASE_FILE_BLOCKED_EXTENSIONS`）。外した結果、拡張子が1つも残らない種類は出さない。拡張子は小文字にし、英数字以外を含むものも外す
  - サーバーで実行されうるもの（php・phtml・phar・cgi・pl・py・sh・asp・jsp・.htaccess など）
  - 開くとスクリプトが動きうるもの（html・htm・svg・js など）
  - 開いた人の PC で実行されるもの（exe・bat・cmd・scr・msi・vbs・ps1・hta・lnk・jar・iso など）。Gmail などはこれらが添付されたメールの受け取りを拒否するため、管理者メールも届かなくなる
- フィルターで外した種類がブロックの属性に残っている場合は無視する（選んだ種類が1つも残らなければ、初期値の画像・PDF にする）

#### JS イベント（`otoiawase:confirm` / `otoiawase:submitted` / `otoiawase:error`）

フロントのフォーム要素（`.myform-form`）から出す `CustomEvent`。完了ページを使わないフォームは URL が変わらないため、送信完了を計測するにはこれを使う。`bubbles: true` のため `document` で受け取れる。

| イベント | 出るタイミング | `detail` |
| --- | --- | --- |
| `otoiawase:confirm` | 確認画面に切り替わったとき（確認画面を作らないフォームでは出ない） | `formId` |
| `otoiawase:submitted` | 送信が完了したとき。完了メッセージへの置き換え・完了ページへの移動の直前 | `formId`、`redirect`（完了ページの URL。未設定なら `null`） |
| `otoiawase:error` | 入力エラー・送信の失敗でエラーを表示したとき | `formId`、`step`（`'confirm'` / `'submit'`）、`fields`（エラーになった欄の name の配列。フォーム全体のエラーは `'_form'`） |

- `formId` はフォーム投稿の ID。同じページに複数のフォームがあっても区別できる
- `detail` には入力値もエラー文も入れない（エラー文にはファイル名などが入りうるため）。計測ツールに個人情報を送らないように
- 完了ページを設定したフォームは、イベントの直後にページが移る。移動で計測の送信が切れることがあるため、完了ページの表示で計測するほうが確実

```js
// 送信完了を GTM に知らせる
document.addEventListener('otoiawase:submitted', (e) => {
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({ event: 'otoiawase_submitted', form_id: e.detail.formId });
});
```

#### 見た目

フォームの外側の `.myform_size_container` と `.myform-form` に定義した CSS カスタムプロパティ `--myform-*` で調整する（最大幅 `--myform-max-width`、ラベル幅 `--myform-label-width`、色、ボタンのサイズなど）。一覧は [src/block/form/style.scss](src/block/form/style.scss)。最大幅を変える場合は `.myform_size_container` で上書きする。

ボタンの文字色は `contrast-color()` で背景色から自動で決める。未対応のブラウザでは `--myform-confirm-text-color` / `--myform-submit-text-color` / `--myform-back-text-color` を使う。

主なクラス:

| クラス | 用途 |
| --- | --- |
| `.myform_block_row` | 各フィールドの行 |
| `.myform_custom_wrap` | 独自の入力欄ブロックの入力部分（確認画面で隠れる） |
| `.myform_inputfile_wrap` / `.myform_file_note` | ファイル添付の入力部分（確認画面で隠れる）と案内文 |
| `.myform_inputfile_wrap.is-dragover` | ファイルをドラッグして添付の欄の上にある間（背景色は `--myform-file-dragover-background-color`、枠線は `--myform-field-focus-outline`） |
| `.myform_getfield_wrap` / `.myform_getfield_value` | カスタムフィールドの値の表示部分（確認画面で隠れる）と値 |
| `.field-label` / `.status.required` / `.status.optional` | ラベルと「必須」「任意」 |
| `.error_message` | エラーメッセージ |
| `.myform-form.is-confirm-step` | 確認画面の表示中 |
| `.myform_confirm_value` | 確認画面の入力値 |
| `.myform_confirm_message` | 確認画面の先頭の案内文 |
| `.myform_privacy_hint` | 同意するまで表示する案内文 |
| `.myform_complete_message` | 完了メッセージ |

### 制約・注意点

- フォームには nonce が含まれ、12〜24時間で失効する。ページキャッシュがそれより古いと送信が 403 になるため、フォームのあるページはキャッシュから除外する
- プライバシー同意はブラウザ側でボタンを無効にするだけで、サーバー側では確認しない
- SMTP のパスワードは投稿メタにそのまま（暗号化せず）保存される。画面には出さない
- 送信内容をデータベースに保存するのは「お問い合わせ内容を保存する」をオンにしたフォームだけ。外部サービスへの連携は `otoiawase_after_submit` で行う
- カスタムフィールドの値はページの HTML に出力される（「フォームに値を表示する」がオフでも hidden で入る）。来訪者に見せたくない値のカスタムフィールドは選ばない
- 画面幅ごとの非表示（WP 7.0）で必須の欄を隠すと、その画面幅からは送信できなくなる（欄は出力され、入力チェックも行われるため）
- プラグイン本体に新しい種類の入力欄ブロックを追加する場合は、edit.js の `ALLOWED_BLOCKS`・`OTOIAWASE_BUILTIN_FIELD_BLOCKS`（block-helpers.php）・入力チェック（`Otoiawase_Validator::validate_block()`）・確認画面の値の取り出し（view.js の `getRowValue()`）に追加する。テーマや別プラグインで作るブロックは、上記「独自の入力欄ブロック」の決まりに従えば本体を変えなくてよい
- プラグインを削除すると、フォームとお問い合わせデータもすべて消える（無効化では消えない）
- ファイル添付のファイルは管理者メールに添付するため、メールサーバーの容量の上限（Gmail の受信は25MBなど。添付するとエンコードで約1.37倍になる）を超えると届かない。最大サイズ × 添付できる数が大きくなりすぎないようにする
- nginx の `client_max_body_size`（初期値1MB）が小さいと、ファイル付きの送信が 413 になる。最大ファイルサイズに合わせてサーバー側も設定する
- 添付されたファイルのウイルスチェックはしない。種類は拡張子と中身で確かめるが、PDF や Office ファイル自体が悪意のあるものの可能性はあるため、開く前にウイルス対策ソフトで確認する
