import { registerBlockBindingsSource } from '@wordpress/blocks';
import { __ } from '@/lib/i18n';

/**
 * Shows the language of a post in blocks that are bound to "versolect/language".
 */
export function registerBindingSources(): void {
  registerBlockBindingsSource?.({
    name: 'versolect/language',
    label: __('Language'),
    getValues: ({ select, bindings }) => {
      const code = select('core/editor')?.getCurrentPostAttribute('versolect_language') ?? '';

      return Object.fromEntries(Object.keys(bindings).map((attribute) => [attribute, code]));
    },
    canUserEditValue: () => false,
  });
}
