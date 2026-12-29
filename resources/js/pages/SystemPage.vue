<template>
  <div class="system-page">
    <SidebarNav :is-open="sidebarOpen" @close="sidebarOpen = false" />
    <div class="dashboard__main">
      <TopBar @toggle-sidebar="sidebarOpen = !sidebarOpen" />
      <main class="dashboard__content">
        <section class="panel">
          <h2>Sistem</h2>
          <div class="version-row">
            <strong>v{{ store.info?.current_version || '-' }}</strong>
            <span :class="statusClass">{{ statusLabel }}</span>
          </div>
          <p v-if="store.info?.update_available" class="muted">v{{ store.info.latest_version }} tersedia</p>
          <p v-else-if="checkedAtLabel !== '-'" class="muted">Dicek {{ checkedAtLabel }}</p>
          <p v-if="store.error" class="error">{{ store.error }}</p>
          <p v-else-if="store.info?.update_available && store.info.update_block_reason" class="error">{{ store.info.update_block_reason }}</p>

          <div v-if="showProgress" class="progress" role="status" aria-live="polite">
            <div class="progress-head">
              <span>{{ progressLabel }}</span>
              <span>{{ Math.round(store.status.progress_percent || 0) }}%</span>
            </div>
            <div class="progress-track">
              <div class="progress-fill" :style="{ width: `${Math.min(100, store.status.progress_percent || 0)}%` }" />
            </div>
          </div>

          <div class="actions">
            <button class="ns-btn ns-btn--ghost" type="button" :disabled="store.checking || store.isUpdating" @click="checkNow">
              {{ store.checking ? 'Memeriksa...' : 'Check for Update' }}
            </button>
            <button
              v-if="store.info?.update_available"
              class="ns-btn ns-btn--primary"
              type="button"
              :disabled="!store.canUpdate"
              @click="confirmOpen = true"
            >
              {{ store.starting ? 'Memulai...' : 'Update Sekarang' }}
            </button>
          </div>

          <details>
            <summary>Detail</summary>
            <dl>
              <div><dt>Channel</dt><dd>{{ store.info?.channel || 'stable' }}</dd></div>
              <div><dt>Terbaru</dt><dd>{{ store.info?.latest_version ? `v${store.info.latest_version}` : '-' }}</dd></div>
              <div v-if="store.info?.requires_vpn_restart"><dt>VPN</dt><dd>Restart saat update</dd></div>
              <div v-if="store.info && !store.info.updater_available"><dt>Updater</dt><dd>Belum terpasang</dd></div>
              <div v-if="store.info?.check_status === 'offline'"><dt>Rilis</dt><dd>Tidak terjangkau</dd></div>
            </dl>
            <ul v-if="store.info?.breaking_changes.length">
              <li v-for="change in store.info.breaking_changes" :key="change">{{ change }}</li>
            </ul>
            <a v-if="store.info?.changelog_url" :href="store.info.changelog_url" target="_blank" rel="noopener noreferrer">Changelog</a>
            <div class="manual">
              <code>{{ store.info?.update_command || 'sudo netsight-ctl update' }}</code>
              <button type="button" @click="copyCommand">{{ copied ? 'Disalin' : 'Salin' }}</button>
            </div>
          </details>
        </section>
      </main>
    </div>

    <div v-if="confirmOpen" class="modal-overlay" @click.self="confirmOpen = false">
      <section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="update-title">
        <h3 id="update-title">Update ke v{{ store.info?.latest_version }}?</h3>
        <p>Backup dibuat dulu.</p>
        <p v-if="store.info?.requires_vpn_restart" class="warning">VPN akan restart.</p>
        <div class="modal-actions">
          <button class="ns-btn ns-btn--ghost" type="button" @click="confirmOpen = false">Batal</button>
          <button class="ns-btn ns-btn--primary" type="button" :disabled="store.starting" @click="startUpdate">Update Sekarang</button>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import SidebarNav from '../components/SidebarNav.vue'
import TopBar from '../components/TopBar.vue'
import { useSystemUpdateStore } from '../stores/systemUpdateStore'

const store = useSystemUpdateStore()
const sidebarOpen = ref(false)
const confirmOpen = ref(false)
const copied = ref(false)

