import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';
import path from 'node:path';

/**
 * Serves root /assets and /departments/*.webp during `vite dev` without duplicating image files.
 */
function serveRootMediaPlugin() {
  const rootDir = path.resolve(__dirname, '..');
  const mimeMap = {
    '.png': 'image/png',
    '.jpg': 'image/jpeg',
    '.jpeg': 'image/jpeg',
    '.webp': 'image/webp',
    '.svg': 'image/svg+xml',
    '.css': 'text/css',
  };

  return {
    name: 'serve-root-media',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const cleanUrl = (req.url || '').split('?')[0];
        if (cleanUrl.startsWith('/assets/') || /^\/departments\/[^/]+\.(webp|png|jpg|jpeg)$/i.test(cleanUrl)) {
          const target = path.join(rootDir, cleanUrl.replace(/^\/+/, ''));
          if (target.startsWith(rootDir) && fs.existsSync(target) && fs.statSync(target).isFile()) {
            const ext = path.extname(target).toLowerCase();
            res.setHeader('Content-Type', mimeMap[ext] || 'application/octet-stream');
            fs.createReadStream(target).pipe(res);
            return;
          }
        }
        next();
      });
    },
  };
}

export default defineConfig({
  plugins: [react(), tailwindcss(), serveRootMediaPlugin()],
  base: './',
  publicDir: false,
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: process.env.VITE_API_TARGET || 'http://127.0.0.1/mptc-project',
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: '..',
    emptyOutDir: false,
    assetsDir: 'assets/spa',
    rollupOptions: {
      output: {
        manualChunks: {
          react: ['react', 'react-dom', 'react-router-dom'],
          motion: ['framer-motion', 'gsap'],
          icons: ['lucide-react'],
        },
      },
    },
  },
});
