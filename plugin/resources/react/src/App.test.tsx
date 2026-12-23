import { act, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '@/App';
import { client } from '@/lib/client';
import { languages, show } from '@/test/render';

const made = () => screen.findByRole('link', { name: 'nasty.codes Software' });

describe('App', () => {
  it('names its author in every view and offers to support them', async () => {
    client.clear();
    show(<App />, { 'GET /languages': languages }, '#/files');

    expect(await made()).toHaveAttribute('href', 'https://nasty.codes');
    expect(screen.getByRole('contentinfo')).toHaveTextContent('Made by nasty.codes Software');
    expect(screen.getByRole('link', { name: /^Buy me a coffee/ })).toHaveAttribute(
      'href',
      'https://buymeacoffee.com/nastycodes'
    );
  });

  it('continues in the new view after a change', async () => {
    client.clear();
    show(<App />, { 'GET /languages': languages }, '#/files');
    await made();
    expect(document.title).toBe('Translation files ‹ Versolect');
    expect(document.body).toHaveFocus();

    act(() => {
      window.location.hash = '#/health';
    });

    await waitFor(() => expect(screen.getByRole('region', { name: 'Health' })).toHaveFocus());
    expect(document.title).toBe('Health ‹ Versolect');
  });

  it('names its author in the setup, which has no sidebar', async () => {
    client.clear();
    show(<App />, { 'GET /languages': [] });

    // The sidebar is there until the languages have loaded.
    await waitFor(() => expect(screen.queryByRole('link', { name: /^Buy me a coffee/ })).not.toBeInTheDocument());
    expect(await made()).toBeInTheDocument();
  });
});
