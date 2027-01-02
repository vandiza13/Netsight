<template>
  <aside class="sidebar" :class="{ 'sidebar--open': effectiveOpen }">
    <!-- Overlay for mobile -->
    <div class="sidebar__overlay" @click="closeAll" />

    <nav class="sidebar__inner">
      <!-- Logo area -->
      <div class="sidebar__logo">
        <svg viewBox="0 0 320 100" xmlns="http://www.w3.org/2000/svg" class="sidebar__logo-svg">
          <!-- Netsight Text -->
          <text x="10" y="60" font-family="var(--font-sans)" font-weight="800" font-size="60" fill="var(--text-1)" letter-spacing="-1">
            Nets<tspan fill="#3b82f6">i</tspan>ght
          </text>
          <!-- Tagline -->
          <g transform="translate(10, 85)">
            <text x="0" y="0" font-family="var(--font-sans)" font-weight="700" font-size="14" fill="var(--text-3)" letter-spacing="1.5">
              INSPECT TRAFFIC. <tspan fill="#3b82f6">SOLVE FASTER.</tspan>
            </text>
          </g>
        </svg>
        <button type="button" class="sidebar__close-btn" @click="closeAll" aria-label="Tutup menu">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18" />
            <line x1="6" y1="6" x2="18" y2="18" />
          </svg>
        </button>
      </div>

      <!-- Section: Main -->
      <div class="sidebar__section">
        <span class="sidebar__section-title">Menu</span>
      </div>

      <!-- Navigation items -->
      <ul class="sidebar__nav">
        <li v-for="item in visibleItems" :key="item.key">
          <button
            class="sidebar__link"
            :class="{ 'sidebar__link--active': activeItem === item.key }"
            @click="handleNav(item.key)"
          >
            <span class="sidebar__link-icon" v-html="item.svgIcon"></span>
            <span class="sidebar__link-label">{{ item.label }}</span>
            <span
              v-if="item.badge"
              class="sidebar__link-badge"
              :class="item.badgeClass"
            >
              {{ item.badge }}
            </span>
          </button>
        </li>
      </ul>

      <!-- Bottom section -->
      <div class="sidebar__footer">
        <div class="sidebar__footer-line" />
        <div class="sidebar__footer-info">
          <span class="sidebar__footer-label">Netsight</span>
          <span class="sidebar__footer-version">By Vandiza Tech</span>
        </div>
      </div>
    </nav>
  </aside>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useMobileNav } from '../composables/useMobileNav'
import { useAndroidBack, dismissOverlaysForNavigation } from '../composables/useAndroidBack'

// ── Lucide-style SVG Icons (inline, 18x18, stroke-based) ──────
const icons = {
  dashboard: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
  routers: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><line x1="6" y1="12" x2="6" y2="12.01"/><line x1="10" y1="12" x2="10" y2="12.01"/><path d="M6 6V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2"/></svg>',
  vpn: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><circle cx="12" cy="16" r="1"/></svg>',
  olts: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>',
  acs: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>',
  mapping: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>',
  inspect: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
  staff: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
  system: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>',
  audit: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>',
}

interface NavItem {
  key: string
  label: string
  svgIcon: string
  requiresTier2?: boolean
  requiresAdmin?: boolean
  badge?: string
  badgeClass?: string
}

const props = defineProps<{
  isOpen: boolean
}>()

const emit = defineEmits<{
  close: []
}>()

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const { drawerOpen, closeDrawer } = useMobileNav()

const effectiveOpen = computed(() => props.isOpen || drawerOpen.value)

function closeAll() {
  closeDrawer()
  emit('close')
}

useAndroidBack(effectiveOpen, closeAll)

const activeItem = ref('dashboard')

