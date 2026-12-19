<template>
  <div v-if="show" class="modal-overlay" @click.self="close">
    <div class="analytics-modal slide-in-up">
      <!-- Header -->
      <div class="modal-header">
        <div class="header-left">
          <div class="header-icon">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
          </div>
          <div>
            <h3 class="modal-title">Monitoring &amp; Analitik ACS</h3>
            <span class="modal-subtitle">Daftar alert, distribusi sinyal RX, dan status wilayah</span>
          </div>
        </div>
        <button class="close-btn" @click="close" title="Tutup">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <!-- Navigation Tabs -->
      <div class="modal-tabs">
        <button
          type="button"
          :class="['tab-btn', { active: activeTab === 'alerts' }]"
          @click="activeTab = 'alerts'"
        >
          Peringatan{{ unreadAlertsHeaderCount > 0 ? ` (${unreadAlertsHeaderCount} Baru)` : '' }}
        </button>
        <button
          type="button"
          :class="['tab-btn', { active: activeTab === 'spectrum' }]"
          @click="activeTab = 'spectrum'"
        >
          Spektrum Redaman (RX)
        </button>
        <button
          type="button"
          :class="['tab-btn', { active: activeTab === 'areas' }]"
          @click="activeTab = 'areas'"
        >
          Kesehatan Wilayah
        </button>
      </div>

      <!-- Body -->
      <div class="modal-body custom-scrollbar">
        <!-- TAB 1: ALERTS FEED -->
        <div v-if="activeTab === 'alerts'" class="tab-pane fade-in">
          <div v-if="feedbackMsg" :class="['alert-inline', feedbackType === 'success' ? 'alert-success' : 'alert-danger']">
            {{ feedbackMsg }}
          </div>

          <div class="alert-view-pills mb-3">
            <button
              type="button"
              :class="['view-pill', { active: alertView === 'unread' }]"
              @click="changeAlertView('unread')"
            >
              Belum Dibaca ({{ store.stats?.unread_alerts ?? 0 }})
            </button>
            <button
              type="button"
              :class="['view-pill', { active: alertView === 'active' }]"
              @click="changeAlertView('active')"
            >
              Semua Aktif ({{ store.stats?.unresolved_alerts ?? 0 }})
            </button>
            <button
              type="button"
              :class="['view-pill', { active: alertView === 'resolved' }]"
              @click="changeAlertView('resolved')"
            >
              Riwayat Selesai
            </button>
          </div>

          <div class="flex-between align-center mb-3" style="flex-wrap: wrap; gap: 0.5rem;">
            <span class="text-xs text-muted">
              Menampilkan <strong>{{ alerts.length }}</strong> dari <strong>{{ totalAlerts }}</strong> peringatan
              ({{ alertView === 'unread' ? 'belum dibaca' : (alertView === 'active' ? 'aktif' : 'selesai') }}).
            </span>
            <div class="alert-toolbar-actions">
              <button
                v-if="(store.stats?.unread_alerts ?? 0) > 0 && alertView !== 'resolved'"
                class="btn btn-primary btn-xs"
                :disabled="isMarkingAllRead"
                @click="handleMarkAllRead"
                title="Tandai sudah dilihat agar tidak muncul sebagai notif baru, tanpa membuat job memicu alert ulang"
              >
                {{ isMarkingAllRead ? 'Menandai...' : 'Tandai Semua Dibaca' }}
              </button>
              <button
                v-if="auth.isTier2 && (store.stats?.unresolved_alerts ?? 0) > 0 && alertView !== 'resolved'"
                class="btn btn-outline btn-xs"
                :disabled="isDeduplicating"
                @click="handleDeduplicate"
                title="Sisakan 1 alert terbaru per aturan & modem"
              >
                {{ isDeduplicating ? 'Membersihkan...' : 'Bersihkan Duplikat' }}
              </button>
              <button
                v-if="auth.isTier2 && (store.stats?.unresolved_alerts ?? 0) > 0 && alertView !== 'resolved'"
                class="btn btn-secondary btn-xs"
                @click="handleResolveAll"
                title="Tandai semua alert selesai"
              >
                Selesaikan Semua
              </button>
            </div>
          </div>

          <div v-if="isLoadingAlerts" class="loading-state">
            <p>Memuat daftar peringatan...</p>
          </div>

          <div v-else-if="alerts.length === 0" class="empty-state">
            <h4>{{ alertView === 'unread' ? 'Tidak Ada Peringatan Baru' : (alertView === 'active' ? 'Semua Normal' : 'Belum Ada Riwayat') }}</h4>
            <p v-if="alertView === 'unread' && (store.stats?.unresolved_alerts ?? 0) > 0">
              Semua {{ store.stats.unresolved_alerts }} alert aktif sudah dibaca. Lihat tab <strong>Semua Aktif</strong>.
            </p>
            <p v-else>Tidak ada alert pada kategori ini.</p>
          </div>

          <div v-else class="alerts-feed">
            <div
              v-for="alert in alerts"
              :key="alert.id"
              class="alert-feed-card"
              :class="[alert.severity, { 'is-read': alert.is_read }]"
            >
              <div class="alert-top">
                <div class="alert-badge-row">
                  <span :class="['severity-tag', alert.severity]">
                    {{ alert.severity === 'critical' ? 'Kritis' : (alert.severity === 'warning' ? 'Peringatan' : 'Info') }}
                  </span>
                  <span v-if="alert.is_resolved" class="read-state-tag resolved">Selesai</span>
                  <span v-else-if="alert.is_read" class="read-state-tag read">Dibaca</span>
                  <span v-else class="read-state-tag unread">Baru</span>
                  <span class="alert-time">{{ formatTime(alert.created_at) }}</span>
                </div>
                <div class="alert-actions">
                  <button
                    v-if="alert.device?.id"
                    class="btn-view-device"
                    @click="emit('open-device', alert.device)"
                    title="Buka detail ONT"
                  >
                    Lihat ONT &rarr;
                  </button>
                  <button
                    v-if="!alert.is_resolved && !alert.is_read"
                    class="btn-mark-read"
                    @click="handleMarkRead(alert.id)"
                    title="Tandai sudah dibaca"
                  >
                    Dibaca
                  </button>
                  <button
                    v-if="!alert.is_resolved"
                    class="btn-resolve"
                    @click="handleResolve(alert.id)"
                    title="Tandai selesai"
                  >
                    Selesai
                  </button>
                </div>
              </div>

              <h4 class="alert-title">{{ alert.title }}</h4>
              <p class="alert-msg">{{ alert.message }}</p>

              <!-- Device Snapshot Pills -->
              <div class="alert-device-bar">
                <span class="dev-item">
                  ONT: <strong>{{ alert.device?.serial_number || 'Unknown SN' }}</strong>
                </span>
                <span class="dev-item" v-if="alert.device?.pppoe_username">
                  PPPoE: <code>{{ alert.device?.pppoe_username }}</code>
                </span>
                <span class="dev-item" v-if="alert.device?.area_tag">
                  Wilayah: <strong>{{ alert.device?.area_tag }}</strong>
                </span>
                <span class="dev-item" v-if="alert.metric_snapshot?.rx_power_dbm !== undefined">
                  RX: <strong class="text-rose">{{ alert.metric_snapshot?.rx_power_dbm }} dBm</strong>
                </span>
              </div>
            </div>

            <div v-if="alertsLastPage > 1" class="alerts-pagination">
              <button
                class="btn btn-outline btn-xs"
                :disabled="alertsPage <= 1 || isLoadingAlerts"
                @click="loadAlertsPage(alertsPage - 1)"
              >&laquo; Prev</button>
              <span class="text-xs text-muted">Hal. {{ alertsPage }} / {{ alertsLastPage }}</span>
              <button
                class="btn btn-outline btn-xs"
                :disabled="alertsPage >= alertsLastPage || isLoadingAlerts"
                @click="loadAlertsPage(alertsPage + 1)"
              >Next &raquo;</button>
            </div>
          </div>
        </div>

        <!-- TAB 2: SPEKTRUM REDAMAN OPTIK -->
        <div v-if="activeTab === 'spectrum'" class="tab-pane fade-in">
          <div class="spectrum-intro">
            <h4>Distribusi Sinyal Optik (RX Power)</h4>
            <p>Sebaran daya terima optik dari seluruh ONT.</p>
          </div>

          <div class="spectrum-cards-grid" v-if="analytics?.rx_spectrum">
            <!-- Sangat Bagus -->
            <div class="spectrum-card card-excellent">
              <div class="card-metric">
                <span class="metric-val">{{ analytics.rx_spectrum.excellent || 0 }}</span>
                <span class="metric-lbl">Sangat Bagus (-15 s/d -20 dBm)</span>
              </div>
              <div class="spectrum-bar">
                <div class="spectrum-fill bg-emerald" :style="{ width: getSpectrumPercent(analytics.rx_spectrum.excellent) + '%' }"></div>
              </div>
              <span class="spectrum-sub">{{ getSpectrumPercent(analytics.rx_spectrum.excellent) }}% dari total ONT</span>
            </div>

            <!-- Bagus -->
            <div class="spectrum-card card-good">
              <div class="card-metric">
                <span class="metric-val">{{ analytics.rx_spectrum.good || 0 }}</span>
                <span class="metric-lbl">Bagus (-20..-25 / -8..-15 dBm)</span>
              </div>
              <div class="spectrum-bar">
                <div class="spectrum-fill bg-cyan" :style="{ width: getSpectrumPercent(analytics.rx_spectrum.good) + '%' }"></div>
              </div>
              <span class="spectrum-sub">{{ getSpectrumPercent(analytics.rx_spectrum.good) }}% dari total ONT</span>
            </div>

            <!-- Batas Waspada -->
            <div class="spectrum-card card-warning">
              <div class="card-metric">
                <span class="metric-val">{{ analytics.rx_spectrum.warning || 0 }}</span>
                <span class="metric-lbl">Waspada (-25..-27 / -4..-8 dBm)</span>
              </div>
              <div class="spectrum-bar">
                <div class="spectrum-fill bg-amber" :style="{ width: getSpectrumPercent(analytics.rx_spectrum.warning) + '%' }"></div>
              </div>
              <span class="spectrum-sub">{{ getSpectrumPercent(analytics.rx_spectrum.warning) }}% dari total ONT</span>
            </div>

            <!-- Kritis -->
            <div class="spectrum-card card-critical">
              <div class="card-metric">
                <span class="metric-val">{{ analytics.rx_spectrum.critical || 0 }}</span>
                <span class="metric-lbl">Kritis (&lt; -27 / &gt; -4 dBm)</span>
              </div>
              <div class="spectrum-bar">
                <div class="spectrum-fill bg-rose" :style="{ width: getSpectrumPercent(analytics.rx_spectrum.critical) + '%' }"></div>
              </div>
              <span class="spectrum-sub">{{ getSpectrumPercent(analytics.rx_spectrum.critical) }}% dari total ONT</span>
            </div>
          </div>
        </div>

        <!-- TAB 3: RADAR KESEHATAN WILAYAH -->
        <div v-if="activeTab === 'areas'" class="tab-pane fade-in">
          <div class="areas-intro">
            <h4>Kesehatan Jaringan per Wilayah / Router</h4>
            <p>Tingkat keandalan dan persentase modem online bebas redaman kritis per area distribusi.</p>
          </div>

          <div class="areas-table-wrap" v-if="analytics?.areas && analytics.areas.length > 0">
            <table class="areas-table">
              <thead>
                <tr>
                  <th>Wilayah / Router</th>
                  <th>Total ONT</th>
                  <th>Online</th>
                  <th>Redaman Kritis</th>
                  <th>Skor Kesehatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="area in analytics.areas" :key="area.area">
                  <td>
                    <div class="area-name">{{ area.area }}</div>
                  </td>
                  <td>{{ area.total }}</td>
                  <td>
                    <span class="text-emerald font-bold">{{ area.online }}</span>
                  </td>
                  <td>
                    <span :class="area.critical_rx > 0 ? 'text-rose font-bold' : 'text-slate'">
                      {{ area.critical_rx }}
                    </span>
                  </td>
                  <td>
                    <div class="health-cell">
                      <div class="health-track">
                        <div
                          class="health-bar"
                          :class="getHealthClass(area.health_score)"
                          :style="{ width: area.health_score + '%' }"
                        ></div>
                      </div>
                      <span class="health-text" :class="getHealthClass(area.health_score)">
                        {{ area.health_score }}%
                      </span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="empty-state">
            <p>Belum ada data wilayah yang terpetakan.</p>
          </div>
        </div>
      </div>

      <!-- Footer -->
      <div class="modal-footer">
        <button class="btn btn-secondary btn-sm" @click="close">Tutup</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onUnmounted } from 'vue'
