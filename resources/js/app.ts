import './bootstrap.js'
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import './assets/main.css'

// ── Theme Initialization ─────────────────────────────────────────
function syncThemeColorMeta(theme: string) {
  const meta = document.querySelector('meta[name="theme-color"]')
  if (meta) {
    meta.setAttribute('content', theme === 'light' ? '#ffffff' : '#0f1115')
  }
}

// Restore saved theme or respect system preference
const savedTheme = localStorage.getItem('netsight-theme')
if (savedTheme) {
  document.documentElement.setAttribute('data-theme', savedTheme)
  syncThemeColorMeta(savedTheme)
} else {
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches
  const initialTheme = prefersDark ? 'dark' : 'dark'
  document.documentElement.setAttribute('data-theme', initialTheme)
  syncThemeColorMeta(initialTheme)
  // Default to dark for NOC environments
}

// Listen for system theme changes (when no explicit preference saved)
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
  if (!localStorage.getItem('netsight-theme')) {
    const nextTheme = e.matches ? 'dark' : 'light'
    document.documentElement.setAttribute('data-theme', nextTheme)
    syncThemeColorMeta(nextTheme)
  }
})

const app = createApp(App)
app.use(createPinia())
app.use(router)
app.mount('#app')
