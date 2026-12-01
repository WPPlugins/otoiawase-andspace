import { __, _x, sprintf } from '@wordpress/i18n';

function getRowLabel(row) {
  const labelEl = row.querySelector('.field-label');
  if (!labelEl) return '';
  const clone = labelEl.cloneNode(true);
  clone.querySelectorAll('.status').forEach((el) => el.remove());
  return clone.textContent.trim();
}

function getRowValue(row) {
  const fileInput = row.querySelector('.myform_inputfile_wrap input[type="file"]');
  if (fileInput) {
    return Array.from(fileInput.files)
      .map((file) => file.name)
      .join(_x(', ', 'separator between selected values', 'otoiawase-andspace'));
  }

  const textarea = row.querySelector('.myform_inputarea_wrap textarea');
  if (textarea) return textarea.value;

  const checkboxes = row.querySelectorAll('.myform_inputcheckbox_wrap input[type="checkbox"]');
  if (checkboxes.length) {
    const checked = Array.from(checkboxes).filter((el) => el.checked);
    if (!checked.length) return '';
    return checked
      .map((el) => el.closest('label')?.querySelector('.checkbox_itemname')?.textContent.trim() || el.value)
      .join(_x(', ', 'separator between selected values', 'otoiawase-andspace'));
  }

  const radios = row.querySelectorAll('.myform_inputradio_wrap input[type="radio"]');
  if (radios.length) {
    const checked = row.querySelector('.myform_inputradio_wrap input[type="radio"]:checked');
    return checked ? (checked.closest('label')?.querySelector('.radio_itemname')?.textContent.trim() || checked.value) : '';
  }


  // 値が空の「選択してください」と、送信されない選択不可の選択肢は未選択として扱う
  const select = row.querySelector('.myform_select_wrap select');
  if (select) {
    return Array.from(select.selectedOptions)
      .filter((option) => option.value !== '' && !option.disabled)
      .map((option) => option.label)
      .join(_x(', ', 'separator between selected values', 'otoiawase-andspace'));
  }

  const input = row.querySelector('.myform_inputtext_wrap input');
  if (input) return input.value;

  // カスタムフィールドの値（入力はできず、表示している値をそのまま送る）
  const fixedValue = row.querySelector('.myform_getfield_wrap input[type="hidden"]');
  if (fixedValue) return fixedValue.value;

  return getCustomRowValue(row);
}

// 独自の入力欄ブロックはHTMLの構造が決まっていないため、.myform_custom_wrap内の入力要素から送信される値を並べる
function getCustomRowValue(row) {
  const values = [];
  row.querySelectorAll('.myform_custom_wrap :is(input, select, textarea)').forEach((el) => {
    if (!el.name || el.disabled || ['hidden', 'button', 'submit', 'reset', 'image', 'file'].includes(el.type)) return;
    if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
    if (el.tagName === 'SELECT') {
      Array.from(el.selectedOptions)
        .filter((option) => option.value !== '' && !option.disabled)
        .forEach((option) => values.push(option.label));
      return;
    }
    if (el.value !== '') values.push(el.value);
  });
  return values.join(_x(', ', 'separator between selected values', 'otoiawase-andspace'));
}

function buildConfirmValues(form) {
  form.querySelectorAll('.myform_block_row').forEach((row) => {
    if (!getRowLabel(row)) return; // プライバシー同意やボタン行など、通常フィールド以外は対象外

    let valueEl = row.querySelector('.myform_confirm_value');
    if (!valueEl) {
      valueEl = document.createElement('div');
      valueEl.className = 'myform_confirm_value';
      row.appendChild(valueEl);
    }
    valueEl.textContent = getRowValue(row) || '';
  });
}

let uniqueIdCount = 0;
const uniqueId = (prefix) => `${prefix}-${++uniqueIdCount}`;

// 値が空の選択肢などCSSで非表示にしている要素はフォーカスできないため除く
const firstVisible = (elements) => Array.from(elements).find((el) => el.getClientRects().length > 0);

// 読み上げ用にフォーカスを移す。フォーカスによる瞬間的なスクロールは止め、なめらかにスクロールさせる
function moveFocus(el, block = 'center') {
  el.focus({ preventScroll: true });
  el.scrollIntoView({ behavior: 'smooth', block });
}

