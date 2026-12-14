import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Settings } from '@/lib/api';
import { ContentTypes } from './content-types';

const settings: Settings = {
  urlMode: 'prefix',
  hideDefaultPrefix: true,
  detectBrowserLanguage: false,
  copyContent: true,
  sync: [],
  domainMap: {},
  enabledPostTypes: ['post', 'product'],
  enabledTaxonomies: [],
  aiTranslation: false,
  aiProvider: '',
  slugs: { 'post:product': { de: 'produkt', fr: 'produit' } },
};

const answers: Record<string, unknown> = {
  '/languages': [
    { code: 'en', nativeName: 'English', isDefault: true },
    { code: 'de', nativeName: 'Deutsch', isDefault: false },
  ],
  '/post-types': [
    { slug: 'post', label: 'Posts', base: null, archiveBase: null, isRequired: false },
    { slug: 'product', label: 'Products', base: 'product', archiveBase: 'all-products', isRequired: true },
  ],
  '/taxonomies': [{ slug: 'category', label: 'Categories', base: 'category', archiveBase: null, isRequired: false }],
};

describe('ContentTypes', () => {
  const onChange = vi.fn();

  beforeEach(() => {
    onChange.mockReset();
    vi.stubGlobal('fetch', vi.fn(async (url: string) => ({
      ok: true,
      json: async () => ({ data: answers[url.replace(/^.*versolect\/v1/, '').replace('?_locale=user', '')] }),
    })));
    render(
      <QueryClientProvider client={new QueryClient()}>
        <ContentTypes settings={settings} onChange={onChange} />
      </QueryClientProvider>
    );
  });

  it('turns types on and off', async () => {
    fireEvent.click(await screen.findByLabelText('Categories'));
    expect(onChange).toHaveBeenLastCalledWith({ enabledTaxonomies: ['category'] });

    fireEvent.click(await screen.findByLabelText('Posts'));
    expect(onChange).toHaveBeenLastCalledWith({ enabledPostTypes: ['product'] });
  });

  it('does not turn off what a plugin has set', async () => {
    const field = await screen.findByLabelText('Products');
    expect(field).toBeDisabled();
    expect(field).toBeChecked();
    expect(screen.getByText('Set by a plugin or theme.')).toBeInTheDocument();
  });

  it('changes and removes the address of one language only', async () => {
    fireEvent.click(await screen.findByLabelText('Address of Products'));
    const input = await screen.findByLabelText('Products – Deutsch');
    expect(input).toHaveValue('produkt');
    expect(screen.queryByLabelText('Address of Posts')).toBeNull();

    fireEvent.change(input, { target: { value: 'ware' } });
    fireEvent.blur(input);
    expect(onChange).toHaveBeenLastCalledWith({ slugs: { 'post:product': { fr: 'produit', de: 'ware' } } });

    fireEvent.change(input, { target: { value: '' } });
    fireEvent.blur(input);
    expect(onChange).toHaveBeenLastCalledWith({ slugs: { 'post:product': { fr: 'produit' } } });
  });

  it('changes the address of an archive that has its own', async () => {
    fireEvent.click(await screen.findByLabelText('Address of Archive of Products'));
    const input = await screen.findByLabelText('Archive of Products – Deutsch');
    expect(input).toHaveAttribute('placeholder', 'all-products');

    fireEvent.change(input, { target: { value: 'alle-produkte' } });
    fireEvent.blur(input);
    expect(onChange).toHaveBeenLastCalledWith({ slugs: { ...settings.slugs, 'archive:product': { de: 'alle-produkte' } } });
  });
});
