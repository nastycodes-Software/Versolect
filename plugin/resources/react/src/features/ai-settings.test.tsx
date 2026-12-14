import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { Settings } from '@/lib/api';
import { languages, show } from '@/test/render';
import { AiSettings } from './ai-settings';

const settings: Settings = {
  urlMode: 'prefix',
  hideDefaultPrefix: true,
  detectBrowserLanguage: false,
  copyContent: true,
  sync: [],
  domainMap: {},
  enabledPostTypes: [],
  enabledTaxonomies: [],
  slugs: {},
  aiTranslation: false,
  aiProvider: '',
};
const ready = { isEnabled: true, state: 'ready', providers: [{ id: 'a', name: 'Provider A', isConnected: true }], connectorsUrl: '/connectors' };
const guidance = {
  tone: 'Friendly',
  tones: { de: 'Informal' },
  glossary: [
    { term: 'cart', translations: { de: 'Warenkorb' }, note: '' },
    { term: 'Versolect', translations: {}, note: '' },
  ],
};
const answers = {
  'GET /languages': languages,
  'GET /ai': ready,
  'GET /ai/guidance': guidance,
  'PATCH /ai/guidance': ({ body }: { body: unknown }) => ({ ...guidance, ...(body as object) }),
};
const on = { ...settings, aiTranslation: true };

describe('AiSettings', () => {
  it('leads to the connectors of WordPress', async () => {
    const change = vi.fn();
    show(<AiSettings settings={settings} onChange={change} />, { ...answers, 'GET /ai': { ...ready, state: 'unconnected', providers: [] } });
    expect(await screen.findByRole('link', { name: 'Connect' })).toHaveAttribute('href', '/connectors');
    expect(screen.getByRole('switch', { name: 'Allow translation with AI' })).toBeDisabled();
    expect(screen.queryByText('Glossary')).toBeNull();
  });

  it('explains what old versions of WordPress lack', async () => {
    show(<AiSettings settings={settings} onChange={vi.fn()} />, { ...answers, 'GET /ai': { ...ready, state: 'unsupported', providers: [], connectorsUrl: '' } });
    expect(await screen.findByText('This needs WordPress 7.0 or later')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Connect' })).toBeNull();
  });

  it('is turned on by the user', async () => {
    const change = vi.fn();
    show(<AiSettings settings={settings} onChange={change} />, answers);
    fireEvent.click(await screen.findByRole('switch', { name: 'Allow translation with AI' }));
    expect(change).toHaveBeenCalledWith({ aiTranslation: true });
    expect(screen.getByText('Provider A')).toBeInTheDocument();
  });

  it('saves the tone when the field is left', async () => {
    const calls = show(<AiSettings settings={on} onChange={vi.fn()} />, answers);
    const field = await screen.findByLabelText(/Deutsch/);
    fireEvent.blur(field);
    expect(calls.some(({ method }) => method === 'PATCH')).toBe(false);
    fireEvent.change(field, { target: { value: 'Formal ' } });
    fireEvent.blur(field);
    await waitFor(() => expect(calls.find(({ method }) => method === 'PATCH')?.body).toEqual({ tones: { de: 'Formal' } }));
  });

  it('edits the glossary', async () => {
    const calls = show(<AiSettings settings={on} onChange={vi.fn()} />, answers);
    const saved = () => calls.filter(({ method }) => method === 'PATCH').at(-1)?.body;
    expect(await screen.findByText('Is never translated')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Add term' }));
    const dialog = within(await screen.findByRole('dialog'));
    const save = dialog.getByRole('button', { name: 'Save' });
    fireEvent.change(dialog.getByLabelText(/^Term/), { target: { value: 'cart' } });
    expect(dialog.getByText('This term is already in the glossary.')).toBeInTheDocument();
    fireEvent.change(dialog.getByLabelText(/^Term/), { target: { value: 'plugin' } });
    expect(save).toBeDisabled();
    fireEvent.change(dialog.getByLabelText(/Deutsch/), { target: { value: 'Erweiterung' } });
    fireEvent.click(save);
    await waitFor(() =>
      expect(saved()).toEqual({ glossary: [...guidance.glossary, { term: 'plugin', translations: { de: 'Erweiterung' }, note: '' }] })
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Remove cart' }));
    await waitFor(() => expect(JSON.stringify(saved())).not.toContain('Warenkorb'));
  });
});