// 案内文と紐付いている入力欄（ファイル添付の対応形式など。data-describedby）は、エラー文を消したら案内文との紐付けに戻す
function clearErrors(form) {
  form.querySelectorAll('.error_message').forEach((el) => el.remove());
  form.querySelectorAll('[aria-invalid]').forEach((el) => {
    el.removeAttribute('aria-invalid');
    if (el.dataset.describedby) {
      el.setAttribute('aria-describedby', el.dataset.describedby);
    } else {
      el.removeAttribute('aria-describedby');
    }
  });
}

// エラー文は表示するだけでは読み上げられないため、aria-describedbyで入力欄と紐付け、最初のエラーにフォーカスを移す
function showErrors(form, errors) {
  clearErrors(form);
  let formErrorEl = null;
  Object.entries(errors || {}).forEach(([key, message]) => {
    const errorEl = document.createElement('p');
    errorEl.className = 'error_message';
    errorEl.id = uniqueId('otoiawase-error');
    errorEl.textContent = message;

    // チェックボックス・複数選択のプルダウンは name="key[]" で出力している。
    // ファイル添付のドロップ欄の中に出すとinputが重なってクリックできないため、欄の外（.myform_inputfile_wrap）に出す
    const controls = form.querySelectorAll(`[name="${key}"], [name="${key}[]"]`);
    const container = controls.length ? controls[0].closest('div:not(.myform_upload_area)') : null;
    if (container) {
      container.appendChild(errorEl);
      controls.forEach((control) => {
        control.setAttribute('aria-invalid', 'true');
        control.setAttribute('aria-describedby', [errorEl.id, control.dataset.describedby].filter(Boolean).join(' '));
      });
    } else {
      // _form などフィールドに対応しないエラーキーの場合はフォーム先頭に表示する
      errorEl.tabIndex = -1;
      form.prepend(errorEl);
      formErrorEl = errorEl;
    }
  });

  const focusTarget = formErrorEl || firstVisible(form.querySelectorAll('[aria-invalid="true"]'));
  if (focusTarget) {
    moveFocus(focusTarget);
  }
}

// 押した確認ボタンは非表示になりフォーカスが失われるため、確認画面の先頭の案内文にフォーカスを移して切り替わったことを伝える
function focusConfirmMessage(form) {
  let messageEl = form.querySelector('.myform_confirm_message');
  if (!messageEl) {
    messageEl = document.createElement('p');
    messageEl.className = 'myform_confirm_message';
    messageEl.textContent = __('Please review your entries below before sending.', 'otoiawase-andspace');
    messageEl.tabIndex = -1;
    form.prepend(messageEl);
  }
  moveFocus(messageEl, 'start');
}

// 押した戻るボタンは非表示になるため、入力画面の最初の入力欄にフォーカスを移す
function focusFirstField(form) {
  const field = firstVisible(form.querySelectorAll('.myform_block_row :is(input:not([type="hidden"]), textarea, select)'));
  if (field) {
    moveFocus(field, 'start');
  }
}

const SUBMIT_FAILED_MESSAGE = __('Your message could not be sent. Please try again later.', 'otoiawase-andspace');
const FILES_TOO_LARGE_MESSAGE = __('The attached files are too large.', 'otoiawase-andspace');

// 送信の合計がサーバーの上限を超えた場合、nginxなどはJSONではなくHTMLのエラー（413）を返すため、ステータスで判定する
async function readResponse(res) {
  if (res.status === 413) {
    return { success: false, errors: { _form: FILES_TOO_LARGE_MESSAGE } };
  }
  return res.json();
}

// 上限を超えるファイルは送ってもサーバーで受け取れず、大きいほど待たされるため、送る前に確かめる（種類などはサーバーで確かめる）
function getFileSizeErrors(form) {
  const errors = {};
  form.querySelectorAll('.myform_inputfile_wrap input[type="file"][data-max-size]').forEach((input) => {
    const tooLarge = Array.from(input.files).find((file) => file.size > Number(input.dataset.maxSize));
    if (tooLarge) {
      // 複数添付の欄は name="xxx[]" だが、エラーのキーはサーバーと同じく[]を除いたname
      /* translators: 1: File name. 2: Maximum file size, e.g. "5 MB". */
      errors[input.name.replace(/\[\]$/, '')] = sprintf(__('"%1$s" is larger than %2$s.', 'otoiawase-andspace'), tooLarge.name, input.dataset.maxSizeLabel);
    }
  });
  return Object.keys(errors).length ? errors : null;
}

