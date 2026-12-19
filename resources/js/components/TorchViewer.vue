<template>
  <div class="torch-viewer-overlay">
    <div class="shell">

      <!-- HEADER -->
      <div class="header">
        <div class="header-left">
          <span style="color:var(--text-dimmer); font-size: 1.2rem;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;vertical-align:middle;margin-top:-2px;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></span>
          <div class="header-title-block">
            <div class="title">Live Inspection: <span class="muted">{{ username }}</span></div>
            <div class="device-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>{{ vendorName || 'Router Pelanggan' }}</div>
          </div>
          <span class="live-badge" :class="statusClass"><i class="live-dot"></i>{{ statusText }}</span>
        </div>
        <div class="actions">
          <button class="btn blue" @click="runTraceroute" :disabled="status !== 'ACTIVE' || isTracerouting"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>Trace</button>
          <button class="btn green" @click="handlePingOnt" :disabled="status !== 'ACTIVE' || isPingingOnt"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>Ping</button>
          <button class="btn amber" @click="handleFetchUserLogs" :disabled="status !== 'ACTIVE' || isLoadingUserLogs"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>Logs</button>
          <button class="btn red" @click="handleKickSession" :disabled="status !== 'ACTIVE' || isKicking"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>Kick</button>
          <button class="btn" @click="winboxMode = !winboxMode"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>{{ winboxMode ? 'Modern' : 'Winbox' }}</button>
          <button class="btn danger-solid" @click="stopTorch" :disabled="status === 'STOPPING'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>Stop</button>
        </div>
      </div>

      <!-- MOBILE TAB SWITCHER (≤ 768px) -->
      <div class="torch-mobile-tabs" role="tablist">
        <button
          type="button"
          class="torch-mobile-tab"
          :class="{ active: mobileTab === 'live' }"
          @click="mobileTab = 'live'"
        >
          Live Traffic
        </button>
        <button
          type="button"
          class="torch-mobile-tab"
          :class="{ active: mobileTab === 'diag' }"
          @click="mobileTab = 'diag'"
        >
          Diagnostik &amp; Queue
        </button>
      </div>

      <!-- BODY -->
      <div class="body-grid">

        <!-- MAIN COLUMN -->
        <div class="main-col" :class="{ 'mobile-tab-hidden': mobileTab !== 'live' }">

          <div class="section-label">
            Real-Time Throughput (TX/RX)
            <span class="legend">
              <span><i style="background:var(--tx)"></i>TX (Download)</span>
              <span><i style="background:var(--rx)"></i>RX (Upload)</span>
            </span>
          </div>

          <div v-if="warningMessage" class="alert alert-warning mb-4">
            {{ warningMessage }}
          </div>

          <div v-if="error" class="alert alert-error mb-4">
            {{ error }}
          </div>

          <!-- Live Line Chart -->
          <div class="chart-card mb-4" v-if="!winboxMode">
            <LiveTrafficChart :samples="liveSamples" />
          </div>

          <div class="section-label" style="margin-top:22px;">Active Connections</div>

          <div class="table-scroll" ref="tableContainer" :class="{ 'winbox-mode': winboxMode }">
            <table>
              <thead>
                <tr>
                  <th>Src Addr</th>
                  <th>Destination</th>
                  <th>App / Service</th>
                  <th>Proto</th>
                  <th>TX (Download)</th>
                  <th>RX (Upload)</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!hasReceivedTraffic && status === 'CONNECTING'">
                  <td colspan="6" class="empty-state" style="text-align: center; color: var(--text-dim); padding: 2rem;">
                    Connecting to router...
                  </td>
                </tr>
                <tr v-else-if="displayedPackets.length === 0">
                  <td colspan="6" class="empty-state" style="text-align: center; color: var(--text-dim); padding: 2rem;">
                    {{ hasReceivedTraffic ? 'No active traffic flows (Idle 0 bps).' : 'Waiting for traffic...' }}
                  </td>
                </tr>
                <tr v-for="(packet, idx) in displayedPackets" :key="getPacketKey(packet, idx)" class="fade-in-row">
                  <td>
                    <span v-if="!packet['src-address'] || packet['src-address'] === '-'" class="ip-empty"><span class="dot"></span>NAT · unresolved</span>
                    <span v-else class="font-mono">{{ packet['src-address'] }}</span>
                  </td>
                  <td>
                    <div class="dest-ip">{{ packet['dst-address'] || '-' }}</div>
                    <span class="dest-loc" v-if="packet._enriched?.geo_country">
                      {{ packet._enriched.geo_country }}<template v-if="packet._enriched.geo_city !== '-'"> ({{ packet._enriched.geo_city }})</template>
                    </span>
                    <div class="dest-sub" v-if="packet._enriched?.asn_org && packet._enriched.asn_org !== 'Unknown'">
                      {{ packet._enriched.asn_org }}
                    </div>
                  </td>
                  <td>
                    <span v-if="packet._enriched?.app_name" class="app-chip" :class="getAppClass(packet._enriched.app_category)">
                      <span v-html="getAppLogoHtml(packet._enriched.app_name, packet._enriched.app_icon)"></span>
                      <span>{{ packet._enriched.app_name }}</span>
                    </span>
                    <span v-else-if="packet._enriched?.port_service" class="app-chip" :class="getAppClass(packet._enriched.port_category)">
                      {{ packet._enriched.port_service }}
                    </span>
                    <div class="app-sub">Port: {{ packet.port || '-' }}</div>
                  </td>
                  <td><span class="proto">{{ packet.protocol || '-' }}</span></td>
                  <td class="num-tx">{{ formatTraffic(packet.tx) }}</td>
                  <td class="num-rx">{{ formatTraffic(packet.rx) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- SIDE COLUMN -->
        <div class="side-col" :class="{ 'mobile-tab-hidden': mobileTab !== 'diag' }">

          <div>
            <div class="section-label">Diagnostic Assistant</div>
            <div class="diag-alert" :style="{ background: diagnosticResult.bgGradient, borderColor: diagnosticResult.borderColor }">
              <span class="pulse-dot" :style="{ background: diagnosticResult.pulseColor }"></span>
              <p :style="{ color: diagnosticResult.textColor }">
                {{ diagnosticResult.message }}
              </p>
            </div>
          </div>

          <div class="panel">
            <div class="metric-row">
              <span class="k">Latest Ping</span>
              <span class="v" v-if="pingStats" :style="{ color: pingColor(pingStats.latestTime) }">{{ formatPingMs(pingStats.latestTime) }}</span>
              <span class="v text-muted" v-else>-</span>
            </div>
            <div class="metric-row">
              <span class="k">Loss</span>
              <span class="v" v-if="pingStats" :class="pingStats.loss > 0 ? 'text-red-500' : 'green'">{{ pingStats.loss }}%</span>
              <span class="v text-muted" v-else>-</span>
            </div>
            <div class="metric-row">
              <span class="k">Avg / Jitter</span>
              <span class="v" v-if="pingStats && pingStats.avg !== null">{{ pingStats.avg }}ms / {{ pingStats.jitter }}ms</span>
              <span class="v text-muted" v-else>- / -</span>
            </div>
          </div>

          <!-- ONT Ping Test Result -->
          <div v-if="ontPingResult" class="panel" style="border-color: rgba(74, 222, 128, 0.4);">
            <div style="font-weight: 700; color: #4ade80; font-size: 11px; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px;vertical-align:middle;margin-top:-2px;margin-right:4px;"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg> ONT Ping Test ({{ ontPingResult.ip }}):</div>
            <div class="metric-row"><span class="k">Loss</span><span class="v" :class="ontPingLossPct === 0 ? 'green' : 'text-red-500'">{{ ontPingLossPct }}%</span></div>
            <div class="metric-row" v-if="ontPingResult.avg_rtt"><span class="k">Min/Avg/Max</span><span class="v" style="color: #7dd3fc;">{{ formatPingMs(ontPingResult.min_rtt) }} / {{ formatPingMs(ontPingResult.avg_rtt) }} / {{ formatPingMs(ontPingResult.max_rtt) }}</span></div>
          </div>
          <div v-if="ontPingError" class="alert alert-error text-xs" style="padding: 8px 10px;">
            {{ ontPingError }}
          </div>

          <div v-if="queueInfo">
            <div class="section-label">Queue Status</div>
            <div class="panel">
              <div class="queue-line"><span>Target Limit (DL/UL)</span><b>{{ formatTraffic(queueInfo.rx_limit) }} / {{ formatTraffic(queueInfo.tx_limit) }}</b></div>
              <div class="queue-line"><span>Actual Usage (DL/UL)</span><b style="color:var(--rx)">{{ formatTraffic(totalTx) }} / {{ formatTraffic(totalRx) }}</b></div>
              <div class="queue-bar-group">
                <div class="queue-bar-label">
                  <span>Download (TX)</span>
                  <span>{{ Math.round(rxUsagePercent) }}%</span>
                </div>
                <div class="progress-track">
                  <div class="progress-fill" :style="{ width: rxUsagePercent + '%' }"></div>
                </div>
              </div>
              <div class="queue-bar-group" style="margin-top: 8px;">
                <div class="queue-bar-label">
                  <span>Upload (RX)</span>
                  <span>{{ Math.round(txUsagePercent) }}%</span>
                </div>
                <div class="progress-track">
                  <div class="progress-fill progress-fill--ul" :style="{ width: txUsagePercent + '%' }"></div>
                </div>
              </div>
            </div>
          </div>

          <div>
            <div class="section-label">Traffic Distribution</div>
            <div class="panel">
              <div v-if="categoryStats.length === 0" class="text-muted text-xs text-center py-4">
                No data yet...
              </div>
              <div v-else class="donut-legend">
                <div v-for="stat in categoryStats" :key="stat.name" class="row">
                  <span class="flex items-center gap-1.5"><span v-html="getAppLogoHtml(stat.name, stat.icon)"></span> {{ stat.name }}</span>
                  <span class="pct">{{ Math.round(stat.percentage) }}%</span>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <!-- FOOTER -->
      <div class="footer">
        <div class="stat-group">
          <div class="stat"><span class="k">Active Conn</span><span class="v">{{ activeConnectionsCount }}</span></div>
          <div class="stat"><span class="k">Dest IPs</span><span class="v">{{ uniqueDestinationsCount }}</span></div>
          <div class="stat"><span class="k">Total TX</span><span class="v num-tx">{{ formatTraffic(totalTx) }}</span></div>
          <div class="stat"><span class="k">Total RX</span><span class="v num-rx">{{ formatTraffic(totalRx) }}</span></div>
        </div>
        <div class="session-id">Session ID: {{ sessionTag || 'Initialising...' }}</div>
      </div>

    </div>
    
    <!-- Traceroute Modal -->
    <div v-if="showTraceroute" class="torch-viewer-overlay" style="z-index: 1000; display: flex; align-items: center; justify-content: center;">
      <div class="glass-card" style="padding: 1.5rem; border-radius: 0.75rem; border: 1px solid #374151; max-width: 42rem; width: 100%; background: #0f172a;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
          <h3 style="font-size: 1.125rem; font-weight: 600; color: #e5e7eb; margin: 0;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;vertical-align:middle;margin-right:6px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>Path Analysis (Traceroute)</h3>
          <button @click="showTraceroute = false" style="background: none; border: none; color: #9ca3af; font-size: 1.5rem; cursor: pointer;">&times;</button>
        </div>
        
        <div v-if="isTracerouting" style="text-align: center; padding: 2rem; color: #9ca3af;">
          <div class="icon spin" style="display: inline-block; margin-bottom: 0.5rem;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px;"><path d="M21 2v6h-6"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M3 22v-6h6"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/></svg></div>
          <div style="margin-top: 8px;">Menganalisis rute ke pelanggan...</div>
        </div>
        
        <div v-else-if="tracerouteHops.length === 0" style="text-align: center; padding: 2rem; color: #f87171;">
          {{ tracerouteError || 'Gagal mendapatkan data traceroute.' }}
        </div>
        
        <div v-else style="overflow-x: auto;">
          <table class="torch-table" style="table-layout: auto; white-space: nowrap;">
            <thead>
              <tr>
                <th style="padding: 0.5rem 1rem;">Hop</th>
                <th style="padding: 0.5rem 1rem;">Address</th>
                <th style="padding: 0.5rem 1rem;">Loss %</th>
                <th style="padding: 0.5rem 1rem;">Sent</th>
                <th style="padding: 0.5rem 1rem;">Last</th>
                <th style="padding: 0.5rem 1rem;">Avg</th>
                <th style="padding: 0.5rem 1rem;">Status</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(hop, index) in tracerouteHops" :key="hop.hop || index">
                <td style="padding: 0.5rem 1rem; font-family: monospace;">{{ hop.hop || (index + 1) }}</td>
                <td style="padding: 0.5rem 1rem; font-family: monospace;">{{ hop.address || '-' }}</td>
                <td style="padding: 0.5rem 1rem; font-family: monospace;" :style="parseLossPct(hop.loss) > 0 ? 'color: #f87171;' : ''">{{ parseLossPct(hop.loss) }}%</td>
                <td style="padding: 0.5rem 1rem;">{{ hop.sent || 0 }}</td>
                <td style="padding: 0.5rem 1rem; font-family: monospace;">{{ hop.last || '-' }}</td>
                <td style="padding: 0.5rem 1rem; font-family: monospace;">{{ hop.avg || '-' }}</td>
                <td style="padding: 0.5rem 1rem;">
                  <span v-if="hop.status === 'timeout'" style="color: #ef4444;">Timeout</span>
                  <span v-else-if="parseMikrotikTime(String(hop.avg || '')) > 50" style="color: #eab308;">Slow</span>
                  <span v-else style="color: #22c55e;">OK</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- User Logs Modal -->
    <div v-if="showUserLogsModal" class="torch-viewer-overlay" style="z-index: 1000; display: flex; align-items: center; justify-content: center;">
      <div class="glass-card" style="padding: 1.5rem; border-radius: 0.75rem; border: 1px solid rgba(255, 255, 255, 0.1); max-width: 44rem; width: 100%; background: #0f172a; max-height: 80vh; display: flex; flex-direction: column;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
          <h3 style="font-size: 1.125rem; font-weight: 600; color: #e5e7eb; margin: 0; display: flex; align-items: center; gap: 8px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle;margin-right:4px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg> Riwayat Log Sesi: <span style="color: #38bdf8;">{{ username }}</span>
          </h3>
          <button @click="showUserLogsModal = false" style="background: none; border: none; color: #9ca3af; font-size: 1.5rem; cursor: pointer;">&times;</button>
        </div>
        
        <div v-if="isLoadingUserLogs" style="text-align: center; padding: 2rem; color: #9ca3af;">
          <div class="icon spin" style="display: inline-block; margin-bottom: 0.5rem;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px;"><path d="M21 2v6h-6"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M3 22v-6h6"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/></svg></div>
          <div style="margin-top: 8px;">Membaca log kejadian pengguna dari router...</div>
        </div>
        
        <div v-else-if="userLogsError" style="text-align: center; padding: 2rem; color: #f87171;">
          {{ userLogsError }}
        </div>

        <div v-else-if="userLogsList.length === 0" style="text-align: center; padding: 2rem; color: #9ca3af;">
          Tidak ada catatan log kejadian khusus untuk pengguna ini.
        </div>
        
        <div v-else style="overflow-y: auto; flex: 1;">
          <div style="display: flex; flex-direction: column; gap: 8px;">
            <div v-for="(log, idx) in userLogsList" :key="idx" style="padding: 10px 14px; background: rgba(30, 41, 59, 0.6); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 8px;">
              <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                <span style="font-size: 0.82rem; font-weight: 600; color: #f1f5f9;">{{ log.category }}</span>
                <span style="font-size: 0.75rem; font-family: monospace; color: #94a3b8;">{{ log.time }}</span>
              </div>
              <div style="font-size: 0.78rem; color: #cbd5e1; font-family: monospace; margin-bottom: 2px;">{{ log.message }}</div>
              <div style="font-size: 0.75rem; color: #38bdf8; font-style: italic;"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px;vertical-align:middle;margin-right:4px;margin-top:-2px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>{{ log.detail }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import api from '../utils/api'
import LiveTrafficChart from './LiveTrafficChart.vue'
import { useAndroidBack } from '../composables/useAndroidBack'

const props = defineProps<{
  routerId: number
  username: string
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const mobileTab = ref<'live' | 'diag'>('live')
const viewerOpen = ref(true)
useAndroidBack(viewerOpen, () => {
  stopTorch()
})

const status = ref<'CONNECTING' | 'ACTIVE' | 'STOPPING' | 'ERROR' | 'CLOSED'>('CONNECTING')
const error = ref<string | null>(null)
const warningMessage = ref<string | null>(null)
const sessionTag = ref<string | null>(null)
const latestBatchPackets = ref<any[]>([])
const recentBatches = ref<any[][]>([])
const hasReceivedTraffic = ref(false)
const latestInterfaceTx = ref<number | null>(null)
const latestInterfaceRx = ref<number | null>(null)
const liveSamples = ref<{ tx: number; rx: number }[]>([])
const pingStats = ref<{ latestTime: string; loss: number; avg: number | null; jitter: number | null } | null>(null)
const winboxMode = ref(false)
const queueInfo = ref<{ name: string, tx_limit: number, rx_limit: number, burst_limit: string | null, dynamic: boolean } | null>(null)
const isTracerouting = ref(false)
const showTraceroute = ref(false)
const tracerouteHops = ref<any[]>([])

useAndroidBack(showTraceroute, () => {
  showTraceroute.value = false
})

let eventSource: EventSource | null = null
let heartbeatInterval: ReturnType<typeof setInterval> | null = null
let isUnmounted = false

// Computed
const statusText = computed(() => {
  switch (status.value) {
    case 'CONNECTING': return 'Connecting...'
    case 'ACTIVE': return 'Live'
    case 'STOPPING': return 'Stopping...'
    case 'ERROR': return 'Error'
    case 'CLOSED': return 'Ended'
    default: return 'Unknown'
  }
})

const statusClass = computed(() => {
  return `status--${status.value.toLowerCase()}`
})

const rxUsagePercent = computed(() => {
  if (!queueInfo.value || queueInfo.value.rx_limit === 0) return 0
  // totalTx = download menuju pelanggan (TX router pada interface PPPoE); rx_limit = limit download pada simple queue
  const p = (totalTx.value / queueInfo.value.rx_limit) * 100
  return Math.min(100, Math.max(0, p))
})

const txUsagePercent = computed(() => {
  if (!queueInfo.value || queueInfo.value.tx_limit === 0) return 0
  // totalRx = upload dari pelanggan (RX router pada interface PPPoE); tx_limit = limit upload pada simple queue
  const p = (totalRx.value / queueInfo.value.tx_limit) * 100
  return Math.min(100, Math.max(0, p))
})

const isQueueFull = computed(() => {
  return rxUsagePercent.value >= 95 || txUsagePercent.value >= 95
})

const ontPingLossPct = computed(() => {
  if (!ontPingResult.value) return 0
  if (typeof ontPingResult.value.packet_loss_pct === 'number') {
    return ontPingResult.value.packet_loss_pct
  }
  return parseLossPct(ontPingResult.value.packet_loss)
})

const displayedPackets = computed(() => {
  // Sort latest batch by bandwidth (tx+rx) descending so heavy hitters are at the top
  return [...latestBatchPackets.value].sort((a, b) => {
    const bandA = Number(a.tx || 0) + Number(a.rx || 0)
    const bandB = Number(b.tx || 0) + Number(b.rx || 0)
    return bandB - bandA
  })
})

function getPacketKey(packet: any, idx: number): string {
  const sig = `${packet['src-address'] || ''}|${packet['src-port'] || ''}|${packet['dst-address'] || ''}|${packet['dst-port'] || packet.port || ''}|${packet.protocol || ''}`
  return sig !== '||||' ? sig : `row-${idx}`
}

const totalTx = computed(() => {
  if (latestInterfaceTx.value !== null) {
    return latestInterfaceTx.value
  }
  return latestBatchPackets.value.reduce((sum, p) => sum + Number(p.tx || 0), 0)
})

const totalRx = computed(() => {
  if (latestInterfaceRx.value !== null) {
    return latestInterfaceRx.value
  }
  return latestBatchPackets.value.reduce((sum, p) => sum + Number(p.rx || 0), 0)
})

// Phase 4: Category Distribution Chart Stats (averaged across up to 3 latest batches)
const categoryStats = computed(() => {
  if (recentBatches.value.length === 0) return []

  const activeBatches = recentBatches.value
  const numBatches = activeBatches.length

  const apps: Record<string, { tx: number, category: string, icon: string, connections: Set<string> }> = {}
  let totalBandwidth = 0

  activeBatches.forEach((batchPackets) => {
    batchPackets.forEach(p => {
      const name = p._enriched?.app_name || p._enriched?.port_service || 'Unknown'
      const category = p._enriched?.app_category || p._enriched?.port_category || 'Other'
      const icon = p._enriched?.app_icon || '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>'

      const tx = Number(p.tx || 0)
      const rx = Number(p.rx || 0)
      const bandwidth = tx + rx

      const connId = `${p['src-address'] || ''}:${p['src-port'] || ''}-${p['dst-address'] || ''}:${p['dst-port'] || p.port || ''}-${p['protocol'] || ''}`

      if (!apps[name]) {
        apps[name] = { tx: 0, category, icon, connections: new Set() }
      }
      apps[name].tx += bandwidth
      if (bandwidth > 0) {
        apps[name].connections.add(connId)
      }
      totalBandwidth += bandwidth
    })
  })

  if (totalBandwidth === 0) return []

  const stats = Object.keys(apps).map(name => ({
    name: name,
    category: apps[name].category,
    icon: apps[name].icon,
    tx: apps[name].tx / numBatches,
    connections: apps[name].connections.size,
    percentage: Math.min(100, Math.round((apps[name].tx / totalBandwidth) * 100))
  }))

  return stats.sort((a, b) => b.percentage - a.percentage)
})

const activeConnectionsCount = computed(() => {
  const conns = new Set()
  latestBatchPackets.value.forEach(p => {
    const bandwidth = Number(p.tx || 0) + Number(p.rx || 0)
    if (bandwidth > 0) {
      conns.add(`${p['src-address'] || ''}:${p['src-port'] || ''}-${p['dst-address'] || ''}:${p['dst-port'] || p.port || ''}-${p['protocol'] || ''}`)
    }
  })
  return conns.size
})

const uniqueDestinationsCount = computed(() => {
  const dests = new Set()
  latestBatchPackets.value.forEach(p => {
    const bandwidth = Number(p.tx || 0) + Number(p.rx || 0)
    const targetIp = p.remote_ip || (p['dst-address'] ? String(p['dst-address']).split(':')[0] : '')
    if (bandwidth > 0 && targetIp) {
      dests.add(targetIp)
    }
  })
  return dests.size
})

function getAppClass(category: string): string {
  switch (category) {
    case 'Web': return 'cat-web'
    case 'Gaming': return 'cat-gaming'
    case 'Streaming': return 'cat-streaming'
    case 'Social Media': return 'cat-social'
    case 'P2P': return 'cat-p2p'
    case 'DNS': return 'cat-dns'
    case 'VoIP': return 'cat-voip'
    case 'CDN': return 'cat-cdn'
    case 'Cloud': return 'cat-cloud'
    case 'Diagnostics': return 'cat-dns'
    default: return 'cat-other'
  }
}

// Phase 4: Diagnostic Engine
const diagnosticResult = computed(() => {
  if (status.value === 'ERROR') {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#ef4444" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: error.value || 'Koneksi inspeksi ke router terputus.',
      class: 'diag-danger',
      pulseColor: 'var(--red)',
      bgGradient: 'linear-gradient(135deg, rgba(239,68,68,.14), rgba(239,68,68,.05))',
      borderColor: 'rgba(239,68,68,.35)',
      textColor: '#fecaca'
    }
  }

  if (status.value === 'CLOSED' || status.value === 'STOPPING') {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#94a3b8" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: 'Sesi inspeksi telah dihentikan.',
      class: 'diag-neutral',
      pulseColor: '#94a3b8',
      bgGradient: 'linear-gradient(135deg, rgba(148,163,184,.14), rgba(148,163,184,.05))',
      borderColor: 'rgba(148,163,184,.35)',
      textColor: '#cbd5e1'
    }
  }

  if (status.value !== 'ACTIVE' && !hasReceivedTraffic.value) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
      message: 'Menganalisis pola trafik & kualitas koneksi pelanggan...',
      class: 'diag-info',
      pulseColor: '#38bdf8',
      bgGradient: 'linear-gradient(135deg, rgba(56,189,248,.14), rgba(56,189,248,.05))',
      borderColor: 'rgba(56,189,248,.35)',
      textColor: '#bae6fd'
    }
  }

  let pingMs = 0
  let hasPingSample = false
  let isRto = false
  let hasLoss = false
  let lossPct = 0

  if (pingStats.value) {
    if (pingStats.value.latestTime === 'timeout') {
      isRto = true
    } else if (pingStats.value.latestTime) {
      pingMs = parseMikrotikTime(pingStats.value.latestTime)
      hasPingSample = true
    }

    lossPct = Number(pingStats.value.loss || 0)
    if (lossPct >= 100) isRto = true
    else if (lossPct > 0) hasLoss = true
  }

  const topApp = categoryStats.value.length > 0 ? categoryStats.value[0] : null
  const dominantAppText = topApp && topApp.percentage >= 30
    ? ` Trafik didominasi oleh ${topApp.name} (${Math.round(topApp.percentage)}%).`
    : ''

  const dlPercent = Math.round(rxUsagePercent.value || 0)
  const ulPercent = Math.round(txUsagePercent.value || 0)
  const maxPercent = Math.max(dlPercent, ulPercent)
  const dominantDir = ulPercent > dlPercent ? 'Upload' : 'Download'

  // 1. CRITICAL / DANGER (Red)
  if (isRto) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#ef4444" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: 'Gagal melakukan Ping ke pelanggan (RTO / Request Timed Out). Cek modem/kabel optik.',
      class: 'diag-danger',
      pulseColor: 'var(--red)',
      bgGradient: 'linear-gradient(135deg, rgba(239,68,68,.14), rgba(239,68,68,.05))',
      borderColor: 'rgba(239,68,68,.35)',
      textColor: '#fecaca'
    }
  }

  if (maxPercent >= 90 || isQueueFull.value) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#ef4444" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: `Bandwidth ${dominantDir} Jenuh (${maxPercent}% dari limit paket). Pelanggan mengalami pemadatan kecepatan.` + dominantAppText,
      class: 'diag-danger',
      pulseColor: 'var(--red)',
      bgGradient: 'linear-gradient(135deg, rgba(239,68,68,.14), rgba(239,68,68,.05))',
      borderColor: 'rgba(239,68,68,.35)',
      textColor: '#fecaca'
    }
  }

  if (lossPct > 5 || pingMs > 100) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#ef4444" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: `Kualitas sinyal/latensi terdegradasi parah (${hasPingSample ? 'Ping ' + formatPingMs(pingStats.value?.latestTime || '') : ''}${hasLoss ? (hasPingSample ? ', ' : '') + 'Loss ' + lossPct + '%' : ''}).` + dominantAppText,
      class: 'diag-danger',
      pulseColor: 'var(--red)',
      bgGradient: 'linear-gradient(135deg, rgba(239,68,68,.14), rgba(239,68,68,.05))',
      borderColor: 'rgba(239,68,68,.35)',
      textColor: '#fecaca'
    }
  }

  // 2. WARNING (Amber)
  if (maxPercent >= 75) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#f59e0b" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: `Bandwidth ${dominantDir} mendekati batas paket (${maxPercent}% Full).` + dominantAppText,
      class: 'diag-warning',
      pulseColor: 'var(--amber)',
      bgGradient: 'linear-gradient(135deg, rgba(245,158,11,.14), rgba(245,158,11,.05))',
      borderColor: 'rgba(245,158,11,.35)',
      textColor: '#fef08a'
    }
  }

  if (hasLoss || pingMs > 50) {
    return {
      icon: '<svg viewBox="0 0 24 24" fill="#f59e0b" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
      message: `Terdeteksi latensi tinggi/loss (${hasPingSample ? 'Ping ' + formatPingMs(pingStats.value?.latestTime || '') : ''}${hasLoss ? ' Loss ' + lossPct + '%' : ''}).` + dominantAppText,
      class: 'diag-warning',
      pulseColor: 'var(--amber)',
      bgGradient: 'linear-gradient(135deg, rgba(245,158,11,.14), rgba(245,158,11,.05))',
      borderColor: 'rgba(245,158,11,.35)',
      textColor: '#fef08a'
    }
  }

  // 3. GOOD / NORMAL (Green)
  const usageNote = queueInfo.value
    ? ` Pemakaian DL ${dlPercent}% / UL ${ulPercent}% dari limit paket.`
    : ''
  const pingNote = hasPingSample && pingStats.value?.latestTime
    ? ` Latensi ${formatPingMs(pingStats.value.latestTime)}.`
    : ''

  return {
    icon: '<svg viewBox="0 0 24 24" fill="#10b981" stroke="none" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/></svg>',
    message: `Koneksi lancar & stabil.${usageNote}${pingNote}`,
    class: 'diag-good',
    pulseColor: 'var(--green)',
    bgGradient: 'linear-gradient(135deg, rgba(34,197,94,.14), rgba(34,197,94,.05))',
    borderColor: 'rgba(34,197,94,.35)',
    textColor: '#bbf7d0'
  }
})

