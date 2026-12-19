<template>
  <div class="network-list-view glass-card panel fade-in">
    <div class="panel-content table-responsive custom-scrollbar desktop-only">
      <table class="table">
        <thead>
          <tr>
            <th style="width: 5%;">TIPE</th>
            <th style="width: 25%;">NAMA / KODE</th>
            <th style="width: 20%;">UPLINK PARENT</th>
            <th style="width: 15%;">STATUS LIVE</th>
            <th style="width: 15%;">PORT TERPAKAI</th>
            <th style="width: 20%; text-align: right;">AKSI</th>
          </tr>
        </thead>
        <tbody v-if="store.loading && store.nodes.length === 0">
          <tr>
            <td colspan="6" class="text-center py-8">
              <svg class="spinning text-muted mx-auto" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
              <p class="text-muted mt-2">Memuat data...</p>
            </td>
          </tr>
        </tbody>
        <tbody v-else-if="store.nodes.length === 0">
          <tr>
            <td colspan="6">
              <EmptyState title="Tidak ada node ditemukan" message="Coba ubah filter pencarian." />
            </td>
          </tr>
        </tbody>
        <tbody v-else>
          <tr v-for="node in store.nodes" :key="node.id">
            <!-- TYPE ICON -->
            <td>
              <div class="type-icon" :class="`icon-${node.type}`" :title="node.type.toUpperCase()">
                <svg v-if="node.type === 'server'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
                <svg v-if="node.type === 'olt'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg>
                <svg v-if="node.type === 'odc'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="12" y1="3" x2="12" y2="21"/><line x1="3" y1="12" x2="21" y2="12"/></svg>
                <svg v-if="node.type === 'odp'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                <svg v-if="node.type === 'ont'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>
              </div>
            </td>
            
            <!-- NAME & CODE -->
            <td>
              <div class="fw-bold">{{ node.name }}</div>
              <div class="text-xs text-muted">{{ node.code || '-' }}</div>
            </td>
            
            <!-- UPLINK -->
            <td>
              <div v-if="node.parent" class="flex items-center gap-2">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-muted"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
                <div>
                  <span class="text-sm block">{{ node.parent.name }}</span>
                  <span class="text-xs text-muted" v-if="node.port_on_parent">Port {{ node.port_on_parent }}</span>
                </div>
              </div>
              <span v-else class="text-muted text-xs italic">Root (Tidak ada)</span>
            </td>

            <!-- STATUS LIVE -->
            <td>
              <span class="badge" :class="`badge--${node.status_live}`">
                {{ node.status_live?.toUpperCase() }}
              </span>
            </td>

            <!-- PORT CAPACITY -->
            <td>
              <div v-if="['odc', 'odp'].includes(node.type)">
                <div class="flex justify-between text-xs mb-1">
                  <span>{{ node.used_ports }}/{{ node.total_ports }}</span>
                  <span>{{ Math.round((node.used_ports / node.total_ports) * 100) }}%</span>
                </div>
                <div class="progress-bar-bg" style="height: 4px; background: var(--bg-tertiary); border-radius: 2px;">
                  <div class="progress-bar-fill" :style="{ width: `${(node.used_ports / node.total_ports) * 100}%`, height: '100%', background: 'var(--accent-cyan)' }"></div>
                </div>
              </div>
              <span v-else class="text-muted text-xs">-</span>
            </td>

            <!-- ACTIONS -->
            <td class="text-right">
              <div class="flex items-center justify-end gap-2">
                <button class="btn-icon" @click="viewOnMap(node.id)" title="Lihat di Peta">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                </button>
                <button class="btn-icon" @click="$emit('edit', node)" title="Edit">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                </button>
                <button class="btn-icon text-red" @click="deleteNode(node.id)" title="Hapus">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Card View -->
    <div class="mobile-list-scroll custom-scrollbar mobile-only">
      <div v-if="store.loading && store.nodes.length === 0" class="text-center py-8">
        <svg class="spinning text-muted mx-auto" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
        <p class="text-muted mt-2">Memuat data...</p>
      </div>
      <div v-else-if="store.nodes.length === 0" class="py-8">
        <EmptyState title="Tidak ada node ditemukan" message="Coba ubah filter pencarian." />
      </div>
      <div v-else class="mobile-card-list">
        <div v-for="node in store.nodes" :key="'mn-'+node.id" class="mobile-data-card">
          <div class="mobile-data-card__header">
            <div class="flex items-center gap-2" style="min-width: 0;">
              <div class="type-icon" :class="`icon-${node.type}`" style="flex-shrink: 0;">
                <svg v-if="node.type === 'server'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/></svg>
                <svg v-else-if="node.type === 'olt'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><path d="M9 22v-4h6v4"/></svg>
                <svg v-else-if="node.type === 'odc'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="12" y1="3" x2="12" y2="21"/><line x1="3" y1="12" x2="21" y2="12"/></svg>
                <svg v-else-if="node.type === 'odp'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12.55a11 11 0 0 1 14.08 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>
              </div>
              <div style="min-width: 0;">
                <div class="mobile-data-card__title">{{ node.name }}</div>
                <div class="mobile-data-card__sub">{{ node.code || node.type.toUpperCase() }}</div>
              </div>
            </div>
            <span class="badge" :class="`badge--${node.status_live}`">{{ node.status_live?.toUpperCase() }}</span>
          </div>

          <div class="mobile-data-card__grid">
            <div class="mobile-data-card__field">
              <span class="mobile-data-card__label">Uplink Parent</span>
              <span class="mobile-data-card__value">
                <template v-if="node.parent">
                  {{ node.parent.name }}<span v-if="node.port_on_parent" class="text-muted"> (P{{ node.port_on_parent }})</span>
                </template>
                <span v-else class="text-muted italic">Root</span>
              </span>
            </div>
            <div class="mobile-data-card__field">
              <span class="mobile-data-card__label">Port Terpakai</span>
              <span class="mobile-data-card__value">
                <template v-if="['odc', 'odp'].includes(node.type)">
                  {{ node.used_ports }}/{{ node.total_ports }} ({{ Math.round((node.used_ports / node.total_ports) * 100) }}%)
                </template>
                <span v-else class="text-muted">-</span>
              </span>
            </div>
          </div>

          <div class="mobile-data-card__actions">
            <button class="mobile-map-btn mobile-map-btn--primary" @click="viewOnMap(node.id)">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              Peta
            </button>
            <button class="mobile-map-btn" @click="$emit('edit', node)">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
              Edit
            </button>
            <button class="mobile-map-btn mobile-map-btn--danger" style="flex: 0 0 46px;" @click="deleteNode(node.id)" aria-label="Hapus node">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { useNetworkMapStore } from '../../stores/networkMapStore'
