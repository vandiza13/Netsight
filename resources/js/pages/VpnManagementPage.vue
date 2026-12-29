<template>
  <div class="vpn-page">
    <SidebarNav :is-open="sidebarOpen" @close="sidebarOpen = false" />

    <div class="dashboard__main">
      <TopBar @toggle-sidebar="sidebarOpen = !sidebarOpen" />

      <main class="dashboard__content">
        <!-- Header -->
        <section class="vpn-header fade-in">
          <div>
            <h2 class="dashboard__heading">
              VPN <span class="dashboard__heading--accent">Tunnels</span>
            </h2>
            <p class="dashboard__heading-sub">
              WireGuard (RouterOS v7+) dan OpenVPN TCP (RouterOS v6.43+)
            </p>
          </div>
          <div class="vpn-header__actions">
            <button class="btn btn-secondary" @click="refreshAll" :disabled="loading">
              Refresh
            </button>
            <button
              v-if="status.agent_reachable"
              class="btn btn-secondary"
              @click="forceSync"
              :disabled="syncing"
              title="Sinkronkan ulang peer dan route ke service VPN"
            >
              {{ syncing ? 'Menyinkronkan...' : 'Sync Server' }}
            </button>
            <button class="btn btn-primary" @click="openAddModal">
              + Tambah Peer
            </button>
          </div>
        </section>

        <!-- On-Premise / Agent Offline Banner -->
        <section v-if="!loading && !status.agent_reachable" class="vpn-banner fade-in">
          <div class="vpn-banner__body">
            <div class="vpn-banner__title">
              VPN Nonaktif (Mode On-Premise)
            </div>
            <p class="vpn-banner__text">
              Untuk VPS / Multi-POP: isi <code>VPN_PUBLIC_HOST</code> di <code>.env</code>, buka port UDP <code>{{ status.wg_port }}</code> &amp; TCP <code>{{ status.ovpn_port }}</code>, lalu jalankan:
            </p>
            <pre class="vpn-banner__cmd font-mono">docker compose -f docker-compose.onpremise.yml --profile vpn up -d --build</pre>
            <small class="vpn-banner__hint">
              Peer WireGuard baru bisa dibuat setelah service VPN aktif, supaya script MikroTik valid.
            </small>
          </div>
        </section>

        <!-- Summary Cards -->
        <section class="vpn-stats-grid stagger">
          <div class="glass-card stat-card">
            <div class="stat-card__top">
              <span class="stat-card__label">WireGuard (ROS v7+)</span>
              <span class="engine-pill" :class="status.wg_up ? 'engine-pill--up' : 'engine-pill--down'">
                <span class="dot" /> {{ status.wg_up ? 'UP (wg0)' : 'OFFLINE' }}
              </span>
            </div>
            <div class="stat-card__value font-mono">{{ status.wg_subnet }}</div>
            <div class="stat-card__meta">
              Server IP: <code>{{ status.wg_server_ip }}</code> · UDP <code>{{ status.wg_port }}</code>
            </div>
          </div>

          <div class="glass-card stat-card">
            <div class="stat-card__top">
              <span class="stat-card__label">OpenVPN TCP (ROS v6)</span>
              <span class="engine-pill" :class="status.ovpn_up ? 'engine-pill--up' : 'engine-pill--down'">
                <span class="dot" /> {{ status.ovpn_up ? 'UP (tun0)' : 'OFFLINE' }}
              </span>
            </div>
            <div class="stat-card__value font-mono">{{ status.ovpn_subnet }}</div>
            <div class="stat-card__meta">
              Server IP: <code>{{ status.ovpn_server_ip }}</code> · TCP <code>{{ status.ovpn_port }}</code>
            </div>
          </div>

          <div class="glass-card stat-card">
            <div class="stat-card__top">
              <span class="stat-card__label">Tunnel Peers</span>
              <span class="engine-pill engine-pill--info">{{ status.summary.enabled_peers }} Aktif</span>
            </div>
            <div class="stat-card__value">
              {{ status.summary.online_peers }}
              <span class="stat-card__denom">/ {{ status.summary.total_peers }} online</span>
            </div>
            <div class="stat-card__meta">
              WireGuard: {{ status.summary.wireguard_peers }} · OpenVPN: {{ status.summary.openvpn_peers }}
            </div>
          </div>

          <div class="glass-card stat-card">
            <div class="stat-card__top">
              <span class="stat-card__label">Public Endpoint</span>
              <span
                class="engine-pill"
                :class="status.public_host ? 'engine-pill--up' : 'engine-pill--warn'"
              >
                {{ status.public_host ? 'Configured' : 'Unset (.env)' }}
              </span>
            </div>
            <div class="stat-card__value font-mono stat-card__value--sm">
              {{ status.public_host || 'Belum diisi' }}
            </div>
            <div class="stat-card__meta">
              Env: <code>VPN_PUBLIC_HOST</code> (IP VPS / DNS-only)
            </div>
          </div>
        </section>

        <!-- Toast / Feedback -->
        <div v-if="notice" class="alert alert-success fade-in">{{ notice }}</div>
        <div v-if="error" class="alert alert-error fade-in">{{ error }}</div>

        <!-- Peers Table Panel -->
        <section class="stagger">
          <div class="glass-card panel">
            <div class="panel-header">
              <div class="panel-header__left">
                <h3 class="panel-title">Daftar VPN Peers (Router / POP)</h3>
                <div class="filter-tabs">
                  <button
                    class="filter-tab"
                    :class="{ 'filter-tab--active': protocolFilter === 'all' }"
                    @click="protocolFilter = 'all'"
                  >
                    Semua ({{ peers.length }})
                  </button>
                  <button
                    class="filter-tab"
                    :class="{ 'filter-tab--active': protocolFilter === 'wireguard' }"
                    @click="protocolFilter = 'wireguard'"
                  >
                    WireGuard ROS v7 ({{ wgCount }})
                  </button>
                  <button
                    class="filter-tab"
                    :class="{ 'filter-tab--active': protocolFilter === 'openvpn' }"
                    @click="protocolFilter = 'openvpn'"
                  >
                    OpenVPN ROS v6 ({{ ovpnCount }})
                  </button>
                </div>
              </div>
              <span class="poll-hint">Auto-refresh 15 detik</span>
            </div>

            <div v-if="loading" class="loading-state">Memuat data VPN tunnels...</div>

            <div v-else class="table-responsive desktop-only">
              <table class="vpn-table">
                <thead>
                  <tr>
                    <th>Nama Peer</th>
                    <th>Protokol</th>
                    <th>IP Tunnel &amp; Remote Subnet</th>
                    <th>Router Terhubung</th>
                    <th>Status &amp; Handshake</th>
                    <th>Traffic (RX / TX)</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="peer in filteredPeers" :key="peer.id" :class="{ 'row-disabled': !peer.is_enabled }">
                    <td>
                      <div class="peer-name">{{ peer.name }}</div>
                      <div v-if="peer.notes" class="peer-notes">{{ peer.notes }}</div>
                    </td>
                    <td>
                      <span
                        class="proto-badge"
                        :class="peer.protocol === 'wireguard' ? 'proto-badge--wg' : 'proto-badge--ovpn'"
                      >
                        {{ peer.protocol === 'wireguard' ? 'WireGuard · ROS v7' : 'OpenVPN · ROS v6' }}
                      </span>
                      <div class="peer-sub font-mono" v-if="peer.protocol === 'openvpn' && peer.ovpn_username">
                        user: {{ peer.ovpn_username }}
                      </div>
                      <div class="peer-sub font-mono" v-else-if="peer.wg_public_key">
                        key: {{ peer.wg_public_key.slice(0, 12) }}…
                      </div>
                    </td>
                    <td>
                      <div class="tunnel-ip font-mono">
                        {{ peer.assigned_ip }}
                        <span v-if="peer.ovpn_peer_ip" class="peer-sub"> (ptp {{ peer.ovpn_peer_ip }})</span>
                      </div>
                      <div v-if="peer.remote_subnets && peer.remote_subnets.length > 0" class="subnet-chips">
                        <span v-for="cidr in peer.remote_subnets" :key="cidr" class="subnet-chip font-mono">
                          {{ cidr }}
                        </span>
                      </div>
                      <div v-else class="peer-sub">Hanya akses router (tanpa remote LAN)</div>
                    </td>
                    <td>
                      <template v-if="peer.router">
                        <div class="linked-router">{{ peer.router.name }}</div>
                        <div class="peer-sub font-mono">{{ peer.router.host }}</div>
                      </template>
                      <span v-else class="peer-sub">Belum dikaitkan</span>
                    </td>
                    <td>
                      <span v-if="!peer.is_enabled" class="status-pill status-pill--disabled">DISABLED</span>
                      <span v-else-if="peer.live?.online" class="status-pill status-pill--online">
                        <span class="dot" /> ONLINE
                      </span>
                      <span v-else class="status-pill status-pill--offline">OFFLINE</span>
                      <div class="peer-sub font-mono" v-if="peer.live?.endpoint">
                        {{ peer.live.endpoint }}
                      </div>
                      <div class="peer-sub" v-if="peer.live?.latest_handshake">
                        {{ formatRelativeTime(peer.live.latest_handshake) }}
                      </div>
                    </td>
                    <td class="font-mono traffic-cell">
                      <div>↓ {{ formatBytes(peer.live?.rx_bytes || 0) }}</div>
                      <div>↑ {{ formatBytes(peer.live?.tx_bytes || 0) }}</div>
                    </td>
                    <td>
                      <div class="action-group">
                        <button
                          class="btn btn-sm btn-script"
                          @click="openScriptModal(peer)"
                          title="Lihat & salin script RouterOS"
                        >
                          Script
                        </button>
                        <button
                          class="btn btn-sm btn-icon"
                          @click="openEditModal(peer)"
                          title="Edit peer"
                        >
                          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                        </button>
                        <button
                          class="btn btn-sm btn-icon"
                          @click="togglePeer(peer)"
                          :title="peer.is_enabled ? 'Nonaktifkan peer' : 'Aktifkan peer'"
                        >
                          <svg v-if="peer.is_enabled" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                          <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                        </button>
                        <button
                          class="btn btn-sm btn-icon"
                          @click="rotatePeerCredentials(peer)"
                          title="Rotasi key / password"
                        >
                          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
                        </button>
                        <button
                          class="btn btn-sm btn-icon btn-danger"
                          @click="revokePeer(peer)"
                          title="Hapus peer"
                        >
                          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                      </div>
                    </td>
                  </tr>
                  <tr v-if="filteredPeers.length === 0">
                    <td colspan="7" class="text-center empty-row">
                      Belum ada peer. Klik <strong>+ Tambah Peer</strong> untuk membuat tunnel baru.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile VPN Peer Card View -->
            <div v-if="!loading" class="mobile-card-list mobile-only">
              <div v-if="filteredPeers.length === 0" class="mobile-data-card text-center empty-row">
                Belum ada VPN peer. Klik <strong>Tambah VPN Peer</strong> untuk membuat tunnel MikroTik pertama Anda.
              </div>
              <div
                v-else
                v-for="peer in filteredPeers"
                :key="'mvpn-'+peer.id"
                class="mobile-data-card"
                :class="{ 'row-disabled': !peer.is_enabled }"
              >
                <div class="mobile-data-card__header">
                  <div style="min-width: 0;">
                    <div class="mobile-data-card__title">{{ peer.name }}</div>
                    <div style="margin-top: 4px;">
                      <span
                        class="proto-badge"
                        :class="peer.protocol === 'wireguard' ? 'proto-badge--wg' : 'proto-badge--ovpn'"
                      >
                        {{ peer.protocol === 'wireguard' ? 'WireGuard · ROS v7' : 'OpenVPN · ROS v6' }}
                      </span>
                    </div>
                  </div>
                  <div style="flex-shrink: 0;">
                    <span v-if="!peer.is_enabled" class="status-pill status-pill--disabled">DISABLED</span>
                    <span v-else-if="peer.live?.online" class="status-pill status-pill--online">
                      <span class="dot" /> ONLINE
                    </span>
                    <span v-else class="status-pill status-pill--offline">OFFLINE</span>
                  </div>
                </div>

                <div v-if="peer.notes" class="peer-notes">{{ peer.notes }}</div>

                <div class="mobile-data-card__grid">
                  <div class="mobile-data-card__field">
                    <span class="mobile-data-card__label">IP Tunnel</span>
                    <span class="mobile-data-card__value font-mono">{{ peer.assigned_ip }}</span>
                  </div>
                  <div class="mobile-data-card__field">
                    <span class="mobile-data-card__label">Router</span>
                    <span class="mobile-data-card__value">{{ peer.router?.name || 'Belum dikaitkan' }}</span>
                  </div>
                  <div class="mobile-data-card__field">
                    <span class="mobile-data-card__label">Traffic</span>
                    <span class="mobile-data-card__value font-mono">
                      ↓ {{ formatBytes(peer.live?.rx_bytes || 0) }} · ↑ {{ formatBytes(peer.live?.tx_bytes || 0) }}
                    </span>
                  </div>
                  <div class="mobile-data-card__field">
                    <span class="mobile-data-card__label">Handshake</span>
                    <span class="mobile-data-card__value">
                      {{ peer.live?.latest_handshake ? formatRelativeTime(peer.live.latest_handshake) : '-' }}
                    </span>
                  </div>
                </div>

                <div v-if="peer.remote_subnets && peer.remote_subnets.length > 0" class="subnet-chips">
                  <span v-for="cidr in peer.remote_subnets" :key="'mc-'+cidr" class="subnet-chip font-mono">{{ cidr }}</span>
                </div>

                <div class="mobile-data-card__actions">
                  <button class="btn btn-sm btn-script" @click="openScriptModal(peer)">
                    Script
                  </button>
                  <button class="btn btn-sm btn-secondary" @click="openEditModal(peer)">
                    Edit
                  </button>
                  <button class="btn btn-sm btn-secondary btn-icon" style="flex: 0 0 46px;" @click="togglePeer(peer)" :aria-label="peer.is_enabled ? 'Nonaktifkan' : 'Aktifkan'">
                    <svg v-if="peer.is_enabled" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                    <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                  </button>
                  <button class="btn btn-sm btn-secondary btn-icon" style="flex: 0 0 46px;" @click="rotatePeerCredentials(peer)" aria-label="Rotasi kunci">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
                  </button>
                  <button class="btn btn-sm btn-danger btn-icon" style="flex: 0 0 46px;" @click="revokePeer(peer)" aria-label="Hapus peer">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
    </div>

    <!-- Modal Add / Edit Peer -->
    <div v-if="showFormModal" class="modal-overlay" @click.self="closeFormModal">
      <div class="glass-card modal-content fade-in">
        <h3 class="modal-title">
          {{ isEditing ? `Edit Peer: ${form.name}` : 'Tambah VPN Peer' }}
        </h3>

        <form @submit.prevent="submitPeerForm" class="vpn-form">
          <!-- Protocol Selector -->
          <div class="form-group">
            <label>Protokol &amp; Versi RouterOS</label>
            <div class="proto-selector">
              <label
                class="proto-option"
                :class="{
                  'proto-option--active': form.protocol === 'wireguard',
                  'proto-option--disabled': isEditing
                }"
              >
                <input
                  type="radio"
                  value="wireguard"
                  v-model="form.protocol"
                  :disabled="isEditing"
                />
                <div>
                  <div class="proto-option__title">WireGuard (RouterOS v7+)</div>
                  <div class="proto-option__desc">
                    Pool: <code>{{ status.wg_subnet }}</code> · UDP {{ status.wg_port }}
                  </div>
                </div>
              </label>

              <label
                class="proto-option"
                :class="{
                  'proto-option--active': form.protocol === 'openvpn',
                  'proto-option--disabled': isEditing
                }"
              >
                <input
                  type="radio"
                  value="openvpn"
                  v-model="form.protocol"
                  :disabled="isEditing"
                />
                <div>
                  <div class="proto-option__title">OpenVPN TCP (RouterOS v6.43+)</div>
                  <div class="proto-option__desc">
                    Pool: <code>{{ status.ovpn_subnet }}</code> · TCP {{ status.ovpn_port }}
                  </div>
                </div>
              </label>
            </div>
          </div>

          <div class="form-grid">
            <div class="form-group">
              <label>Nama Peer / POP</label>
              <input
                type="text"
                v-model="form.name"
                class="form-input"
                required
                maxlength="100"
                placeholder="misal: POP-Pusat CCR2116"
              />
            </div>

            <div class="form-group">
              <label>MTU Tunnel</label>
              <input
                type="number"
                v-model.number="form.mtu"
                class="form-input"
                min="1280"
                max="1500"
                required
              />
            </div>
          </div>

          <div v-if="form.protocol === 'wireguard'" class="form-group">
            <label>Listen Port WireGuard di MikroTik</label>
            <input
              type="number"
              v-model.number="form.wg_listen_port"
              class="form-input"
              min="1"
              max="65535"
              required
            />
            <small class="form-help">
              Port interface WireGuard di MikroTik ini, bukan port server Netsight.
              Bila MikroTik sudah punya WireGuard lain, pilih port berbeda.
            </small>
          </div>

          <div class="form-group">
            <label>Kaitkan ke Router Netsight (Opsional)</label>
            <select v-model="form.router_id" class="form-input">
              <option :value="null">-- Tidak dikaitkan dulu --</option>
              <option v-for="r in routers" :key="r.id" :value="r.id">
                {{ r.name }} ({{ r.host }})
              </option>
            </select>
            <label v-if="form.router_id" class="checkbox-row">
              <input type="checkbox" v-model="form.auto_apply_router_host" />
              <span>Set otomatis kolom <strong>IP / Host</strong> router tersebut ke IP Tunnel VPN ini</span>
            </label>
          </div>

          <div class="form-group">
            <label>Remote Subnets (Opsional, 1 CIDR per baris)</label>
            <textarea
              v-model="form.remote_subnets_text"
              class="form-input font-mono"
              rows="3"
              placeholder="192.168.100.0/24&#10;10.200.0.0/16"
            />
            <small class="form-help">
              Subnet OLT/ONT di belakang router ini. Subnet yang bentrok otomatis ditolak.
            </small>
          </div>

          <div class="form-group">
            <label>Catatan (Opsional)</label>
            <input
              type="text"
              v-model="form.notes"
              class="form-input"
              maxlength="1000"
              placeholder="misal: Link utama POP Selatan"
            />
          </div>

          <div v-if="formError" class="alert alert-error">{{ formError }}</div>

          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="closeFormModal">Batal</button>
            <button type="submit" class="btn btn-primary" :disabled="submitting">
              {{ submitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Buat Peer & Generate Script') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Copy RouterOS Script -->
    <div v-if="showScriptModal && scriptPeer" class="modal-overlay" @click.self="closeScriptModal">
      <div class="glass-card modal-content modal-content--wide fade-in">
        <div class="script-modal-header">
          <div>
            <h3 class="modal-title" style="margin-bottom: 4px;">
              Script MikroTik: {{ scriptPeer.name }}
            </h3>
            <div class="script-modal-meta">
              <span
                class="proto-badge"
                :class="scriptPeer.protocol === 'wireguard' ? 'proto-badge--wg' : 'proto-badge--ovpn'"
              >
                {{ scriptData?.target_ros || (scriptPeer.protocol === 'wireguard' ? 'RouterOS v7+' : 'RouterOS v6.43+') }}
              </span>
              <span class="font-mono">IP Tunnel: <strong>{{ scriptPeer.assigned_ip }}</strong></span>
              <span v-if="scriptData?.listen_port" class="font-mono">Listen Port: <strong>{{ scriptData.listen_port }}</strong></span>
            </div>
          </div>
          <button class="btn btn-secondary btn-sm" @click="closeScriptModal">Tutup</button>
        </div>

        <!-- Public Host Override -->
        <div class="endpoint-override">
          <label>Public Endpoint VPS (<code>VPN_PUBLIC_HOST</code>)</label>
          <div class="endpoint-override__row">
            <input
              type="text"
              v-model="scriptPublicHost"
              class="form-input font-mono"
              placeholder="IP Publik VPS atau domain (misal: 103.x.x.x)"
            />
            <button class="btn btn-secondary" @click="reloadScriptWithHost" :disabled="loadingScript">
              {{ loadingScript ? '...' : 'Update Script' }}
            </button>
          </div>
        </div>

        <!-- Warnings -->
        <div v-if="scriptData?.warnings && scriptData.warnings.length > 0" class="script-warnings">
          <div v-for="(w, idx) in scriptData.warnings" :key="idx" class="alert alert-warning">
            {{ w }}
          </div>
        </div>

        <div v-if="loadingScript" class="loading-state">Memuat script RouterOS...</div>
        <div v-else-if="scriptError" class="alert alert-error">{{ scriptError }}</div>
        <template v-else-if="scriptData">
          <div class="script-box">
            <div class="script-box__header">
              <span>Paste ke Winbox &rarr; New Terminal</span>
              <button class="btn btn-primary btn-sm" @click="copyScript" :disabled="!canCopyScript">
                {{ scriptCopied ? 'Tersalin' : 'Copy Script' }}
              </button>
            </div>
            <pre class="script-code font-mono">{{ scriptData.script }}</pre>
          </div>

          <div class="instructions-box">
            <div class="instructions-box__title">Langkah singkat:</div>
            <ol class="instructions-list">
              <li v-for="(step, idx) in scriptData.instructions" :key="idx">{{ step }}</li>
            </ol>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import SidebarNav from '../components/SidebarNav.vue'
import TopBar from '../components/TopBar.vue'
import api from '../utils/api'
import { useAndroidBack } from '../composables/useAndroidBack'

interface VpnPeerItem {
  id: number
  router_id: number | null
  name: string
  protocol: 'wireguard' | 'openvpn'
  assigned_ip: string
  ovpn_peer_ip: string | null
  remote_subnets: string[] | null
  wg_public_key: string | null
  wg_listen_port?: number | null
  ovpn_username: string | null
  mtu: number
  is_enabled: boolean
  notes: string | null
  router?: { id: number; name: string; host: string; status: string } | null
  live?: {
    online: boolean
    endpoint: string | null
    latest_handshake: string | null
    rx_bytes: number
    tx_bytes: number
  }
}

interface RouterOption {
  id: number
  name: string
  host: string
}

interface ScriptPayload {
  protocol: string
  target_ros: string
  public_host: string
  script: string
  instructions: string[]
  warnings: string[]
  valid?: boolean
  critical_warnings?: string[]
  listen_port?: number
}

const sidebarOpen = ref(false)
const loading = ref(true)
const syncing = ref(false)
const error = ref('')
const notice = ref('')

const protocolFilter = ref<'all' | 'wireguard' | 'openvpn'>('all')
const peers = ref<VpnPeerItem[]>([])
const routers = ref<RouterOption[]>([])

const status = reactive({
  enabled: false,
  agent_reachable: false,
  wg_up: false,
  ovpn_up: false,
  public_host: '',
  wg_subnet: '10.10.70.0/24',
  wg_server_ip: '10.10.70.1',
  wg_port: 51820,
  ovpn_subnet: '10.10.60.0/24',
  ovpn_server_ip: '10.10.60.1',
  ovpn_port: 1194,
  default_mtu: 1420,
  summary: {
    total_peers: 0,
    enabled_peers: 0,
    online_peers: 0,
    wireguard_peers: 0,
    openvpn_peers: 0,
  },
})

// Form modal state
const showFormModal = ref(false)
const isEditing = ref(false)
const submitting = ref(false)
const formError = ref('')
let editingPeerId: number | null = null

const form = reactive({
  name: '',
  protocol: 'wireguard' as 'wireguard' | 'openvpn',
  router_id: null as number | null,
  auto_apply_router_host: false,
  remote_subnets_text: '',
  mtu: 1420,
  wg_listen_port: 13231,
  notes: '',
})

// Script modal state
const showScriptModal = ref(false)
const scriptPeer = ref<VpnPeerItem | null>(null)
const scriptData = ref<ScriptPayload | null>(null)
const scriptPublicHost = ref('')
const loadingScript = ref(false)
const scriptCopied = ref(false)
const scriptError = ref('')
const canCopyScript = computed(() =>
  !!scriptData.value?.script
  && scriptData.value.valid !== false
  && !(scriptData.value.critical_warnings && scriptData.value.critical_warnings.length > 0)
  && !scriptError.value
)

useAndroidBack(showFormModal, () => {
  showFormModal.value = false
})

useAndroidBack(showScriptModal, () => {
  showScriptModal.value = false
})

let pollTimer: number | null = null

const wgCount = computed(() => peers.value.filter((p) => p.protocol === 'wireguard').length)
const ovpnCount = computed(() => peers.value.filter((p) => p.protocol === 'openvpn').length)
const filteredPeers = computed(() => {
  if (protocolFilter.value === 'all') return peers.value
  return peers.value.filter((p) => p.protocol === protocolFilter.value)
})

function showNotice(msg: string) {
  notice.value = msg
  setTimeout(() => {
    if (notice.value === msg) notice.value = ''
  }, 5000)
}

async function fetchStatus() {
  const res = await api.get('/vpn/status')
  const d = res.data?.data
  if (d) {
    status.enabled = !!d.enabled
    status.agent_reachable = !!d.agent_reachable
    status.wg_up = !!d.wg_up
    status.ovpn_up = !!d.ovpn_up
    status.public_host = d.public_host || ''
    status.wg_subnet = d.wg_subnet || '10.10.70.0/24'
    status.wg_server_ip = d.wg_server_ip || '10.10.70.1'
    status.wg_port = d.wg_port || 51820
    status.ovpn_subnet = d.ovpn_subnet || '10.10.60.0/24'
    status.ovpn_server_ip = d.ovpn_server_ip || '10.10.60.1'
    status.ovpn_port = d.ovpn_port || 1194
    status.default_mtu = d.default_mtu || 1420
    if (d.summary) {
      status.summary = d.summary
    }
  }
}

async function fetchPeers() {
  const res = await api.get('/vpn/peers')
  peers.value = res.data?.data || []
}

async function fetchRouters() {
  try {
    const res = await api.get('/routers')
    routers.value = (res.data?.data || []).map((r: any) => ({
      id: r.id,
      name: r.name,
      host: r.host,
    }))
  } catch {
    routers.value = []
  }
}

async function refreshAll(silent = false) {
  if (!silent) {
    loading.value = true
    error.value = ''
  }
  try {
    await Promise.all([fetchStatus(), fetchPeers()])
  } catch (err: any) {
    if (!silent) {
      error.value = err?.response?.data?.message || err?.message || 'Gagal memuat status VPN.'
    }
  } finally {
    if (!silent) loading.value = false
  }
}

async function forceSync() {
  syncing.value = true
  error.value = ''
  try {
    const res = await api.post('/vpn/sync')
    showNotice(res.data?.message || 'Sinkronisasi VPN berhasil.')
    await refreshAll(true)
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal sinkronisasi VPN.'
  } finally {
    syncing.value = false
  }
}

function openAddModal() {
  isEditing.value = false
  editingPeerId = null
  form.name = ''
  form.protocol = 'wireguard'
  form.router_id = null
  form.auto_apply_router_host = false
  form.remote_subnets_text = ''
  form.mtu = status.default_mtu || 1420
  form.wg_listen_port = 13231
  form.notes = ''
  formError.value = ''
  showFormModal.value = true
}

function openEditModal(peer: VpnPeerItem) {
  isEditing.value = true
  editingPeerId = peer.id
  form.name = peer.name
  form.protocol = peer.protocol
  form.router_id = peer.router_id
  form.auto_apply_router_host = false
  form.remote_subnets_text = (peer.remote_subnets || []).join('\n')
  form.mtu = peer.mtu || 1420
  form.wg_listen_port = peer.wg_listen_port || 13231
  form.notes = peer.notes || ''
  formError.value = ''
  showFormModal.value = true
}

function closeFormModal() {
  showFormModal.value = false
}

function parseSubnetsInput(text: string): string[] {
  return text
    .split(/[\n,;]+/)
    .map((s) => s.trim())
    .filter((s) => s.length > 0)
}

async function submitPeerForm() {
  if (form.protocol === 'wireguard' && (!Number.isInteger(form.wg_listen_port) || form.wg_listen_port < 1 || form.wg_listen_port > 65535)) {
    formError.value = 'Listen port WireGuard harus 1 sampai 65535.'
    return
  }
  submitting.value = true
  formError.value = ''
  const remote_subnets = parseSubnetsInput(form.remote_subnets_text)

  try {
    if (isEditing.value && editingPeerId) {
      await api.put(`/vpn/peers/${editingPeerId}`, {
        name: form.name,
        router_id: form.router_id,
        auto_apply_router_host: form.auto_apply_router_host,
        remote_subnets,
        mtu: form.mtu,
        wg_listen_port: form.protocol === 'wireguard' ? form.wg_listen_port : null,
        notes: form.notes || null,
      })
      closeFormModal()
      showNotice('VPN peer berhasil diperbarui.')
      await Promise.all([refreshAll(true), fetchRouters()])
    } else {
      const res = await api.post('/vpn/peers', {
        name: form.name,
        protocol: form.protocol,
        router_id: form.router_id,
        auto_apply_router_host: form.auto_apply_router_host,
        remote_subnets,
        mtu: form.mtu,
        wg_listen_port: form.protocol === 'wireguard' ? form.wg_listen_port : null,
        notes: form.notes || null,
      })
      const createdPeer: VpnPeerItem = res.data?.data
      const createdScript: ScriptPayload | null = res.data?.script || null
      closeFormModal()
      showNotice(`VPN peer '${createdPeer.name}' berhasil dibuat (${createdPeer.assigned_ip}).`)
      await Promise.all([refreshAll(true), fetchRouters()])

      if (createdPeer && createdScript) {
        scriptPeer.value = createdPeer
        scriptData.value = createdScript
        scriptPublicHost.value = status.public_host || ''
        scriptCopied.value = false
        scriptError.value = ''
        showScriptModal.value = true
      }
    }
  } catch (err: any) {
    formError.value = err?.response?.data?.message || err?.message || 'Gagal menyimpan VPN peer.'
  } finally {
    submitting.value = false
  }
}

async function openScriptModal(peer: VpnPeerItem) {
  scriptPeer.value = peer
  scriptPublicHost.value = status.public_host || ''
  scriptData.value = null
  scriptCopied.value = false
  scriptError.value = ''
  showScriptModal.value = true
  await loadPeerScript(peer.id, scriptPublicHost.value)
}

async function loadPeerScript(peerId: number, publicHost: string) {
  loadingScript.value = true
  scriptError.value = ''
  try {
    const params = publicHost.trim() ? { public_host: publicHost.trim() } : {}
    const res = await api.get(`/vpn/peers/${peerId}/script`, { params })
    scriptData.value = res.data?.data || null
    if (!scriptData.value?.script) {
      scriptError.value = 'Script tidak tersedia.'
    }
  } catch (err: any) {
    scriptData.value = null
    scriptError.value = err?.response?.data?.message || 'Gagal memuat script RouterOS.'
  } finally {
    loadingScript.value = false
  }
}

async function reloadScriptWithHost() {
  if (!scriptPeer.value) return
  await loadPeerScript(scriptPeer.value.id, scriptPublicHost.value)
}

function closeScriptModal() {
  showScriptModal.value = false
}

async function copyScript() {
  if (!canCopyScript.value || !scriptData.value?.script) return
  await navigator.clipboard.writeText(scriptData.value.script)
  scriptCopied.value = true
  setTimeout(() => {
    scriptCopied.value = false
  }, 2500)
}

async function togglePeer(peer: VpnPeerItem) {
  const nextState = !peer.is_enabled
  const actionLabel = nextState ? 'mengaktifkan kembali' : 'menonaktifkan'
  if (!confirm(`Yakin ingin ${actionLabel} VPN peer "${peer.name}"?`)) return
  try {
    await api.put(`/vpn/peers/${peer.id}`, { is_enabled: nextState })
    showNotice(`Peer "${peer.name}" berhasil ${nextState ? 'diaktifkan' : 'dinonaktifkan'}.`)
    await refreshAll(true)
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal mengubah status peer.'
  }
}

async function rotatePeerCredentials(peer: VpnPeerItem) {
  const credName = peer.protocol === 'wireguard' ? 'Private Key, Public Key, dan Preshared Key WireGuard' : 'Password OpenVPN'
  if (!confirm(`Rotasi ${credName} untuk "${peer.name}"?\n\nTunnel lama akan langsung terputus sampai Anda paste script baru ke MikroTik.`)) {
    return
  }
  try {
    const res = await api.post(`/vpn/peers/${peer.id}/rotate-credentials`)
    showNotice(res.data?.message || 'Kredensial berhasil dirotasi.')
    await refreshAll(true)

    if (res.data?.script) {
      scriptPeer.value = res.data?.data || peer
      scriptData.value = res.data.script
      scriptPublicHost.value = status.public_host || ''
      scriptCopied.value = false
      scriptError.value = ''
      showScriptModal.value = true
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal merotasi kredensial.'
  }
}

async function revokePeer(peer: VpnPeerItem) {
  if (!confirm(`Cabut & hapus permanen VPN peer "${peer.name}" (${peer.assigned_ip})?\n\nKoneksi tunnel dari router ini akan langsung diputus dan tidak dapat dikembalikan.`)) {
    return
  }
  try {
    await api.delete(`/vpn/peers/${peer.id}`)
    showNotice(`VPN peer "${peer.name}" berhasil dicabut.`)
    await refreshAll(true)
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal menghapus VPN peer.'
  }
}

function formatBytes(bytes: number): string {
  if (!bytes || bytes <= 0) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
  const val = bytes / Math.pow(1024, i)
  return `${val >= 100 ? val.toFixed(0) : val.toFixed(1)} ${units[i]}`
}

function formatRelativeTime(iso: string): string {
  const ts = new Date(iso).getTime()
  if (isNaN(ts)) return iso
  const diffSec = Math.max(0, Math.floor((Date.now() - ts) / 1000))
  if (diffSec < 60) return `${diffSec} dtk lalu`
  if (diffSec < 3600) return `${Math.floor(diffSec / 60)} mnt lalu`
  if (diffSec < 86400) return `${Math.floor(diffSec / 3600)} jam lalu`
  return `${Math.floor(diffSec / 86400)} hari lalu`
}

onMounted(async () => {
  await Promise.all([refreshAll(false), fetchRouters()])
  pollTimer = window.setInterval(() => {
    if (!showFormModal.value && !showScriptModal.value) {
      refreshAll(true)
    }
  }, 15000)
})

onUnmounted(() => {
  if (pollTimer !== null) {
    clearInterval(pollTimer)
  }
})
</script>

<style scoped>
.vpn-page {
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
.vpn-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 24px;
}
.vpn-header__actions {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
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

/* On-Premise Banner */
.vpn-banner {
  display: flex;
  gap: 16px;
  padding: 18px 20px;
  margin-bottom: 22px;
  border-radius: var(--radius-md);
  background: rgba(59, 130, 246, 0.08);
  border: 1px solid rgba(59, 130, 246, 0.28);
}
.vpn-banner__icon {
  font-size: 1.5rem;
  line-height: 1;
}
.vpn-banner__title {
  font-weight: 700;
  font-size: 0.92rem;
  color: var(--text-primary);
  margin-bottom: 6px;
}
.vpn-banner__text {
  font-size: 0.82rem;
  color: var(--text-secondary);
  margin-bottom: 10px;
  line-height: 1.5;
}
.vpn-banner__cmd {
  background: var(--surface-0);
  color: #38bdf8;
  padding: 8px 12px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--border);
  font-size: 0.78rem;
  overflow-x: auto;
  margin-bottom: 6px;
}
.vpn-banner__hint {
  font-size: 0.75rem;
  color: var(--text-muted);
}

/* KPI Grid */
.vpn-stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}
.stat-card {
  padding: 18px 20px;
}
.stat-card__top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 10px;
}
.stat-card__label {
  font-size: 0.76rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--text-muted);
}
.stat-card__value {
  font-size: 1.25rem;
  font-weight: 700;
  color: var(--text-primary);
  margin-bottom: 6px;
}
.stat-card__value--sm {
  font-size: 1.05rem;
  word-break: break-all;
}
.stat-card__denom {
  font-size: 0.82rem;
  font-weight: 500;
  color: var(--text-muted);
}
.stat-card__meta {
  font-size: 0.76rem;
  color: var(--text-secondary);
}

