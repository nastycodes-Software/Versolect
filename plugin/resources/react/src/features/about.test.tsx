import { fireEvent, screen, waitFor } from '@testing-library/react';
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

  it('does not tell others about the server, nor offers what the browser cannot do', async () => {
    show(<About />, {}, '', { version: '1.2.3' });

    expect(await open()).not.toHaveTextContent('PHP');
    expect(screen.queryByRole('button', { name: 'Copy details' })).not.toBeInTheDocument();
  });
});
