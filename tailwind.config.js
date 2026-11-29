import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.jsx',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            // Set on tenant pages from the root style block. Central pages
            // leave the variables unset and keep their own classes.
            colors: {
                brand: 'var(--brand)',
                accent: 'var(--accent)',
                'brand-contrast': 'var(--brand-contrast)',
            },
        },
    },

    plugins: [forms],
};
