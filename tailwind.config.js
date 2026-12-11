/** @type {import('tailwindcss').Config} */
export default {
    content: ['./resources/views/**/*.blade.php', './resources/js/**/*.js', './app/**/*.php'],
    theme: {
        extend: {
            colors: {
                brand: { 50: '#f2f9ec', 100: '#e3f2d3', 700: '#14783f', 800: '#0f5f36', 900: '#0a4d2c' },
                lime: { DEFAULT: '#b6f03c', soft: '#e9fbc0' },
            },
            fontFamily: {
                sans: ['Inter', 'Tajawal', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
        },
    },
};