import EmptyState from '../EmptyState.vue'

const store = useNetworkMapStore()

onMounted(() => {
  store.fetchNodes()
})

const viewOnMap = (id: number) => {
  store.selectNode(id)
  store.setTab('map')
}

const deleteNode = async (id: number) => {
  if (confirm('Hapus node ini secara permanen?')) {
    try {
      await store.deleteNode(id)
      store.fetchNodes() // Refresh list
    } catch (e: any) {
      alert(e.message)
    }
  }
}

defineEmits(['edit'])
</script>

<style scoped>
.network-list-view {
  display: flex;
  flex-direction: column;
  height: calc(100vh - 200px); /* Fill remaining space */
  background: var(--surface-1);
  border-radius: 8px;
  overflow: hidden;
  border: 1px solid var(--border);
}

.table-responsive {
  flex: 1;
  overflow: auto;
}

.table {
  width: 100%;
  border-collapse: collapse;
}

.table th {
  text-align: left;
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  color: var(--text-2);
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  background: var(--surface-2);
  position: sticky;
  top: 0;
  z-index: 10;
}

.table td {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  color: var(--text-1);
  vertical-align: middle;
}

.table tr:last-child td {
  border-bottom: none;
}

.table tr:hover td {
  background: var(--surface-2);
}

.type-icon {
  width: 28px;
  height: 28px;
  border-radius: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--surface-2);
}

.icon-server { color: #3b82f6; }
.icon-olt { color: #06b6d4; }
.icon-odc { color: #8b5cf6; }
.icon-odp { color: #f59e0b; }
.icon-ont { color: #10b981; }

.btn-icon {
  background: transparent;
  border: none;
  width: 28px;
  height: 28px;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--text-3);
  cursor: pointer;
  transition: all 0.2s;
}

.btn-icon:hover {
  background: var(--surface-2);
  color: var(--text-1);
}

.btn-icon.text-red:hover {
  color: #ef4444;
  background: rgba(239, 68, 68, 0.1);
}

/* Typography Helpers */
.text-center { text-align: center; }
.text-right { text-align: right; }
.py-8 { padding-top: 2rem; padding-bottom: 2rem; }
.text-muted { color: var(--text-3); }
.fw-bold { font-weight: 600; }
.text-xs { font-size: 11px; }
.text-sm { font-size: 13px; }
.italic { font-style: italic; }
.block { display: block; }
.mx-auto { margin-left: auto; margin-right: auto; }
.mb-1 { margin-bottom: 4px; }
.mt-2 { margin-top: 8px; }
.flex { display: flex; }
.items-center { align-items: center; }
.justify-between { justify-content: space-between; }
.justify-end { justify-content: flex-end; }
.gap-2 { gap: 8px; }

/* Badge mapping */
.badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 9999px;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
}
.badge--online, .badge--healthy, .badge--active { background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); }
.badge--offline, .badge--critical { background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); }
.badge--warning { background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); }

@media (max-width: 768px) {
  .network-list-view {
    height: 100%;
    background: transparent;
    border: none;
  }

  .mobile-list-scroll {
    flex: 1;
    overflow-y: auto;
    padding: 4px 2px 12px;
  }

  .mobile-map-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 0.82rem;
    font-weight: 600;
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--text-1);
  }

  .mobile-map-btn--primary {
    background: var(--accent-dim);
    border-color: var(--accent);
    color: var(--accent);
  }

  .mobile-map-btn--danger {
    background: var(--danger-dim);
    border-color: rgba(239, 68, 68, 0.25);
    color: var(--danger);
  }
}
</style>
