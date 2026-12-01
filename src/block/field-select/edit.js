import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl,Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, placeholder, required, optional,select_item,defaultEmpty,ismultiple,defaultdisabled } = attributes;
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
					<p>{__('Dropdown options', 'otoiawase-andspace')}</p>

          {select_item.map((item, index) => (

            <div key={index} style={{ display: 'flex', gap: '8px', alignItems: 'flex-end', marginBottom: '8px' }}>
              <div className="myform_control_wrap">
                <TextControl
                  label={__('Label', 'otoiawase-andspace')}
                  value={item.label}
                  onChange={(v) => {
                    const next = [...select_item];
                    next[index] = { ...next[index], label: v };
                    setAttributes({ select_item: next });
                  }}
                />
                <TextControl
                  label={__('Value', 'otoiawase-andspace')}
                  value={item.value}
                  onChange={(v) => {
                    const next = [...select_item];
                    next[index] = { ...next[index], value: v };
                    setAttributes({ select_item: next });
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
                    const next = [...select_item];
                    [next[index - 1], next[index]] = [next[index], next[index - 1]];
                    setAttributes({ select_item: next });
                  }}
                />
                <Button
                  icon="arrow-down-alt2"
                  label={__('Move down', 'otoiawase-andspace')}
                  disabled={index === select_item.length - 1}
                  style={index === select_item.length - 1 ? { opacity: 0, visibility: 'hidden' } : undefined}
                  onClick={() => {
                    const next = [...select_item];
                    [next[index + 1], next[index]] = [next[index], next[index + 1]];
                    setAttributes({ select_item: next });
                  }}
                />
                <Button
                  isDestructive
                  variant="secondary"
                  onClick={() => setAttributes({ select_item: select_item.filter((_, i) => i !== index) })}
                >
                {__('Delete', 'otoiawase-andspace')}
                </Button>
              </div>
            </div>
          ))}

          <Button
            variant="primary"
            onClick={() => {
              const next = [...select_item];
              next.push({ label: '', value: '' });
              setAttributes({ select_item: next });
            }}
          >
            {__('Add option', 'otoiawase-andspace')}
          </Button>


          <div className='requied_controls' style={{ display: 'flex', gap: '8px', marginTop: '30px', flexDirection: 'column' }}>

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
            <ToggleControl
              label={__('Allow multiple selections', 'otoiawase-andspace')}
              checked={ismultiple}
              onChange={(v) => setAttributes(v ? { ismultiple: true } : { ismultiple: false })}
            />
            <ToggleControl
              label={__('Use the first option as the placeholder', 'otoiawase-andspace')}
              checked={defaultEmpty}
              onChange={(v) => setAttributes(v ? { defaultEmpty: true } : { defaultEmpty: false })}
            />
            <ToggleControl
              label={__('Make the placeholder unselectable', 'otoiawase-andspace')}
              checked={defaultdisabled}
              onChange={(v) => setAttributes(v ? { defaultdisabled: true } : { defaultdisabled: false })}
            />
          </div>
          
        </PanelBody>
      </InspectorControls>

      <div {...blockProps}>
        <label className="field-label">{label}
					{required && <span className="status required">{__('Required', 'otoiawase-andspace')}</span>}
					{!required && optional && <span className="status optional">{__('Optional', 'otoiawase-andspace')}</span>}
				</label>
				<div className="myform_select_wrap">
        	<select name={name} multiple={ismultiple}>

            {!defaultEmpty && <option value="" disabled = {defaultdisabled} selected hidden>{__('Please select', 'otoiawase-andspace')}</option> }
            {select_item.map((item, index) => (
              <option key={index} value={item.value} selected = {defaultEmpty && index == 0} disabled = {defaultEmpty && defaultdisabled && index == 0 }>{item.label}</option>
            ))}
          </select>
				</div>
      </div>
    </>
  );
}