function getAppLogoHtml(appName?: string, defaultIcon?: string): string {
  const genericBox = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>'
  if (!appName) return defaultIcon || genericBox
  const name = appName.toLowerCase()

  if (name.includes('youtube')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#FF0000" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>`
  }
  if (name.includes('tiktok')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#EE1D52" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.67 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.82.57-1.31 1.56-1.3 2.56.02.92.48 1.8 1.25 2.31.87.58 2 .64 2.91.24.87-.37 1.52-1.19 1.68-2.11.04-.37.03-.75.03-1.12V.02z"/></svg>`
  }
  if (name.includes('instagram')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><defs><radialGradient id="ig-grad-h" cx="30%" cy="100%" r="150%"><stop offset="0%" stop-color="#fdf497"/><stop offset="5%" stop-color="#fdf497"/><stop offset="45%" stop-color="#fd5949"/><stop offset="60%" stop-color="#d6249f"/><stop offset="90%" stop-color="#285AEB"/></radialGradient></defs><path fill="url(#ig-grad-h)" d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>`
  }
  if (name.includes('twitter') || name.includes(' x ')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#000000" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>`
  }
  if (name.includes('shopee')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#EE4D2D" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M8.28 12.87c.07.65.65 1.15 1.48 1.15 1.15 0 1.55-.54 1.55-1.15 0-1.84-4.57-1.15-4.57-4.14 0-1.9 1.48-3.35 3.78-3.35 1.95 0 3.32.97 3.53 2.63l-1.94.3c-.07-.76-.68-1.22-1.58-1.22-1 0-1.48.54-1.48 1.08 0 1.77 4.58 1.08 4.58 4.11 0 2-1.55 3.38-3.9 3.38-2.52 0-3.67-1.26-3.85-2.95l1.98-.36.42.52zm8.44-8.82c3.08 0 5.6 2.5 5.6 5.6v7.35c0 3.08-2.5 5.6-5.6 5.6H8.44c-3.08 0-5.6-2.5-5.6-5.6v-7.35c0-3.08 2.5-5.6 5.6-5.6h8.44zm.1 1.7H8.34C6.1 5.75 4.3 7.55 4.3 9.77v7.1c0 2.24 1.8 4.05 4.05 4.05h8.54c2.24 0 4.05-1.8 4.05-4.05v-7.1c0-2.22-1.8-4.02-4.02-4.02z"/></svg>`
  }
  if (name.includes('tencent') || name.includes('pubg')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#2059c2" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M11.96 0C5.352 0 0 5.376 0 12c0 6.623 5.353 12 11.96 12 6.608 0 12.04-5.377 12.04-12C24 5.376 18.568 0 11.96 0zm0 3.125c4.896 0 8.874 3.99 8.874 8.875 0 4.885-3.978 8.875-8.874 8.875-4.897 0-8.875-3.99-8.875-8.875 0-4.885 3.978-8.875 8.875-8.875z"/></svg>`
  }
  if (name.includes('facebook')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#1877F2" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>`
  }
  if (name.includes('meta')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#0668E1" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M22.959 8.22c-1.686-2.92-5.46-3.877-8.312-1.983a5.53 5.53 0 0 0-1.892 2.378 5.672 5.672 0 0 0-2.316-2.52C7.625 4.394 3.93 5.176 2.054 7.95 0 10.923.364 15.011 3.518 17.514a6.768 6.768 0 0 0 4.108 1.442 5.764 5.764 0 0 0 4.225-2.036 5.897 5.897 0 0 0 5.174 2.115 6.71 6.71 0 0 0 4.417-1.67c2.812-2.311 3.321-6.198 1.517-9.145zm-1.838 7.424c-2.18 1.776-5.183 1.341-6.273-.667a4.238 4.238 0 0 1-.295-3.376 4.382 4.382 0 0 1 1.96-2.312c2.148-1.286 5.09-.594 6.276 1.328 1.258 2.052.793 4.908-1.668 5.027zm-9.06-2.385c-.93 1.564-2.825 2.502-4.838 2.456-1.996-.062-3.87-1.121-4.81-2.613-1.077-1.748-.684-4.524 1.326-6.12 2.196-1.737 5.197-1.246 6.272.775 1.05 1.956.126 4.46-2.05 5.502h-.9zm1.096-1.574z"/></svg>`
  }
  if (name.includes('google')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.15C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.28 14.24c-.25-.72-.38-1.49-.38-2.24s.13-1.52.38-2.24V6.61H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.39l3.99-3.15z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.61l3.99 3.15c.95-2.85 3.6-4.96 6.72-4.96z"/></svg>`
  }
  if (name.includes('zoom')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#2D8CFF" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M4.5 4.5A2.5 2.5 0 0 0 2 7v10a2.5 2.5 0 0 0 2.5 2.5h11a2.5 2.5 0 0 0 2.5-2.5v-2.18l3.7 2.47a1 1 0 0 0 1.55-.84V7.55a1 1 0 0 0-1.55-.84L18 9.18V7a2.5 2.5 0 0 0-2.5-2.5h-11z"/></svg>`
  }
  if (name.includes('netflix')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#E50914" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M5.398 0v24c1.884-.33 3.77-.66 5.655-1.002V13.82L16.29 24c1.884-.33 3.77-.66 5.655-1.002V0h-5.655v10.18L11.053 0H5.398z"/></svg>`
  }
  if (name.includes('steam')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#66c0f4" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M12 0a12 12 0 0 0-11.968 11.07l5.247 2.169a3.528 3.528 0 0 1 2.451-.976c.266 0 .524.03.774.086l2.846-4.137V8.12A3.529 3.529 0 0 1 14.88 4.6a3.529 3.529 0 0 1 3.53 3.52 3.529 3.529 0 0 1-3.53 3.529h-.088l-4.1 2.872a3.524 3.524 0 0 1-4.088 1.488L1.314 13.87A12 12 0 1 0 12 0z"/></svg>`
  }
  if (name.includes('whatsapp')) {
    return `<svg class="app-logo-svg" viewBox="0 0 24 24" width="15" height="15" fill="#25D366" style="display:inline-block; vertical-align:-2px; margin-right:4px;"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.705 1.758zm6.654-4.225l.48.285c1.46.867 3.14 1.324 4.863 1.325 5.277 0 9.571-4.294 9.574-9.573.001-2.557-.996-4.96-2.809-6.772-1.813-1.813-4.216-2.812-6.775-2.812-5.278 0-9.572 4.294-9.575 9.573-.001 1.77.469 3.498 1.36 5.016l.313.528-1.005 3.673 3.759-.986z"/></svg>`
  }

  return defaultIcon || genericBox
}

