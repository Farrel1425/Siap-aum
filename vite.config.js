import {
    defineConfig,
    normalizePath
} from 'vite';
import laravel, {
    refreshPaths
} from 'laravel-vite-plugin';
import path, {
    dirname,
    resolve
} from 'path';

const __dirname = dirname(__filename);

export default defineConfig({
    css: {
        preprocessorOptions: {
            scss: {
                // Keep application warnings visible; silence dependency deprecations.
                quietDeps: true,
            },
        },
    },
    server: {
        // Vite tetap menerima koneksi dari container Docker, sementara browser
        // lokal mengambil asset melalui alamat yang dapat diaksesnya.
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        cors: {
            origin: ['http://localhost:8080', 'http://127.0.0.1:8080'],
        },
        // Docker Desktop bind mounts on Windows can miss filesystem events.
        watch: {
            usePolling: true,
            interval: 500,
            ignored: ['**/vendor/**', '**/storage/**', '**/Backup/**', '**/backups/**'],
        },
        origin: 'http://localhost:5173',
        hmr: {
            host: 'localhost',
            port: 5173,
        },
    },
    plugins: [
        laravel({
            input: [
                'resources/sass/app.scss',
                'resources/sass/dashboard-theme.scss',
                'resources/sass/landing-modern.scss',
                'resources/js/app.js',
                'resources/js/landing/landing.js',
                'resources/js/dashboard/dashboard.js',
                'resources/js/pages/register.js'
            ],
            refresh: true,
        }),
    ],
    resolve: {
        alias: {
            '@': normalizePath(__dirname, 'resources/js'),
            '~bootstrap': resolve(__dirname, 'node_modules/bootstrap'),
            '~bootstrap-icons': resolve(__dirname, 'node_modules/bootstrap-icons'),
            '~select2': resolve(__dirname, 'node_modules/select2'),
            '~perfect-scrollbar': resolve(__dirname, 'node_modules/perfect-scrollbar'),
            '~flatpickr': resolve(__dirname, 'node_modules/flatpickr'),
        },
    },
});
