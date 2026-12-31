import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/choice-page.js', 'resources/js/code-field.js', 'resources/js/password-fields.js', 'resources/js/key-backup.js', 'resources/js/country-select.js', 'resources/js/places.js', 'resources/js/dashboard.js', 'resources/js/date-admin.js', 'resources/js/field-check.js', 'resources/js/field-check-admin.js', 'resources/js/date-page.js', 'resources/css/filament/admin/theme.css'],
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
