import fs from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

const appVersion = process.env.VITE_APP_VERSION
    || (fs.existsSync('VERSION') ? fs.readFileSync('VERSION', 'utf8').trim() : '1.0.0');

export default defineConfig({
    define: {
        'import.meta.env.VITE_APP_VERSION': JSON.stringify(appVersion),
    },
    plugins: [
        laravel({
            input: ['resources/js/app.ts', 'resources/js/assets/main.css'],
            refresh: true,
        }),
        vue(),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
