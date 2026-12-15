/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{vue,ts}'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Manrope', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      colors: {
        ink: '#0B0B10',
        panel: '#12121A',
        card: '#20232C',
        brand: '#8B5CF6',
        ice: '#22D3EE',
        foam: '#F8FAFC',
        muted: '#A1A1AA',
        line: '#30303D',
      },
    },
  },
  plugins: [],
}
