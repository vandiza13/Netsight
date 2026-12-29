<template>
  <div class="router-management">
    <SidebarNav :is-open="sidebarOpen" @close="sidebarOpen = false" />

    <div class="dashboard__main">
      <TopBar @toggle-sidebar="sidebarOpen = !sidebarOpen" />

      <main class="dashboard__content">
        <section class="dashboard__welcome fade-in">
          <h2 class="dashboard__heading">Router <span class="dashboard__heading--accent">Management</span></h2>
          <p class="dashboard__heading-sub">Kelola router MikroTik, API, dan SNMP</p>
        </section>

        <section class="stagger">
          <div class="glass-card panel">
            <div class="panel-header">
              <h3 class="panel-title">Registered Routers</h3>
              <button class="btn btn-primary" @click="openAddModal">
                + Add Router
              </button>
            </div>

            <div v-if="loading" class="loading-state">Loading routers...</div>
            <div v-else-if="error" class="alert alert-error">{{ error }}</div>
            
            <div v-else class="table-responsive desktop-only">
              <table class="router-table">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>IP / Host</th>
                    <th>API Port</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="router in routers" :key="router.id">
                    <td>{{ router.name }}</td>
                    <td>
                      <code>{{ router.host }}</code>
                      <span
                        v-if="findVpnTunnel(router)"
                        class="badge vpn-inline-badge"
                        :class="findVpnTunnel(router)!.online ? 'badge-success' : 'badge-vpn-muted'"
                        :title="`Built-in VPN Peer: ${findVpnTunnel(router)!.name}`"
                      >
                        {{ findVpnTunnel(router)!.protocol === 'wireguard' ? 'WG' : 'OVPN' }}
                        {{ findVpnTunnel(router)!.online ? 'UP' : 'DOWN' }}
                      </span>
                    </td>
                    <td>{{ router.api_port }}</td>
                    <td>
                      <span class="badge" :class="statusClass(router.status)">{{ router.status }}</span>
                    </td>
                    <td>
                      <button class="btn btn-sm btn-icon" @click="testConnection(router)" :disabled="testingId === router.id" title="Uji koneksi API">
                        <svg v-if="testingId === router.id" class="spin-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                        <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z"/></svg>
                      </button>
                      <button class="btn btn-sm btn-icon" @click="openEditModal(router)" title="Edit router">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                      </button>
                      <button class="btn btn-sm btn-icon btn-danger" @click="confirmDelete(router.id)" title="Hapus router">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      </button>
                    </td>
                  </tr>
                  <tr v-if="routers.length === 0">
                    <td colspan="5" class="text-center">No routers registered yet.</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile Card View -->
            <div v-if="!loading && !error" class="mobile-card-list mobile-only">
              <div v-if="routers.length === 0" class="mobile-data-card text-center">
                No routers registered yet.
              </div>
              <div v-else v-for="router in routers" :key="'mr-'+router.id" class="mobile-data-card">
                <div class="mobile-data-card__header">
                  <div style="min-width: 0;">
                    <div class="mobile-data-card__title">{{ router.name }}</div>
                    <div class="mobile-data-card__sub" style="margin-top: 2px;">
                      <code>{{ router.host }}:{{ router.api_port }}</code>
                    </div>
                  </div>
                  <span class="badge" :class="statusClass(router.status)">{{ router.status }}</span>
                </div>
                <div v-if="findVpnTunnel(router)" class="mobile-data-card__field">
                  <span class="mobile-data-card__label">VPN Tunnel</span>
                  <div>
                    <span
                      class="badge vpn-inline-badge"
                      :class="findVpnTunnel(router)!.online ? 'badge-success' : 'badge-vpn-muted'"
                    >
                      {{ findVpnTunnel(router)!.protocol === 'wireguard' ? 'WG' : 'OVPN' }}
                      {{ findVpnTunnel(router)!.online ? 'UP' : 'DOWN' }} · {{ findVpnTunnel(router)!.name }}
                    </span>
                  </div>
                </div>
                <div class="mobile-data-card__actions">
                  <button class="btn btn-sm btn-secondary" @click="testConnection(router)" :disabled="testingId === router.id">
                    {{ testingId === router.id ? 'Testing...' : 'Test' }}
                  </button>
                  <button class="btn btn-sm btn-secondary" @click="openEditModal(router)">
                    Edit
                  </button>
                  <button class="btn btn-sm btn-danger" style="flex: 0 0 48px; display: inline-flex; align-items: center; justify-content: center;" @click="confirmDelete(router.id)" aria-label="Delete router">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    </div>

    <!-- Modal Form (Add/Edit) -->
    <div v-if="showModal" class="modal-overlay" @click.self="closeModal">
      <div class="glass-card modal-content fade-in">
        <h3 class="modal-title">{{ isEditing ? 'Edit Router' : 'Add New Router' }}</h3>
        
        <form @submit.prevent="submitForm" class="router-form">
          <div class="form-grid">
            <div class="form-group">
              <label>
                Router Name
                <span class="info-icon" title="Nama router di dashboard">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="text" v-model="form.name" class="form-input" required placeholder="e.g. NOC Edge 01" />
            </div>
            
            <div class="form-group">
              <label>
                IP Address / Host
                <span class="info-icon" title="IP LAN, IP publik, atau IP tunnel VPN router">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="text" v-model="form.host" class="form-input" required placeholder="e.g. 10.10.70.2" />
              <select
                v-if="vpnTunnels.length > 0"
                class="form-input vpn-quick-fill"
                @change="applyVpnPeerHost($event)"
              >
                <option value="">Isi dari VPN Peer...</option>
                <option v-for="t in vpnTunnels" :key="t.id" :value="t.assigned_ip">
                  {{ t.name }} ({{ t.assigned_ip }} · {{ t.protocol === 'wireguard' ? 'WG ROS7' : 'OVPN ROS6' }})
                </option>
              </select>
            </div>

            <div class="form-group">
              <label>
                API Username
                <span class="info-icon" title="Username akun API MikroTik">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="text" v-model="form.api_user" class="form-input" placeholder="admin" />
            </div>
            
            <div class="form-group">
              <label>
                API Port
                <span class="info-icon" title="8728 (API) atau 8729 (API-SSL)">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="number" v-model="form.api_port" class="form-input" required placeholder="8728 or 8729" />
            </div>
            
            <div class="form-group full-width">
              <label>
                SNMP Community (Optional)
                <span class="info-icon" title="Community SNMP untuk grafik trafik dan sensor">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="password" v-model="form.snmp_community" class="form-input" :placeholder="isEditing ? 'Kosongkan bila tetap' : 'Community'" />
              
              <!-- SNMP Setup Helper -->
              <div class="snmp-helper-box mt-2">
                <div class="helper-header">
                  <span class="helper-title">Script SNMP MikroTik</span>
                  <button type="button" class="btn-copy" @click="copySnmpScript">
                    {{ copied ? 'Tersalin' : 'Copy Script' }}
                  </button>
                </div>
                <pre class="script-code font-mono">{{ generatedSnmpScript }}</pre>
                <small class="helper-note">Paste ke Terminal Winbox untuk mengaktifkan SNMP.</small>
              </div>
            </div>

            <div class="form-group">
              <label>
                Monitored Interface (Optional)
                <span class="info-icon" title="Interface utama yang dipantau trafiknya">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <div v-if="isEditing">
                <select v-if="!loadingInterfaces && availableInterfaces.length > 0" v-model="form.monitored_interface" class="form-input">
                  <option value="">-- Select Interface --</option>
                  <option v-for="iface in availableInterfaces" :key="iface.name" :value="iface.name">{{ iface.name }}</option>
                </select>
                <input v-else type="text" v-model="form.monitored_interface" class="form-input" :placeholder="loadingInterfaces ? 'Loading interfaces...' : 'e.g. ether1'" :disabled="loadingInterfaces" />
              </div>
              <div v-else>
                <input type="text" v-model="form.monitored_interface" class="form-input" placeholder="Simpan dulu atau ketik manual" />
              </div>
            </div>

            <div class="form-group">
              <label>
                API Password
                <span class="info-icon" title="Password akun API MikroTik">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="password" v-model="form.credential" class="form-input" :required="!isEditing" placeholder="API Password" />
              <small v-if="isEditing" class="form-help">Kosongkan jika password tidak diubah</small>
            </div>

            <div class="form-group">
              <label>
                Bandwidth Capacity (Mbps)
                <span class="info-icon" title="Opsional. Kosongkan jika tanpa batas garis warning grafik.">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="number" v-model="form.bandwidth_capacity_mbps" class="form-input" min="1" placeholder="Kosong = unlimited" />
            </div>

            <div class="form-group">
              <label>
                Warning Threshold (%)
                <span class="info-icon" title="Batas peringatan grafik (default 90%)">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="number" v-model="form.warning_threshold_pct" class="form-input" min="1" max="100" placeholder="90" />
            </div>
            
            <div class="form-group">
              <label>
                Sync Offset (minutes)
                <span class="info-icon" title="Interval sinkronisasi cache PPPoE (menit)">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
              </label>
              <input type="number" v-model="form.sync_offset_minutes" class="form-input" min="1" placeholder="15" />
            </div>
          </div>

          <div v-if="formError" class="alert alert-error">{{ formError }}</div>

          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="closeModal">Cancel</button>
            <button type="submit" class="btn btn-primary" :disabled="submitting">
              {{ submitting ? 'Saving...' : 'Save Router' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, reactive, computed } from 'vue'
import { storeToRefs } from 'pinia'
import { useRouterStore, type MikroTikRouter } from '../stores/routerStore'
import SidebarNav from '../components/SidebarNav.vue'
import TopBar from '../components/TopBar.vue'
import api from '../utils/api'
import { useAndroidBack } from '../composables/useAndroidBack'

const routerStore = useRouterStore()
const { routers, loading, error } = storeToRefs(routerStore)

const sidebarOpen = ref(false)

// Modal State
const showModal = ref(false)
useAndroidBack(showModal, () => {
  showModal.value = false
})
const isEditing = ref(false)
const submitting = ref(false)
const formError = ref('')
const testingId = ref<number | null>(null)
let editingId: number | null = null

const availableInterfaces = ref<{name: string}[]>([])
const loadingInterfaces = ref(false)

interface VpnTunnelSummary {
  id: number
  name: string
  router_id: number | null
  protocol: 'wireguard' | 'openvpn'
  assigned_ip: string
  is_enabled: boolean
  online: boolean
}
const vpnTunnels = ref<VpnTunnelSummary[]>([])

function findVpnTunnel(router: MikroTikRouter): VpnTunnelSummary | undefined {
  return vpnTunnels.value.find(
    (t) => t.router_id === router.id || t.assigned_ip === router.host
  )
}

function applyVpnPeerHost(event: Event) {
  const ip = (event.target as HTMLSelectElement).value
  if (ip) {
    form.host = ip
  }
}

async function fetchVpnTunnels() {
  try {
    const res = await api.get('/vpn/status')
    vpnTunnels.value = res.data?.data?.router_tunnels || []
  } catch {
    vpnTunnels.value = []
  }
}

const form = reactive({
  name: '',
  host: '',
  api_user: 'admin',
  api_port: 8729,
  credential: '',
  sync_offset_minutes: 15,
  snmp_community: '',
  monitored_interface: '',
  bandwidth_capacity_mbps: null as number | null,
  warning_threshold_pct: 90,
})

const copied = ref(false)

const generatedSnmpScript = computed(() => {
  const comm = form.snmp_community.trim()
  if (!comm) return 'Isi community dulu.'
  return `/snmp set enabled=yes; :if ([:len [/snmp community find name="${comm}"]] = 0) do={ /snmp community add name="${comm}" }`
})

function copySnmpScript() {
  navigator.clipboard.writeText(generatedSnmpScript.value)
  copied.value = true
  setTimeout(() => {
    copied.value = false
  }, 2000)
}

onMounted(() => {
  routerStore.fetchRouters()
  fetchVpnTunnels()
})

function statusClass(status: string) {
  if (status === 'HEALTHY') return 'badge-success'
  if (status === 'DEGRADED') return 'badge-warning'
  return 'badge-error'
}

function resetForm() {
  form.name = ''
  form.host = ''
  form.api_user = 'admin'
  form.api_port = 8729
  form.credential = ''
  form.sync_offset_minutes = 15
  form.snmp_community = ''
  form.monitored_interface = ''
  form.bandwidth_capacity_mbps = null
  form.warning_threshold_pct = 90
  formError.value = ''
}

function openAddModal() {
  isEditing.value = false
  editingId = null
  resetForm()
  showModal.value = true
}

async function openEditModal(router: MikroTikRouter) {
  isEditing.value = true
  editingId = router.id
  resetForm()
  form.name = router.name
  form.host = router.host
  form.api_user = router.api_user || 'admin'
  form.api_port = router.api_port
  form.sync_offset_minutes = router.sync_offset_minutes || 15
  form.snmp_community = ''
  form.monitored_interface = router.monitored_interface || ''
  form.bandwidth_capacity_mbps = (router as any).bandwidth_capacity_mbps || null
  form.warning_threshold_pct = (router as any).warning_threshold_pct || 90
  showModal.value = true

  // Fetch available interfaces
  availableInterfaces.value = []
  loadingInterfaces.value = true
  try {
    const res = await api.get(`/routers/${router.id}/interfaces`)
    availableInterfaces.value = res.data.data || []
  } catch (err) {
    console.error('Failed to load interfaces', err)
  } finally {
    loadingInterfaces.value = false
  }
}

function closeModal() {
  showModal.value = false
}

async function submitForm() {
  submitting.value = true
  formError.value = ''
  
  const payload: any = { ...form }
  if (isEditing.value && !payload.credential) {
    delete payload.credential
  }

  try {
    if (isEditing.value && editingId) {
      await routerStore.updateRouter(editingId, payload)
    } else {
      await routerStore.createRouter(payload)
    }
    closeModal()
  } catch (err: any) {
    formError.value = err.message
  } finally {
    submitting.value = false
  }
}

async function confirmDelete(id: number) {
  if (confirm('Are you sure you want to delete this router? This action cannot be undone.')) {
    try {
      await routerStore.deleteRouter(id)
    } catch (err: any) {
      alert('Failed to delete router: ' + err.message)
    }
  }
}

async function testConnection(router: MikroTikRouter) {
  testingId.value = router.id
  try {
    const result = await routerStore.testConnection(router.id)
    alert(`Koneksi berhasil.\nRouterOS: ${result.version || 'Unknown'}\nCPU: ${result.cpu_load}%\nUptime: ${result.uptime}`)
  } catch (err: any) {
    alert(`Koneksi gagal:\n${err.message}`)
  } finally {
    testingId.value = null
  }
}
</script>

<style scoped>
.router-management {
  display: flex;
  min-height: 100vh;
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
  padding: 28px 32px;
  overflow-y: auto;
}
.dashboard__heading {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--text-primary);
  margin-bottom: 4px;
}
.dashboard__heading--accent {
  color: var(--accent-cyan);
}
.dashboard__heading-sub {
  font-size: 0.82rem;
  color: var(--text-muted);
}
.dashboard__welcome { margin-bottom: 28px; }