/* Engine / Status Pills */
.engine-pill,
.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.03em;
}
.engine-pill--up,
.status-pill--online {
  background: rgba(16, 185, 129, 0.16);
  color: #10b981;
}
.engine-pill--down,
.status-pill--offline {
  background: rgba(148, 163, 184, 0.16);
  color: var(--text-muted);
}
.engine-pill--warn {
  background: rgba(245, 158, 11, 0.16);
  color: #f59e0b;
}
.engine-pill--info {
  background: rgba(6, 182, 212, 0.16);
  color: #06b6d4;
}
.status-pill--disabled {
  background: rgba(239, 68, 68, 0.16);
  color: #ef4444;
}
.dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: currentColor;
}

/* Panel & Table */
.panel {
  padding: 22px 24px;
}
.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 18px;
}
.panel-header__left {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 16px;
}
.panel-title {
  font-size: 1.05rem;
  font-weight: 600;
}
.poll-hint {
  font-size: 0.72rem;
  color: var(--text-muted);
}

.filter-tabs {
  display: inline-flex;
  background: rgba(0, 0, 0, 0.2);
  border: 1px solid var(--glass-border);
  border-radius: var(--radius-sm);
  padding: 3px;
  gap: 4px;
}
.filter-tab {
  padding: 5px 10px;
  font-size: 0.76rem;
  font-weight: 600;
  color: var(--text-muted);
  background: transparent;
  border: none;
  border-radius: 4px;
  cursor: pointer;
}
.filter-tab--active {
  background: var(--accent-cyan);
  color: #fff;
}

