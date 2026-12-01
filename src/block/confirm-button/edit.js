import { useBlockProps, RichText } from '@wordpress/block-editor';
import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit({ attributes, setAttributes, context }) {
  const { label } = attributes;
  const blockProps = useBlockProps();
  const confirmMode = context['otoiawase/confirmMode'];

  if (!confirmMode || confirmMode === 'none') {
    return (
      <div {...blockProps}>
        <Notice status="warning" isDismissible={false}>
          {__('Shown when "Create a confirmation screen" is turned on in the form block.', 'otoiawase-andspace')}
        </Notice>
      </div>
    );
  }

  return (
    <button className="myform_confirm_button" type="button" {...blockProps}>
      <RichText
        tagName="span"
        value={label}
        onChange={(v) => setAttributes({ label: v })}
        placeholder={__('Review your entries', 'otoiawase-andspace')}
      />
    </button>
  );
}
