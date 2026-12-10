import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

/**
 * PayDesk web portal. In development the API is proxied, so the browser only
 * ever talks to the Vite origin: no CORS, and the bearer token never leaves it.
 * API_PROXY_TARGET is http://nginx inside Docker Compose.
 */
export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    host: true,
    port: 5173,
    // Let an ngrok tunnel to this dev server through (Vite rejects unknown
    // Host headers). One tunnel then serves the portal, the API and the
    // M-Pesa callback, since /api is proxied below.
    allowedHosts: ['.ngrok-free.dev', '.ngrok-free.app'],
    proxy: {
      '/api': {
        target: process.env.API_PROXY_TARGET ?? 'http://localhost:8000',
        changeOrigin: true,
      },
    },
  },
});
