import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import { guestHomeEntrypoints } from './support/frontend/guest-home-entrypoints.mjs';

export default defineConfig({
    plugins: [
        guestHomeEntrypoints(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/guest-home.css',
                'resources/js/guest-home.js',
                'resources/css/public-marketplace-overrides.css',
                'resources/css/home-card-overrides.css',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