function pingColor(timeStr: string) {
  if (!timeStr) return '#94a3b8'
  if (timeStr === 'timeout') return '#ef4444'
  const ms = parseMikrotikTime(timeStr)
  if (ms > 100) return '#ef4444'
  if (ms > 50) return '#f59e0b'
  return '#10b981'
}

function parseLossPct(val: any): number {
  if (val === null || val === undefined || val === '') return 0
  const num = parseFloat(String(val).replace(/[^0-9.]/g, ''))
  return isNaN(num) ? 0 : Math.min(100, Math.max(0, Math.round(num)))
}

function parseMikrotikTime(timeStr: string): number {
  if (!timeStr) return 0
  const str = String(timeStr).trim()
  if (!str || str === 'timeout') return 0

  // Format HH:MM:SS(.frac)
  const clockMatch = str.match(/^(\d+):(\d+):(\d+(?:\.\d+)?)$/)
  if (clockMatch) {
    return (parseInt(clockMatch[1], 10) * 3600 + parseInt(clockMatch[2], 10) * 60 + parseFloat(clockMatch[3])) * 1000
  }

  const matches = Array.from(str.matchAll(/(\d+(?:\.\d+)?)(ms|us|h|m|s)(?![a-zA-Z])/gi))
  if (matches.length > 0) {
    let totalMs = 0
    for (const m of matches) {
      const val = parseFloat(m[1])
      const unit = m[2].toLowerCase()
      if (unit === 'h') totalMs += val * 3600000
      else if (unit === 'm') totalMs += val * 60000
      else if (unit === 's') totalMs += val * 1000
      else if (unit === 'ms') totalMs += val
      else if (unit === 'us') totalMs += val / 1000
    }
    return totalMs
  }

  if (!isNaN(Number(str))) {
    return Number(str)
  }

  return 0
}

