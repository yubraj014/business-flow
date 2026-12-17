import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    host: '0.0.0.0',
    port: 5173,
    allowedHosts: ['.localhost'],
    proxy: {
      '/api': { target: process.env.API_PROXY_TARGET ?? 'http://localhost:8088', changeOrigin: false },
      '/sanctum': { target: process.env.API_PROXY_TARGET ?? 'http://localhost:8088', changeOrigin: false },
    },
  },
})
