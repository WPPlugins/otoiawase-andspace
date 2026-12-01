import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl,SelectControl } from '@wordpress/components';
import { __, _x } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label, name, placeholder, required, optional, autocomplete, fieldType, validationRule, matchTarget, is_placeholder_outer} = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  return (
    <>
      <InspectorControls>
        <PanelBody title={__('Field Settings', 'otoiawase-andspace')}>
          <SelectControl
            label={__('Field type', 'otoiawase-andspace')}
            value={fieldType}
            onChange={(v) => setAttributes({ fieldType: v })}
            options={[
              { label: __('Text', 'otoiawase-andspace'), value: 'text' },
              { label: __('Email', 'otoiawase-andspace'), value: 'email' },
              { label: __('Phone', 'otoiawase-andspace'), value: 'tel' },
              { label: __('Number', 'otoiawase-andspace'), value: 'number' },
            ]}
          />
          <SelectControl
            label={__('Validation rule', 'otoiawase-andspace')}
            value={validationRule}
            onChange={(v) => setAttributes({ validationRule: v })}
            options={[
              { label: _x('None', 'validation rule', 'otoiawase-andspace'), value: '' },
              { label: __('Email address', 'otoiawase-andspace'), value: 'email' },
              { label: __('Phone - Japan (with hyphens)', 'otoiawase-andspace'), value: 'tel_hyphen' },
              { label: __('Phone - Japan (without hyphens)', 'otoiawase-andspace'), value: 'tel' },
              { label: __('Postal code - Japan (with hyphen)', 'otoiawase-andspace'), value: 'postal_code_hyphen' },
              { label: __('Postal code - Japan (without hyphen)', 'otoiawase-andspace'), value: 'postal_code' },
              { label: __('Letters and numbers only', 'otoiawase-andspace'), value: 'alnum' },
              { label: __('Number', 'otoiawase-andspace'), value: 'number' },
              { label: __('Name (kanji allowed)', 'otoiawase-andspace'), value: 'name' },
              { label: __('Furigana', 'otoiawase-andspace'), value: 'furigana' },
              { label: __('Confirmation (must match another field)', 'otoiawase-andspace'), value: 'match_field' },
            ]}
          />
          {validationRule === 'match_field' && (
            <TextControl
              label={__('Name of the field to match (e.g. the email field)', 'otoiawase-andspace')}
              value={matchTarget}
              onChange={(v) => setAttributes({ matchTarget: v })}
            />
          )}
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
            label={__('Placeholder is outer', 'otoiawase-andspace')}
            checked={is_placeholder_outer}
            onChange={(v) => setAttributes({ is_placeholder_outer: v })}
          />
					<TextControl
            label={__('Placeholder', 'otoiawase-andspace')}
            value={placeholder}
            onChange={(v) => setAttributes({ placeholder: v })}
          />


					<TextControl
            label={__('Autocomplete attribute', 'otoiawase-andspace')}
            value={autocomplete}
            onChange={(v) => setAttributes({ autocomplete: v })}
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
				<div className="myform_inputtext_wrap">
        	<input type="text" size="1" placeholder={!is_placeholder_outer?? placeholder} disabled/>
          {is_placeholder_outer && <p className='place_holder'>{placeholder}</p>}
				</div>
      </div>
    </>
  );
}