import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { svelte } from '@sveltejs/vite-plugin-svelte';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    server: {
        host: 'localhost',
        cors: true,
    },
    plugins: [
        laravel({
            input: ['WEB/app.css', 'WEB/app.js'],
            refresh: true,
        }),
        svelte(),
        tailwindcss(),
    ],
});
