import tailwindcss from '@tailwindcss/vite';
import { playwright } from '@vitest/browser-playwright';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  // The layout tests import the theme CSS, which Tailwind compiles.
  plugins: [tailwindcss()],
  // Bundled up front: found during a run, it makes Vite reload the test that imports it.
  optimizeDeps: { include: ['@studiometa/ui/autoload'] },
  test: {
    // The framework ships Node-only tests under vendor/; they run from the
    // monorepo root, not here, and would fail in the browser environment.
    exclude: ['**/node_modules/**', '**/vendor/**'],
    browser: {
      enabled: true,
      provider: playwright(),
      headless: true,
      instances: [{ browser: 'chromium' }],
    },
  },
});
