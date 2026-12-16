import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

export default defineConfig({
  base: '/manage/',
  plugins: [vue()],
  server: {
    port: 5177,
    proxy: {
      '/admin-api': { target: 'http://127.0.0.1:8896', changeOrigin: true },
      '/api': { target: 'http://127.0.0.1:8896', changeOrigin: true },
      '/uploads': { target: 'http://127.0.0.1:8896', changeOrigin: true },
    },
  },
  build: {
    outDir: '../../server/public/manage',
    emptyOutDir: true,
  },
})