const statusLabel = computed(() => {
  if (store.checking) return 'Memeriksa'
  if (store.isUpdating) return 'Update berjalan'
  if (store.status.state === 'succeeded') return 'Berhasil'
  if (store.status.state === 'failed') return 'Gagal'
  if (store.info?.update_available) return 'Update tersedia'
  if (store.info?.check_status === 'ok') return 'Sudah terbaru'
  if (store.info?.check_status === 'offline') return 'Tidak terhubung'
  if (store.info?.check_status === 'disabled') return 'Nonaktif'
  return 'Belum dicek'
})
const statusClass = computed(() => ({
  ok: ['Sudah terbaru', 'Berhasil'].includes(statusLabel.value),
  warn: ['Update tersedia', 'Tidak terhubung', 'Update berjalan'].includes(statusLabel.value),
  danger: statusLabel.value === 'Gagal',
}))
const checkedAtLabel = computed(() => {
  if (!store.info?.checked_at) return '-'
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(store.info.checked_at))
})
const showProgress = computed(() => store.isUpdating || ['succeeded', 'failed'].includes(store.status.state))
const progressLabel = computed(() => {
  if (store.status.state === 'succeeded') return 'Selesai'
  if (store.status.state === 'failed') return 'Gagal, versi lama dipulihkan'
  return 'Memproses'
})

async function checkNow() {
  await store.check(true).catch(() => null)
}
async function startUpdate() {
  confirmOpen.value = false
  await store.startUpdate().catch(() => null)
}
async function copyCommand() {
  try {
    await navigator.clipboard.writeText(store.info?.update_command || 'sudo netsight-ctl update')
    copied.value = true
    setTimeout(() => { copied.value = false }, 1800)
  } catch {
    copied.value = false
  }
}
onMounted(() => store.check(false).catch(() => null))
onUnmounted(() => store.stopPolling())
</script>

<style scoped>
.system-page {
  display: flex;
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--bg-primary);
}
.dashboard__main {
  flex: 1;
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.dashboard__content {
  flex: 1;
  min-width: 0;
  padding: 28px 32px;
  overflow-y: auto;
}
.panel { width: min(640px, 100%); padding: 20px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-1); }
.panel h2 { margin: 0 0 18px; font-size: 24px; }
.version-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.version-row strong { font-size: 28px; }
.version-row span { color: var(--text-2); font-size: 13px; font-weight: 700; text-align: right; }
.version-row span.ok { color: #4ade80; }
.version-row span.warn { color: #fbbf24; }
.version-row span.danger, .error { color: #fca5a5; }
.muted { margin: 6px 0 0; color: var(--text-2); font-size: 13px; }
.error { margin: 12px 0 0; font-size: 14px; }
.actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
.actions .ns-btn { min-height: 48px; padding-inline: 18px; }
.progress { margin-top: 18px; }
.progress-head { display: flex; justify-content: space-between; color: var(--text-2); font-size: 13px; }
.progress-track { height: 8px; margin-top: 8px; border-radius: 999px; background: var(--surface-3); overflow: hidden; }
.progress-fill { height: 100%; background: var(--accent); transition: width .3s ease; }
details { margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border); color: var(--text-2); font-size: 13px; }
summary { cursor: pointer; font-weight: 700; }
dl { margin: 14px 0 0; }
dl div { display: flex; justify-content: space-between; gap: 16px; padding: 7px 0; }
dt, dd { margin: 0; }
dd { color: var(--text-1); text-align: right; }
details a { display: inline-block; margin-top: 12px; color: var(--accent); font-weight: 700; }
.manual { display: flex; align-items: center; gap: 10px; margin-top: 14px; }
.manual code { flex: 1; overflow-x: auto; white-space: nowrap; padding: 8px 10px; border-radius: 8px; background: rgba(15,23,42,.55); color: var(--text-1); }
.manual button { color: var(--accent); font-weight: 700; }
.modal-overlay { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; padding: 18px; background: rgba(2,6,23,.72); }
.modal-card { width: min(420px, 100%); padding: 22px; border-radius: 16px; background: var(--surface-1); border: 1px solid var(--border); color: var(--text-1); }
.modal-card h3 { margin: 0 0 8px; }
.modal-card p { margin: 0; color: var(--text-2); }
.modal-card .warning { margin-top: 8px; color: #fbbf24; }
.modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
@media (max-width: 768px) {
  .dashboard__content { padding: 18px 14px; }
  .panel { padding: 18px; }
  .actions, .modal-actions { flex-direction: column; }
  .actions .ns-btn, .modal-actions .ns-btn { width: 100%; min-height: 48px; }
  .modal-overlay { align-items: end; padding: 0; }
  .modal-card { border-radius: 18px 18px 0 0; padding-bottom: calc(22px + var(--safe-bottom)); }
}
</style>