.table-responsive {
  overflow-x: auto;
}
.vpn-table {
  width: 100%;
  border-collapse: collapse;
}
.vpn-table th,
.vpn-table td {
  padding: 12px 14px;
  text-align: left;
  border-bottom: 1px solid var(--glass-border);
  vertical-align: top;
}
.vpn-table th {
  color: var(--text-muted);
  font-weight: 600;
  font-size: 0.76rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.vpn-table td {
  font-size: 0.86rem;
}
.row-disabled {
  opacity: 0.6;
}
.peer-name {
  font-weight: 600;
  color: var(--text-primary);
}
.peer-notes,
.peer-sub {
  font-size: 0.74rem;
  color: var(--text-muted);
  margin-top: 3px;
}
.tunnel-ip {
  font-weight: 600;
  color: var(--text-primary);
}
.linked-router {
  font-weight: 500;
  color: var(--text-primary);
}
.traffic-cell {
  font-size: 0.78rem;
  color: var(--text-secondary);
  white-space: nowrap;
}

.proto-badge {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 4px;
  font-size: 0.72rem;
  font-weight: 700;
}
.proto-badge--wg {
  background: rgba(6, 182, 212, 0.16);
  color: #22d3ee;
}
.proto-badge--ovpn {
  background: rgba(245, 158, 11, 0.16);
  color: #fbbf24;
}

.subnet-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  margin-top: 6px;
}
.subnet-chip {
  font-size: 0.7rem;
  padding: 2px 7px;
  border-radius: 4px;
  background: rgba(99, 102, 241, 0.15);
  color: #a5b4fc;
  border: 1px solid rgba(99, 102, 241, 0.25);
}

