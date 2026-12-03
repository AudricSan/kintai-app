import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// CSS écrit à la main (tokens + base) : pas de framework CSS ni de police distante.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
