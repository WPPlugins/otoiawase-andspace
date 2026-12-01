import { InnerBlocks, useBlockProps } from '@wordpress/block-editor';

const ALLOWED_BLOCKS = [
  'otoiawase/confirm-button',
  'otoiawase/back-button',
  'otoiawase/submit-button',
];

const TEMPLATE = [
  ['otoiawase/confirm-button', {}],
  ['otoiawase/back-button', {}],
  ['otoiawase/submit-button', {}],
];

export default function Edit() {
  const blockProps = useBlockProps({ className: 'myform_button_group myform_block_row alignfull' });
  return (
    <div {...blockProps}>
      <InnerBlocks
        allowedBlocks={ALLOWED_BLOCKS}
        template={TEMPLATE}
        templateLock="all"
        renderAppender={false}
      />
    </div>

  );
}
