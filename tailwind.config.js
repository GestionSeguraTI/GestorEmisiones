import defaultTheme from 'tailwindcss/defaultTheme'
import forms from '@tailwindcss/forms'

export default {
  content: [
    './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    './storage/framework/views/*.php',
    './resources/views/**/*.blade.php',
    './resources/js/Components/*.vue',
    './resources/js/**/*.vue',
    './resources/js/**/**/*.vue',
  ],
  theme: {
    extend: {
      colors: {
        primary: '#024364', // color de marca
        marine: {
          DEFAULT: '#07273d',
          soft: '#0c3654',
        },
        action: {
          DEFAULT: '#0369a1',
          hover: '#075985',
        },
        landing: {
          navy: '#1c2a63',
          'navy-dark': '#131d4a',
          gold: '#fbb61a',
          'gold-dark': '#e9a30c',
          cream: '#fff1c9',
          mist: '#f4f6fb',
        },
        50: '#f2f7fa',
        100: '#e6eff6',
        200: '#cde0ec',
        300: '#a3c7db',
        400: '#77abc7',
        500: '#4a8fb3',
        600: '#2c749a',
        700: '#024364', // ancla
        800: '#033852',
        900: '#022a3e',
        950: '#011c2a',
      },
      fontFamily: {
        sans: ['Figtree', ...defaultTheme.fontFamily.sans],
        fintech: ['"Plus Jakarta Sans"', 'Figtree', ...defaultTheme.fontFamily.sans],
      },
      boxShadow: {
        dock: 'var(--afs-shadow-dock)',
      },
    },
  },
  safelist: [
    // anillos
    { pattern: /ring-(blue|indigo|amber|emerald|rose|gray|slate)-100/ },
    // bordes
    { pattern: /border-(blue|indigo|amber|emerald|rose|gray|slate)-500/ },
    // texto
    { pattern: /text-(blue|indigo|amber|emerald|rose|gray|slate)-700/ },
    // puntos/indicadores
    { pattern: /bg-(blue|indigo|amber|emerald|rose|gray|slate)-500/ },
    // gradientes
    { pattern: /from-(blue|indigo|amber|emerald|rose|gray|slate)-50/ },
    'to-white',
  ],

  plugins: [forms],
};
