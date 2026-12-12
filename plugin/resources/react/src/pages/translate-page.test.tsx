import { fireEvent, screen, waitFor } from '@testing-library/react';
import { toast } from 'sonner';
import { describe, expect, it, vi } from 'vitest';
import { languages, show } from '@/test/render';
import TranslatePage from './translate-page';

const texts = {
  objectType: 'post',
  objectId: 5,
  title: 'About',
  sourceLang: 'en',
  targetLang: 'de',
  targetId: 6,
  status: 'draft',
  canPublish: false,
  isMirror: false,
  sourceEditUrl: '/edit/5',
  targetEditUrl: '/edit/6',
  targetUrl: '',
  units: [
    { id: 'title:1', field: 'title', source: 'About', target: 'Über uns', state: 'translated', codes: [] },
    { id: 'content:1', field: 'content', source: 'Read <g id="1">more</g>', target: null, state: 'initial', codes: [{ id: 1, name: 'a' }] },
  ],
};
const answers = { 'GET /languages': languages, 'GET /content/texts': texts };
const hash = '#/translate/post/5/de';
const warning = vi.spyOn(toast, 'warning');

describe('TranslatePage', () => {
  it('saves only what has changed', async () => {
    const calls = show(
      <TranslatePage />,
      { ...answers, 'POST /content/texts': { ...texts, units: [texts.units[0], { ...texts.units[1], target: 'Mehr <g id="1">lesen</g>', state: 'translated' }], texts: 1, outdated: 0 } },
      hash
    );
    const field = await screen.findByLabelText('Content: Read <1>more</1>');
    expect(screen.getByRole('button', { name: 'Save' })).toBeDisabled();

    fireEvent.change(field, { target: { value: 'Mehr <1>lesen' } });
    expect(screen.getByRole('alert')).toHaveTextContent('A tag is not closed');
    fireEvent.keyDown(window, { key: 's', ctrlKey: true });
    expect(calls.filter(({ method }) => method === 'POST')).toHaveLength(0);

    fireEvent.change(field, { target: { value: 'Mehr <1>lesen</1>' } });
    expect(screen.getByText('1 text not saved')).toBeInTheDocument();
    fireEvent.keyDown(window, { key: 's', ctrlKey: true });
    await waitFor(() => expect(screen.queryByText('1 text not saved')).toBeNull());
    expect(calls.find(({ method }) => method === 'POST')?.body).toEqual({
      objectType: 'post',
      objectId: 5,
      lang: 'de',
      texts: { 'content:1': 'Mehr <g id="1">lesen</g>' },
    });
    expect(field).toHaveValue('Mehr <1>lesen</1>');
  });

  it('offers to publish only with the permission', async () => {
    show(<TranslatePage />, answers, hash);
    fireEvent.keyDown(await screen.findByRole('button', { name: 'More ways to save' }), { key: 'Enter' });
    expect(await screen.findByRole('menuitem', { name: 'Save and submit for review' })).toBeInTheDocument();
    expect(screen.queryByRole('menuitem', { name: 'Save and publish' })).toBeNull();
  });

  it('copies the original and shows only what is missing', async () => {
    show(<TranslatePage />, answers, hash);
    fireEvent.click(await screen.findByRole('switch', { name: 'Only what is not translated' }));
    expect(screen.getAllByRole('textbox')).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Copy original' }));
    expect(screen.getByRole('textbox')).toHaveValue('Read <1>more</1>');
  });

  it('does not translate copies of the original', async () => {
    show(<TranslatePage />, { ...answers, 'GET /content/texts': { ...texts, isMirror: true } }, hash);
    expect(await screen.findByText('This translation is a copy of its original')).toBeInTheDocument();
    expect(screen.queryByRole('textbox')).toBeNull();
  });

  it('suggests what is missing, and saves nothing by itself', async () => {
    const calls = show(
      <TranslatePage />,
      { ...answers, 'POST /ai/texts': { texts: { 'content:1': 'Mehr <g id="1">lesen</g>' }, failed: [], incomplete: [] } },
      hash,
      { hasAi: true }
    );
    fireEvent.click(await screen.findByRole('button', { name: 'Suggest 1 missing text' }));
    expect(await screen.findByText('AI suggestion, please check')).toBeInTheDocument();
    const field = screen.getByLabelText('Content: Read <1>more</1>');
    expect(field).toHaveValue('Mehr <1>lesen</1>');
    expect(calls.filter(({ method }) => method === 'POST')).toEqual([
      { method: 'POST', path: '/ai/texts', body: { objectType: 'post', objectId: 5, lang: 'de', units: ['content:1'] } },
    ]);
    expect(screen.getByRole('button', { name: 'Save' })).toBeEnabled();

    // Now it is the text of a person.
    fireEvent.change(field, { target: { value: 'Mehr <1>dazu</1>' } });
    expect(screen.getByText('Not saved')).toBeInTheDocument();
  });

  it('tells which suggestions lack a link', async () => {
    show(
      <TranslatePage />,
      { ...answers, 'POST /ai/texts': { texts: { 'content:1': 'Mehr lesen' }, failed: [], incomplete: ['content:1'] } },
      hash,
      { hasAi: true }
    );
    fireEvent.click(await screen.findByRole('button', { name: 'Suggest 1 missing text' }));
    await waitFor(() => expect(screen.getByLabelText('Content: Read <1>more</1>')).toHaveValue('Mehr lesen'));
    expect(warning).toHaveBeenCalledWith(expect.stringContaining('1 suggestion lacks a link'));
    expect(screen.getByRole('button', { name: '<1> a' })).toBeInTheDocument();
  });

  it('keeps what could not be saved', async () => {
    show(<TranslatePage />, { ...answers, 'POST /content/texts': { ...texts, texts: 0, outdated: 1 } }, hash);
    const field = await screen.findByLabelText('Content: Read <1>more</1>');
    fireEvent.change(field, { target: { value: 'Mehr <1>lesen</1>' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(warning).toHaveBeenCalledWith(expect.stringContaining('1 text was not saved')));
    expect(field).toHaveValue('Mehr <1>lesen</1>');
    expect(screen.getByText('1 text not saved')).toBeInTheDocument();
  });

  it('loads again after a visit to WordPress, but never over unsaved text', async () => {
    const calls = show(<TranslatePage />, answers, hash);
    const field = await screen.findByLabelText('Content: Read <1>more</1>');
    const loads = () => calls.filter(({ path }) => path.startsWith('/content/texts')).length;
    fireEvent(document, new Event('visibilitychange'));
    await waitFor(() => expect(loads()).toBe(2));
    fireEvent.change(field, { target: { value: 'Mehr' } });
    fireEvent(document, new Event('visibilitychange'));
    await new Promise((resolve) => setTimeout(resolve, 20));
    expect(loads()).toBe(2);
  });

  it('has no suggestions while they are turned off', async () => {
    show(<TranslatePage />, answers, hash);
    await screen.findByRole('button', { name: 'Copy original' });
    expect(screen.queryByRole('button', { name: /Suggest/ })).toBeNull();
  });
});
