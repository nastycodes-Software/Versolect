import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Disabled, PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { createElement as el, Fragment } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@/lib/i18n';

const NAME = 'versolect/language-switcher';

interface Attributes {
  variant: 'list' | 'dropdown' | 'floating';
  showFlags: boolean;
  showNames: boolean;
  hideCurrent: boolean;
  hideUntranslated: boolean;
}

interface EditProps {
  attributes: Attributes;
  setAttributes: (changes: Partial<Attributes>) => void;
}

function Edit({ attributes, setAttributes }: EditProps) {
  const toggle = (name: 'showFlags' | 'showNames' | 'hideCurrent' | 'hideUntranslated', label: string) =>
    el(ToggleControl, {
      key: name,
      label,
      checked: attributes[name],
      onChange: (value: boolean) => setAttributes({ [name]: value }),
      __nextHasNoMarginBottom: true,
    });

  return el(
    Fragment,
    null,
    el(
      InspectorControls,
      null,
      el(
        PanelBody,
        { title: __('Settings') },
        el(SelectControl<Attributes['variant']>, {
          label: __('Appearance'),
          value: attributes.variant,
          options: [
            { value: 'list', label: __('List') },
            { value: 'dropdown', label: __('Dropdown') },
            { value: 'floating', label: __('Floating') },
          ],
          onChange: (variant: Attributes['variant']) => setAttributes({ variant }),
          __nextHasNoMarginBottom: true,
          __next40pxDefaultSize: true,
        }),
        toggle('showFlags', __('Show flags')),
        toggle('showNames', __('Show names')),
        toggle('hideCurrent', __('Hide the current language')),
        toggle('hideUntranslated', __('Hide languages without a translation'))
      )
    ),
    // Links in the preview must not leave the editor.
    el('div', useBlockProps(), el(Disabled, null, el(ServerSideRender, { block: NAME, attributes })))
  );
}

/** Title, icon and attributes come from the registration in PHP. */
export function registerSwitcherBlock(): void {
  registerBlockType<Attributes>(NAME, { edit: Edit, save: () => null });

  addFilter<{ allowedBlocks?: string[] }>(
    'blocks.registerBlockType',
    'versolect/navigation',
    (settings, name) =>
      name === 'core/navigation' && settings.allowedBlocks
        ? { ...settings, allowedBlocks: [...settings.allowedBlocks, NAME] }
        : settings
  );
}