.action-group {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
}
.empty-row {
  padding: 32px !important;
  color: var(--text-muted);
}

/* Buttons */
.btn {
  padding: 8px 14px;
  border-radius: var(--radius-sm);
  font-weight: 500;
  font-size: 0.84rem;
  cursor: pointer;
  border: none;
  transition: all 0.2s;
  white-space: nowrap;
}
.btn-primary {
  background: var(--accent-cyan);
  color: #fff;
}
.btn-primary:hover {
  opacity: 0.92;
}
.btn-secondary {
  background: rgba(255, 255, 255, 0.08);
  color: var(--text-primary);
  border: 1px solid var(--glass-border);
}
.btn-secondary:hover {
  background: rgba(255, 255, 255, 0.14);
}
.btn-script {
  background: rgba(16, 185, 129, 0.16);
  color: #34d399;
  border: 1px solid rgba(16, 185, 129, 0.3);
}
.btn-script:hover {
  background: rgba(16, 185, 129, 0.28);
}
.btn-sm {
  padding: 5px 9px;
  font-size: 0.76rem;
}
.btn-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: 1px solid var(--glass-border);
  color: var(--text-primary);
}
.btn-icon:hover {
  background: rgba(255, 255, 255, 0.06);
}
.btn-danger {
  color: #ef4444 !important;
}
.btn-danger:hover {
  background: rgba(239, 68, 68, 0.18);
}