function formatPingMs(timeStr: string): string {
  if (!timeStr) return ''
  if (timeStr === 'timeout') return 'timeout'

  const totalMs = parseMikrotikTime(timeStr)
  if (totalMs <= 0) return '0ms'
  if (totalMs < 1) return '<1ms'
  return `${Math.round(totalMs)}ms`
}

// Keyboard Shortcuts
const handleKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Escape') {
    if (showTraceroute.value) {
      showTraceroute.value = false
    } else if (showUserLogsModal.value) {
      showUserLogsModal.value = false
    } else if (status.value !== 'STOPPING' && status.value !== 'CLOSED') {
      stopTorch()
    }
  }
}

// Lifecycle
onMounted(async () => {
  isUnmounted = false
  window.addEventListener('keydown', handleKeydown)

  try {
    const { data } = await api.post('/torch/inspect', {
      router_id: props.routerId,
      username: props.username
    })

    // Guard: jika user sudah menutup overlay saat request inspect masih pending, langsung batalkan sesi di server
    if (isUnmounted) {
      if (data?.session_tag) {
        api.post(`/torch/${data.session_tag}/cancel`).catch(() => {})
      }
      return
    }

    sessionTag.value = data.session_tag
    if (data.queue) {
      queueInfo.value = data.queue
    }
    if (data.vendor_name) {
      vendorName.value = data.vendor_name
    }
    if (data.caller_id) {
      callerId.value = data.caller_id
    }
    if (data.warnings) {
      warningMessage.value = data.warnings
    }

    startStream(data.session_tag)
    startHeartbeat(data.session_tag)
  } catch (err: any) {
    if (isUnmounted) return
    status.value = 'ERROR'
    error.value = err.response?.data?.message || 'Failed to start Torch session'
  }
})

