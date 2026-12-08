import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { vi } from 'vitest';
import type { Config } from '@/lib/config';
import { TooltipProvider } from '@/components/ui/tooltip';

export interface Call {
  method: string;
  /** Path and query below the namespace, without what every request has. */
  path: string;
  body: unknown;
}

type Answer = unknown | ((call: Call) => unknown);

/**
 * Shows a view at an address and answers its requests by "METHOD /path". An
 * Error as the answer makes the request fail.
 */
export function show(view: ReactNode, answers: Record<string, Answer>, hash = '', config: Partial<Config> = {}): Call[] {
  const calls: Call[] = [];
  window.versolectConfig = { apiUrl: '/versolect/v1', adminUrl: '/wp-admin/', canManage: true, hasStrings: true, ...config };
  window.location.hash = hash;
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init: RequestInit = {}) => {
      const call: Call = {
        method: init.method ?? 'GET',
        path: url.replace('/versolect/v1', '').replace(/[?&]_locale=user$/, ''),
        body: typeof init.body === 'string' ? JSON.parse(init.body) : undefined,
      };
      calls.push(call);
      const answer = answers[`${call.method} ${call.path.split('?')[0]}`];
      const data = typeof answer === 'function' ? answer(call) : answer;

      return data instanceof Error || data === undefined
        ? { ok: false, status: 500, json: async () => ({ message: data?.message ?? `No answer for ${call.method} ${call.path}` }) }
        : { ok: true, json: async () => ({ data }) };
    })
  );
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <TooltipProvider>
        <div id="versolect-portal" />
        {view}
      </TooltipProvider>
    </QueryClientProvider>
  );

  return calls;
}

export const languages = [
  { code: 'en', locale: 'en_US', nativeName: 'English', englishName: 'English', isDefault: true, isEnabled: true, hasPack: true, dateFormat: '', timeFormat: '', order: 0 },
  { code: 'de', locale: 'de_DE', nativeName: 'Deutsch', englishName: 'German', isDefault: false, isEnabled: true, hasPack: true, dateFormat: '', timeFormat: '', order: 1 },
  { code: 'ar', locale: 'ar', nativeName: 'العربية', englishName: 'Arabic', isDefault: false, isEnabled: false, isRtl: true, hasPack: false, dateFormat: '', timeFormat: '', order: 2 },
];