.panel {
  padding: 24px;
}
.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
}
.panel-title {
  font-size: 1.1rem;
  font-weight: 600;
}

.router-table {
  width: 100%;
  border-collapse: collapse;
}
.router-table th, .router-table td {
  padding: 12px 16px;
  text-align: left;
  border-bottom: 1px solid var(--glass-border);
}
.router-table th {
  color: var(--text-muted);
  font-weight: 500;
  font-size: 0.85rem;
  text-transform: uppercase;
}
.router-table td {
  font-size: 0.9rem;
}
.text-center { text-align: center; color: var(--text-muted); }

/* Badges */
.badge {
  padding: 4px 8px;
  border-radius: 4px;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.05em;
}
.badge-success { background: rgba(16, 185, 129, 0.2); color: #10b981; }
.badge-warning { background: rgba(245, 158, 11, 0.2); color: #f59e0b; }
.badge-error { background: rgba(239, 68, 68, 0.2); color: #ef4444; }
.badge-vpn-muted { background: rgba(148, 163, 184, 0.16); color: var(--text-muted); }
.vpn-inline-badge {
  margin-left: 8px;
  font-size: 0.65rem;
  vertical-align: middle;
}
.vpn-quick-fill {
  margin-top: 6px;
  font-size: 0.78rem;
  padding: 6px 10px;
}

/* Buttons */
.btn {
  padding: 8px 16px;
  border-radius: var(--radius-sm);
  font-weight: 500;
  font-size: 0.85rem;
  cursor: pointer;
  border: none;
  transition: all 0.2s;
}
.btn-primary { background: var(--accent-cyan); color: #fff; }
.btn-primary:hover { opacity: 0.9; }
.btn-secondary { background: rgba(255,255,255,0.1); color: var(--text-primary); }
.btn-secondary:hover { background: rgba(255,255,255,0.15); }
.btn-danger { color: #ef4444 !important; }
.btn-danger:hover { background: rgba(239, 68, 68, 0.2); }
.btn-sm { padding: 4px 8px; font-size: 0.8rem; }
.btn-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: 1px solid var(--glass-border);
  color: var(--text-primary);
  margin-right: 6px;
}
.spin-icon {
  animation: spin 1s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
.btn-icon:hover { background: rgba(255,255,255,0.05); }

/* Modal */
.modal-overlay {
  position: fixed;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(0,0,0,0.6);
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
}
.modal-content {
  width: 100%;
  max-width: 600px;
  padding: 24px;
  max-height: 90vh;
  overflow-y: auto;
}
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}
@media (max-width: 768px) {
  .router-management {
    min-height: 100dvh;
  }
  .dashboard__content {
    padding: 14px 12px;
  }
  .dashboard__welcome {
    margin-bottom: 14px;
  }
  .dashboard__heading {
    font-size: 1.3rem;
  }
  .panel {
    padding: 14px 12px;
  }
  .panel-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  .panel-header .btn {
    width: 100%;
    min-height: 46px;
    justify-content: center;
  }
  .modal-overlay {
    align-items: flex-end;
    padding: 0;
    background: rgba(0, 0, 0, 0.78);
  }
  .modal-content {
    margin: 0;
    max-width: 100%;
    max-height: 92dvh;
    background: var(--surface-1);
    padding: 18px 16px calc(20px + var(--safe-bottom));
    border-radius: 18px 18px 0 0;
    overscroll-behavior: contain;
  }
  .form-grid {
    grid-template-columns: 1fr;
    gap: 12px;
  }
  .modal-actions {
    flex-direction: column-reverse;
    gap: 8px;
  }
  .modal-actions .btn {
    width: 100%;
    min-height: 46px;
  }
}
.modal-title {
  font-size: 1.2rem;
  font-weight: 600;
  margin-bottom: 20px;
}
.form-group {
  margin-bottom: 0;
}
.form-group label {
  display: block;
  font-size: 0.85rem;
  color: var(--text-secondary);
  margin-bottom: 6px;
}
.form-input {
  width: 100%;
  background: rgba(0,0,0,0.2);
  border: 1px solid var(--glass-border);
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  color: var(--text-primary);
  font-family: inherit;
}
.form-input:focus {
  outline: none;
  border-color: var(--accent-cyan);
}
.form-help {
  display: block;
  font-size: 0.75rem;
  color: var(--text-muted);
  margin-top: 4px;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 24px;
}
.alert {
  padding: 10px;
  border-radius: var(--radius-sm);
  margin-bottom: 16px;
  font-size: 0.85rem;
}
.full-width {
  grid-column: 1 / -1;
}

.snmp-helper-box {
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  padding: 12px;
  margin-top: 8px;
}

.helper-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 8px;
}

.helper-title {
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--accent-cyan);
}

.btn-copy {
  font-size: 0.72rem;
  font-weight: 600;
  padding: 3px 8px;
  border-radius: 4px;
  background: var(--surface-3);
  color: var(--text-primary);
  border: 1px solid var(--border);
  cursor: pointer;
  transition: all 0.2s;
}

.btn-copy:hover {
  background: var(--accent-dim);
  color: var(--accent-cyan);
}

.script-code {
  background: var(--surface-0);
  color: #4ade80;
  padding: 8px 10px;
  border-radius: 4px;
  font-size: 0.75rem;
  white-space: pre-wrap;
  word-break: break-all;
  border: 1px solid var(--border);
}

.info-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.75rem;
  margin-left: 4px;
  cursor: help;
  opacity: 0.6;
  transition: opacity 0.2s, transform 0.2s;
}
.info-icon:hover {
  opacity: 1;
  transform: scale(1.15);
}
</style>