onBeforeUnmount(() => {
  isUnmounted = true
  window.removeEventListener('keydown', handleKeydown)
  cleanup()
})

// Methods
function startStream(tag: string) {
  const token = localStorage.getItem('netsight_token')
  let url = `/api/torch/${tag}/stream?token=${token}`

  const schema = localStorage.getItem('netsight_demo_schema')
  if (schema) {
    url += `&schema=${schema}`
  }

  eventSource = new EventSource(url)

  eventSource.onopen = () => {
    status.value = 'ACTIVE'
    error.value = null
  }

  eventSource.onmessage = (event) => {
    if (!event.data) return
    try {
      const payload = JSON.parse(event.data)

      if (payload.type === 'traffic' && Array.isArray(payload.data)) {
        hasReceivedTraffic.value = true
        latestBatchPackets.value = payload.data

        recentBatches.value.unshift(payload.data)
        if (recentBatches.value.length > 3) {
          recentBatches.value.pop()
        }

        // Prioritaskan angka eksak dari /interface/monitor-traffic sebagai single source of truth
        let sampleTx: number
        let sampleRx: number
        if (typeof payload.interface_tx === 'number' && typeof payload.interface_rx === 'number') {
          sampleTx = Math.max(0, payload.interface_tx)
          sampleRx = Math.max(0, payload.interface_rx)
        } else {
          sampleTx = payload.data.reduce((s: number, p: any) => s + Number(p.tx || 0), 0)
          sampleRx = payload.data.reduce((s: number, p: any) => s + Number(p.rx || 0), 0)
        }

        latestInterfaceTx.value = sampleTx
        latestInterfaceRx.value = sampleRx

        liveSamples.value.push({ tx: sampleTx, rx: sampleRx })
        if (liveSamples.value.length > 60) {
          liveSamples.value.shift()
        }
      } else if (payload.type === 'ping' && Array.isArray(payload.data)) {
        const pingResults = payload.data
        if (pingResults.length > 0) {
          let timeoutCount = 0
          const times: number[] = []
          pingResults.forEach((p: any) => {
            if (p.status === 'timeout' || !p.time) {
              timeoutCount++
            } else {
              const ms = parseMikrotikTime(p.time)
              times.push(ms)
            }
          })
          const loss = Math.round((timeoutCount / pingResults.length) * 100)
          let avg: number | null = null
          let jitter: number | null = null
          if (times.length > 0) {
            avg = Math.round(times.reduce((a, b) => a + b, 0) / times.length)
            if (times.length > 1) {
              let diffSum = 0
              for (let i = 1; i < times.length; i++) {
                diffSum += Math.abs(times[i] - times[i - 1])
              }
              jitter = Math.round(diffSum / (times.length - 1))
            } else {
              jitter = 0
            }
          }
          const latest = pingResults[pingResults.length - 1]
          pingStats.value = {
            latestTime: latest.status === 'timeout' || !latest.time ? 'timeout' : latest.time,
            loss,
            avg,
            jitter
          }
        }
      } else if (Array.isArray(payload)) {
        // Fallback for legacy array payload
        hasReceivedTraffic.value = true
        latestBatchPackets.value = payload
        recentBatches.value.unshift(payload)
        if (recentBatches.value.length > 3) recentBatches.value.pop()

        const sampleTx = payload.reduce((s: number, p: any) => s + Number(p.tx || 0), 0)
        const sampleRx = payload.reduce((s: number, p: any) => s + Number(p.rx || 0), 0)
        latestInterfaceTx.value = sampleTx
        latestInterfaceRx.value = sampleRx

        liveSamples.value.push({ tx: sampleTx, rx: sampleRx })
        if (liveSamples.value.length > 60) {
          liveSamples.value.shift()
        }
      }
    } catch (e) {
      console.error('Parse error', e)
    }
  }

  eventSource.addEventListener('timeout', (e: any) => {
    error.value = e.data || 'Sesi telah mencapai batas waktu maksimum.'
    status.value = 'CLOSED'
    cleanup()
  })

  eventSource.addEventListener('closed', (e: any) => {
    error.value = e.data || 'Sesi ditutup secara eksternal.'
    status.value = 'CLOSED'
    cleanup()
  })

  // Tangkap custom server-sent event: error beserta payload JSON-nya
  eventSource.addEventListener('error', (e: any) => {
    if (e && typeof e.data === 'string' && e.data.trim() !== '') {
      try {
        const parsed = JSON.parse(e.data)
        error.value = parsed.message || e.data
      } catch {
        error.value = e.data
      }
      status.value = 'ERROR'
      cleanup()
    }
  })

  eventSource.onerror = () => {
    if (status.value !== 'STOPPING' && status.value !== 'CLOSED' && status.value !== 'ERROR') {
      status.value = 'ERROR'
      if (!error.value) {
        error.value = 'Connection to router lost.'
      }
      cleanup()
    }
  }
}

