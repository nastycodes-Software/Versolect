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
  test: {
    globals: true,
    environment: 'jsdom',
    // Warnings of React only matter where a test fails.
    silent: 'passed-only',
    setupFiles: ['./src/test/setup.ts'],
    include: ['src/**/*.test.{ts,tsx}', 'scripts/*.test.mjs'],
  },
});
