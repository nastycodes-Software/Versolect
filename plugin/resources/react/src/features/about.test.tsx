import { cleanup, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { build } from '@/lib/build';
import { show } from '@/test/render';
import { About } from './about';

const open = async () => {
  fireEvent.click(screen.getByRole('button', { name: 'Version 1.2.3' }));

  return screen.findByRole('dialog', { name: 'About Versolect' });
};

describe('About', () => {
  afterEach(() => {
    Reflect.deleteProperty(navigator, 'clipboard');
  });

  it('tells exactly what is installed, and copies it', async () => {
    const writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    show(<About />, {}, '', { version: '1.2.3', system: { wordpress: '7.2', php: '8.5.1' } });

    const dialog = await open();
    for (const text of ['1.2.3', '#7 (abc1234)', 'feat: add a test', '7.2', '8.5.1']) {
      expect(dialog).toHaveTextContent(text);
    }

    expect(screen.getByRole('link', { name: '#7 (abc1234)' })).toHaveAttribute(
      'href',
      'https://github.com/nastycodes-Software/Versolect/releases/tag/v1.2.3'
    );

    fireEvent.click(screen.getByRole('button', { name: 'Copy details' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Copied' })).toBeInTheDocument());
    expect(writeText).toHaveBeenCalledWith(
      'Versolect 1.2.3\nBuild #7 (abc1234), modified, 2026-01-02T12:00:00Z\nWordPress 7.2\nPHP 8.5.1'
    );
  });

  it('has no release for what somebody has built on their own', async () => {
    vi.spyOn(build!, 'number', 'get').mockReturnValue(null);
    show(<About />, {}, '', { version: '1.2.3' });

    expect(await open()).toHaveTextContent('abc1234, with local changes');
    expect(screen.queryByRole('link', { name: /abc1234/ })).not.toBeInTheDocument();
  });

  describe('with the right to update plugins', () => {
    const update = { url: '/wp-admin/admin-ajax.php', plugin: 'versolect/plugin.php', nonce: 'n' };
    const answer = (answers: Record<string, unknown>) => {
      show(<About />, {}, '', { version: '1.2.3', update });
      const actions: string[] = [];
      vi.stubGlobal('fetch', vi.fn(async (_: string, { body }: { body: URLSearchParams }) => {
        actions.push(`${body.get('action')} ${body.get('plugin')} ${body.get('_ajax_nonce')}`);

        return { json: async () => answers[body.get('action')!] };
      }));

      return actions;
    };

    it('installs a new version, and says why it could not', async () => {
      const actions = answer({
        versolect_update: { success: true, data: { version: '1.3.0', url: 'https://example.org/v1.3.0' } },
        'update-plugin': { success: false, data: { errorMessage: 'No space left.' } },
      });

      await open();
      fireEvent.click(await screen.findByRole('button', { name: 'Install' }));
      expect(await screen.findByText('No space left.')).toBeInTheDocument();
      expect(screen.getByRole('status')).toHaveTextContent('Version 1.3.0 is available.');
      expect(screen.getByRole('button', { name: 'Install' })).toBeEnabled();
      expect(actions).toEqual(['versolect_update versolect/plugin.php n', 'update-plugin versolect/plugin.php n']);
    });

    it('tells whether there is none, or whether it could not look', async () => {
      answer({ versolect_update: { success: true } });
      await open();
      expect(await screen.findByText('This is the newest version.')).toBeInTheDocument();
      cleanup();
      answer({ versolect_update: { success: false } });
      await open();
      expect(await screen.findByText('Could not look for a new version.')).toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Install' })).not.toBeInTheDocument();
    });
  });

  it('does not tell others about the server, nor offers what the browser cannot do', async () => {
    show(<About />, {}, '', { version: '1.2.3' });

    expect(await open()).not.toHaveTextContent('PHP');
    expect(screen.queryByRole('button', { name: 'Copy details' })).not.toBeInTheDocument();
  });
});
