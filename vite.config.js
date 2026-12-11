import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// When running inside Docker (compose.yaml "vite" service) the dev server must listen
// on all interfaces, while the browser reaches it via localhost.
const inDocker = process.env.VITE_IN_DOCKER === '1';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: inDocker
        ? {
              host: '0.0.0.0',
              port: 5173,
              strictPort: true,
              origin: 'http://localhost:5173',
              hmr: { host: 'localhost' },
              watch: { usePolling: true },
          }
        : undefined,
});
