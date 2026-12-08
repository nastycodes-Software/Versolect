import { useSyncExternalStore } from 'react';

export type Theme = 'system' | 'light' | 'dark';

const KEY = 'versolect-theme';
const listeners = new Set<() => void>();
const system = window.matchMedia?.('(prefers-color-scheme: dark)');

function read(): Theme {
  const stored = window.localStorage.getItem(KEY);

  return stored === 'light' || stored === 'dark' ? stored : 'system';
}

/** Marks the app itself, so other parts of wp-admin do not change. */
export function applyTheme(): void {
  const theme = read();
  const isDark = theme === 'dark' || (theme === 'system' && (system?.matches ?? false));

  for (const app of document.querySelectorAll('.versolect-app')) {
    app.classList.toggle('dark', isDark);
  }
}

system?.addEventListener('change', applyTheme);

export function setTheme(theme: Theme): void {
  window.localStorage.setItem(KEY, theme);
  applyTheme();
  listeners.forEach((listener) => listener());
}

export function useTheme(): { theme: Theme } {
  const theme = useSyncExternalStore((listener) => {
    listeners.add(listener);
    return () => listeners.delete(listener);
  }, read);

  return { theme };
}
