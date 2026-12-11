import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { languages, show } from '@/test/render';
import LanguagesPage from './languages-page';

const menu = async (language: string) => {
  fireEvent.keyDown(await screen.findByRole('button', { name: `Actions for ${language}` }), { key: 'Enter' });
};

describe('LanguagesPage', () => {
  it('asks before it deletes, and never offers it for the default language', async () => {
    const calls = show(<LanguagesPage />, { 'GET /languages': languages, 'DELETE /languages/de': { deleted: true } });
    await menu('English');
    expect(await screen.findByRole('menuitem', { name: 'Edit' })).toBeInTheDocument();
    expect(screen.queryByRole('menuitem', { name: 'Delete' })).toBeNull();
    fireEvent.keyDown(screen.getByRole('menu'), { key: 'Escape' });

    await menu('Deutsch');
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
    expect(await screen.findByRole('alertdialog')).toHaveTextContent('Delete Deutsch?');
    expect(calls.some(({ method }) => method === 'DELETE')).toBe(false);
    fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
    await waitFor(() => expect(calls.some(({ method, path }) => method === 'DELETE' && path === '/languages/de')).toBe(true));
  });

  it('changes the order of all languages at once', async () => {
    const calls = show(<LanguagesPage />, { 'GET /languages': languages, 'POST /languages/reorder': languages });
    await menu('العربية');
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Move up' }));
    await waitFor(() => expect(JSON.stringify(calls.find(({ method }) => method !== 'GET')?.body)).toContain('{"en":0,"ar":1,"de":2}'));
  });

  it('shows formats of dates as visitors see them', async () => {
    const formats = {
      dateFormat: [{ format: '', preview: 'März 5, 2026' }, { format: 'j. F Y', preview: '5. März 2026' }],
      timeFormat: [{ format: '', preview: '2:05 pm' }, { format: 'H:i', preview: '14:05' }],
    };
    const calls = show(<LanguagesPage />, {
      'GET /languages': languages,
      'GET /languages/de/formats': ({ path }: { path: string }) =>
        path.includes('date=D') ? { ...formats, dateFormat: [...formats.dateFormat, { format: 'D', preview: 'Mi.' }] } : formats,
      'PATCH /languages/de': languages[1],
    });
    await menu('Deutsch');
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Edit' }));
    const field = await screen.findByRole('combobox', { name: 'Date' });
    expect(field).toHaveTextContent('März 5, 2026 (like the site)');
    fireEvent.keyDown(field, { key: 'Enter' });
    fireEvent.keyDown(await screen.findByRole('option', { name: '5. März 2026' }), { key: 'Enter' });
    expect(field).toHaveTextContent('5. März 2026');

    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Date' }), { key: 'Enter' });
    fireEvent.keyDown(await screen.findByRole('option', { name: 'Other format' }), { key: 'Enter' });
    fireEvent.change(screen.getByLabelText('Date: Other format'), { target: { value: 'D' } });
    expect(await screen.findByText('Mi.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(calls.find(({ method }) => method === 'PATCH')?.body).toMatchObject({ dateFormat: 'D', timeFormat: '' }));
  });

  it('adds a language with its language pack', async () => {
    const french = { code: 'fr', locale: 'fr_FR', nativeName: 'Français', englishName: 'French', flag: '🇫🇷', isRtl: false, hasPack: false };
    const calls = show(
      <LanguagesPage />,
      {
        'GET /languages': languages,
        'GET /catalog': { locale: 'en_US', canInstall: true, languages: [french, { ...french, code: 'de', locale: 'de_DE', englishName: 'German' }] },
        'POST /languages': french,
        'POST /languages/fr/pack': french,
      },
      '#/languages?add=1'
    );
    await screen.findByRole('option', { name: /French/ });
    // What is configured already is not in the list.
    await waitFor(() => expect(screen.queryByRole('option', { name: /German/ })).toBeNull());
    fireEvent.click(screen.getByRole('option', { name: /French/ }));
    await waitFor(() => expect(calls.filter(({ method }) => method === 'POST').map(({ path }) => path)).toEqual(['/languages', '/languages/fr/pack']));
    await waitFor(() => expect(window.location.hash).toBe('#/languages'));
  });
});
