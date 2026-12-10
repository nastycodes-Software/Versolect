import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { show } from '@/test/render';
import SetupPage from './setup-page';

const language = (code: string, locale: string, englishName: string, hasPack: boolean) => ({
  code, locale, englishName, nativeName: englishName, flag: '', isRtl: false, hasPack,
});

describe('SetupPage', () => {
  it('creates the languages in the chosen order and installs what is missing', async () => {
    const calls = show(<SetupPage />, {
      'GET /catalog': { locale: 'de_DE', canInstall: true, languages: [language('de', 'de_DE', 'German', true), language('fr', 'fr_FR', 'French', false)] },
      'GET /post-types': [{ slug: 'post', label: 'Posts', base: null }, { slug: 'page', label: 'Pages', base: null }],
      'POST /setup': { languages: ['fr', 'de'] },
      'POST /languages/fr/pack': {},
    });
    fireEvent.click(await screen.findByRole('option', { name: /French/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Make default' }));
    fireEvent.click(screen.getByRole('radio', { name: /Subdomain/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Pages' }));
    fireEvent.click(screen.getByRole('button', { name: 'Finish' }));

    await waitFor(() => expect(calls.filter(({ method }) => method === 'POST').map(({ path }) => path)).toEqual(['/setup', '/languages/fr/pack']));
    expect(calls.find(({ path }) => path === '/setup')?.body).toEqual({ locales: ['fr_FR', 'de_DE'], urlMode: 'subdomain', postTypes: ['post'] });
  });
});
