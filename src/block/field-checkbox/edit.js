import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, RangeControl, ToggleControl, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, required, optional, checkitem} = attributes;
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

          <p>{__('Checkbox options', 'otoiawase-andspace')}</p>
          {checkitem.map((item, index) => (
            <div key={index} style={{ display: 'flex', gap: '8px', alignItems: 'flex-end', marginBottom: '8px' }}>
              <div className="myform_control_wrap">
                <TextControl
                  label={__('Label', 'otoiawase-andspace')}
                  value={item.label}
                  onChange={(v) => {
                    const next = [...checkitem];
                    next[index] = { ...next[index], label: v };
                    setAttributes({ checkitem: next });
                  }}
                />
                <TextControl
                  label={__('Value', 'otoiawase-andspace')}
                  value={item.value}
                  onChange={(v) => {
                    const next = [...checkitem];
                    next[index] = { ...next[index], value: v };
                    setAttributes({ checkitem: next });
                  }}
                />
              </div>

              <div style={{ display: 'flex', flexDirection: 'column', gap: '4px'}}>
                <Button
                  icon="arrow-up-alt2"
                  label={__('Move up', 'otoiawase-andspace')}
                  disabled={index === 0}
                  style={index === 0 ? { opacity: 0, visibility: 'hidden' } : undefined}
                  onClick={() => {
                    const next = [...checkitem];
                    [next[index - 1], next[index]] = [next[index], next[index - 1]];
                    setAttributes({ checkitem: next });
                  }}
                />
                <Button
                  icon="arrow-down-alt2"
                  label={__('Move down', 'otoiawase-andspace')}
                  disabled={index === checkitem.length - 1}
                  style={index === checkitem.length - 1 ? { opacity: 0, visibility: 'hidden' } : undefined}
                  onClick={() => {
                    const next = [...checkitem];
                    [next[index], next[index + 1]] = [next[index + 1], next[index]];
                    setAttributes({ checkitem: next });
                  }}
                />
              </div>


              <Button

                isDestructive
                variant="secondary"
                onClick={() => setAttributes({ checkitem: checkitem.filter((_, i) => i !== index) })}
              >
                {__('Delete', 'otoiawase-andspace')}
              </Button>
            </div>
          ))}
          <Button
            variant="primary"
            onClick={() => setAttributes({ checkitem: [...checkitem, { label: '', value: '' }] })}
          >
            {__('Add item', 'otoiawase-andspace')}
          </Button>

          <div style={{display: 'flex', flexDirection: 'column', gap: '4px', marginBlockStart:'30px'}}>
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
        <label className="field-label">
          {label}
					{required && <span className="status required">{__('Required', 'otoiawase-andspace')}</span>}
          {!required && optional && <span className="status optional">{__('Optional', 'otoiawase-andspace')}</span>}
				</label>
				<div className="myform_inputcheckbox_wrap">
          {checkitem.map((item, index) => (
            <label key={index} className="myform_inputcheckbox_label" for={`${name}`}>
              <input type="checkbox" name={name} value={item.value} readOnly checked/>
              <span className="checkbox_itemname">{item.label}</span>
            </label>
          ))}
				</div>
      </div>
    </>
  );
}