import { useAcsStore } from '../stores/acsStore'
import { useAndroidBack } from '../composables/useAndroidBack'
import { useAuthStore } from '../stores/authStore'

const props = defineProps({
  show: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['close', 'updated', 'open-device'])

useAndroidBack(() => props.show, () => close())
const store = useAcsStore()
const auth = useAuthStore()

const activeTab = ref<'alerts' | 'spectrum' | 'areas'>('alerts')
const alertView = ref<'unread' | 'active' | 'resolved'>('unread')
const isLoadingAlerts = ref(false)
const isDeduplicating = ref(false)
const isMarkingAllRead = ref(false)
const alerts = ref<any[]>([])
const alertsPage = ref(1)
const alertsLastPage = ref(1)
const totalAlerts = ref(0)
const analytics = ref<any>(null)
const feedbackMsg = ref('')
const feedbackType = ref<'success' | 'danger'>('success')
let feedbackTimer: ReturnType<typeof setTimeout> | null = null

const showFeedback = (msg: string, type: 'success' | 'danger' = 'success') => {
  if (feedbackTimer) clearTimeout(feedbackTimer)
  feedbackMsg.value = msg
  feedbackType.value = type
  feedbackTimer = setTimeout(() => {
    feedbackMsg.value = ''
    feedbackTimer = null
  }, 4000)
}

const unreadAlertsHeaderCount = computed(() => {
  return Number(store.stats?.unread_alerts ?? 0)
})

const totalDevicesSpectrum = computed(() => {
  if (!analytics.value?.rx_spectrum) return 0
  const s = analytics.value.rx_spectrum
  return (s.excellent || 0) + (s.good || 0) + (s.warning || 0) + (s.critical || 0)
})

const getSpectrumPercent = (count: number) => {
  if (totalDevicesSpectrum.value === 0) return 0
  return Math.round((count / totalDevicesSpectrum.value) * 100)
}

const getHealthClass = (score: number) => {
  if (score >= 90) return 'text-emerald'
  if (score >= 75) return 'text-cyan'
  if (score >= 50) return 'text-amber'
  return 'text-rose'
}

const formatTime = (iso: string) => {
  if (!iso) return '-'
  return new Date(iso).toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit'
  })
}

