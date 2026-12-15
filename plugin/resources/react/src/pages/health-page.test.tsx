import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { languages, show } from '@/test/render';
import HealthPage from './health-page';

const slugs = {
  id: 'same-slug',
  count: 12,
  isSerious: true,
  isRepairable: true,
  items: [{ objectType: 'post', objectId: 5, title: 'Team', detail: 'team', lang: '', editUrl: '/edit/5' }],
};
const front = {
  id: 'front-page',
  count: 1,
  isSerious: false,
  isRepairable: false,
  items: [{ objectType: 'post', objectId: 2, title: 'Home', detail: 'Deutsch', lang: 'de', editUrl: '/edit/2' }],
};

describe('HealthPage', () => {
  it('repairs only after a confirmation', async () => {
    const calls = show(<HealthPage />, {
      'GET /languages': languages,
      'GET /health': [slugs, front],
      'POST /health/repair': { repaired: 12, problems: [front] },
    });

    expect(await screen.findByRole('link', { name: 'Team' })).toHaveAttribute('href', '/edit/5');
    expect(screen.getByRole('link', { name: 'Home' })).toHaveAttribute('href', '#/translate/post/2/de');
    expect(screen.getByText('and 11 more')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: 'Repair' })).toHaveLength(1);

    fireEvent.click(screen.getByRole('button', { name: 'Repair' }));
    expect(await screen.findByText(/get a number at the end/)).toBeInTheDocument();
    expect(calls.some(({ method }) => method === 'POST')).toBe(false);
    fireEvent.click(screen.getByRole('button', { name: 'Repair' }));

    await waitFor(() => expect(screen.queryByText('Team')).toBeNull());
    expect(calls.find(({ method }) => method === 'POST')?.body).toEqual({ id: 'same-slug' });
    expect(screen.getByText('Home')).toBeInTheDocument();
  });

  it('says when all is well', async () => {
    show(<HealthPage />, { 'GET /health': [] });
    expect(await screen.findByText('No problems found')).toBeInTheDocument();
  });

  it('shows errors', async () => {
    show(<HealthPage />, { 'GET /health': new Error('Database is down.') });
    expect(await screen.findByText('Database is down.')).toBeInTheDocument();
  });
});