/* Alerts */
.alert {
  padding: 10px 14px;
  border-radius: var(--radius-sm);
  margin-bottom: 16px;
  font-size: 0.84rem;
}
.alert-success {
  background: rgba(16, 185, 129, 0.14);
  border: 1px solid rgba(16, 185, 129, 0.3);
  color: #34d399;
}
.alert-error {
  background: rgba(239, 68, 68, 0.14);
  border: 1px solid rgba(239, 68, 68, 0.3);
  color: #f87171;
}
.alert-warning {
  background: rgba(245, 158, 11, 0.14);
  border: 1px solid rgba(245, 158, 11, 0.3);
  color: #fbbf24;
}

/* Modal */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.65);
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}
.modal-content {
  width: 100%;
  max-width: 640px;
  padding: 24px;
  max-height: 92vh;
  overflow-y: auto;
}
.modal-content--wide {
  max-width: 780px;
}
.modal-title {
  font-size: 1.15rem;
  font-weight: 700;
  margin-bottom: 18px;
}

.vpn-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.form-grid {
  display: grid;
  grid-template-columns: 2fr 1fr;
  gap: 14px;
}
.form-group label {
  display: block;
  font-size: 0.82rem;
  color: var(--text-secondary);
  margin-bottom: 6px;
  font-weight: 500;
}
.form-input {
  width: 100%;
  background: rgba(0, 0, 0, 0.25);
  border: 1px solid var(--glass-border);
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  color: var(--text-primary);
  font-family: inherit;
  font-size: 0.88rem;
}
.form-input:focus {
  outline: none;
  border-color: var(--accent-cyan);
}
.form-help {
  display: block;
  font-size: 0.74rem;
  color: var(--text-muted);
  margin-top: 5px;
  line-height: 1.45;
}
.checkbox-row {
  display: flex !important;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  font-size: 0.8rem !important;
  color: var(--text-primary) !important;
  cursor: pointer;
}