const loadAlertsPage = async (page = 1) => {
  isLoadingAlerts.value = true
  try {
    const filters: { resolved?: boolean; read?: boolean } = {}
    if (alertView.value === 'unread') {
      filters.resolved = false
      filters.read = false
    } else if (alertView.value === 'active') {
      filters.resolved = false
    } else {
      filters.resolved = true
    }

    const alertData = await store.fetchAlerts(page, filters)
    alerts.value = alertData.data || []
    alertsPage.value = alertData.current_page || 1
    alertsLastPage.value = alertData.last_page || 1
    totalAlerts.value = Number(alertData.total ?? alerts.value.length)
  } finally {
    isLoadingAlerts.value = false
  }
}

const changeAlertView = async (view: 'unread' | 'active' | 'resolved') => {
  alertView.value = view
  await loadAlertsPage(1)
}

const loadData = async () => {
  await store.fetchStats()
  // Default to unread if any, else active if any
  if ((store.stats?.unread_alerts ?? 0) > 0) {
    alertView.value = 'unread'
  } else if ((store.stats?.unresolved_alerts ?? 0) > 0) {
    alertView.value = 'active'
  } else {
    alertView.value = 'unread'
  }
  await loadAlertsPage(1)
  analytics.value = await store.fetchHealthAnalytics()
}

