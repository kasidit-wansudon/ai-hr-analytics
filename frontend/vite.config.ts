import { fileURLToPath } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

const proxy = { '/api': process.env.BACKEND_URL ?? 'http://127.0.0.1:8000' }

export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: { port: 3000, proxy },
  preview: { port: 3000, proxy },
  build: { chunkSizeWarningLimit: 700 }, // echarts
})