/* Protocol radio cards */
.proto-selector {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.proto-option {
  display: flex !important;
  gap: 10px;
  align-items: flex-start;
  padding: 12px;
  border-radius: var(--radius-sm);
  border: 1px solid var(--glass-border);
  background: rgba(0, 0, 0, 0.2);
  cursor: pointer;
  margin-bottom: 0 !important;
}
.proto-option--active {
  border-color: var(--accent-cyan);
  background: rgba(6, 182, 212, 0.09);
}
.proto-option--disabled {
  opacity: 0.65;
  cursor: not-allowed;
}
.proto-option__title {
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--text-primary);
  margin-bottom: 3px;
}
.proto-option__desc {
  font-size: 0.73rem;
  color: var(--text-muted);
  line-height: 1.4;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 8px;
}

/* Script Modal */
.script-modal-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 16px;
}
.script-modal-meta {
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: 0.8rem;
  color: var(--text-secondary);
}
.endpoint-override {
  margin-bottom: 14px;
}
.endpoint-override label {
  display: block;
  font-size: 0.78rem;
  color: var(--text-secondary);
  margin-bottom: 6px;
}
.endpoint-override__row {
  display: flex;
  gap: 8px;
}
.script-box {
  background: var(--surface-0);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  overflow: hidden;
  margin-bottom: 16px;
}
.script-box__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 14px;
  background: var(--surface-2);
  border-bottom: 1px solid var(--border);
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--accent-cyan);
}
.script-code {
  padding: 14px;
  margin: 0;
  color: #4ade80;
  font-size: 0.76rem;
  line-height: 1.55;
  white-space: pre-wrap;
  word-break: break-all;
  max-height: 320px;
  overflow-y: auto;
}
.instructions-box {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid var(--glass-border);
  border-radius: var(--radius-sm);
  padding: 14px 16px;
}
.instructions-box__title {
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--text-primary);
  margin-bottom: 8px;
}
.instructions-list {
  margin: 0;
  padding-left: 18px;
  font-size: 0.8rem;
  color: var(--text-secondary);
  line-height: 1.6;
}
.loading-state {
  padding: 28px;
  text-align: center;
  color: var(--text-muted);
}

