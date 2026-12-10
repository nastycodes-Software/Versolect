import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { Jobs } from '@/lib/api';
import { JobStatus } from './job-status';

const failure = { id: 7, type: 'translate', payload: { objectId: 12 }, error: 'Not possible.', failedAt: '2026-01-15T10:00:00Z' };

describe('JobStatus', () => {
  it('shows progress and lets the user repeat what failed', async () => {
    let jobs: Jobs = { pending: 2, running: 1, failed: 1, errors: [failure] };
    const fetch = vi.fn(async (_url: string, init?: RequestInit) => {
      if (init?.method === 'POST') {
        jobs = { pending: 0, running: 0, failed: 0, errors: [] };
      }
      return { ok: true, json: async () => ({ data: jobs }) };
    });
    vi.stubGlobal('fetch', fetch);
    window.versolectConfig = { canManage: true };
    render(
      <QueryClientProvider client={new QueryClient()}>
        <JobStatus />
      </QueryClientProvider>
    );

    expect(await screen.findByText('3 background tasks')).toBeInTheDocument();
    fireEvent.click(screen.getByText('1 failed'));
    expect(screen.getByText('Create translations · #12')).toBeInTheDocument();
    fireEvent.click(screen.getByText('Try again'));

    await waitFor(() => expect(screen.queryByText('Failed background tasks')).toBeNull());
    expect(JSON.parse(String(fetch.mock.calls.find(([, init]) => init?.method === 'POST')?.[1]?.body))).toEqual({ id: 7 });
    expect(screen.queryByRole('status')).toBeNull();
  });
});
