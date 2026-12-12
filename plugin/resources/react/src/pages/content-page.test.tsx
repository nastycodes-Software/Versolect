import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { languages, show } from '@/test/render';
import ContentPage from './content-page';

const item = (objectId: number, translations: Record<string, number> = {}, more = {}) => ({
  objectId,
  subtype: 'page',
  title: `Page ${objectId}`,
  status: 'publish',
  language: 'en',
  translations: { en: objectId, ...translations },
  drafts: [],
  outdated: [],
  editUrl: `/edit/${objectId}`,
  ...more,
});
const answers = {
  'GET /languages': languages,
  'GET /content/statistics': { coverage: [], types: [{ objectType: 'post', subtype: 'page', label: 'Pages', total: 2, translated: {}, drafts: {} }] },
  'GET /content': { total: 60, items: [item(1, { de: 11 }, { outdated: ['de'] }), item(2, { de: 12 }, { drafts: ['de'] }), item(3)] },
};

/** Radix menus open with a pointer, or a key. */
const open = (element: HTMLElement) => fireEvent.keyDown(element, { key: 'Enter' });

describe('ContentPage', () => {
  it('shows the state of every translation and leads to it', async () => {
    const calls = show(<ContentPage />, answers, '#/content?missing=ar&page=2');

    expect(await screen.findByRole('link', { name: 'Deutsch: the original has changed since' })).toHaveAttribute('href', '#/translate/post/1/de');
    expect(screen.getByRole('link', { name: 'Deutsch: draft' })).toHaveAttribute('href', '#/translate/post/2/de');
    expect(screen.getByRole('link', { name: 'Translate into Deutsch' })).toHaveAttribute('href', '#/translate/post/3/de');

    const query = new URLSearchParams(calls.find(({ path }) => path.startsWith('/content?'))?.path.split('?')[1]);
    expect([query.get('missing'), query.get('page'), query.get('originals')]).toEqual(['ar', '2', 'true']);
  });

  it('starts at the first page when the search changes', async () => {
    show(<ContentPage />, answers, '#/content?missing=ar&page=2');
    fireEvent.change(await screen.findByLabelText('Search titles'), { target: { value: 'news' } });
    await waitFor(() => expect(window.location.hash).toBe('#/content?missing=ar&search=news'));
  });

  it('creates only the translations that are missing', async () => {
    const calls = show(<ContentPage />, { ...answers, 'POST /content/bulk-translate': [{ objectId: 3, targetLang: 'de', newId: 13 }] }, '#/content');
    fireEvent.click(await screen.findByLabelText('Select all'));
    open(screen.getByRole('button', { name: 'Create drafts' }));
    fireEvent.click(await screen.findByRole('menuitem', { name: /Deutsch/ }));

    await waitFor(() =>
      expect(calls.find(({ method }) => method === 'POST')?.body).toMatchObject({ objectType: 'post', objectIds: [3], targetLangs: ['de'] })
    );
  });

  it('orders drafts for what is not published', async () => {
    const calls = show(<ContentPage />, { ...answers, 'POST /ai/drafts': { queued: 2 } }, '#/content', { hasAi: true });
    fireEvent.click(await screen.findByLabelText('Select all'));
    open(screen.getByRole('button', { name: 'Draft with AI' }));
    const item = await screen.findByRole('menuitem', { name: /Deutsch/ });
    expect(item).toHaveTextContent('2');
    fireEvent.click(item);
    await waitFor(() => expect(calls.find(({ method }) => method === 'POST')?.body).toEqual({ objectIds: [1, 2, 3], targetLangs: ['de'] }));
  });
});
