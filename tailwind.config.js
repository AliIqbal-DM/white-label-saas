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
            fontSize: {
                xs: ['0.75rem', { lineHeight: '1rem' }],
                sm: ['0.875rem', { lineHeight: '1.25rem' }],
                base: ['1rem', { lineHeight: '1.5rem' }],
                lg: ['1.125rem', { lineHeight: '1.75rem' }],
                xl: ['1.25rem', { lineHeight: '1.75rem' }],
                '2xl': ['1.5rem', { lineHeight: '2rem' }],
                '3xl': ['1.875rem', { lineHeight: '2.25rem' }],
            },
            borderRadius: {
                sm: 'var(--radius-sm)',
                md: 'var(--radius-md)',
                lg: 'var(--radius-lg)',
                xl: 'var(--radius-xl)',
            },
            boxShadow: {
                sm: 'var(--shadow-sm)',
                md: 'var(--shadow-md)',
                lg: 'var(--shadow-lg)',
            },
            colors: {
                surface: {
                    DEFAULT: 'var(--color-surface)',
                    muted: 'var(--color-surface-muted)',
                },
                border: 'var(--color-border)',
                text: 'var(--color-text)',
                muted: 'var(--color-muted)',
                danger: {
                    DEFAULT: 'var(--color-danger)',
                    surface: 'var(--color-danger-surface)',
                    foreground: 'var(--color-danger-foreground)',
                },
                success: {
                    DEFAULT: 'var(--color-success)',
                    surface: 'var(--color-success-surface)',
                    foreground: 'var(--color-success-foreground)',
                },
                warning: {
                    DEFAULT: 'var(--color-warning)',
                    surface: 'var(--color-warning-surface)',
                    foreground: 'var(--color-warning-foreground)',
                },
                info: {
                    DEFAULT: 'var(--color-info)',
                    surface: 'var(--color-info-surface)',
                    foreground: 'var(--color-info-foreground)',
                },
                // Central leaves --brand unset and falls back to the neutral ink.
                // Tenant pages set --brand, --accent and --brand-contrast in the document.
                brand: 'var(--brand, var(--color-neutral))',
                accent: 'var(--accent, var(--color-cta))',
                'brand-contrast': 'var(--brand-contrast, #ffffff)',
                primary: 'var(--brand, var(--color-neutral))',
                focus: 'var(--color-focus)',
            },
        },
    },

    plugins: [forms],
};
