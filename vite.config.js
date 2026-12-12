import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Global entry points (loaded by every layout)
                'resources/scss/app.scss',
                'resources/js/app.js',

                // Page-specific entry points: add one per page script,
                // e.g. 'resources/js/pages/sales-pos.js', then load it in the
                // view with @push('scripts') @vite('resources/js/pages/sales-pos.js') @endpush
                'resources/js/pages/product-form.js',
                'resources/js/pages/billing-payment.js',
                'resources/js/pages/suppliers.js',
                'resources/js/pages/admin.js',
                'resources/js/pages/sales-pos.js',
                'resources/js/pages/sales.js',
                'resources/js/pages/purchasing.js',
            ],
            refresh: true,
        }),
    ],
    css: {
        preprocessorOptions: {
            scss: {
                // Bootstrap 5.3 still uses @import / global functions internally.
                quietDeps: true,
                silenceDeprecations: ['import', 'global-builtin', 'color-functions', 'if-function'],
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
