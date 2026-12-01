import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl,RangeControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, placeholder, required, optional, autocomplete, myRangeValue } = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Field Settings', 'otoiawase-andspace')}>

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
					<TextControl
            label={__('Placeholder', 'otoiawase-andspace')}
            value={placeholder}
            onChange={(v) => setAttributes({ placeholder: v })}
          />

          <RangeControl
            label={__('Rows', 'otoiawase-andspace')}
            value={myRangeValue}
            onChange={(value) => setAttributes({ myRangeValue: value })}
            min={2}
            max={100}
            step={1}
          />

          <ToggleControl
            label={__('Required field', 'otoiawase-andspace')}
            checked={required}
            onChange={(v) => setAttributes(v ? { required: true, optional: false } : { required: false })}
          />

				 <ToggleControl
            label={__('Show "Optional" label', 'otoiawase-andspace')}
            checked={optional}
            onChange={(v) => setAttributes(v ? { required: false, optional: true } : { optional: false })}
          />

        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <label className="field-label">{label}
					{required && <span className="status required">{__('Required', 'otoiawase-andspace')}</span>}
					{!required && optional && <span className="status optional">{__('Optional', 'otoiawase-andspace')}</span>}
					</label>
				<div className="myform_inputtext_wrap">
        	<textarea type="text" rows={myRangeValue} placeholder={placeholder} disabled/>
				</div>
      </div>
    </>
  );
}