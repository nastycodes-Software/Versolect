import { useMemo, useSyncExternalStore } from 'react';

/** The view is part of the address, "#/content?missing=de", so it can be shared and "back" works. */
export interface Route {
  path: string[];
  params: Record<string, string>;
}

type Params = Record<string, string | number | null | undefined>;

export function href(path: string, params: Params = {}): string {
  const query = new URLSearchParams();

  for (const [name, value] of Object.entries(params)) {
    if (value !== null && value !== undefined && value !== '') {
      query.set(name, String(value));
    }
  }

  return `#/${path}${query.size > 0 ? `?${query}` : ''}`;
}

export function navigate(path: string, params?: Params, { replace = false } = {}): void {
  if (replace) {
    window.history.replaceState(null, '', href(path, params));
    window.dispatchEvent(new HashChangeEvent('hashchange'));
  } else {
    window.location.hash = href(path, params);
  }
}

export function parse(hash: string): Route {
  const [path, query = ''] = hash.replace(/^#?\/?/, '').split('?');

  return {
    path: path.split('/').filter(Boolean).map(decodeURIComponent),
    params: Object.fromEntries(new URLSearchParams(query)),
  };
}

function subscribe(listener: () => void): () => void {
  window.addEventListener('hashchange', listener);
  return () => window.removeEventListener('hashchange', listener);
}

export function useRoute(): Route {
  const hash = useSyncExternalStore(subscribe, () => window.location.hash);

  return useMemo(() => parse(hash), [hash]);
}
