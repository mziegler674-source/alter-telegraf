// Node.js/Vite wird NUR lokal zum Bauen der Assets verwendet.
// Ergebnis: public/build/ - wird mit dem Deployment hochgeladen.
// Auf dem Webhosting laeuft kein Node.js.
//
// Keine Webfonts: Die Quelle verwendet Arial/Helvetica und Georgia
// (app/globals.css). Keine externen Schriftquellen -> kein zusaetzlicher
// Drittanbieter im Datenschutz.
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
