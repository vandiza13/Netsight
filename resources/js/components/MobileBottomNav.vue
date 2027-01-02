<template>
  <nav class="mobile-bottom-nav" aria-label="Navigasi utama mobile">
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      class="mobile-bottom-nav__item"
      :class="{ 'mobile-bottom-nav__item--active': isTabActive(tab.key) }"
      :aria-current="isTabActive(tab.key) ? 'page' : undefined"
      @click="handleTab(tab)"
    >
      <span class="mobile-bottom-nav__pill">
        <span class="mobile-bottom-nav__icon" v-html="tab.icon" />
      </span>
      <span class="mobile-bottom-nav__label">{{ tab.label }}</span>
    </button>
  </nav>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useMobileNav } from '../composables/useMobileNav'
import { dismissOverlaysForNavigation } from '../composables/useAndroidBack'

interface BottomTab {
  key: string
  label: string
  path?: string
  icon: string
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { drawerOpen, toggleDrawer, closeDrawer } = useMobileNav()

const icons = {
  dashboard: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
  acs: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>',
  mapping: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>',
  inspect: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
  profile: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
  menu: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>',
}

const tabs = computed<BottomTab[]>(() => {
  const fourthTab: BottomTab = auth.isTier2
    ? { key: 'inspect', label: 'Inspect', path: '/inspect', icon: icons.inspect }
    : { key: 'profile', label: 'Profil', path: '/profile', icon: icons.profile }

  return [
    { key: 'dashboard', label: 'Home', path: '/dashboard', icon: icons.dashboard },
    { key: 'acs', label: 'ACS', path: '/acs', icon: icons.acs },
    { key: 'mapping', label: 'Peta', path: '/mapping', icon: icons.mapping },
    fourthTab,
    { key: 'menu', label: 'Menu', icon: icons.menu },
  ]
})

const secondaryRoutes = ['/routers', '/vpn', '/olts', '/staff', '/audit', '/system']

function isTabActive(key: string): boolean {
  if (key === 'menu') {
    if (drawerOpen.value) return true
    if (secondaryRoutes.includes(route.path)) return true
    if (auth.isTier2 && route.path === '/profile') return true
    return false
  }
  const tab = tabs.value.find((t) => t.key === key)
  return !drawerOpen.value && !!tab?.path && route.path === tab.path
}

async function handleTab(tab: BottomTab) {
  if (tab.key === 'menu') {
    toggleDrawer()
    return
  }
  if (tab.path && route.path !== tab.path) {
    const hadSyntheticOverlay = dismissOverlaysForNavigation()
    closeDrawer()
    if (hadSyntheticOverlay) {
      await router.replace(tab.path)
    } else {
      await router.push(tab.path)
    }
    return
  }
  closeDrawer()
}
</script>

<style scoped>
.mobile-bottom-nav {
  display: none;
}

@media (max-width: 768px) {
  .mobile-bottom-nav {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 560;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    align-items: center;
    height: calc(var(--bottom-nav-height) + var(--safe-bottom));
    padding: 4px 6px calc(var(--safe-bottom) + 4px);
    background: var(--surface-1);
    border-top: 1px solid var(--border);
    box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.28);
    overscroll-behavior: contain;
  }

  .mobile-bottom-nav__item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    min-height: 48px;
    padding: 2px 4px;
    border-radius: var(--radius-md);
    color: var(--text-2);
    transition: color var(--transition-fast);
    user-select: none;
    -webkit-user-select: none;
  }

  .mobile-bottom-nav__pill {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 28px;
    border-radius: var(--radius-full);
    transition: background var(--transition-fast), transform var(--transition-fast);
  }

  .mobile-bottom-nav__item:active .mobile-bottom-nav__pill {
    transform: scale(0.92);
  }

  .mobile-bottom-nav__item--active {
    color: var(--accent);
  }

  .mobile-bottom-nav__item--active .mobile-bottom-nav__pill {
    background: var(--accent-dim);
  }

  .mobile-bottom-nav__icon {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .mobile-bottom-nav__icon :deep(svg) {
    display: block;
  }

  .mobile-bottom-nav__label {
    font-size: 0.6875rem;
    font-weight: 600;
    line-height: 1;
    letter-spacing: 0.01em;
    white-space: nowrap;
  }
}
</style>
