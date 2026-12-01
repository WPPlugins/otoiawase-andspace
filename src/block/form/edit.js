import { InnerBlocks, useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl, SelectControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';

const ALLOWED_BLOCKS = [
  'otoiawase/field-text',
  'otoiawase/field-textarea',
  'otoiawase/field-select',
  'otoiawase/field-checkbox',
  'otoiawase/field-radio',
  'otoiawase/field-hidden',
  'otoiawase/field-file',
  'otoiawase/get-custom-field',
  'otoiawase/button-group',
  'otoiawase/privacy-check',
  'core/paragraph',
  'core/heading'
];

const TEMPLATE = [
  ['otoiawase/field-text', { label: __('Name', 'otoiawase-andspace'), name: 'your-name', required: true, autocomplete: 'name' }],
  ['otoiawase/field-text', { label: __('Email address', 'otoiawase-andspace'), name: 'your-email', required: true, fieldType: 'email', autocomplete: 'email' }],
  ['otoiawase/field-textarea', { label: __('Message', 'otoiawase-andspace'), name: 'your-message' }],
  ['otoiawase/privacy-check', {}],
  ['otoiawase/field-hidden', { name: '', value: '', lock: { move: true, remove: true } }],
  ['otoiawase/button-group', {}]
];

export default function Edit({ attributes, setAttributes }) {
  const { confirmMode, thanksPageId, honeypot, captcha, akismet, is_savepost } = attributes;
  const blockProps = useBlockProps({ className: 'myform-form alignfull' });
  // 公開表示できる投稿タイプ（添付ファイルを除く）ごとに公開済み投稿を取得する
  const groups = useSelect((select) => {
    const { getPostTypes, getEntityRecords } = select(coreStore);
    const postTypes = getPostTypes({ per_page: -1 });
    if (!postTypes) {
      return null;
    }
    const result = [];
    for (const postType of postTypes) {
      if (!postType.viewable || postType.slug === 'attachment') {
        continue;
      }
      const records = getEntityRecords('postType', postType.slug, { per_page: -1, status: 'publish' });
      if (!records) {
        return null;
      }
      if (records.length) {
        result.push({ label: postType.labels.singular_name, records });
      }
    }
    return result;
  }, []);

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Form Settings', 'otoiawase-andspace')}>
          <ToggleControl
            label={__('Create a confirmation screen', 'otoiawase-andspace')}
            checked={confirmMode !== 'none'}
            onChange={(v) => setAttributes({ confirmMode: v ? 'confirm' : 'none' })}
          />
          <SelectControl
            label={__('Thank-you page', 'otoiawase-andspace')}
            help={__('If not set, a completion message is shown in place of the form.', 'otoiawase-andspace')}
            value={thanksPageId ? String(thanksPageId) : ''}
            onChange={(v) => setAttributes({ thanksPageId: v ? Number(v) : undefined })}
          >
            <option value="">{groups ? __('Not set', 'otoiawase-andspace') : __('Loading…', 'otoiawase-andspace')}</option>
            {(groups || []).map((group) => (
              <optgroup key={group.label} label={group.label}>
                {group.records.map((post) => (
                  <option key={post.id} value={String(post.id)}>
                    {decodeEntities(post.title.rendered) || __('(no title)', 'otoiawase-andspace')}
                  </option>
                ))}
              </optgroup>
            ))}
          </SelectControl>
          <ToggleControl
            label={__('Enable honeypot', 'otoiawase-andspace')}
            help={__('Adds an invisible input field to the form to block spam.', 'otoiawase-andspace')}
            checked={honeypot == true}
            onChange={(v) => setAttributes({ honeypot: v ? true : false })}
          />
          <ToggleControl
            label={__('Enable CAPTCHA', 'otoiawase-andspace')}
            help={__('Verifies the sender with the service selected under "Forms > Spam Protection" (Turnstile / reCAPTCHA v3). Not used if the keys are not set.', 'otoiawase-andspace')}
            checked={captcha == true}
            onChange={(v) => setAttributes({ captcha: v ? true : false })}
          />
          <ToggleControl
            label={__('Check for spam with Akismet', 'otoiawase-andspace')}
            help={__('Used when the Akismet plugin is active and its API key is set. Submissions identified as spam cannot be sent.', 'otoiawase-andspace')}
            checked={akismet == true}
            onChange={(v) => setAttributes({ akismet: v ? true : false })}
          />
          <ToggleControl
            label={__('Save submissions', 'otoiawase-andspace')}
            help={__('Saves submissions from this form to the WordPress database.', 'otoiawase-andspace')}
            checked={is_savepost == true}
            onChange={(v) => setAttributes({ is_savepost: v ? true : false })}
          />

        </PanelBody>

      </InspectorControls>

      <div {...blockProps}>
        <InnerBlocks
          allowedBlocks={ALLOWED_BLOCKS}
          template={TEMPLATE}
          templateLock={false}
          renderAppender={false}
        />
      </div>
    </>
  );
}