/** @type {import('tailwindcss').Config} */
// Define las rutas de contenido y los tokens visuales usados por la interfaz React.
export default {
  content: ["./index.html", "./src/**/*.{js,jsx}"],
  theme: {
    extend: {
      colors: {
        // Brand
        gold: {
          DEFAULT: "#B8893E",
          light: "#D4A85A",
          dark: "#8C6526",
        },
        cream: {
          DEFAULT: "#FAF5EF",
          card: "#F5EDE3",
          dark: "#EBDFCE",
        },
        ink: {
          DEFAULT: "#1A1A1A",
          soft: "#4A4A4A",
          muted: "#8A8A8A",
        },
        stock: {
          ok: "#22C55E",
          low: "#F59E0B",
          out: "#EF4444",
        },
        chat: "#5BAEEC",
      },
      fontFamily: {
        serif: ["'Cormorant Garamond'", "Georgia", "serif"],
        sans: ["Inter", "system-ui", "sans-serif"],
      },
      boxShadow: {
        card: "0 1px 2px rgba(0,0,0,0.04), 0 4px 12px rgba(0,0,0,0.04)",
      },
      keyframes: {
        "slide-in": {
          "0%": { transform: "translateX(100%)", opacity: "0" },
          "100%": { transform: "translateX(0)", opacity: "1" },
        },
      },
      animation: {
        "slide-in": "slide-in 0.3s ease-out",
      },
    },
  },
  plugins: [],
}
