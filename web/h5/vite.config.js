import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

export default defineConfig({
  base: '/h5/',
  plugins: [vue()],
  server: {
    port: 5176,
    proxy: {
      '/api': { target: 'http://127.0.0.1:8896', changeOrigin: true },
      '/uploads': { target: 'http://127.0.0.1:8896', changeOrigin: true },
    },
  },
  build: {
    outDir: '../../server/public/h5',
    emptyOutDir: true,
  },
})
