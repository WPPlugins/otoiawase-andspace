import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl, RangeControl, CheckboxControl, BaseControl } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

// サーバー側（includes/file-upload.php）から渡す、このサーバーで受け取れるサイズ・添付できる数・ファイルの種類。
// ファイルの種類はフィルター（otoiawase_file_type_groups）で足したものも含む [{ value, label, extensions }]
const settings = window.otoiawaseFileField || {};
const MB = 1024 * 1024;
const SERVER_MAX_MB = Math.max(1, Math.floor((settings.maxUploadSize || 25 * MB) / MB));
// メールに添付するため、サーバーがもっと大きなファイルを受け取れても25MBまでにする
const MAX_MB = Math.min(settings.maxFileSizeMb || 25, SERVER_MAX_MB);
const MAX_FILE_COUNT = settings.maxFileCount || 5;
const FILE_TYPES = settings.fileTypes || [];

export default function Edit({ attributes, setAttributes }) {
  const { label, name, required, optional, is_multiple, maximum_file_size, file_types } = attributes;
  const blockProps = useBlockProps({ className: 'myform_block_row alignfull' });

  // フロント（render.php）と同じく、サーバーの上限を超える値は上限に切り詰めて表示する
  const maxSizeMb = Math.min(maximum_file_size, MAX_MB);
  const extensions = FILE_TYPES.filter((type) => file_types.includes(type.value)).flatMap((type) => type.extensions);
  const notes = [
    /* translators: %s: Allowed file extensions, e.g. "jpg, png, pdf". */
    sprintf(__('File types: %s', 'otoiawase-andspace'), extensions.join(', ')),
    /* translators: %s: Maximum file size, e.g. "5 MB". */
    sprintf(__('Max file size: %s', 'otoiawase-andspace'), `${maxSizeMb} MB`),
  ];
  if (is_multiple) {
    /* translators: %d: Maximum number of files. */
    notes.push(sprintf(_n('Up to %d file', 'Up to %d files', MAX_FILE_COUNT, 'otoiawase-andspace'), MAX_FILE_COUNT));
  }
  /* translators: %d: Maximum number of files. */
  const multipleHelp = sprintf(_n('Up to %d file can be attached at once.', 'Up to %d files can be attached at once.', MAX_FILE_COUNT, 'otoiawase-andspace'), MAX_FILE_COUNT);
  const sizeHelp = [
    /* translators: %d: Maximum upload size of the server in megabytes. */
    SERVER_MAX_MB < 50 && sprintf(__('This server accepts files up to %d MB.', 'otoiawase-andspace'), SERVER_MAX_MB),
    __('Files are attached to the administrator email, so large files may not be delivered.', 'otoiawase-andspace'),
  ].filter(Boolean).join(' ');

  // 種類を1つも選ばないと何も添付できなくなるため、最後の1つは外せないようにする。
  // フィルターから外された種類が属性に残っていれば、ここで一緒に消す
  const toggleFileType = (type, checked) => {
    const next = checked ? [...file_types, type] : file_types.filter((t) => t !== type);
    const known = FILE_TYPES.map((t) => t.value).filter((t) => next.includes(t));
    if (known.length) {
      setAttributes({ file_types: known });
    }
  };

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
          <ToggleControl
            label={__('Allow multiple files', 'otoiawase-andspace')}
            help={multipleHelp}
            checked={is_multiple}
            onChange={(v) => setAttributes({ is_multiple: v })}
          />
          <RangeControl
            label={__('Maximum file size (MB)', 'otoiawase-andspace')}
            help={sizeHelp}
            value={maxSizeMb}
            onChange={(v) => setAttributes({ maximum_file_size: v })}
            min={1}
            max={MAX_MB}
            step={1}
          />
          <fieldset style={{ marginBottom: '24px' }}>
            <BaseControl.VisualLabel as="legend">{__('Allowed file types', 'otoiawase-andspace')}</BaseControl.VisualLabel>
            {FILE_TYPES.map((type) => (
              <CheckboxControl
                key={type.value}
                label={type.label}
                help={type.extensions.join(', ')}
                checked={file_types.includes(type.value)}
                onChange={(checked) => toggleFileType(type.value, checked)}
              />
            ))}
          </fieldset>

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
				<div className="myform_inputfile_wrap">
          <div className="myform_upload_area">
            <input type="file" multiple={is_multiple} disabled />
            <p className="myform_upload_text" aria-hidden="true">
              <span className="myform_upload_button">{is_multiple ? __('Choose files', 'otoiawase-andspace') : __('Choose a file', 'otoiawase-andspace')}</span>
              <span>{__('or drag and drop here', 'otoiawase-andspace')}</span>
            </p>
          </div>
          <p className="myform_file_note">{notes.join(' / ')}</p>
				</div>
      </div>
    </>
  );
}
