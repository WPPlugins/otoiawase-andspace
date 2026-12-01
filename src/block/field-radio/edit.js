import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, RangeControl, ToggleControl, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, required, optional, radioitem,　defaultValue} = attributes;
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

          <p>{__('Radio button options', 'otoiawase-andspace')}</p>
          {radioitem.map((item, index) => (
            <div key={index} style={{ display: 'flex', gap: '8px', alignItems: 'flex-end', marginBottom: '8px' }}>
              <div className="myform_control_wrap">
                <TextControl
                  label={__('Label', 'otoiawase-andspace')}
                  value={item.label}
                  onChange={(v) => {
                    const next = [...radioitem];
                    next[index] = { ...next[index], label: v };
                    setAttributes({ radioitem: next });
                  }}
                />
                <TextControl
                  label={__('Value', 'otoiawase-andspace')}
                  value={item.value}
                  onChange={(v) => {
                    const next = [...radioitem];
                    next[index] = { ...next[index], value: v };
                    setAttributes({ radioitem: next });
                  }}
                />
              </div>

              <div style={{ display: 'flex', flexDirection: 'column', gap: '4px' }}>
                <Button
                  icon="arrow-up-alt2"
                  label={__('Move up', 'otoiawase-andspace')}
                  disabled={index === 0}
                  style={index === 0 ? { opacity: 0, visibility: 'hidden' } : undefined}
                  onClick={() => {
                    const next = [...radioitem];
                    [next[index - 1], next[index]] = [next[index], next[index - 1]];
                    setAttributes({ radioitem: next });
                  }}
                />
                <Button
                  icon="arrow-down-alt2"
                  label={__('Move down', 'otoiawase-andspace')}
                  disabled={index === radioitem.length - 1}
                  style={index === radioitem.length - 1 ? { opacity: 0, visibility: 'hidden' } : undefined}
                  onClick={() => {
                    const next = [...radioitem];
                    [next[index], next[index + 1]] = [next[index + 1], next[index]];
                    setAttributes({ radioitem: next });
                  }}
                />
              </div>

              <Button
                isDestructive
                variant="secondary"
                onClick={() => setAttributes({ radioitem: radioitem.filter((_, i) => i !== index) })}
              >
                {__('Delete', 'otoiawase-andspace')}
              </Button>
            </div>
          ))}
          <Button
            variant="primary"
            onClick={() => setAttributes({ radioitem: [...radioitem, { label: '', value: '' }] })}
          >
            {__('Add item', 'otoiawase-andspace')}
          </Button>

          <RangeControl
            label={__('Default selection', 'otoiawase-andspace')}
            value={defaultValue}
            onChange={(v) => setAttributes({ defaultValue: v })}
            help={__('Choose which radio button is selected by default.', 'otoiawase-andspace')}
            min={1}
            max={radioitem.length || 1}
          />



          <div className='requied_controls' style={{ display: 'flex', gap: '8px', marginTop: '30px' }}>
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
          </div>


        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <label className="field-label">{label}
					{required && <span className="status required">{__('Required', 'otoiawase-andspace')}</span>}
					{!required && optional && <span className="status optional">{__('Optional', 'otoiawase-andspace')}</span>}
				</label>
				<div className="myform_inputradio_wrap">
          {radioitem.map((item, index) => (
            <label key={index} className="myform_inputradio_label" for={`${name}`}>
              <input type="radio" name={name} value={item.value} checked={defaultValue === index + 1} readOnly />
              <span className="radio_itemname">{item.label}</span>
            </label>
          ))}
				</div>
      </div>
    </>
  );
}