// ファイルをドラッグして添付の欄の上にある間は、ドロップできることが分かるよう色を変える（.is-dragover）。
// ドロップされたファイルの受け取りはinput[type="file"]の標準の動作に任せる（inputは欄全体に重ねてあり、ファイルが選ばれてchangeが起きる）
function highlightFileDrop(form) {
  form.querySelectorAll('.myform_inputfile_wrap input[type="file"]').forEach((input) => {
    const area = input.closest('.myform_upload_area');
    input.addEventListener('dragenter', () => area.classList.add('is-dragover'));
    ['dragleave', 'drop'].forEach((type) => {
      input.addEventListener(type, () => area.classList.remove('is-dragover'));
    });
  });
}

// ブラウザで表示できる種類。それ以外（Wordなど）はポップアップで見せられず、新しいタブで開くと名前の無いファイルとしてダウンロードされるため、
// ファイル名を付けてダウンロードさせる
const PREVIEWABLE_FILE_TYPE = /^(image|video|audio)\/|^application\/pdf$|^text\/plain$/;

// ポップアップに入れる、ファイルの種類に合った表示用の要素を作る。PDF・テキストはブラウザの表示機能（iframe）で見せる
function createPreviewContent(file, url) {
  const type = file.type.split('/')[0];
  if (type === 'image') {
    const img = document.createElement('img');
    img.src = url;
    img.alt = file.name;
    return img;
  }
  if (type === 'video' || type === 'audio') {
    const media = document.createElement(type);
    media.src = url;
    media.controls = true;
    return media;
  }
  const frame = document.createElement('iframe');
  frame.src = url;
  frame.title = file.name;
  return frame;
}

// 選んだファイルを見せるポップアップを作り、開く関数を返す。添付の欄がいくつあってもフォームごとに1つだけ作り、中身を差し替えて使う。
// showModalで開くと背景を操作できなくなるため、別の欄のポップアップと重なることはない。
// フォームの中に置くと送信中に閉じるボタンまで押せなくなる（updateButtons）ため、フォームの外側（変数を定義している.myform_size_container）に置く
function createFilePreview(form) {
  const dialog = document.createElement('dialog');
  dialog.className = 'myform_file_preview';

  const title = document.createElement('p');
  title.className = 'myform_file_preview_title';
  title.id = uniqueId('otoiawase-file-preview-title');
  dialog.setAttribute('aria-labelledby', title.id);

  const closeButton = document.createElement('button');
  closeButton.type = 'button';
  closeButton.className = 'myform_file_preview_close';
  closeButton.textContent = __('Close', 'otoiawase-andspace');
  closeButton.addEventListener('click', () => dialog.close());

  const header = document.createElement('div');
  header.className = 'myform_file_preview_header';
  header.append(title, closeButton);

  const body = document.createElement('div');
  body.className = 'myform_file_preview_body';
  dialog.append(header, body);

  // 背景をクリックしても閉じる。中身で隙間なく埋めてあるため（style.scss）、dialog自体がクリックされるのは背景だけ。
  // 文字の選択や動画のシークで中から背景までドラッグした場合は閉じないよう、押し始めも背景だった時に限る
  let pressedBackdrop = false;
  dialog.addEventListener('pointerdown', (e) => {
    pressedBackdrop = e.target === dialog;
  });
  dialog.addEventListener('click', (e) => {
    if (pressedBackdrop && e.target === dialog) {
      dialog.close();
    }
  });
  // 閉じた後も動画・音声が流れ続けないよう中身を消す
  dialog.addEventListener('close', () => body.replaceChildren());

  form.after(dialog);

  return (file, url) => {
    title.textContent = file.name;
    body.replaceChildren(createPreviewContent(file, url));
    dialog.showModal();
  };
}

// 選んだファイルを添付の欄の下に一覧で出し、送る前に中身を確かめられるよう、ファイル名のリンクからポップアップで見られるようにする。
// ファイルはまだサーバーに送っていないため、見せるのはブラウザ内のファイルを指すURL（URL.createObjectURL）。
// リンク先にも同じURLを入れておき、Ctrl/⌘+クリックや中クリックでは新しいタブで開けるようにする
function showSelectedFiles(form) {
  let openPreview = null; // ポップアップは最初に開く時に作る
  form.querySelectorAll('.myform_inputfile_wrap input[type="file"]').forEach((input) => {
    const list = document.createElement('ul');
    list.className = 'myform_file_list';
    list.hidden = true;
    input.closest('.myform_upload_area').after(list);

    let urls = [];
    input.addEventListener('change', () => {
      // 選び直すと前のファイルは送られないため、そのURLは解放する
      urls.forEach((url) => URL.revokeObjectURL(url));
      urls = Array.from(input.files).map((file) => URL.createObjectURL(file));

      list.replaceChildren(
        ...Array.from(input.files).map((file, i) => {
          const link = document.createElement('a');
          link.href = urls[i];
          link.target = '_blank';
          link.rel = 'noopener';
          link.textContent = file.name;
          if (PREVIEWABLE_FILE_TYPE.test(file.type)) {
            link.setAttribute('aria-haspopup', 'dialog');
            link.addEventListener('click', (e) => {
              if (e.ctrlKey || e.metaKey || e.shiftKey) return;
              e.preventDefault();
              openPreview ??= createFilePreview(form);
              openPreview(file, link.href);
            });
          } else {
            link.download = file.name;
          }
          const item = document.createElement('li');
          item.appendChild(link);
          return item;
        })
      );
      list.hidden = !input.files.length;
    });
  });
}

