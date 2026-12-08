import { describe, it, expect, vi, beforeEach } from 'vitest';

describe('api client', () => {
  beforeEach(() => {
    window.versolectConfig = { apiUrl: '/wp-json/versolect/v1', nonce: 'test-nonce' };
    vi.restoreAllMocks();
  });

  it('sends the WP nonce header and returns the data envelope', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ data: [{ code: 'en', nativeName: 'English' }] }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const { api } = await import('@/lib/api');
    const languages = await api.listLanguages();

    expect(languages).toHaveLength(1);
    expect(languages[0].code).toBe('en');

    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/wp-json/versolect/v1/languages?_locale=user');
    expect((init.headers as Headers).get('X-WP-Nonce')).toBe('test-nonce');
  });

  it('throws on error responses', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: false,
        status: 422,
        json: async () => ({ code: 'versolect_invalid', message: 'Language already exists.' }),
      })
    );

    const { api } = await import('@/lib/api');
    await expect(api.listLanguages()).rejects.toThrow('Language already exists.');
  });
});