// Sync active item with current route and auto-close drawer on route change
watch(() => route.path, (newPath) => {
  closeDrawer()
  if (newPath === '/routers') {
    activeItem.value = 'routers'
  } else if (newPath === '/vpn') {
    activeItem.value = 'vpn'
  } else if (newPath === '/olts') {
    activeItem.value = 'olts'
  } else if (newPath === '/acs') {
    activeItem.value = 'acs'
  } else if (newPath === '/dashboard') {
    activeItem.value = 'dashboard'
  } else if (newPath === '/inspect') {
    activeItem.value = 'inspect'
  } else if (newPath === '/audit') {
    activeItem.value = 'audit'
  } else if (newPath === '/staff') {
    activeItem.value = 'staff'
  } else if (newPath === '/system') {
    activeItem.value = 'system'
  } else if (newPath === '/mapping') {
    activeItem.value = 'mapping'
  }
}, { immediate: true })

const navItems: NavItem[] = [
  { key: 'dashboard', label: 'Dashboard', svgIcon: icons.dashboard },
  { key: 'mapping', label: 'Network Topology', svgIcon: icons.mapping },
  { key: 'routers', label: 'Edge Routers', svgIcon: icons.routers },
  { key: 'vpn', label: 'VPN Tunnels', svgIcon: icons.vpn, requiresAdmin: true, badge: 'ADM', badgeClass: 'sidebar__link-badge--danger' },
  { key: 'olts', label: 'OLT Infrastructure', svgIcon: icons.olts, requiresTier2: true, badge: 'T2+', badgeClass: 'sidebar__link-badge--warning' },
  { key: 'acs', label: 'ACS Devices', svgIcon: icons.acs, badge: 'T1+', badgeClass: 'sidebar__link-badge--info' },
  { key: 'inspect', label: 'Traffic Inspector', svgIcon: icons.inspect, requiresTier2: true, badge: 'T2+', badgeClass: 'sidebar__link-badge--warning' },
  { key: 'staff', label: 'Staff & Roles', svgIcon: icons.staff, requiresAdmin: true, badge: 'ADM', badgeClass: 'sidebar__link-badge--danger' },
  { key: 'audit', label: 'Audit & Security', svgIcon: icons.audit, requiresAdmin: true, badge: 'ADM', badgeClass: 'sidebar__link-badge--danger' },
  { key: 'system', label: 'Sistem', svgIcon: icons.system, requiresAdmin: true, badge: 'ADM', badgeClass: 'sidebar__link-badge--danger' },
]

const visibleItems = computed(() =>
  navItems.filter((item) => {
    if (item.requiresAdmin && !auth.isAdmin) return false
    if (item.requiresTier2 && !auth.isTier2) return false
    return true
  })
)

async function handleNav(key: string) {
  activeItem.value = key

  const routeMap: Record<string, string> = {
    dashboard: '/dashboard',
    routers: '/routers',
    vpn: '/vpn',
    olts: '/olts',
    acs: '/acs',
    mapping: '/mapping',
    staff: '/staff',
    audit: '/audit',
    inspect: '/inspect',
    system: '/system',
  }

  const target = routeMap[key]
  if (target && route.path !== target) {
    const hadSyntheticOverlay = dismissOverlaysForNavigation()
    closeDrawer()
    emit('close')
    if (hadSyntheticOverlay) {
      await router.replace(target)
    } else {
      await router.push(target)
    }
    return
  }

  closeAll()
}
</script>

<style scoped>
.sidebar {
  position: sticky;
  top: 0;
  width: var(--sidebar-width);
  flex-shrink: 0;
  height: 100vh;
  height: 100dvh;
  z-index: 200;
}

.sidebar__overlay {
  display: none;
}

.sidebar__inner {
  display: flex;
  flex-direction: column;
  height: 100%;
  background: var(--surface-1);
  border-right: 1px solid var(--border);
  padding: 16px 12px;
  overflow-y: auto;
  transition: background var(--transition-slow), border-color var(--transition-slow);
}