const handleMarkRead = async (id: number) => {
  try {
    await store.markAlertRead(id)
    if (alertView.value === 'unread') {
      alerts.value = alerts.value.filter(a => a.id !== id)
      totalAlerts.value = Math.max(0, totalAlerts.value - 1)
      if (alerts.value.length === 0 && totalAlerts.value > 0) {
        await loadAlertsPage(Math.max(1, alertsPage.value - 1))
      }
    } else {
      const target = alerts.value.find(a => a.id === id)
      if (target) target.is_read = true
    }
    showFeedback('Peringatan ditandai sudah dibaca (tidak akan muncul sebagai notif baru).', 'success')
    emit('updated')
  } catch (err: any) {
    showFeedback(err.message || 'Gagal menandai alert sudah dibaca.', 'danger')
  }
}

const handleMarkAllRead = async () => {
  isMarkingAllRead.value = true
  try {
    const res = await store.markAllAlertsRead()
    showFeedback(res?.message || 'Semua peringatan ditandai sudah dibaca.', 'success')
    await loadAlertsPage(1)
    emit('updated')
  } catch (err: any) {
    showFeedback(err.message || 'Gagal menandai semua alert sudah dibaca.', 'danger')
  } finally {
    isMarkingAllRead.value = false
  }
}

const handleResolve = async (id: number) => {
  try {
    await store.resolveAlert(id)
    alerts.value = alerts.value.filter(a => a.id !== id)
    totalAlerts.value = Math.max(0, totalAlerts.value - 1)
    showFeedback('Peringatan berhasil ditandai selesai.', 'success')
    emit('updated')
    if (alerts.value.length === 0 && totalAlerts.value > 0) {
      await loadAlertsPage(Math.max(1, alertsPage.value - 1))
    }
  } catch (err: any) {
    showFeedback(err.message || 'Gagal menyelesaikan alert.', 'danger')
  }
}

