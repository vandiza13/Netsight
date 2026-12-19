<template>
  <div class="map-filter-bar flex-header">
    <div class="header-action-buttons">
      <!-- Search Input -->
      <div class="search-wrap search-wrap--header">
        <svg class="search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input
          v-model="store.filters.search"
          @keyup.enter="handleSearch"
          type="search"
          inputmode="search"
          enterkeyhint="search"
          placeholder="Cari perangkat..."
          class="input-modern search-input"
        >
      </div>

      <!-- Mobile Filter Toggle -->
      <button
        type="button"
        class="btn btn-secondary mobile-filter-toggle"
        :class="{ active: mobileFiltersOpen }"
        @click="mobileFiltersOpen = !mobileFiltersOpen"
        aria-label="Toggle filter"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
      </button>

      <!-- Collapsible Filters (always visible on desktop, collapsible on Android) -->
      <div class="filter-controls-group" :class="{ 'filter-controls-group--open': mobileFiltersOpen }">
        <!-- Filter Tipe (Hanya untuk List View) -->
        <select v-if="store.activeTab === 'list'" v-model="store.filters.type" class="input-modern" @change="handleSearch">
          <option value="all">Semua Tipe</option>
          <option value="server">Core Router</option>
          <option value="olt">OLT</option>
          <option value="odc">ODC</option>
          <option value="odp">ODP</option>
          <option value="ont">ONT</option>
        </select>

        <!-- Filter Status -->
        <select v-model="store.filters.status" class="input-modern" @change="handleSearch">
          <option value="all">Semua Status</option>
          <option value="active">Active / Online</option>
          <option value="warning">Warning / dBm Tinggi</option>
          <option value="critical">Critical / LOS</option>
          <option value="offline">Offline</option>
        </select>
        
        <!-- Layer Toggle (Dropup - Hanya untuk Map View) -->
        <div class="layer-toggle" v-if="store.activeTab === 'map'">
          <button class="btn btn-secondary layer-btn" @click="showLayers = !showLayers">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
            Layers
          </button>
          <div v-if="showLayers" class="layer-backdrop" @click="showLayers = false" />
          <div v-if="showLayers" class="layer-menu">
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.server"> Core Router</label>
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.olt"> OLT</label>
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.odc"> ODC</label>
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.odp"> ODP</label>
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.ont"> ONT / CPE</label>
            <label class="layer-item"><input type="checkbox" v-model="store.filters.layers.lines"> Jalur Fiber</label>
          </div>
        </div>
      </div>
      
      <!-- View Switcher -->
      <div class="view-switcher">
        <button 
          class="switch-btn" 
          :class="{ active: store.activeTab === 'map' }" 
          @click="store.setTab('map')"
          title="Map View"
          aria-label="Map View"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" y1="3" x2="9" y2="18"/><line x1="15" y1="6" x2="15" y2="21"/></svg>
        </button>
        <button 
          class="switch-btn" 
          :class="{ active: store.activeTab === 'list' }" 
          @click="store.setTab('list')"
          title="List View"
          aria-label="List View"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
        </button>
      </div>

      <!-- Add Buttons -->
      <div class="action-divider"></div>
      
      <button class="btn btn-primary map-add-btn" @click="$emit('addNode')" title="Tambah Titik (Node)" aria-label="Tambah Titik">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/><line x1="12" y1="7" x2="12" y2="13"/><line x1="9" y1="10" x2="15" y2="10"/></svg>
      </button>
      <button class="btn btn-primary map-add-btn" @click="$emit('addLine')" title="Tarik Kabel Fiber" aria-label="Tarik Kabel Fiber">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useNetworkMapStore } from '../../stores/networkMapStore'

const store = useNetworkMapStore()
const showLayers = ref(false)
const mobileFiltersOpen = ref(false)

const handleSearch = () => {
  if (store.activeTab === 'list') {
    store.fetchNodes()
    store.fetchLines()
  } else {
    // For map, local search filtering is done automatically via watcher
  }
}

