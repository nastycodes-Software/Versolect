import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { selectedItems } from '@/features/xliff-export';
import { download, readText } from '@/lib/files';
import FilesPage from './files-page';

vi.mock('@/lib/files', async (original) => ({ ...(await original<typeof import('@/lib/files')>()), download: vi.fn() }));

const language = (code: string, nativeName: string, isDefault: boolean) => ({ code, locale: `${code}_XX`, nativeName, isDefault, flag: null });
const result = { type: 'post', id: 5, title: 'Hello', texts: 3, outdated: 1, message: '', editUrl: 'http://x/edit' };
const calls: { url: string; body: Record<string, unknown> }[] = [];

beforeEach(() => {
  calls.length = 0;
  window.versolectConfig = { canManage: true };
  vi.stubGlobal('fetch', async (url: string, init?: RequestInit) => {
    const body = init?.body ? (JSON.parse(String(init.body)) as Record<string, unknown>) : {};
    calls.push({ url, body });
    const data = url.includes('/languages')
      ? [language('en', 'English', true), language('de', 'Deutsch', false)]
      : url.includes('/content/statistics')
        ? { types: [{ objectType: 'post', subtype: 'page', label: 'Pages' }] }
          : url.includes('/export')
            ? { files: [{ name: 'a.xlf', content: '<xliff/>', items: 1, units: 2, words: 1234 }] }
            : url.includes('/import')
              ? { sourceLang: 'en-XX', targetLang: 'de-XX', queued: 0, results: [{ ...result, result: 'created' }] }
              : [];
    return { ok: true, json: async () => ({ data }) };
  });
  render(
    <QueryClientProvider client={new QueryClient()}>
      <FilesPage />
    </QueryClientProvider>
  );
});

describe('FilesPage', () => {
  it('exports what was chosen', async () => {
    fireEvent.click(await screen.findByRole('button', { name: 'Media texts' }));
    fireEvent.click(screen.getByRole('button', { name: 'Export' }));

    expect(await screen.findByText(/2 texts, 1.234 words/)).toBeInTheDocument();
    expect(calls.find(({ url }) => url.includes('/export'))?.body).toEqual({
      targetLangs: ['de'], version: '1.2', onlyMissing: true, postTypes: ['page'], taxonomies: [], media: false, strings: true,
    });
    expect(download).toHaveBeenCalledWith('a.xlf', '<xliff/>', 'application/xliff+xml');
  });

  it('shows what an import changes before it saves', async () => {
    const file = new File(['<xliff>ü</xliff>'], 'de.xlf');
    fireEvent.change(await screen.findByLabelText('Translated files'), { target: { files: [file] } });

    expect(await screen.findByText('New translation')).toBeInTheDocument();
    expect(screen.getByText('Deutsch · 3 texts · 1 skipped')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Import' }));
    await waitFor(() => expect(screen.getByText('Created')).toBeInTheDocument());

    const imports = calls.filter(({ url }) => url.includes('/import')).map(({ body }) => body);
    expect(imports).toEqual([
      { content: '<xliff>ü</xliff>', dryRun: true },
      { content: '<xliff>ü</xliff>', dryRun: false },
    ]);
    expect(screen.getByRole('link', { name: 'Hello' })).toHaveAttribute('href', 'http://x/edit');
  });

  it('understands selections from lists and files in UTF-16', async () => {
    expect(selectedItems('?page=versolect&export=term:3,4')).toEqual([{ type: 'term', id: 3 }, { type: 'term', id: 4 }]);
    expect(selectedItems('?export=x:3')).toEqual([]);
    expect(await readText(new Blob([new Uint8Array([0xff, 0xfe, 0xfc, 0x00])]))).toBe('ü');
  });
});
