import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Bootstrap 5.3, Bootstrap Icons, Inter and Chart.js are bundled locally: no runtime CDN dependency.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    build: {
        // Fonts and icon files stay separate files (never inlined into CSS as base64).
        assetsInlineLimit: 0,
    },
});
