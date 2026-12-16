import { select } from '@wordpress/data';
import apiFetch, { type Options } from '@wordpress/api-fetch';
import { config } from '@/lib/config';

/** Language of the post in the editor, or null if its type has none. */
export function postLanguage(): string | null {
  const editor = select('core/editor');
  const { postTypes, defaultLanguage } = config();

  return editor && postTypes.includes(editor.getCurrentPostType() ?? '')
    ? String(editor.getCurrentPostAttribute('versolect_language') || defaultLanguage) || null
    : null;
}

/**
 * Lists of terms only contain those in the language of the post, and new terms
 * get its language. Requests for certain terms stay as they are.
 */
export function withLanguage(options: Options, language: string | null): Options {
  const [route, query = ''] = (options.path ?? '').split('?');

  if (language === null || !config().termRoutes.includes(route)) {
    return options;
  }

  if ((options.method ?? 'GET').toUpperCase() === 'POST') {
    return { ...options, data: { versolect_language: language, ...options.data } };
  }

  const params = new URLSearchParams(query);

  if (options.method && options.method.toUpperCase() !== 'GET') {
    return options;
  }

  return [...params.keys()].some((name) => /^(include|slug|post|lang)\b/.test(name))
    ? options
    : { ...options, path: `${route}?${query}${query ? '&' : ''}lang=${language}` };
}

export function limitTerms(): void {
  apiFetch.use((options, next) => next(withLanguage(options, postLanguage())));
}
