import '@testing-library/jest-dom';
// Before the check below, so that its cleanup runs after it.
import { configure } from '@testing-library/react';
import axe from 'axe-core';
import { afterEach, expect, vi } from 'vitest';

// The default of one second is too short while other checks run at the same time.
configure({ asyncUtilTimeout: 4000 });

if (typeof window !== 'undefined') {
  // What the browser has and jsdom does not.
  class Observer {
    observe() {}
    unobserve() {}
    disconnect() {}
  }
  // Node has a global of this name that hides the one of jsdom.
  if (!window.localStorage) {
    const items = new Map<string, string>();
    vi.stubGlobal('localStorage', {
      getItem: (key: string) => items.get(key) ?? null,
      setItem: (key: string, value: string) => void items.set(key, value),
      removeItem: (key: string) => void items.delete(key),
    });
  }
  window.ResizeObserver ??= Observer as unknown as typeof ResizeObserver;
  Element.prototype.scrollIntoView ??= () => {};
  window.matchMedia ??= ((query: string) => ({
    matches: false,
    media: query,
    addEventListener: () => {},
    removeEventListener: () => {},
  })) as unknown as typeof window.matchMedia;
}

/** Whatever a test leaves on the screen has to be accessible, too. */
afterEach(async () => {
  if (typeof document === 'undefined' || document.body.childElementCount === 0) {
    return;
  }

  const { violations } = await axe.run(document.body, {
    runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'],
    rules: {
      // jsdom has no layout and no colors.
      'color-contrast': { enabled: false },
      'target-size': { enabled: false },
      // Radix hides the page behind a menu or a dialog and keeps the focus inside.
      'aria-hidden-focus': { enabled: false },
    },
  });

  expect(violations.map(({ help, nodes }) => `${help}: ${nodes.map(({ html }) => html).join(' ')}`)).toEqual([]);
});
