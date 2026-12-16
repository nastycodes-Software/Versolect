import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiFetch, editor } from '@/test/wordpress';
import { TranslationPanel } from './translation-panel';

interface Options {
  path: string;
  data?: Record<string, unknown>;
}

const languages = ['en', 'de', 'fr'].map((code) => ({ code, nativeName: code.toUpperCase(), flag: null }));
const member = (objectId: number, isOriginal = false) => ({
  objectId,
  isOriginal,
  isMirror: false,
  editUrl: `post.php?post=${objectId}`,
});

describe('TranslationPanel', () => {
  let translations: Record<string, ReturnType<typeof member>>;
  let post: (options: Options) => unknown;

  beforeEach(() => {
    window.versolectConfig = { postTypes: ['post'], defaultLanguage: 'en' };
    Object.assign(editor, { id: 1, isDirty: false, hasFailed: false });
    editor.savePost.mockClear();
    translations = { en: member(1, true) };
    post = () => ({});
    apiFetch.mockReset().mockImplementation(async (options: Options) => ({
      data: options.data
        ? post(options)
        : options.path.includes('/languages')
          ? languages
          : translations,
    }));
  });

  it('saves changes before it creates all missing translations', async () => {
    editor.isDirty = true;
    post = () => {
      translations = { ...translations, de: member(2), fr: member(3) };
      return [{ newId: 2 }, { newId: 3 }];
    };
    render(<TranslationPanel />);
    fireEvent.click(await screen.findByText('Translate into all languages'));

    const links = await screen.findAllByText('Edit');
    expect(links.map((link) => link.getAttribute('href'))).toEqual(['post.php?post=2', 'post.php?post=3']);
    expect(editor.savePost).toHaveBeenCalledOnce();
    expect(apiFetch).toHaveBeenCalledWith(
      expect.objectContaining({ data: { objectIds: [1], targetLangs: ['de', 'fr'] } })
    );
    expect(screen.queryByText('Translate into all languages')).toBeNull();
  });

  it('does not translate when saving failed', async () => {
    Object.assign(editor, { isDirty: true, hasFailed: true });
    render(<TranslationPanel />);
    fireEvent.click(await screen.findByText('Translate into all languages'));

    expect(await screen.findByRole('alert')).toHaveTextContent('The changes could not be saved.');
    expect(apiFetch).not.toHaveBeenCalledWith(expect.objectContaining({ method: 'POST' }));
  });

  it('asks before the original replaces a translation', async () => {
    editor.id = 2;
    translations = { en: member(1, true), de: member(2) };
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    render(<TranslationPanel />);
    fireEvent.click(await screen.findByLabelText('Same content as the original'));

    expect(confirm).toHaveBeenCalledOnce();
    expect(apiFetch).not.toHaveBeenCalledWith(expect.objectContaining({ path: '/versolect/v1/content/mirror' }));
  });

  it('shows what went wrong and stays usable', async () => {
    post = () => {
      throw new Error('You are not allowed to do this.');
    };
    render(<TranslationPanel />);
    fireEvent.click((await screen.findAllByText('Translate'))[0]);

    expect(await screen.findByRole('alert')).toHaveTextContent('You are not allowed to do this.');
    await waitFor(() => expect(screen.getAllByText('Translate')[0]).toBeEnabled());
  });
});