function startHeartbeat(tag: string) {
  heartbeatInterval = setInterval(async () => {
    try {
      await api.post(`/torch/${tag}/heartbeat`)
    } catch (e: any) {
      console.error('Heartbeat failed', e)
      const code = e?.response?.status
      if (code === 400 || code === 404 || code === 410) {
        cleanup()
        if (status.value === 'ACTIVE') {
          status.value = 'CLOSED'
          error.value = 'Sesi inspeksi telah berakhir di server.'
        }
      }
    }
  }, 5000)
}

async function stopTorch(sendApiRequest = true) {
  status.value = 'STOPPING'
  cleanup()
  
  if (sendApiRequest && sessionTag.value) {
    try {
      await api.post(`/torch/${sessionTag.value}/cancel`)
    } catch (e) {
      console.error('Failed to cancel session', e)
    }
  }
  
  status.value = 'CLOSED'
  emit('close')
}

function cleanup() {
  if (eventSource) {
    eventSource.close()
    eventSource = null
  }
  if (heartbeatInterval) {
    clearInterval(heartbeatInterval)
    heartbeatInterval = null
  }
}

function formatTraffic(bps: number | string): string {
  const num = Number(bps)
  if (isNaN(num) || num === 0) return '0 bps'
  
  if (num >= 1000000000) return (num / 1000000000).toFixed(2) + ' Gbps'
  if (num >= 1000000) return (num / 1000000).toFixed(2) + ' Mbps'
  if (num >= 1000) return (num / 1000).toFixed(2) + ' Kbps'
  return num + ' bps'
}

const tracerouteError = ref<string | null>(null)

async function runTraceroute() {
  if (!sessionTag.value) return
  isTracerouting.value = true
  showTraceroute.value = true
  tracerouteHops.value = []
  tracerouteError.value = null
  
  try {
    const { data } = await api.get(`/torch/${sessionTag.value}/traceroute`)
    if (data && data.data) {
      tracerouteHops.value = data.data
    } else {
      tracerouteError.value = 'Tidak ada data traceroute yang diterima.'
    }
  } catch (e: any) {
    console.error('Traceroute failed', e)
    tracerouteError.value = e.response?.data?.message || 'Gagal mendapatkan data traceroute.'
  } finally {
    isTracerouting.value = false
  }
}

// ── On-Demand Quick Actions & Vendor Info ──────────────────────────
const vendorName = ref<string | null>(null)
const callerId = ref<string | null>(null)
const isKicking = ref(false)
const isPingingOnt = ref(false)
const ontPingResult = ref<any>(null)
const ontPingError = ref<string | null>(null)

const showUserLogsModal = ref(false)
useAndroidBack(showUserLogsModal, () => {
  showUserLogsModal.value = false
})
const userLogsList = ref<any[]>([])
const userLogsError = ref<string | null>(null)
const isLoadingUserLogs = ref(false)

async function handleFetchUserLogs() {
  if (!sessionTag.value) return
  isLoadingUserLogs.value = true
  showUserLogsModal.value = true
  userLogsList.value = []
  userLogsError.value = null

  try {
    const { data } = await api.get(`/torch/${sessionTag.value}/user-logs`)
    if (data && Array.isArray(data.data)) {
      userLogsList.value = data.data
    }
  } catch (e: any) {
    console.error('Failed to fetch user logs', e)
    userLogsError.value = e.response?.data?.message || 'Gagal membaca log pengguna dari router.'
  } finally {
    isLoadingUserLogs.value = false
  }
}

async function handleKickSession() {
  if (!sessionTag.value) return
  if (!confirm(`Apakah Anda yakin ingin memutus (kick) sesi PPPoE aktif untuk "${props.username}"?\n\nModem pelanggan akan otomatis melakukan Dial-Up ulang.`)) {
    return
  }

  isKicking.value = true
  try {
    const { data } = await api.post(`/torch/${sessionTag.value}/kick`)
    alert((data.message || 'Sesi berhasil diputus/re-dial.') + '\n\nCatatan: Sesi Live Inspect akan dihentikan karena interface PPPoE lama terputus. Mulai Inspect ulang setelah modem terkoneksi kembali.')
    await stopTorch(true)
  } catch (e: any) {
    alert(e.response?.data?.message || 'Gagal memutus sesi PPPoE.')
  } finally {
    isKicking.value = false
  }
}

async function handlePingOnt() {
  if (!sessionTag.value) return
  isPingingOnt.value = true
  ontPingError.value = null
  ontPingResult.value = null
  
  try {
    const { data } = await api.post(`/torch/${sessionTag.value}/ping-ont`)
    if (data && data.data) {
      ontPingResult.value = data.data
    } else {
      ontPingError.value = 'Tidak ada respons dari tes ping ONT.'
    }
  } catch (e: any) {
    ontPingError.value = e.response?.data?.message || 'Gagal menjalankan ping ke ONT.'
  } finally {
    isPingingOnt.value = false
  }
}
</script>

