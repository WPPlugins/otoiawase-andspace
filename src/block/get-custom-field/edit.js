import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl, SelectControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __, sprintf } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, postType, metaKey, is_view_label } = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  // フォームの送信完了ページと同じく、公開表示できる投稿タイプ（添付ファイルを除く）を対象にする
  const postTypes = useSelect((select) => {
    const types = select(coreStore).getPostTypes({ per_page: -1 });
    return types ? types.filter((type) => type.viewable && type.slug !== 'attachment') : null;
  }, []);

  // 投稿タイプごとのカスタムフィールドの一覧はWP標準のREST APIに無いため、プラグインのAPIから取る
  const [metaKeys, setMetaKeys] = useState(null);
  useEffect(() => {
    if (!postType) {
      setMetaKeys([]);
      return;
    }
    let ignore = false; // 投稿タイプを続けて切り替えた時に、前の投稿タイプの結果で上書きしないように
    setMetaKeys(null);
    apiFetch({ path: addQueryArgs('/otoiawase/v1/meta-keys', { post_type: postType }) })
      .then((keys) => !ignore && setMetaKeys(keys))
      .catch(() => !ignore && setMetaKeys([]));
    return () => {
      ignore = true;
    };
  }, [postType]);

  // 選んだ後に該当する投稿が無くなっても設定が消えて見えないよう、一覧に無い選択中の値も選択肢に残す
  const keyOptions = metaKey && metaKeys && !metaKeys.includes(metaKey) ? [metaKey, ...metaKeys] : metaKeys || [];
  let emptyKeyLabel = __('Not set', 'otoiawase-andspace');
  if (!metaKeys) {
    emptyKeyLabel = __('Loading…', 'otoiawase-andspace');
  } else if (postType && !keyOptions.length) {
    emptyKeyLabel = __('No custom fields found', 'otoiawase-andspace');
  }

  const postTypeLabel = postTypes?.find((type) => type.slug === postType)?.labels.singular_name || postType;
  const previewText = metaKey
    ? sprintf(
      /* translators: 1: Custom field name, 2: Post type name. */
      __('Value of "%1$s" (%2$s)', 'otoiawase-andspace'),
      metaKey,
      postTypeLabel
    )
    : __('Select a post type and a custom field in the block settings.', 'otoiawase-andspace');

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Field Settings', 'otoiawase-andspace')}>
          <SelectControl
            label={__('Post type', 'otoiawase-andspace')}
            value={postType}
            onChange={(v) => setAttributes({ postType: v, metaKey: '' })}
          >
            <option value="">{postTypes ? __('Not set', 'otoiawase-andspace') : __('Loading…', 'otoiawase-andspace')}</option>
            {(postTypes || []).map((type) => (
              <option key={type.slug} value={type.slug}>{type.labels.singular_name}</option>
            ))}
          </SelectControl>

          <SelectControl
            label={__('Custom field', 'otoiawase-andspace')}
            help={__('The value is taken from the post the form is displayed on. Fields whose names start with "_" are not listed.', 'otoiawase-andspace')}
            value={metaKey}
            disabled={!postType}
            // name属性が未設定なら、カスタムフィールドの名前をそのまま使う（{{name}}で使える文字だけの場合）
            onChange={(v) => setAttributes(!name && /^[a-zA-Z0-9_-]+$/.test(v) ? { metaKey: v, name: v } : { metaKey: v })}
          >
            <option value="">{emptyKeyLabel}</option>
            {keyOptions.map((key) => (
              <option key={key} value={key}>{key}</option>
            ))}
          </SelectControl>

          <TextControl
            label={__('Label', 'otoiawase-andspace')}
            value={label}
            onChange={(v) => setAttributes({ label: v })}
          />

          <TextControl
            label={__('Name attribute (letters and numbers)', 'otoiawase-andspace')}
            value={name}
            onChange={(v) => setAttributes({ name: v })}
          />

          <ToggleControl
            label={__('Show the value in the form', 'otoiawase-andspace')}
            help={__('If off, the value is sent as a hidden field. If the post has no value, nothing is shown.', 'otoiawase-andspace')}
            checked={is_view_label}
            onChange={(v) => setAttributes({ is_view_label: v })}
          />
        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        {is_view_label && (
          <div className="field-label">
            <span>{label}</span>
          </div>
        )}
        <div className="myform_getfield_wrap">
          <span className="myform_getfield_placeholder">{previewText}</span>
        </div>
      </div>
    </>
  );
}
