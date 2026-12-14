import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { Integrations } from './integrations';

const show = (answer: { ok: boolean; json: () => Promise<unknown> }) => {
  const fetch = vi.fn(async () => answer);
  vi.stubGlobal('fetch', fetch);
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <Integrations />
    </QueryClientProvider>
  );
  return fetch;
};

describe('Integrations', () => {
  it('tells which plugins work and which are too old', async () => {
    show({
      ok: true,
      json: async () => ({
        data: [
          { name: 'WooCommerce', version: '9.0', requires: '10.8', isActive: false },
          { name: 'Elementor', version: '4.4', requires: '3.20', isActive: true },
          { name: 'Yoast SEO', version: null, requires: '20.0', isActive: false },
        ],
      }),
    });
    const [shop, builder, seo] = await screen.findAllByRole('listitem');

    expect(within(shop).getByText('Needs version 10.8')).toBeInTheDocument();
    expect(within(shop).getByText('Version 9.0')).toBeInTheDocument();
    expect(within(builder).getByText('Connected')).toBeInTheDocument();
    expect(within(seo).getByText('Not active')).toBeInTheDocument();
    expect(within(seo).getByText('From version 20.0')).toBeInTheDocument();
  });

  it('shows an error and loads again', async () => {
    const fetch = show({ ok: false, json: async () => ({ message: 'Database is down.' }) });
    fireEvent.click(await screen.findByText('Try again'));
    expect(screen.getByText('Database is down.')).toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(2);
  });
});
