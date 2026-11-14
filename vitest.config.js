import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath } from 'node:url'

// Separate from vite.config.js on purpose: the Laravel plugin is not needed
// to run tests, and this keeps `npm run dev` / `npm run build` untouched.
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    include: ['tests/js/**/*.test.js'],
    setupFiles: ['tests/js/setup.js'],
    restoreMocks: false,
  },
})
