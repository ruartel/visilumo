import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            // Visilumo brand: Primary Navy #14243B, Brand Gold #E9A326,
            // Growth Teal #14B8A6 (= teal-500), Light Background #F5F7FA.
            colors: {
                navy: {
                    50: '#EEF2F7', 100: '#D9E1EC', 200: '#B3C2D6', 300: '#8099B8', 400: '#4F6C93',
                    500: '#2E4A70', 600: '#1F3657', 700: '#14243B', 800: '#0F1B2D', 900: '#0A1220',
                    DEFAULT: '#14243B',
                },
                gold: {
                    50: '#FDF6E7', 100: '#FBEAC4', 200: '#F6D58C', 300: '#F1C063', 400: '#EFB851',
                    500: '#E9A326', 600: '#C98612', 700: '#9E6810', DEFAULT: '#E9A326',
                },
                growth: { DEFAULT: '#14B8A6' },
                surface: '#F5F7FA',
            },
        },
    },

    plugins: [forms],
};
