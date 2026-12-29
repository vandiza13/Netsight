<template>
  <transition name="update-slide">
    <div v-if="visible && info && !onSystemPage" class="update-banner" role="status" aria-live="polite">
      <div class="update-banner__head">
        <span class="update-banner__badge">Update Tersedia</span>
        <button class="update-banner__close" @click="dismiss" aria-label="Tutup notifikasi update">
          &times;
        </button>
      </div>

      <p class="update-banner__versions">
        <strong>v{{ info.current_version }}</strong>
        <span class="update-banner__arrow">&rarr;</span>
        <strong>v{{ info.latest_version }}</strong>
      </p>

      <div v-if="info.requires_vpn_restart || info.breaking_changes.length" class="update-banner__flags">
        <span v-if="info.requires_vpn_restart" class="update-banner__flag update-banner__flag--warn">
          Perlu restart VPN
        </span>
        <span v-if="info.breaking_changes.length" class="update-banner__flag update-banner__flag--danger">
          {{ info.breaking_changes.length }} breaking change
        </span>
      </div>

      <div class="update-banner__cmd">
        <code>{{ info.update_command }}</code>
        <button class="update-banner__copy" @click="copyCommand">
          {{ copied ? 'Disalin' : 'Salin' }}
        </button>
      </div>

      <div class="update-banner__actions">
        <router-link to="/system" class="update-banner__primary" @click="dismiss">Update Sekarang</router-link>
        <a
          v-if="info.changelog_url"
          :href="info.changelog_url"
          target="_blank"
          rel="noopener noreferrer"
          class="update-banner__link"
        >
          Lihat Changelog
        </a>
        <span v-else class="update-banner__note">Jalankan di server saat maintenance window</span>
      </div>
    </div>
  </transition>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import api from '../utils/api'
import { useAuthStore } from '../stores/authStore'

interface UpdateInfo {
  current_version: string
  channel: string
  latest_version: string | null
  update_available: boolean
  requires_vpn_restart: boolean
  requires_acs_setup: boolean
  breaking_changes: string[]
  changelog_url: string | null
  update_command: string
  check_status: string
}

const auth = useAuthStore()
const route = useRoute()
const onSystemPage = computed(() => route.path === '/system')
const info = ref<UpdateInfo | null>(null)
const visible = ref(false)
const copied = ref(false)
let checkedForSession = false

const dismissKey = (version: string) => `netsight_dismiss_update_${version}`

async function checkUpdates() {
  if (!auth.isAuthenticated || !auth.isAdmin || checkedForSession) return
  checkedForSession = true

  try {
    const res = await api.get<UpdateInfo>('/system/version')
    const data = res.data
    if (data && data.update_available && data.latest_version) {
      if (sessionStorage.getItem(dismissKey(data.latest_version)) === '1') {
        return
      }
      info.value = data
      visible.value = true
    }
  } catch {
    // Graceful no-op on offline / LAN / unlicensed environments
  }
}

function dismiss() {
  if (info.value?.latest_version) {
    sessionStorage.setItem(dismissKey(info.value.latest_version), '1')
  }
  visible.value = false
}

async function copyCommand() {
  if (!info.value?.update_command) return
  try {
    await navigator.clipboard.writeText(info.value.update_command)
    copied.value = true
    setTimeout(() => {
      copied.value = false
    }, 1800)
  } catch {
    // Ignore clipboard API failure
  }
}

watch(
  () => [auth.isAuthenticated, auth.isAdmin],
  ([authed, isAdmin]) => {
    if (authed && isAdmin) {
      checkUpdates()
    } else {
      visible.value = false
      checkedForSession = false
    }
  },
  { immediate: true }
)
</script>

<style scoped>
.update-banner {
  position: fixed;
  right: 20px;
  bottom: 20px;
  z-index: 900;
  width: 310px;
  padding: 14px 16px;
  border-radius: 12px;
  background: var(--surface-1, #1e293b);
  border: 1px solid var(--border, rgba(148, 163, 184, 0.25));
  box-shadow: 0 14px 30px rgba(0, 0, 0, 0.35);
  color: var(--text-primary, #f8fafc);
}

.update-banner__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 6px;
}

.update-banner__badge {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #38bdf8;
}

.update-banner__close {
  border: none;
  background: transparent;
  color: var(--text-secondary, #94a3b8);
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
}

.update-banner__versions {
  margin: 0 0 8px;
  font-size: 14px;
}

.update-banner__arrow {
  margin: 0 6px;
  color: var(--text-secondary, #94a3b8);
}

.update-banner__flags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 8px;
}

.update-banner__flag {
  font-size: 11px;
  padding: 2px 7px;
  border-radius: 999px;
  font-weight: 600;
}

.update-banner__flag--warn {
  background: rgba(245, 158, 11, 0.16);
  color: #fbbf24;
}

.update-banner__flag--danger {
  background: rgba(239, 68, 68, 0.16);
  color: #f87171;
}

.update-banner__cmd {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 6px 8px;
  border-radius: 8px;
  background: rgba(15, 23, 42, 0.55);
  border: 1px solid rgba(148, 163, 184, 0.2);
  font-size: 11.5px;
  margin-bottom: 8px;
}

.update-banner__copy {
  border: none;
  border-radius: 6px;
  background: #0284c7;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
  padding: 3px 8px;
  cursor: pointer;
}

.update-banner__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  font-size: 12px;
}

.update-banner__primary { display: inline-flex; align-items: center; min-height: 36px; padding: 0 12px; border-radius: 8px; background: #0284c7; color: #fff; font-weight: 700; text-decoration: none; }
.update-banner__link {
  color: #38bdf8;
  text-decoration: none;
  font-weight: 500;
}

.update-banner__note {
  color: var(--text-secondary, #94a3b8);
}

.update-slide-enter-active,
.update-slide-leave-active {
  transition: opacity 0.25s ease, transform 0.25s ease;
}

.update-slide-enter-from,
.update-slide-leave-to {
  opacity: 0;
  transform: translateY(12px);
}

@media (max-width: 768px) {
  .update-banner {
    left: 12px;
    right: 12px;
    width: auto;
    bottom: calc(var(--bottom-nav-height) + var(--safe-bottom) + 12px);
    padding: 12px 14px;
  }

  .update-banner__close {
    width: 40px;
    height: 40px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin: -8px -8px -8px 0;
  }

  .update-banner__cmd {
    gap: 8px;
    padding: 8px 10px;
  }

  .update-banner__cmd code {
    overflow-x: auto;
    white-space: nowrap;
    flex: 1;
    min-width: 0;
    font-size: 11px;
  }

  .update-banner__copy {
    flex-shrink: 0;
    min-height: 36px;
    padding: 6px 12px;
    font-size: 12px;
  }
}
</style>