<style scoped>
.torch-viewer-overlay {
  --tx: var(--warning);
  --rx: var(--info);
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: var(--overlay);
  backdrop-filter: blur(var(--glass-blur));
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  animation: fadeIn 0.3s ease;
  padding: var(--space-6);
}

.shell {
  max-width: 1180px;
  width: 100%;
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  background: var(--surface-1);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  overflow: hidden;
  box-shadow: var(--elevated-shadow);
}

/* ===== HEADER ===== */
.header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--space-4) var(--space-6);
  border-bottom: 1px solid var(--border);
  background: linear-gradient(180deg, rgba(255,255,255,.015), transparent);
}

.header-left {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}

.header-title-block {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.title {
  font-size: 1rem;
  font-weight: 600;
  letter-spacing: .2px;
  color: var(--text-1);
}

.title .muted {
  color: var(--text-2);
  font-weight: 500;
}

.live-badge {
  display: flex;
  align-items: center;
  gap: 6px;
  background: var(--success-dim);
  border: 1px solid rgba(34,197,94,.35);
  color: var(--success);
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: .6px;
  padding: 4px 10px;
  border-radius: var(--radius-full);
}

.live-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--success);
  box-shadow: 0 0 0 0 rgba(34,197,94,.6);
  animation: pulse 1.8s infinite;
}

.live-badge.status--connecting {
  background: rgba(56, 189, 248, 0.14);
  border-color: rgba(56, 189, 248, 0.35);
  color: #38bdf8;
}
.live-badge.status--connecting .live-dot {
  background: #38bdf8;
}

.live-badge.status--error {
  background: rgba(239, 68, 68, 0.14);
  border-color: rgba(239, 68, 68, 0.4);
  color: var(--danger);
}
.live-badge.status--error .live-dot {
  background: var(--danger);
  animation: none;
}

.live-badge.status--stopping,
.live-badge.status--closed {
  background: rgba(148, 163, 184, 0.14);
  border-color: rgba(148, 163, 184, 0.35);
  color: #94a3b8;
}
.live-badge.status--stopping .live-dot,
.live-badge.status--closed .live-dot {
  background: #94a3b8;
  animation: none;
}

@keyframes pulse {
  0% { box-shadow: 0 0 0 0 rgba(34,197,94,.55); }
  70% { box-shadow: 0 0 0 6px rgba(34,197,94,0); }
  100% { box-shadow: 0 0 0 0 rgba(34,197,94,0); }
}

.device-chip {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 11.5px;
  color: var(--text-2);
  background: var(--surface-0);
  border: 1px solid var(--border);
  padding: 2px 8px;
  border-radius: var(--radius-sm);
  width: fit-content;
}

.actions {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.btn {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.8125rem;
  font-weight: 600;
  padding: 7px 13px;
  border-radius: var(--radius-md);
  border: 1px solid var(--border);
  background: var(--surface-0);
  color: var(--text-2);
  cursor: pointer;
  transition: all var(--transition-fast);
}

.btn:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--border-hover);
  color: var(--text-1);
}

.btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.btn.blue { color: var(--info); border-color: var(--info-dim); }
.btn.green { color: var(--success); border-color: var(--success-dim); }
.btn.amber { color: var(--warning); border-color: var(--warning-dim); }
.btn.red { color: var(--danger); border-color: var(--danger-dim); }
.btn.danger-solid {
  background: var(--danger-dim);
  color: var(--danger);
  border-color: rgba(239,68,68,.4);
}
.btn.danger-solid:hover:not(:disabled) {
  background: rgba(239,68,68,.2);
}

/* ===== BODY GRID ===== */
.body-grid {
  display: grid;
  grid-template-columns: 1fr 300px;
  flex: 1;
  overflow: hidden;
}

.main-col {
  padding: var(--space-5) var(--space-6);
  border-right: 1px solid var(--border);
  overflow-y: auto;
  display: flex;
  flex-direction: column;
}

.side-col {
  padding: var(--space-5);
  display: flex;
  flex-direction: column;
  gap: 18px;
  background: var(--surface-0);
  overflow-y: auto;
}

.section-label {
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 1px;
  color: var(--text-2);
  text-transform: uppercase;
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.legend {
  display: flex;
  gap: 14px;
  font-size: 11px;
  font-weight: 600;
  color: var(--text-2);
}

.legend span {
  display: flex;
  align-items: center;
  gap: 5px;
}

.legend i {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  display: inline-block;
}

/* ===== CHART ===== */
.chart-card {
  background: var(--surface-0);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 16px 16px 8px;
}

/* ===== TABLE ===== */
.table-scroll {
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  overflow-x: auto;
  overflow-y: auto;
  flex: 1;
  min-height: 230px;
  background: var(--surface-0);
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

thead th {
  text-align: left;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: .8px;
  color: var(--text-2);
  text-transform: uppercase;
  background: var(--surface-1);
  padding: 10px 14px;
  border-bottom: 1px solid var(--border);
  position: sticky;
  top: 0;
  z-index: 10;
}

tbody td {
  padding: 10px 14px;
  border-bottom: 1px solid var(--border);
  vertical-align: middle;
}

tbody tr { transition: background var(--transition-fast); }
tbody tr:nth-child(even) { background: rgba(255,255,255,.012); }
tbody tr:hover { background: rgba(255,255,255,.035); }
tbody tr:last-child td { border-bottom: none; }

.ip-empty {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: var(--text-3);
  font-family: var(--font-mono);
  font-size: 11px;
}

.ip-empty .dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--text-3);
}

.dest-ip {
  font-family: var(--font-mono);
  font-weight: 600;
  color: var(--text-1);
}

.dest-loc {
  display: inline-block;
  font-size: 10px;
  color: var(--text-2);
  background: var(--surface-1);
  border: 1px solid var(--border);
  padding: 1px 6px;
  border-radius: var(--radius-sm);
  margin-top: 3px;
}

.dest-sub {
  font-size: 11px;
  color: var(--text-3);
  margin-top: 2px;
}

.app-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--surface-1);
  border: 1px solid var(--border);
  padding: 4px 9px;
  border-radius: var(--radius-sm);
  font-size: 12px;
  font-weight: 600;
}

.app-sub {
  font-size: 10.5px;
  color: var(--text-3);
  margin-top: 3px;
}

.proto {
  font-family: var(--font-mono);
  font-size: 11px;
  font-weight: 600;
  color: var(--text-2);
  background: rgba(255,255,255,.04);
  padding: 2px 7px;
  border-radius: var(--radius-sm);
}

.num-tx {
  font-family: var(--font-mono);
  font-weight: 700;
  color: var(--warning);
}

.num-rx {
  font-family: var(--font-mono);
  font-weight: 700;
  color: var(--info);
}

/* ===== FOOTER ===== */
.footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 24px;
  border-top: 1px solid var(--border);
  background: var(--surface-0);
}

.stat-group {
  display: flex;
  gap: 28px;
}

.stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.stat .k {
  font-size: 10px;
  letter-spacing: .6px;
  color: var(--text-2);
  text-transform: uppercase;
}

.stat .v {
  font-family: var(--font-mono);
  font-size: 14px;
  font-weight: 700;
  color: var(--text-1);
}

.session-id {
  font-family: var(--font-mono);
  font-size: 11px;
  color: var(--text-3);
}

/* ===== SIDE PANELS ===== */
.panel {
  background: var(--surface-0);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 14px;
}

.diag-alert {
  display: flex;
  gap: 10px;
  border-radius: 9px;
  padding: 12px;
}

.diag-alert .pulse-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  margin-top: 3px;
  flex-shrink: 0;
  box-shadow: 0 0 0 0 rgba(239,68,68,.6);
  animation: pulse-red 1.6s infinite;
}

@keyframes pulse-red {
  0% { box-shadow: 0 0 0 0 rgba(239,68,68,.5); }
  70% { box-shadow: 0 0 0 6px rgba(239,68,68,0); }
  100% { box-shadow: 0 0 0 0 rgba(239,68,68,0); }
}

.diag-alert p {
  font-size: 12.5px;
  line-height: 1.5;
}

.metric-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  padding: 8px 0;
  border-bottom: 1px solid var(--border);
  font-size: 12.5px;
}

.metric-row:last-child { border-bottom: none; }
.metric-row .k { color: var(--text-2); }
.metric-row .v { font-family: var(--font-mono); font-weight: 700; color: var(--text-1); }
.metric-row .v.green { color: var(--success); }
.text-red-500 { color: var(--danger); }