// ファイル添付の欄から外れた所にファイルを落とすと、ブラウザがそのファイルを開いてページが移動し、入力中の内容が消えるため止める。
// 対象はファイルのドラッグだけで、テキストのドラッグとファイル添付の欄へのドロップ（標準の動作で受け取る）はそのまま。
// 他のプラグインのドロップエリアなど、先に受け取った要素がある（defaultPreventedの）場合も触らない
function preventFileDropOutsideField() {
  const shouldPrevent = (e) =>
    !e.defaultPrevented && e.dataTransfer?.types.includes('Files') && !e.target.closest?.('input[type="file"]');
  window.addEventListener('dragover', (e) => {
    if (shouldPrevent(e)) {
      e.preventDefault();
      e.dataTransfer.dropEffect = 'none'; // ドロップできないカーソルにする
    }
  });
  window.addEventListener('drop', (e) => {
    if (shouldPrevent(e)) {
      e.preventDefault();
    }
  });
}

// reCAPTCHA v3のトークンは2分で失効し1回しか検証できないため、送信の直前に取得する
// (スクリプトが広告ブロッカー等で読み込めなかった場合はgrecaptchaが無く、呼び出し側のcatchで送信失敗として扱う)
async function getRecaptchaToken(siteKey) {
  await new Promise((resolve) => grecaptcha.ready(resolve));
  return grecaptcha.execute(siteKey, { action: 'submit' });
}

// GA4・GTMなど外から送信の状況を受け取れるよう、otoiawase:confirm / submitted / error を出す。
// documentで受け取れるようbubblesにする。detailに入力値は入れない（計測ツールに個人情報を送らないため）
function emit(form, type, detail = {}) {
  form.dispatchEvent(
    new CustomEvent(`otoiawase:${type}`, {
      bubbles: true,
      detail: { formId: Number(form.elements.otoiawase_form_id?.value) || 0, ...detail },
    })
  );
}

// エラー文にはファイル名や独自ブロックの入力チェックが返した文が入りうるため、渡すのはエラーになった欄のnameだけにする
// （フォーム全体のエラーは'_form'）
function emitError(form, step, errors) {
  emit(form, 'error', { step, fields: Object.keys(errors) });
}

// 完了ページが未設定の場合は、フォームを完了メッセージに置き換える
function showComplete(form) {
  const messageEl = document.createElement('p');
  messageEl.className = 'myform_complete_message';
  messageEl.textContent = __('Your message has been sent. Thank you for contacting us.', 'otoiawase-andspace');
  messageEl.tabIndex = -1; // スクリーンリーダーに読ませるためフォーカスを移す
  form.replaceWith(messageEl);
  messageEl.focus();
}

if (document.querySelector('.myform-form .myform_inputfile_wrap input[type="file"]')) {
  preventFileDropOutsideField();
}

