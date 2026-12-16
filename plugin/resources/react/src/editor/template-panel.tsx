import { createElement as el, useState, useEffect } from '@wordpress/element';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { select, useDispatch, useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';

interface Language {
  code: string;
  nativeName: string;
  flag: string | null;
}

interface Template {
  id: string;
  slug: string;
  theme: string;
  area?: string;
  title: { raw?: string; rendered: string };
  content: { raw: string };
}

const routes: Record<string, string> = {
  wp_template_part: '/wp/v2/template-parts',
  wp_template: '/wp/v2/templates',
};

/** WordPress adds names of pages and terms to these, see LanguageTemplates.php. */
const isAmbiguous = (slug: string) => /^(page|category|tag|author|taxonomy(-.+)?)$/.test(slug);

/** The template without a language that this one belongs to. */
export function original(slug: string, codes: string[], existing: string[]): string {
  const code = codes.find((each) => slug.endsWith(`-${each}`));
  const base = code ? slug.slice(0, -code.length - 1) : slug;

  return existing.includes(base) ? base : slug;
}

/** Versions of a header, a footer or a template for single languages. */
export function TemplatePanel() {
  const { adminUrl, defaultLanguage } = config();
  const { id, type, isDirty } = useSelect((store) => {
    const editor = store('core/editor');

    return {
      id: String(editor?.getCurrentPostId() ?? ''),
      type: editor?.getCurrentPostType() ?? '',
      isDirty: editor?.isEditedPostDirty() ?? false,
    };
  }, []);
  const { savePost } = useDispatch('core/editor');
  const [languages, setLanguages] = useState<Language[]>([]);
  const [templates, setTemplates] = useState<Template[]>([]);
  const [isBusy, setIsBusy] = useState(true);
  const [error, setError] = useState('');
  const route = routes[type];

  const run = async (action: () => Promise<void>) => {
    setIsBusy(true);
    setError('');
    try {
      await action();
    } catch (reason) {
      setError((reason as { message?: string })?.message ?? __('Something went wrong.'));
    } finally {
      setIsBusy(false);
    }
  };

  const load = async () => {
    const [all, existing] = await Promise.all([
      apiFetch<{ data: Language[] }>({ path: '/versolect/v1/languages' }),
      apiFetch<Template[]>({ path: `${route}?context=edit&per_page=-1` }),
    ]);
    setLanguages(all.data);
    setTemplates(existing);
    return existing;
  };

  useEffect(() => {
    if (route && id) {
      void run(async () => void (await load()));
    }
  }, [route, id]);

  const current = templates.find((template) => template.id === id);

  if (!route || !PluginDocumentSettingPanel || (current && isAmbiguous(current.slug))) {
    return null;
  }

  const base = current
    ? original(
        current.slug,
        languages.map(({ code }) => code),
        templates.map(({ slug }) => slug)
      )
    : '';

  const create = ({ code, nativeName }: Language) =>
    run(async () => {
      if (isDirty) {
        await savePost();
        if (select('core/editor')?.didPostSaveRequestFail()) {
          throw new Error(__('The changes could not be saved.'));
        }
      }
      // The new version starts with what is stored now.
      const source = (await load()).find(({ slug }) => slug === base);
      if (!source) {
        throw new Error(__('Something went wrong.'));
      }
      await apiFetch({
        path: route,
        method: 'POST',
        data: {
          slug: `${base}-${code}`,
          theme: source.theme,
          title: `${source.title.raw ?? source.title.rendered} (${nativeName})`,
          content: source.content.raw,
          status: 'publish',
          ...(source.area ? { area: source.area } : {}),
        },
      });
      await load();
    });

  const row = (language: Language) => {
    const { code, flag, nativeName } = language;
    const slug = code === defaultLanguage ? base : `${base}-${code}`;
    const version = templates.find((template) => template.slug === slug);

    return el(
      'div',
      { key: code, className: 'versolect-translation-row' },
      el('span', { className: 'versolect-translation-label' }, `${flag ?? '🌐'} ${nativeName}`),
      version && version.id === id
        ? el('span', { className: 'versolect-badge' }, __('Current'))
        : version
          ? el(
              'a',
              {
                className: 'versolect-link',
                href: `${adminUrl}site-editor.php?postType=${type}&postId=${encodeURIComponent(version.id)}&canvas=edit`,
              },
              __('Edit')
            )
          : el(
              Button,
              { size: 'small', variant: 'secondary', disabled: isBusy, onClick: () => create(language) },
              __('Create version')
            )
    );
  };

  return el(
    PluginDocumentSettingPanel,
    { name: 'versolect-template-languages', title: __('Versions for languages'), className: 'versolect-translations-panel' },
    error && el(Notice, { status: 'error', isDismissible: false }, error),
    isBusy && el(Spinner, {}),
    current && languages.map(row),
    current && el('p', { className: 'versolect-empty' }, __('Languages without a version of their own use the original.'))
  );
}