const handleDeduplicate = async () => {
  if (!confirm('Bersihkan semua alert duplikat lama dan sisakan hanya 1 peringatan terbaru per aturan & modem?')) return
  isDeduplicating.value = true
  try {
    const res = await store.deduplicateAlerts()
    showFeedback(res?.message || 'Alert duplikat berhasil dibersihkan.', 'success')
    await loadAlertsPage(1)
    emit('updated')
  } catch (err: any) {
    showFeedback(err.message || 'Gagal membersihkan alert duplikat.', 'danger')
  } finally {
    isDeduplicating.value = false
  }
}

const handleResolveAll = async () => {
  if (confirm('Tandai seluruh alert aktif sebagai selesai?')) {
    try {
      await store.resolveAllAlerts()
      alerts.value = []
      totalAlerts.value = 0
      alertsPage.value = 1
      alertsLastPage.value = 1
      showFeedback('Semua peringatan aktif berhasil diselesaikan.', 'success')
      emit('updated')
    } catch (err: any) {
      showFeedback(err.message || 'Gagal menyelesaikan alert.', 'danger')
    }
  }
}

const close = () => {
  emit('close')
}

const handleKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Escape' && props.show) {
    close()
  }
}

watch(() => props.show, (newVal) => {
  if (newVal) {
    feedbackMsg.value = ''
    loadData()
    window.addEventListener('keydown', handleKeydown)
  } else {
    window.removeEventListener('keydown', handleKeydown)
  }
})

onUnmounted(() => {
  if (feedbackTimer) clearTimeout(feedbackTimer)
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<style scoped>
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.75);
  backdrop-filter: blur(8px);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1050;
  padding: 1.5rem;
}

.analytics-modal {
  width: 100%;
  max-width: 860px;
  background: #0f172a;
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 1rem;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
  display: flex;
  flex-direction: column;
  max-height: 85vh;
  overflow: hidden;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.25rem 1.5rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  background: rgba(30, 41, 59, 0.5);
}

.header-left {
  display: flex;
  align-items: center;
  gap: 0.875rem;
}

.header-icon {
  width: 42px;
  height: 42px;
  border-radius: 0.625rem;
  background: rgba(16, 185, 129, 0.15);
  color: #34d399;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(16, 185, 129, 0.25);
}

.modal-title {
  font-size: 1.125rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0;
}

.modal-subtitle {
  font-size: 0.8125rem;
  color: #94a3b8;
}

.close-btn {
  background: transparent;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 0.35rem;
  border-radius: 0.375rem;
  transition: all 0.2s;
}

.close-btn:hover {
  color: #f8fafc;
  background: rgba(255, 255, 255, 0.1);
}

.modal-tabs {
  display: flex;
  background: rgba(15, 23, 42, 0.6);
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  padding: 0 1.5rem;
}

