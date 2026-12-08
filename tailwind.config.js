import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    // Sin './storage/framework/views/*.php' (venía con Breeze): con `npm run dev`, cada vez que
    // Laravel compilaba una vista al abrir una página por primera vez, Vite recargaba la pestaña
    // y cancelaba el clic (había que hacer clic dos veces). Esas vistas salen de resources/views,
    // que ya se revisa aquí, así que no se pierde ninguna clase.
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