/* ── Logo ──────────────────────────────────────────────────── */
.sidebar__logo {
  padding: 8px 8px 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.sidebar__close-btn {
  display: none;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: var(--radius-md);
  color: var(--text-2);
  background: var(--surface-2);
  transition: color var(--transition-fast), background var(--transition-fast);
}

.sidebar__close-btn:active {
  color: var(--text-1);
  background: var(--surface-3);
}

.sidebar__logo-svg {
  width: 100%;
  max-width: 190px;
  height: auto;
  display: block;
}

/* ── Section Title ────────────────────────────────────────── */
.sidebar__section {
  padding: 0 8px 6px;
}

.sidebar__section-title {
  font-size: 0.6875rem;
  font-weight: 600;
  color: var(--text-3);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

/* ── Navigation ───────────────────────────────────────────── */
.sidebar__nav {
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 2px;
  flex: 1;
}

.sidebar__link {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px 12px;
  border-radius: var(--radius-md);
  color: var(--text-2);
  font-size: 0.8125rem;
  font-weight: 500;
  text-align: left;
  transition: all var(--transition-fast);
  position: relative;
}

.sidebar__link:hover {
  color: var(--text-1);
  background: var(--surface-2);
}

.sidebar__link:focus-visible {
  outline: none;
  box-shadow: 0 0 0 2px var(--surface-0), 0 0 0 4px var(--accent);
}

.sidebar__link--active {
  color: var(--accent);
  background: var(--accent-dim);
}
.sidebar__link--active:hover {
  background: var(--accent-dim);
}
.sidebar__link--active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 50%;
  transform: translateY(-50%);
  width: 3px;
  height: 16px;
  border-radius: 0 3px 3px 0;
  background: var(--accent);
  box-shadow: 0 0 8px var(--accent-glow);
}

.sidebar__link-icon {
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* Ensure inline SVG icons inherit color */
.sidebar__link-icon :deep(svg) {
  display: block;
}

.sidebar__link-label {
  flex: 1;
}

.sidebar__link-badge {
  font-size: 0.5625rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 1px 6px;
  border-radius: var(--radius-full);
}

.sidebar__link-badge--info {
  background: rgba(6, 182, 212, 0.14);
  color: #06b6d4;
}

.sidebar__link-badge--warning {
  background: var(--warning-dim);
  color: var(--warning);
}

.sidebar__link-badge--danger {
  background: var(--danger-dim);
  color: var(--danger);
}

/* ── Footer ───────────────────────────────────────────────── */
.sidebar__footer {
  padding: 12px 8px 4px;
}

.sidebar__footer-line {
  height: 1px;
  background: var(--border);
  margin-bottom: 12px;
}

.sidebar__footer-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.sidebar__footer-label {
  font-size: 0.625rem;
  font-weight: 600;
  color: var(--text-3);
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.sidebar__footer-version {
  font-size: 0.5625rem;
  color: var(--text-3);
  font-family: var(--font-mono);
  opacity: 0.7;
}

/* ── Mobile ───────────────────────────────────────────────── */
@media (max-width: 768px) {
  .sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: min(290px, 84vw);
    transform: translateX(-100%);
    transition: transform 0.28s var(--ease), visibility 0s linear 0.28s;
    z-index: 600;
    pointer-events: none;
    visibility: hidden;
  }

  .sidebar--open {
    transform: translateX(0);
    transition: transform 0.28s var(--ease), visibility 0s;
    pointer-events: auto;
    visibility: visible;
  }

  .sidebar--open .sidebar__overlay {
    display: block;
    position: fixed;
    inset: 0;
    width: 100vw;
    height: 100dvh;
    background: var(--overlay);
    z-index: -1;
  }

  .sidebar__inner {
    box-shadow: var(--elevated-shadow);
    padding: calc(14px + var(--safe-top)) 14px calc(20px + var(--safe-bottom));
    overscroll-behavior: contain;
  }

  .sidebar__logo {
    padding: 4px 4px 16px;
  }

  .sidebar__logo-svg {
    max-width: 168px;
  }

  .sidebar__close-btn {
    display: flex;
  }

  .sidebar__nav {
    gap: 4px;
  }

  .sidebar__link {
    min-height: 48px;
    padding: 10px 14px;
    font-size: 0.9rem;
    gap: 12px;
  }
}
</style>