.tab-btn {
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  padding: 0.875rem 1.25rem;
  color: #94a3b8;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}

.tab-btn:hover {
  color: #f8fafc;
}

.tab-btn.active {
  color: #34d399;
  border-bottom-color: #34d399;
}

.modal-body {
  padding: 1.5rem;
  overflow-y: auto;
}

/* Alert Feed Tab */
.alerts-feed {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
}

.alert-feed-card {
  background: rgba(30, 41, 59, 0.45);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 0.625rem;
  padding: 1.125rem;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  transition: all 0.2s;
}

.alert-feed-card.critical {
  border-left: 4px solid #f43f5e;
  background: rgba(244, 63, 94, 0.04);
}

.alert-feed-card.warning {
  border-left: 4px solid #f59e0b;
  background: rgba(245, 158, 11, 0.04);
}

.alert-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.alert-badge-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.severity-tag {
  font-size: 0.6875rem;
  font-weight: 700;
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  text-transform: uppercase;
}

.severity-tag.critical {
  background: rgba(244, 63, 94, 0.2);
  color: #fb7185;
}

.severity-tag.warning {
  background: rgba(245, 158, 11, 0.2);
  color: #fbbf24;
}

.alert-time {
  font-size: 0.75rem;
  color: #64748b;
}

.alert-inline {
  padding: 0.65rem 0.9rem;
  border-radius: 0.5rem;
  font-size: 0.8125rem;
  margin-bottom: 0.875rem;
}
.alert-success {
  background: rgba(16, 185, 129, 0.14);
  border: 1px solid rgba(16, 185, 129, 0.3);
  color: #6ee7b7;
}
.alert-danger {
  background: rgba(244, 63, 94, 0.14);
  border: 1px solid rgba(244, 63, 94, 0.3);
  color: #fda4af;
}
.alert-view-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 0.45rem;
}
.view-pill {
  background: rgba(30, 41, 59, 0.65);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #94a3b8;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 0.35rem 0.75rem;
  border-radius: 999px;
  cursor: pointer;
  transition: all 0.15s;
}
.view-pill:hover {
  color: #f8fafc;
  border-color: rgba(255, 255, 255, 0.25);
}
.view-pill.active {
  background: rgba(56, 189, 248, 0.18);
  border-color: #38bdf8;
  color: #7dd3fc;
}
.read-state-tag {
  font-size: 0.625rem;
  font-weight: 700;
  padding: 0.1rem 0.45rem;
  border-radius: 999px;
}
.read-state-tag.unread {
  background: rgba(244, 63, 94, 0.18);
  color: #fda4af;
}
.read-state-tag.read {
  background: rgba(56, 189, 248, 0.14);
  color: #7dd3fc;
}
.read-state-tag.resolved {
  background: rgba(16, 185, 129, 0.15);
  color: #6ee7b7;
}
.alert-feed-card.is-read {
  opacity: 0.78;
}
.btn-mark-read {
  background: rgba(56, 189, 248, 0.12);
  border: 1px solid rgba(56, 189, 248, 0.3);
  color: #7dd3fc;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 0.25rem 0.6rem;
  border-radius: 0.375rem;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-mark-read:hover {
  background: #38bdf8;
  color: #0f172a;
}

.alert-toolbar-actions {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  flex-wrap: wrap;
}
.alerts-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  padding-top: 0.5rem;
}
.alert-actions {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}
.btn-view-device {
  background: rgba(56, 189, 248, 0.14);
  border: 1px solid rgba(56, 189, 248, 0.35);
  color: #7dd3fc;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 0.25rem 0.6rem;
  border-radius: 0.375rem;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-view-device:hover {
  background: #38bdf8;
  color: #0f172a;
}

.btn-resolve {
  background: rgba(16, 185, 129, 0.15);
  border: 1px solid rgba(16, 185, 129, 0.3);
  color: #34d399;
  font-size: 0.75rem;
  font-weight: 600;
  padding: 0.25rem 0.65rem;
  border-radius: 0.375rem;
  cursor: pointer;
  transition: all 0.2s;
}

.btn-resolve:hover {
  background: #10b981;
  color: #0f172a;
}

.alert-title {
  font-size: 0.9375rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0;
}

.alert-msg {
  font-size: 0.8125rem;
  color: #94a3b8;
  margin: 0;
  line-height: 1.45;
}

.alert-device-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  background: rgba(15, 23, 42, 0.5);
  padding: 0.5rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.75rem;
  color: #cbd5e1;
  margin-top: 0.25rem;
}

