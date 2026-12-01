import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, SelectControl, Placeholder, Disabled, ExternalLink } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import metadata from './block.json';

export default function Edit({ attributes, setAttributes }) {
  const { formId } = attributes;
  const blockProps = useBlockProps();

  // WP標準のRESTはフォームの一覧を編集者以上にしか返さないため（otoiawase_restrict_form_rest_access()）、
  // 投稿者・寄稿者も選べるよう、IDとタイトルだけを返すプラグインのAPIから取る
  const [forms, setForms] = useState(null);
  useEffect(() => {
    let ignore = false;
    apiFetch({ path: '/otoiawase/v1/forms' })
      .then((items) => !ignore && setForms(items))
      .catch(() => !ignore && setForms([]));
    return () => {
      ignore = true;
    };
  }, []);

  const selected = forms?.find((form) => form.id === formId);
  // 選んだフォームを下書きに戻した・削除した場合も、設定が消えて見えないよう選択肢に残す
  const isUnpublished = Boolean(formId && forms && !selected);

  const formSelect = (
    <SelectControl
      label={__('Form', 'otoiawase-andspace')}
      help={__('Only published forms are listed.', 'otoiawase-andspace')}
      value={formId ? String(formId) : ''}
      onChange={(v) => setAttributes({ formId: v ? Number(v) : undefined })}
    >
      <option value="">{forms ? __('Select a form', 'otoiawase-andspace') : __('Loading…', 'otoiawase-andspace')}</option>
      {isUnpublished && (
        <option value={String(formId)}>
          {sprintf(
            /* translators: %d: Form ID. */
            __('Unpublished form (ID: %d)', 'otoiawase-andspace'),
            formId
          )}
        </option>
      )}
      {(forms || []).map((form) => (
        <option key={form.id} value={String(form.id)}>
          {decodeEntities(form.title) || __('(no title)', 'otoiawase-andspace')}
        </option>
      ))}
    </SelectControl>
  );

  let instructions = __('Select the form to display.', 'otoiawase-andspace');
  if (isUnpublished) {
    instructions = __('The selected form is not published, so nothing is displayed. Publish the form or select another one.', 'otoiawase-andspace');
  } else if (forms && !forms.length) {
    instructions = __('There are no published forms. Create and publish a form under "Forms" first.', 'otoiawase-andspace');
  }

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Form Settings', 'otoiawase-andspace')}>
          {formSelect}
          {/* 編集画面のURLは、そのフォームを編集できるユーザーにだけ返ってくる */}
          {selected?.editUrl && (
            <ExternalLink href={selected.editUrl}>{__('Edit this form', 'otoiawase-andspace')}</ExternalLink>
          )}
        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        {!formId || isUnpublished ? (
          // アイコンは付けない（ブロックのアイコンはDashiconsで、エディタの本文のiframeにはそのフォントが読み込まれず空白になるため）
          <Placeholder label={__('Form Embed', 'otoiawase-andspace')} instructions={instructions}>
            {formSelect}
          </Placeholder>
        ) : (
          // 実際のフォームを表示して配置を確認できるようにする。エディタ上で入力・送信はさせない。
          // 配置・余白はこのブロック（blockProps）に付くため、プレビューにはフォームのIDだけを渡す（余白を変えるたびに取り直さないように）
          <Disabled>
            <ServerSideRender block={metadata.name} attributes={{ formId }} />
          </Disabled>
        )}
      </div>
    </>
  );
}