.queue-line {
  display: flex;
  justify-content: space-between;
  font-size: 12px;
  color: var(--text-2);
  margin-bottom: 6px;
}

.queue-line b {
  color: var(--text-1);
  font-family: var(--font-mono);
}

.progress-track {
  width: 100%;
  height: 9px;
  border-radius: 5px;
  background: var(--surface-1);
  overflow: hidden;
  position: relative;
  margin-top: 4px;
}

.progress-fill {
  height: 100%;
  border-radius: 5px;
  background: linear-gradient(90deg, var(--info), var(--warning));
  position: relative;
  transition: width 0.3s ease;
}

.progress-fill--ul {
  background: linear-gradient(90deg, #06b6d4, #3b82f6);
}

.queue-bar-group {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.queue-bar-label {
  display: flex;
  justify-content: space-between;
  font-size: 11px;
  color: var(--text-2);
  font-family: var(--font-mono);
}

.progress-pct {
  font-family: var(--font-mono);
  font-size: 11px;
  font-weight: 700;
  color: var(--warning);
  margin-top: 5px;
  display: block;
}

.donut-legend {
  display: flex;
  flex-direction: column;
  gap: 8px;
  font-size: 12px;
}

.donut-legend .row {
  display: flex;
  align-items: center;
  gap: 7px;
  color: var(--text-1);
}

.donut-legend .pct {
  margin-left: auto;
  font-family: var(--font-mono);
  font-weight: 700;
  color: var(--text-2);
}

.alert {
  padding: 12px 16px;
  border-radius: var(--radius-md);
  margin-bottom: 16px;
  font-size: 0.9rem;
}
.alert-error {
  background: var(--danger-dim);
  border: 1px solid rgba(239, 68, 68, 0.2);
  color: var(--danger);
}
.alert-warning {
  background: rgba(245, 158, 11, 0.12);
  border: 1px solid rgba(245, 158, 11, 0.35);
  color: #fbbf24;
}

.torch-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  table-layout: fixed;
}

.torch-table th {
  position: sticky;
  top: 0;
  background: var(--surface-1);
  backdrop-filter: blur(8px);
  padding: 14px 18px;
  font-weight: 600;
  color: var(--text-2);
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  border-bottom: 1px solid var(--border);
  z-index: 10;
  white-space: nowrap;
}

.torch-table td {
  padding: 14px 18px;
  border-bottom: 1px solid var(--border);
  font-size: 0.88rem;
  vertical-align: top;
  line-height: 1.55;
}

.torch-table tbody tr {
  transition: background var(--transition-fast);
}

.torch-table tbody tr:hover {
  background: rgba(255, 255, 255, 0.035);
}

.ml-1 { margin-left: 4px; }
.ml-4 { margin-left: 16px; }
.mt-1 { margin-top: 4px; }
.block { display: block; }
.text-xs { font-size: 0.75rem; }

.cat-web { background: rgba(59, 130, 246, 0.2); color: #60a5fa; }
.cat-gaming { background: rgba(239, 68, 68, 0.2); color: #f87171; }
.cat-streaming { background: rgba(167, 139, 250, 0.2); color: #c4b5fd; }
.cat-social { background: rgba(236, 72, 153, 0.2); color: #f472b6; }
.cat-p2p { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
.cat-dns { background: rgba(16, 185, 129, 0.2); color: #34d399; }
.cat-voip { background: rgba(20, 184, 166, 0.2); color: #2dd4bf; }
.cat-cdn { background: rgba(249, 115, 22, 0.2); color: #fb923c; }
.cat-cloud { background: rgba(56, 189, 248, 0.2); color: #38bdf8; }
.cat-other { background: rgba(156, 163, 175, 0.2); color: #9ca3af; }

.chart-container {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.empty-state {
  text-align: center;
  padding: 60px;
  color: var(--text-3);
  font-style: italic;
}

.fade-in-row {
  animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(-5px); }
  to { opacity: 1; transform: translateY(0); }
}

/* Phase 5: Winbox Mode */
.table-scroll.winbox-mode {
  background: #ffffff;
  border-radius: 0;
  border: 1px solid #ccc;
}
.winbox-mode table th {
  background: #f0f0f0;
  color: #333;
  padding: 4px 8px;
  font-size: 11px;
  border: 1px solid #dcdcdc;
  text-transform: none;
  letter-spacing: normal;
}
.winbox-mode table td {
  padding: 2px 8px;
  border: 1px solid #e0e0e0;
  color: #000;
  font-size: 11px;
  font-family: var(--font-mono);
}
.winbox-mode table tbody tr:nth-child(even) {
  background: #f9f9f9;
}
.winbox-mode table tbody tr:hover {
  background: #e6f7ff;
}
.winbox-mode .app-chip, 
.winbox-mode .dest-loc,
.winbox-mode .dest-sub,
.winbox-mode .proto,
.winbox-mode .ip-empty,
.winbox-mode .dest-ip {
  background: transparent;
  color: #000;
  border: none;
  padding: 0;
  font-weight: normal;
  font-family: var(--font-mono);
}
.winbox-mode .num-tx, 
.winbox-mode .num-rx {
  color: #000;
}
.winbox-mode .text-muted {
  color: #666;
}

/* Diagnostic Assistant */
.diagnostic-assistant {
  background: rgba(0, 0, 0, 0.2);
  border-radius: var(--radius-md);
  padding: 16px;
  border: 1px solid var(--border);
}
.mb-4 { margin-bottom: 16px; }
.mt-4 { margin-top: 16px; }
.mt-2 { margin-top: 8px; }

.diagnostic-card {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 12px;
  border-radius: var(--radius-md);
  margin-top: 12px;
  background: rgba(255, 255, 255, 0.05);
}
.diagnostic-icon {
  font-size: 1.2rem;
  margin-top: -2px;
}
.diagnostic-card p {
  margin: 0;
  font-size: 0.85rem;
  line-height: 1.4;
  color: var(--text-1);
}
.diag-danger {
  background: var(--danger-dim);
  border-left: 3px solid var(--danger);
}
.diag-warning {
  background: var(--warning-dim);
  border-left: 3px solid var(--warning);
}
.diag-good {
  background: var(--success-dim);
  border-left: 3px solid var(--success);
}
.diag-neutral {
  background: rgba(255, 255, 255, 0.05);
  border-left: 3px solid var(--text-3);
}

.torch-mobile-tabs {
  display: none;
}

@media (max-width: 768px) {
  .torch-viewer-overlay {
    padding: 0;
    overscroll-behavior: contain;
  }
  .shell {
    width: 100%;
    height: 100vh;
    height: 100dvh;
    max-width: 100vw;
    max-height: 100dvh;
    border-radius: 0;
    display: flex;
    flex-direction: column;
  }
  .header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
    padding: calc(10px + var(--safe-top)) 12px 10px;
    height: auto;
  }
  .header-left {
    width: 100%;
    flex-wrap: wrap;
    gap: 8px;
  }
  .actions {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }
  .actions .btn {
    padding: 8px 6px;
    min-height: 40px;
    font-size: 12px;
    justify-content: center;
  }
  .torch-mobile-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
    padding: 8px 12px;
    background: var(--surface-1);
    border-bottom: 1px solid var(--border);
    flex-shrink: 0;
  }
  .torch-mobile-tab {
    min-height: 42px;
    border-radius: 8px;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-2);
    background: var(--surface-2);
    border: 1px solid var(--border);
    transition: all 0.15s ease;
  }
  .torch-mobile-tab.active {
    background: var(--accent-dim);
    color: var(--accent);
    border-color: var(--accent);
  }
  .body-grid {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-height: 0;
    overflow: hidden;
  }
  .main-col,
  .side-col {
    flex: 1;
    height: auto;
    border-right: none;
    border-bottom: none;
    padding: 12px;
    overflow-y: auto;
    overscroll-behavior: contain;
  }
  .mobile-tab-hidden {
    display: none !important;
  }
  .table-scroll {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    min-height: 150px;
  }
  table {
    min-width: 560px;
  }
  .footer {
    flex-direction: column;
    align-items: stretch;
    padding: 10px 12px calc(10px + var(--safe-bottom));
    gap: 8px;
  }
  .stat-group {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
  }
  .stat {
    width: auto;
  }
}
</style>
