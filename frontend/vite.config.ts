import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import { wasiBuildFallback } from './vite/wasiBuildFallback.ts'

export default defineConfig({
  plugins: [wasiBuildFallback(), vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
})
