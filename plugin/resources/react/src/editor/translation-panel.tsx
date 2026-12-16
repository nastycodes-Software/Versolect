import { createElement as el, Fragment, useState, useEffect } from '@wordpress/element';
import { PluginDocumentSettingPanel as EarlierPanel } from '@wordpress/edit-post';
import { PluginDocumentSettingPanel as CurrentPanel } from '@wordpress/editor';
import { dispatch, select, useDispatch, useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner, ToggleControl } from '@wordpress/components';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';

const Panel = CurrentPanel ?? EarlierPanel;

interface Language {
  code: string;
  nativeName: string;
  flag: string | null;
}

interface Translation {
  objectId: number;
  isOriginal: boolean;
  isMirror: boolean;
  editUrl: string;
}

interface EditorState {
  /** 0 if what is being edited has no language, for example a template. */
  id: number;
  language: string;
  isDirty: boolean;
}

async function request<T>(path: string, data?: Record<string, unknown>): Promise<T> {
  const response = await apiFetch<{ data: T }>({
    path: `/versolect/v1${path}`,
    ...(data ? { method: 'POST', data } : {}),
  });

  return response.data;
}

export function TranslationPanel() {
  const { postTypes, defaultLanguage, adminUrl } = config();
  const { id, language, isDirty } = useSelect<EditorState>((store) => {
    const editor = store('core/editor');
    const hasLanguage = postTypes.includes(editor?.getCurrentPostType() ?? '');

    return {
      id: hasLanguage ? Number(editor?.getCurrentPostId()) || 0 : 0,
      language: String(editor?.getCurrentPostAttribute('versolect_language') || defaultLanguage),
      isDirty: editor?.isEditedPostDirty() ?? false,
    };
  }, []);
  const { savePost } = useDispatch('core/editor');

  const [languages, setLanguages] = useState<Language[]>([]);
  const [translations, setTranslations] = useState<Record<string, Translation>>({});
  const [isBusy, setIsBusy] = useState(true);
  const [error, setError] = useState('');

  /** Run a request, show that it is running and what went wrong. */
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
      request<Language[]>('/languages'),
      request<Record<string, Translation>>(`/content/translations?objectType=post&objectId=${id}`),
    ]);
    setLanguages(all);
    setTranslations(existing);
  };

  useEffect(() => {
    if (id) {
      void run(load);
    }
  }, [id]);

  // Translations start from what is stored, so store first.
  const save = async () => {
    if (isDirty) {
      await savePost();
      // The editor reports a failure in its own notice, but does not throw.
      if (select('core/editor')?.didPostSaveRequestFail()) {
        throw new Error(__('The changes could not be saved.'));
      }
    }
  };

  const translate = (code: string) =>
    run(async () => {
      await save();
      const { editUrl } = await request<{ editUrl: string }>('/content/translate', { objectId: id, targetLang: code });
      window.location.href = editUrl;
    });

  const translateAll = (codes: string[]) =>
    run(async () => {
      await save();
      const results = await request<{ error?: string }[]>('/content/bulk-translate', {
        objectIds: [id],
        targetLangs: codes,
      });
      await load();
      setError(results.find((result) => result.error)?.error ?? '');
    });

  const setLanguage = (code: string) =>
    run(async () => {
      await save();
      await request('/content/language', { objectId: id, languageCode: code });
      // The boxes for terms show those of the new language.
      dispatch('core').invalidateResolutionForStoreSelector('getEntityRecords');
      await load();
    });

  const setMirror = (mirror: boolean) => {
    if (mirror && !window.confirm(__('The original replaces the text of this translation. Continue?'))) {
      return;
    }

    void run(async () => {
      await save();
      await request('/content/mirror', { objectId: id, mirror });
      window.location.reload();
    });
  };

  const current = Object.values(translations).find((translation) => translation.objectId === id);
  // A new post has a language before it is stored.
  const isCurrent = (code: string) => (current ? translations[code] === current : code === language);
  const missing = languages.map(({ code }) => code).filter((code) => !translations[code] && !isCurrent(code));

  const row = ({ code, flag, nativeName }: Language) => {
    const translation = translations[code];
    const sideBySide = el(
      'a',
      { className: 'versolect-link', href: `${adminUrl}admin.php?page=versolect#/translate/post/${id}/${code}` },
      __('Side by side')
    );

    return el(
      'div',
      { key: code, className: 'versolect-translation-row' },
      el('span', { className: 'versolect-translation-label' }, `${flag ?? '🌐'} ${nativeName}`),
      isCurrent(code)
        ? el('span', { className: 'versolect-badge' }, __('Current'))
        : translation
          ? el(
              'span',
              { className: 'versolect-translation-actions' },
              translation.editUrl && !translation.isOriginal && !translation.isMirror && sideBySide,
              translation.editUrl && el('a', { className: 'versolect-link', href: translation.editUrl }, __('Edit'))
            )
          : el(
              'span',
              { className: 'versolect-translation-actions' },
              el(
                Button,
                { size: 'small', variant: 'secondary', disabled: isBusy, onClick: () => translate(code) },
                __('Translate')
              ),
              el(
                Button,
                { size: 'small', variant: 'link', disabled: isBusy, onClick: () => setLanguage(code) },
                __('Set language')
              )
            )
    );
  };

  if (id === 0 || !Panel) {
    return null;
  }

  return el(
    Panel,
    { name: 'versolect-translations', title: __('Translations'), className: 'versolect-translations-panel' },
    error && el(Notice, { status: 'error', isDismissible: false }, error),
    isBusy && el(Spinner, {}),
    !isBusy && !error && languages.length === 0
      ? el('p', { className: 'versolect-empty' }, __('No languages configured.'))
      : el(
          Fragment,
          null,
          languages.map(row),
          missing.length > 1 &&
            el(
              Button,
              { className: 'versolect-translate-all', variant: 'secondary', disabled: isBusy, onClick: () => translateAll(missing) },
              __('Translate into all languages')
            ),
          current &&
            !current.isOriginal &&
            el(ToggleControl, {
              label: __('Same content as the original'),
              help: __('Changes to one of them appear in the other as well.'),
              checked: current.isMirror,
              disabled: isBusy,
              onChange: setMirror,
              __nextHasNoMarginBottom: true,
            })
        )
  );
}