.alert-device-bar code {
  color: #38bdf8;
}

/* Spectrum Tab */
.spectrum-intro {
  margin-bottom: 1.5rem;
}

.spectrum-intro h4 {
  font-size: 1rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0 0 0.25rem;
}

.spectrum-intro p {
  font-size: 0.8125rem;
  color: #94a3b8;
  margin: 0;
}

.spectrum-cards-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
  gap: 1rem;
}

.spectrum-card {
  background: rgba(30, 41, 59, 0.5);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 0.75rem;
  padding: 1.25rem;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.spectrum-card.card-excellent { border-left: 4px solid #10b981; }
.spectrum-card.card-good { border-left: 4px solid #06b6d4; }
.spectrum-card.card-warning { border-left: 4px solid #f59e0b; }
.spectrum-card.card-critical { border-left: 4px solid #f43f5e; }

.card-icon {
  font-size: 1.5rem;
}

.card-metric {
  display: flex;
  flex-direction: column;
}

.metric-val {
  font-size: 1.75rem;
  font-weight: 800;
  color: #f8fafc;
}

.metric-lbl {
  font-size: 0.8125rem;
  color: #94a3b8;
}

.spectrum-bar {
  height: 8px;
  background: rgba(15, 23, 42, 0.8);
  border-radius: 999px;
  overflow: hidden;
}

.spectrum-fill {
  height: 100%;
  border-radius: 999px;
  transition: width 0.3s ease;
}

.bg-emerald { background: #10b981; }
.bg-cyan { background: #06b6d4; }
.bg-amber { background: #f59e0b; }
.bg-rose { background: #f43f5e; }

.spectrum-sub {
  font-size: 0.75rem;
  color: #64748b;
}

/* Areas Tab */
.areas-intro {
  margin-bottom: 1.25rem;
}

.areas-intro h4 {
  font-size: 1rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0 0 0.25rem;
}

.areas-intro p {
  font-size: 0.8125rem;
  color: #94a3b8;
  margin: 0;
}

.areas-table-wrap {
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 0.625rem;
  overflow: hidden;
  background: rgba(15, 23, 42, 0.4);
}

.areas-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8125rem;
}

.areas-table th {
  background: rgba(30, 41, 59, 0.7);
  padding: 0.625rem 0.875rem;
  text-align: left;
  color: #94a3b8;
  font-weight: 600;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.areas-table td {
  padding: 0.75rem 0.875rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
  color: #cbd5e1;
}

.area-name {
  font-weight: 600;
  color: #f1f5f9;
}

.health-cell {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.health-track {
  flex: 1;
  height: 6px;
  background: rgba(15, 23, 42, 0.8);
  border-radius: 999px;
  overflow: hidden;
}

.health-bar {
  height: 100%;
  background: currentColor;
  border-radius: 999px;
}

.health-text {
  font-weight: 700;
  font-size: 0.75rem;
  min-width: 38px;
}

.loading-state, .empty-state {
  padding: 3rem;
  text-align: center;
  color: #94a3b8;
}

.empty-icon {
  font-size: 2.5rem;
  margin-bottom: 0.5rem;
}

.modal-footer {
  padding: 1rem 1.5rem;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
  background: rgba(30, 41, 59, 0.4);
  display: flex;
  align-items: center;
  justify-content: flex-end;
}

@media (max-width: 768px) {
  .modal-overlay {
    padding: 0;
    align-items: flex-end;
  }
  .analytics-modal {
    max-width: 100%;
    height: 100dvh;
    max-height: 100dvh;
    border-radius: 0;
  }
  .modal-header {
    padding: calc(12px + var(--safe-top)) 14px 12px;
  }
  .modal-body {
    padding: 14px 12px;
    overscroll-behavior: contain;
  }
  .spectrum-cards-grid {
    grid-template-columns: 1fr;
  }
  .areas-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  .areas-table {
    min-width: 520px;
  }
  .modal-footer {
    padding: 12px 14px calc(12px + var(--safe-bottom));
  }
  .modal-footer button {
    min-height: 44px;
    width: 100%;
  }
}
</style>
