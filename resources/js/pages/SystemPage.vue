<template>
  <div class="system-page">
    <SidebarNav :is-open="sidebarOpen" @close="sidebarOpen = false" />
    <div class="dashboard__main">
      <TopBar @toggle-sidebar="sidebarOpen = !sidebarOpen" />
      <main class="dashboard__content">
        <section class="dashboard__welcome fade-in">
          <h2 class="dashboard__heading">Sistem <span class="dashboard__heading--accent">Netsight</span></h2>
          <p class="dashboard__heading-sub">Versi aplikasi dan pembaruan server self hosted</p>
        </section>

        <section class="glass-card panel update-panel">
          <div class="panel-header">
            <div>
              <h3 class="panel-title">Versi &amp; Pembaruan</h3>
              <p class="panel-sub">Update dibuat backup dulu, lalu healthcheck dan rollback otomatis bila gagal.</p>
            </div>
            <span class="status-badge" :class="badgeClass">{{ badgeLabel }}</span>
          </div>

          <div v-if="store.error" class="alert alert-error">{{ store.error }}</div>
          <div v-if="store.info?.check_status === 'offline'" class="alert alert-warning">
            Server rilis belum dapat dijangkau. Periksa koneksi internet server, lalu coba Check for Update lagi.
          </div>
          <div v-if="store.info?.check_status === 'disabled'" class="alert alert-warning">
            Pemeriksaan update dinonaktifkan pada konfigurasi server.
          </div>
          <div v-if="store.info && !store.info.updater_available" class="alert alert-warning">
            Host updater belum terpasang. Jalankan <code>sudo netsight-ctl install-updater</code> di server agar Update Sekarang aktif.
          </div>
          <div v-if="store.info && !store.info.update_compatible" class="alert alert-error">
            Versi saat ini lebih lama dari syarat minimum v{{ store.info.min_from_version }}. Update bertahap diperlukan.
          </div>

          <div class="info-grid">
            <div class="info-item">
              <span class="info-label">Versi terpasang</span>
              <strong>v{{ store.info?.current_version || '-' }}</strong>
            </div>
            <div class="info-item">
              <span class="info-label">Versi terbaru</span>
              <strong>{{ store.info?.latest_version ? `v${store.info.latest_version}` : '-' }}</strong>
            </div>
            <div class="info-item">
              <span class="info-label">Channel</span>
              <strong>{{ store.info?.channel || 'stable' }}</strong>
            </div>
            <div class="info-item">
              <span class="info-label">Terakhir dicek</span>
              <strong>{{ checkedAtLabel }}</strong>
            </div>
          </div>

          <div v-if="store.info?.update_available" class="update-notes">
            <p v-if="store.info.requires_vpn_restart">Update ini perlu restart VPN. Tunnel MikroTik dapat terputus sesaat.</p>
            <p v-if="store.info.requires_acs_setup">Update ini menjalankan setup ACS ulang sesudah aplikasi naik.</p>
            <div v-if="store.info.breaking_changes.length">
              <strong>Breaking changes</strong>
              <ul>
                <li v-for="change in store.info.breaking_changes" :key="change">{{ change }}</li>
              </ul>
            </div>
            <a v-if="store.info.changelog_url" :href="store.info.changelog_url" target="_blank" rel="noopener noreferrer">
              Lihat changelog
            </a>
          </div>

          <div v-if="showProgress" class="progress-box" role="status" aria-live="polite">
            <div class="progress-head">
              <strong>{{ store.status.message || 'Memproses update' }}</strong>
              <span>{{ Math.round(store.status.progress_percent || 0) }}%</span>
            </div>
            <div class="progress-track">
              <div class="progress-fill" :style="{ width: `${Math.min(100, store.status.progress_percent || 0)}%` }" />
            </div>
            <p v-if="store.isUpdating">Jangan matikan server. Halaman ini boleh ditutup, proses tetap berjalan di host.</p>
            <p v-if="store.status.state === 'succeeded'">Update selesai. Muat ulang halaman bila tampilan belum berubah.</p>
            <p v-if="store.status.state === 'failed'">Update gagal dan rollback otomatis sudah dicoba. Periksa log updater di server bila perlu.</p>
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

          <div class="manual-fallback">
            <span>Fallback manual di server</span>
            <code>{{ store.info?.update_command || 'sudo netsight-ctl update' }}</code>
            <button type="button" @click="copyCommand">{{ copied ? 'Disalin' : 'Salin' }}</button>
          </div>
        </section>
      </main>
    </div>

    <div v-if="confirmOpen" class="modal-overlay" @click.self="confirmOpen = false">
      <section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="update-title">
        <h3 id="update-title">Update ke v{{ store.info?.latest_version }}?</h3>
        <p>
          Netsight akan membuat backup, mengunduh paket terverifikasi, restart aplikasi,
          lalu healthcheck. Bila gagal, container dikembalikan ke versi sebelumnya.
        </p>
        <p v-if="store.info?.requires_vpn_restart" class="warning-text">VPN akan restart dan tunnel dapat terputus sesaat.</p>
        <label>
          Ketik versi target untuk konfirmasi
          <input v-model="confirmVersion" class="form-input" :placeholder="store.info?.latest_version || ''" autocomplete="off" />
        </label>
        <div class="modal-actions">
          <button class="ns-btn ns-btn--ghost" type="button" @click="confirmOpen = false">Batal</button>
          <button class="ns-btn ns-btn--primary" type="button" :disabled="confirmVersion !== store.info?.latest_version || store.starting" @click="startUpdate">
            Update Sekarang
          </button>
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
const confirmVersion = ref('')
const copied = ref(false)

