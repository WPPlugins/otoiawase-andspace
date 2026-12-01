import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { name, value } = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Hidden Field Settings', 'otoiawase-andspace')}>
          <TextControl
            label={__('Name attribute (letters and numbers)', 'otoiawase-andspace')}
            value={name}
            onChange={(v) => setAttributes({ name: v })}
          />
          <TextControl
            label={__('Value', 'otoiawase-andspace')}
            value={value}
            onChange={(v) => setAttributes({ value: v })}
          />
        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <input type="hidden" name={name} value={value} />
      </div>
    </>
  );
}