document.querySelectorAll('.myform-form').forEach((form) => {
  const confirmButton = form.querySelector('.myform_confirm_button');
  const backButton = form.querySelector('.myform_back_button');
  const submitButton = form.querySelector('.myform_submit_button');
  const privacyCheckbox = form.querySelector('.wp-block-otoiawase-privacy-check input[type="checkbox"]');
  let isSubmitting = false;

  // 押せないボタンはフォーカスできず理由が伝わらないため、同意するまでチェックボックスの下に案内を出す
  let privacyHint = null;
  if (privacyCheckbox) {
    privacyHint = document.createElement('p');
    privacyHint.className = 'myform_privacy_hint';
    privacyHint.id = uniqueId('otoiawase-privacy-hint');
    privacyHint.textContent = __('Check this box to enable sending.', 'otoiawase-andspace');
    privacyCheckbox.closest('.privacy_check_block').after(privacyHint);
  }

  // 二重送信でメールが重複しないよう、送信中はボタンを押せなくする。
  // プライバシーポリシーへの同意がチェックされるまでは、確認ボタン・送信ボタンを押せなくする
  const updateButtons = () => {
    const agreed = !privacyCheckbox || privacyCheckbox.checked;
    form.querySelectorAll('button').forEach((button) => {
      button.disabled = isSubmitting || (!agreed && (button === confirmButton || button === submitButton));
    });
    if (privacyHint) {
      privacyHint.hidden = agreed;
      // 非表示の要素もaria-describedbyで参照すると読み上げられるため、同意後は外す
      if (agreed) {
        privacyCheckbox.removeAttribute('aria-describedby');
      } else {
        privacyCheckbox.setAttribute('aria-describedby', privacyHint.id);
      }
    }
  };

  const setSubmitting = (value) => {
    isSubmitting = value;
    updateButtons();
  };

  privacyCheckbox?.addEventListener('change', updateButtons);
  updateButtons();
  highlightFileDrop(form);
  showSelectedFiles(form);

  // 添付ファイルがあると応答まで時間がかかるため、確認中もボタンを押せなくする
  const goToConfirmStep = async () => {
    const fileErrors = getFileSizeErrors(form);
    if (fileErrors) {
      showErrors(form, fileErrors);
      emitError(form, 'confirm', fileErrors);
      return;
    }

    setSubmitting(true);
    let data;
    try {
      const formData = new FormData(form);
      const res = await fetch(otoiawaseSettings.confirmUrl, {
        method: 'POST',
        body: formData,
        headers: { 'X-WP-Nonce': otoiawaseSettings.nonce },
      });
      data = await readResponse(res);
    } catch {
      // 通信エラーや、PHPエラーでJSONが返らなかった場合
      data = { success: false };
    }
    setSubmitting(false);

    if (data.success) {
      clearErrors(form);
      buildConfirmValues(form);
      form.classList.add('is-confirm-step');
      focusConfirmMessage(form);
      emit(form, 'confirm');
    } else {
      const errors = data.errors || { _form: SUBMIT_FAILED_MESSAGE };
      showErrors(form, errors);
      emitError(form, 'confirm', errors);
    }
  };

  if (confirmButton) {
    confirmButton.addEventListener('click', (e) => {
      e.preventDefault();
      goToConfirmStep();
    });
  }

  if (backButton) {
    backButton.addEventListener('click', (e) => {
      e.preventDefault();
      form.classList.remove('is-confirm-step');
      focusFirstField(form);
    });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    if (confirmButton && !form.classList.contains('is-confirm-step')) {
      goToConfirmStep();
      return;
    }

    const fileErrors = getFileSizeErrors(form);
    if (fileErrors) {
      showErrors(form, fileErrors);
      emitError(form, 'submit', fileErrors);
      return;
    }

    setSubmitting(true);
    let data;
    try {
      const formData = new FormData(form);
      if (form.dataset.captcha === 'recaptcha') {
        formData.set('g-recaptcha-response', await getRecaptchaToken(form.dataset.captchaSitekey));
      }
      const res = await fetch(otoiawaseSettings.submitUrl, {
        method: 'POST',
        body: formData,
        headers: { 'X-WP-Nonce': otoiawaseSettings.nonce },
      });
      data = await readResponse(res);
    } catch {
      // 通信エラーや、PHPエラーでJSONが返らなかった場合
      data = { success: false };
    }

    if (data.success) {
      // showComplete()でフォームがページから外れるとdocumentまで届かないため、置き換える・ページを移る前に出す
      emit(form, 'submitted', { redirect: data.redirect || null });
      if (data.redirect) {
        window.location.href = data.redirect;
      } else {
        showComplete(form);
      }
      return;
    }

    setSubmitting(false);
    // Turnstileのトークンはサーバーで1回検証すると使えなくなるため、再送信に備えて取り直す
    const turnstileEl = form.querySelector('.cf-turnstile');
    if (turnstileEl) {
      window.turnstile?.reset(turnstileEl);
    }
    // WPコア側のエラー(nonce切れ等)はerrorsを持たないため、汎用メッセージを出す
    const errors = data.errors || { _form: SUBMIT_FAILED_MESSAGE };
    // 確認画面では入力欄が隠れていてエラーが見えないため、入力エラーの場合は入力画面に戻す
    if (Object.keys(errors).some((key) => key !== '_form')) {
      form.classList.remove('is-confirm-step');
    }
    showErrors(form, errors);
    emitError(form, 'submit', errors);
  });
});