defineEmits(['addNode', 'addLine'])
</script>

<style scoped>
.map-filter-bar {
  background: var(--surface-1);
  padding: 12px 16px;
  border-radius: 8px;
  border: 1px solid var(--border);
  margin-bottom: 16px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.header-action-buttons {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.search-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.search-icon {
  position: absolute;
  left: 10px;
  color: var(--text-3);
}

.input-modern {
  background: var(--surface-2);
  border: 1px solid var(--border);
  color: var(--text-1);
  border-radius: 6px;
  height: 36px;
  padding: 0 12px;
}

.input-modern.search-input {
  padding-left: 36px;
  width: 200px;
}

.layer-toggle {
  position: relative;
}

.layer-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  height: 36px;
}

.layer-menu {
  position: absolute;
  top: 100%;
  left: 0;
  margin-top: 8px;
  background: var(--surface-2);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 8px;
  min-width: 180px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  box-shadow: 0 10px 25px rgba(0,0,0,0.5);
  z-index: 50;
}

.layer-item {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--text-2);
  padding: 6px 8px;
  cursor: pointer;
  border-radius: 4px;
}

.layer-item:hover {
  background: var(--surface-1);
  color: var(--text-1);
}

.view-switcher {
  display: flex;
  background: var(--surface-2);
  border-radius: 6px;
  padding: 2px;
  border: 1px solid var(--border);
  height: 36px;
}

.switch-btn {
  background: transparent;
  border: none;
  padding: 0 12px;
  color: var(--text-3);
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.2s;
  display: flex;
  align-items: center;
  justify-content: center;
}

.switch-btn:hover {
  color: var(--text-1);
}

.switch-btn.active {
  background: var(--surface-1);
  color: var(--accent);
  box-shadow: 0 1px 3px rgba(0,0,0,0.2);
}

.action-divider {
  width: 1px;
  height: 24px;
  background: var(--border);
  margin: 0 4px;
}

.mobile-filter-toggle {
  display: none;
}

.filter-controls-group {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.layer-backdrop {
  position: fixed;
  inset: 0;
  z-index: 45;
}

@media (max-width: 768px) {
  .map-filter-bar {
    padding: 8px;
    margin-bottom: 0;
    gap: 8px;
  }

  .header-action-buttons {
    width: 100%;
    gap: 5px;
    flex-wrap: wrap;
  }

  .search-wrap {
    flex: 1 1 80px;
    min-width: 0;
  }

  .input-modern.search-input {
    width: 100%;
    height: 38px;
    padding-left: 34px;
    padding-right: 8px;
    font-size: 14px;
  }

  .mobile-filter-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    padding: 0;
    border-radius: 8px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--text-2);
    flex-shrink: 0;
  }

  .mobile-filter-toggle.active {
    background: var(--accent-dim);
    border-color: var(--accent);
    color: var(--accent);
  }

  .filter-controls-group {
    display: none;
    order: 10;
    width: 100%;
    padding-top: 8px;
    border-top: 1px solid var(--border);
    gap: 8px;
  }

  .filter-controls-group--open {
    display: flex;
  }

  .filter-controls-group .input-modern {
    flex: 1 1 130px;
    height: 42px;
  }

  .layer-btn {
    height: 42px;
    padding: 0 12px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: 6px;
    color: var(--text-1);
  }

  .layer-menu {
    right: 0;
    left: auto;
    z-index: 600;
  }

  .layer-item {
    min-height: 40px;
    font-size: 14px;
  }

  .view-switcher {
    height: 38px;
    flex-shrink: 0;
  }

  .switch-btn {
    width: 34px;
    padding: 0;
  }

  .action-divider {
    display: none;
  }

  .map-add-btn {
    width: 38px;
    height: 38px;
    padding: 0;
    border-radius: 8px;
    background: var(--accent);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
}
</style>
