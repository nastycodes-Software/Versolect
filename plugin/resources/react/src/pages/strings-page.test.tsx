import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { show } from '@/test/render';
import StringsPage from './strings-page';

const languages = [
  { code: 'en', nativeName: 'English', isDefault: true, flag: null },
  { code: 'de', nativeName: 'Deutsch', isDefault: false, flag: null },
];
const title = {
  key: 'a'.repeat(32),
  context: 'WordPress',
  name: 'blogname',
  value: 'My site',
  isMultiline: false,
  translations: { de: { value: 'Seite', isOutdated: true } },
};

describe('StringsPage', () => {
  let items: unknown[];
  const fetch = vi.fn(async (url: string, init?: RequestInit) => ({
    ok: true,
    json: async () => ({
      data: url.includes('/languages?')
        ? languages
        : init?.method === 'POST'
          ? { ...title, translations: { de: { value: JSON.parse(String(init.body)).value, isOutdated: false } } }
          : { items, total: items.length, contexts: ['WordPress'] },
    }),
  }));

  beforeEach(() => {
    items = [title];
    fetch.mockClear();
    vi.stubGlobal('fetch', fetch);
    render(
      <QueryClientProvider client={new QueryClient()}>
        <StringsPage />
      </QueryClientProvider>
    );
  });

  const posts = () => fetch.mock.calls.filter(([, init]) => init?.method === 'POST');

  it('shows the first other language and saves on leaving a changed field', async () => {
    const input = await screen.findByLabelText('Site title');
    expect(input).toHaveValue('Seite');
    expect(input).toHaveAttribute('lang', 'de');
    expect(screen.getAllByText('Original changed').length).toBeGreaterThan(0);

    fireEvent.blur(input);
    expect(posts()).toHaveLength(0);

    fireEvent.change(input, { target: { value: 'Meine Seite' } });
    fireEvent.blur(input);
    await waitFor(() => expect(posts()).toHaveLength(1));
    expect(posts()[0][0]).toContain(`/strings/${title.key}`);
    expect(JSON.parse(String(posts()[0][1]?.body))).toEqual({ lang: 'de', value: 'Meine Seite' });
  });

  it('searches and says when nothing matches', async () => {
    await screen.findByLabelText('Site title');
    items = [];
    fireEvent.change(screen.getByLabelText('Search texts'), { target: { value: 'footer' } });

    expect(await screen.findByText('No text matches.')).toBeInTheDocument();
    expect(fetch.mock.calls.at(-1)?.[0]).toContain('search=footer');
  });
});

describe('Suggestions for strings', () => {
  it('are saved only when the field is left', async () => {
    const calls = show(
      <StringsPage />,
      {
        'GET /languages': languages,
        'GET /strings': { items: [title], total: 1, contexts: [] },
        [`POST /ai/strings/${title.key}`]: { value: 'Meine Website' },
        [`POST /strings/${title.key}`]: { ...title, translations: { de: { value: 'Meine Website', isOutdated: false } } },
      },
      '',
      { hasAi: true }
    );
    fireEvent.click(await screen.findByRole('button', { name: 'Suggest' }));
    const input = screen.getByLabelText('Site title');
    await waitFor(() => expect(input).toHaveValue('Meine Website'));
    expect(input).toHaveFocus();
    expect(screen.getByText(/It is saved when you leave the field/)).toBeInTheDocument();
    const saved = () => calls.filter(({ path }) => path === `/strings/${title.key}`);
    expect(saved()).toHaveLength(0);
    fireEvent.blur(input);
    await waitFor(() => expect(saved().map(({ body }) => body)).toEqual([{ lang: 'de', value: 'Meine Website' }]));
  });
});
