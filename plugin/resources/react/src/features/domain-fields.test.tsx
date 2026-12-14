import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DomainFields } from './domain-fields';

describe('DomainFields', () => {
  beforeEach(() => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        data: [
          { code: 'en', nativeName: 'English', isDefault: true },
          { code: 'de', nativeName: 'Deutsch', isDefault: false },
        ],
      }),
    }));
  });

  it('edits the domains of all languages but the default one', async () => {
    const onChange = vi.fn();
    render(
      <QueryClientProvider client={new QueryClient()}>
        <DomainFields value={{ fr: 'example.fr' }} onChange={onChange} />
      </QueryClientProvider>
    );

    const input = await screen.findByLabelText('Domain – Deutsch');
    expect(screen.queryByLabelText('Domain – English')).toBeNull();

    fireEvent.blur(input);
    expect(onChange).not.toHaveBeenCalled();

    fireEvent.change(input, { target: { value: ' example.de ' } });
    fireEvent.blur(input);
    expect(onChange).toHaveBeenCalledWith({ fr: 'example.fr', de: 'example.de' });
  });
});
