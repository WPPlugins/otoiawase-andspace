import { useBlockProps, InspectorControls, RichText } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, required, optional } = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Field Settings', 'otoiawase-andspace')}>

          <TextControl
            label={__('Name attribute (letters and numbers)', 'otoiawase-andspace')}
            value={name}
            onChange={(v) => setAttributes({ name: v })}
          />

        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <div className="privacy_check_block">
          <label className="privacy_label" htmlFor={name}>
            <input type="checkbox" name={name} value="1" readOnly checked />
            <RichText
              tagName="span"
              className="check_itemname"
              value={label}
              onChange={(v) => setAttributes({ label: v })}
              allowedFormats={['core/bold', 'core/italic', 'core/link']}
              placeholder={__('e.g. I agree to the privacy policy', 'otoiawase-andspace')}
            />
            {required && <span className="status required">{__('Required', 'otoiawase-andspace')}</span>}
            {!required && optional && <span className="status optional">{__('Optional', 'otoiawase-andspace')}</span>}
          </label>
        </div>
      </div>
    </>
  );
}
