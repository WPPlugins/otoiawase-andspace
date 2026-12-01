import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes }) {
  const { label } = attributes;
  const blockProps = useBlockProps();

  return (

      <button className="myform_submit_button" type="submit" {...blockProps}>
        <RichText
          tagName="span"
          value={label}
          onChange={(v) => setAttributes({ label: v })}
          placeholder={__('Send', 'otoiawase-andspace')}
        />
      </button>

  );
}
