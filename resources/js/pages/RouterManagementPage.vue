<template>
  <div class="router-management">
    <SidebarNav :is-open="sidebarOpen" @close="sidebarOpen = false" />

    <div class="dashboard__main">
      <TopBar @toggle-sidebar="sidebarOpen = !sidebarOpen" />

      <main class="dashboard__content">
        <section class="dashboard__welcome fade-in">
          <h2 class="dashboard__heading">Router <span class="dashboard__heading--accent">Management</span></h2>
          <p class="dashboard__heading-sub">Manage NOC routers, credentials, and configuration</p>
        </section>

        <section class="stagger">
          <div class="glass-card panel">
            <div class="panel-header">
              <h3 class="panel-title">Registered Routers</h3>
              <button class="btn btn-primary" @click="openAddModal">
                <span class="icon">➕</span> Add Router
              </button>
            </div>

            <div v-if="loading" class="loading-state">Loading routers...</div>
            <div v-else-if="error" class="alert alert-error">{{ error }}</div>
            
            <div v-else class="table-responsive">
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
                      <button class="btn btn-sm btn-icon" @click="testConnection(router)" :disabled="testingId === router.id" title="Test Connection">
                        <span v-if="testingId === router.id">⏳</span>
                        <span v-else>🔌</span>
                      </button>
                      <button class="btn btn-sm btn-icon" @click="openEditModal(router)" title="Edit">✏️</button>
                      <button class="btn btn-sm btn-icon btn-danger" @click="confirmDelete(router.id)" title="Delete">🗑️</button>
                    </td>
                  </tr>
                  <tr v-if="routers.length === 0">
                    <td colspan="5" class="text-center">No routers registered yet.</td>
                  </tr>
                </tbody>
              </table>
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
                <span class="info-icon" title="Nama unik identitas router di dashboard Netsight (misal: NOC Edge 01)">ℹ️</span>
              </label>
              <input type="text" v-model="form.name" class="form-input" required placeholder="e.g. NOC Edge 01" />
            </div>
            
            <div class="form-group">
              <label>
                IP Address / Host
                <span class="info-icon" title="Alamat IP publik atau IP tunnel VPN/WireGuard yang dapat dijangkau oleh server Netsight">ℹ️</span>
              </label>
              <input type="text" v-model="form.host" class="form-input" required placeholder="e.g. 10.10.70.2" />
              <select
                v-if="vpnTunnels.length > 0"
                class="form-input vpn-quick-fill"
                @change="applyVpnPeerHost($event)"
              >
                <option value="">⚡ Isi cepat dari Built-in VPN Peer...</option>
                <option v-for="t in vpnTunnels" :key="t.id" :value="t.assigned_ip">
                  {{ t.name }} — {{ t.assigned_ip }} ({{ t.protocol === 'wireguard' ? 'WG ROS7' : 'OVPN ROS6' }})
                </option>
              </select>
            </div>

            <div class="form-group">
              <label>
                API Username
                <span class="info-icon" title="Username akun user API MikroTik (default: admin atau user khusus API)">ℹ️</span>
              </label>
              <input type="text" v-model="form.api_user" class="form-input" placeholder="admin" />
            </div>
            
            <div class="form-group">
              <label>
                API Port
                <span class="info-icon" title="Port API MikroTik (default: 8728 untuk API standar, 8729 untuk API-SSL)">ℹ️</span>
              </label>
              <input type="number" v-model="form.api_port" class="form-input" required placeholder="8728 or 8729" />
            </div>
            
            <div class="form-group full-width">
              <label>
                SNMP Community (Optional)
                <span class="info-icon" title="Community string SNMP MikroTik untuk monitoring grafik trafik & sensor fisik">ℹ️</span>
              </label>
              <input type="text" v-model="form.snmp_community" class="form-input" placeholder="e.g. public" />
              
              <!-- Smart SNMP Quick Setup Helper -->
              <div class="snmp-helper-box mt-2">
                <div class="helper-header">
                  <span class="helper-title">⚡ MikroTik SNMP Quick-Setup Script</span>
                  <button type="button" class="btn-copy" @click="copySnmpScript">
                    {{ copied ? 'Copied! ✓' : '📋 Copy Script' }}
                  </button>
                </div>
                <pre class="script-code font-mono">{{ generatedSnmpScript }}</pre>
                <small class="helper-note">Copas script ini ke Terminal Winbox untuk mengaktifkan SNMP secara instan.</small>
              </div>
            </div>

            <div class="form-group">
              <label>
                Monitored Interface (Optional)
                <span class="info-icon" title="Pilih interface utama (misal: sfp-sfpplus1 / ether1) yang ingin dipantau grafik trafiknya">ℹ️</span>
              </label>
              <div v-if="isEditing">
                <select v-if="!loadingInterfaces && availableInterfaces.length > 0" v-model="form.monitored_interface" class="form-input">
                  <option value="">-- Select Interface --</option>
                  <option v-for="iface in availableInterfaces" :key="iface.name" :value="iface.name">{{ iface.name }}</option>
                </select>
                <input v-else type="text" v-model="form.monitored_interface" class="form-input" :placeholder="loadingInterfaces ? 'Loading interfaces...' : 'e.g. ether1'" :disabled="loadingInterfaces" />
              </div>
              <div v-else>
                <input type="text" v-model="form.monitored_interface" class="form-input" placeholder="Save router first to load interfaces, or type manually" />
              </div>
            </div>

            <div class="form-group">
              <label>
                API Password
                <span class="info-icon" title="Password akun user API MikroTik">ℹ️</span>
              </label>
              <input type="password" v-model="form.credential" class="form-input" :required="!isEditing" placeholder="API Password" />
              <small v-if="isEditing" class="form-help">Leave blank to keep current password</small>
            </div>

            <div class="form-group">
              <label>
                Bandwidth Capacity (Mbps) — agnostic, kosong = unlimited
                <span class="info-icon" title="Agnostic: kosong = unlimited (CPU guard only). Isi misal 1500 untuk 1.5Gbps hanya untuk garis warning di grafik.">ℹ️</span>
              </label>
              <input type="number" v-model="form.bandwidth_capacity_mbps" class="form-input" min="1" placeholder="Kosong = unlimited (CPU guard only)" />
            </div>

            <div class="form-group">
              <label>
                Warning Threshold (%)
                <span class="info-icon" title="Persentase ambang batas peringatan (default: 90%). Garis putus-putus di grafik akan dirender di persentase ini.">ℹ️</span>
              </label>
              <input type="number" v-model="form.warning_threshold_pct" class="form-input" min="1" max="100" placeholder="90" />
            </div>
            
            <div class="form-group">
              <label>
                Sync Offset (minutes)
                <span class="info-icon" title="Interval waktu (menit) untuk otomatisasi sinkronisasi data cache pengguna PPPoE">ℹ️</span>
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

const routerStore = useRouterStore()
const { routers, loading, error } = storeToRefs(routerStore)

const sidebarOpen = ref(false)

// Modal State
const showModal = ref(false)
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
  const comm = form.snmp_community.trim() || 'public'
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
  form.snmp_community = router.snmp_community || ''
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
    alert(`✅ Connection Successful!\nRouterOS Version: ${result.version || 'Unknown'}\nCPU Load: ${result.cpu_load}%\nUptime: ${result.uptime}`)
  } catch (err: any) {
    alert(`❌ Connection Failed:\n${err.message}`)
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
.btn-icon { background: transparent; border: 1px solid var(--glass-border); margin-right: 8px; }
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
@media (max-width: 640px) {
  .modal-content {
    margin: 16px;
    padding: 20px;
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
