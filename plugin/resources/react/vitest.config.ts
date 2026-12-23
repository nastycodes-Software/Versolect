import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: [
      { find: /^@(?=\/)/, replacement: fileURLToPath(new URL('./src', import.meta.url)) },
      // WordPress provides these packages at runtime.
      { find: /^@wordpress\/.*/, replacement: fileURLToPath(new URL('./src/test/wordpress.tsx', import.meta.url)) },
    ],
  },
  define: {
    __VERSOLECT_BUILD__: JSON.stringify({ number: '7', commit: 'abc1234', subject: 'feat: add a test', date: '2026-01-02T12:00:00Z', isModified: true }),
  },
  test: {
    globals: true,
    environment: 'jsdom',
    // Warnings of React only matter where a test fails.
    silent: 'passed-only',
    setupFiles: ['./src/test/setup.ts'],
    include: ['src/**/*.test.{ts,tsx}', 'scripts/*.test.mjs'],
  },
});