@media (max-width: 768px) {
  .vpn-page {
    min-height: 100dvh;
  }
  .dashboard__content {
    padding: 14px 12px;
  }
  .vpn-header {
    flex-direction: column;
    align-items: stretch;
    gap: 12px;
  }
  .dashboard__heading {
    font-size: 1.3rem;
  }
  .vpn-header__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    width: 100%;
  }
  .vpn-header__actions .btn {
    flex: 1 1 auto;
    min-height: 44px;
    justify-content: center;
  }
  .vpn-banner {
    flex-direction: column;
    padding: 14px;
  }
  .vpn-stats-grid {
    grid-template-columns: 1fr;
    gap: 10px;
  }
  .panel {
    padding: 14px 12px;
  }
  .panel-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  .filter-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    width: 100%;
    gap: 4px;
  }
  .filter-tab {
    min-width: 0;
    min-height: 44px;
    padding: 8px 6px;
    line-height: 1.25;
    white-space: normal;
  }
  .proto-selector,
  .form-grid {
    grid-template-columns: 1fr;
  }
  .modal-overlay {
    padding: 0;
    align-items: flex-end;
    background: rgba(0, 0, 0, 0.78);
  }
  .modal-content,
  .modal-content--wide {
    max-width: 100%;
    max-height: 92dvh;
    background: var(--surface-1);
    border-radius: 18px 18px 0 0;
    padding: 18px 16px calc(20px + var(--safe-bottom));
    overscroll-behavior: contain;
  }
  .modal-actions {
    flex-direction: column-reverse;
    gap: 8px;
  }
  .modal-actions .btn {
    width: 100%;
    min-height: 46px;
    justify-content: center;
  }
}
</style>
