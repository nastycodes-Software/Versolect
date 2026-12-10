import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { languages, show } from '@/test/render';
import OverviewPage from './overview-page';

const jobs = { pending: 0, running: 0, failed: 0, items: [] };

describe('OverviewPage', () => {
  it('shows what is missing and leads there', async () => {
    show(<OverviewPage />, {
      'GET /languages': languages,
      'GET /jobs': jobs,
      'GET /content/statistics': {
        coverage: [
          { code: 'de', translated: 6, drafts: 1, outdated: 2, total: 10, percent: 60 },
          { code: 'ar', translated: 10, drafts: 0, outdated: 0, total: 10, percent: 100 },
        ],
        types: [
          { objectType: 'post', subtype: 'page', label: 'Pages', total: 10, translated: { de: 6, ar: 10 }, drafts: { de: 1, ar: 0 }, outdated: { de: 2 } },
        ],
      },
    });

    expect(await screen.findByRole('link', { name: '3 missing' })).toHaveAttribute('href', '#/content?missing=de');
    expect(screen.getByRole('link', { name: '1 draft' })).toHaveAttribute('href', '#/content?drafts=de');
    expect(screen.getByRole('link', { name: '2 originals changed' })).toHaveAttribute('href', '#/content?outdated=de');
    expect(screen.getByText('Everything is translated')).toBeInTheDocument();
    expect(within(screen.getByRole('table')).getByRole('link', { name: '6' })).toHaveAttribute(
      'href',
      '#/content?type=post%3Apage&missing=de'
    );
    // WordPress itself is not installed in Arabic.
    expect(screen.getByRole('button', { name: 'Install' })).toBeInTheDocument();
  });

  it('explains what to do with a single language, and errors', async () => {
    show(<OverviewPage />, { 'GET /languages': languages.slice(0, 1), 'GET /content/statistics': new Error('Broken') });
    expect(await screen.findByRole('link', { name: 'Add language' })).toHaveAttribute('href', '#/languages?add=1');
  });

  it('offers to repeat what failed', async () => {
    show(<OverviewPage />, { 'GET /languages': languages, 'GET /content/statistics': new Error('Broken') });
    expect(await screen.findByText('Broken')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Try again' })).toBeInTheDocument();
  });
});