const badgeLabel = computed(() => {
  if (store.isUpdating) return 'Update berjalan'
  if (store.status.state === 'succeeded') return 'Berhasil'
  if (store.status.state === 'failed') return 'Gagal'
  if (store.info?.check_status === 'offline') return 'Offline'
  if (store.info?.check_status === 'disabled') return 'Nonaktif'
  if (store.info?.update_available) return 'Update tersedia'
  if (store.info?.check_status === 'ok') return 'Terbaru'
  return 'Belum dicek'
})
const badgeClass = computed(() => ({
  'status-badge--ok': badgeLabel.value === 'Terbaru' || badgeLabel.value === 'Berhasil',
  'status-badge--warn': ['Update tersedia', 'Offline', 'Nonaktif', 'Update berjalan'].includes(badgeLabel.value),
  'status-badge--danger': badgeLabel.value === 'Gagal',
}))
const checkedAtLabel = computed(() => {
  if (!store.info?.checked_at) return '-'
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(store.info.checked_at))
})
const showProgress = computed(() => store.isUpdating || ['succeeded', 'failed'].includes(store.status.state))

async function checkNow() {
  await store.check(true).catch(() => null)
}

async function startUpdate() {
  confirmOpen.value = false
  confirmVersion.value = ''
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

onMounted(() => {
  store.check(false).catch(() => null)
})
onUnmounted(() => store.stopPolling())
</script>

<style scoped>
.update-panel { max-width: 920px; }
.panel-header { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
.panel-sub { color: var(--text-2); margin-top: 6px; }
.status-badge { padding: 6px 10px; border-radius: 999px; background: var(--surface-3); color: var(--text-2); font-size: 12px; font-weight: 700; white-space: nowrap; }
.status-badge--ok { background: rgba(34,197,94,.16); color: #4ade80; }
.status-badge--warn { background: rgba(245,158,11,.16); color: #fbbf24; }
.status-badge--danger { background: rgba(239,68,68,.16); color: #f87171; }
.info-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin: 22px 0; }
.info-item { display: flex; flex-direction: column; gap: 6px; padding: 14px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2); }
.info-label { color: var(--text-2); font-size: 12px; }
.update-notes, .progress-box { padding: 14px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface-2); margin-bottom: 18px; }
.update-notes ul { margin: 8px 0 0 18px; }
.progress-head { display: flex; justify-content: space-between; gap: 12px; }
.progress-track { height: 10px; border-radius: 999px; background: var(--surface-3); overflow: hidden; margin: 12px 0; }
.progress-fill { height: 100%; background: var(--accent); transition: width .3s ease; }
.actions { display: flex; gap: 12px; flex-wrap: wrap; }
.actions .ns-btn { min-height: 48px; padding-inline: 20px; }
.manual-fallback { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 20px; color: var(--text-2); font-size: 13px; }
.manual-fallback code { overflow-x: auto; white-space: nowrap; padding: 8px 10px; border-radius: 8px; background: rgba(15,23,42,.55); color: var(--text-1); }
.manual-fallback button { color: var(--accent); font-weight: 700; }
.alert { padding: 12px 14px; border-radius: var(--radius-md); margin-top: 16px; }
.alert-error { background: rgba(239,68,68,.14); color: #fca5a5; }
.alert-warning { background: rgba(245,158,11,.14); color: #fcd34d; }
.modal-overlay { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; padding: 18px; background: rgba(2,6,23,.72); }
.modal-card { width: min(520px, 100%); padding: 22px; border-radius: 16px; background: var(--surface-1); border: 1px solid var(--border); color: var(--text-1); }
.modal-card label { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; }
.modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
.warning-text { color: #fbbf24; }
@media (max-width: 768px) {
  .info-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .actions { flex-direction: column; }
  .actions .ns-btn { width: 100%; }
  .modal-overlay { align-items: end; padding: 0; }
  .modal-card { border-radius: 18px 18px 0 0; padding-bottom: calc(22px + var(--safe-bottom)); }
  .modal-actions { flex-direction: column-reverse; }
  .modal-actions .ns-btn { width: 100%; min-height: 48px; }
}
</style>
