<template>
  <div class="user-table-container">
    <div class="user-table-header">
      <div class="search-box">
        <span class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;vertical-align:middle;margin-top:-2px;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></span>
        <input 
          type="search"
          inputmode="search"
          enterkeyhint="search"
          v-model="searchQuery" 
          @input="handleSearch"
          placeholder="Search by username..." 
          class="search-input"
        />
      </div>
      
      <div class="table-actions">
        <button 
          class="btn-sync" 
          @click="$emit('force-sync')" 
          :disabled="isSyncing"
          title="Force Sync (TIER_2+)"
        >
          <span class="sync-icon" :class="{'spinning': isSyncing}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;display:inline-block;"><path d="M21 2v6h-6"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M3 22v-6h6"/><path d="M21 12a9 9 0 0 1-15 6.7L3 16"/></svg></span>
          Force Sync
        </button>
      </div>
    </div>

    <div class="table-wrapper desktop-only">
      <table class="user-table">
        <thead>
          <tr>
            <th>Username</th>
            <th>Profile</th>
            <th>Rate Limit</th>
            <th>Status</th>
            <th>Last Synced</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody v-if="loading">
          <tr v-for="n in 5" :key="n" class="skeleton-row">
            <td v-for="c in 6" :key="c"><div class="skeleton-line"></div></td>
          </tr>
        </tbody>
        <tbody v-else-if="users.length === 0">
          <tr>
            <td colspan="6" class="empty-state">
              No users found.
            </td>
          </tr>
        </tbody>
        <tbody v-else>
          <tr v-for="user in users" :key="user.id">
            <td class="col-username">{{ user.username }}</td>
            <td class="col-profile">
              <span class="badge badge--profile">{{ user.profile || 'default' }}</span>
            </td>
            <td class="col-limit">
              <span v-if="user.package_limit_mbps">{{ user.package_limit_mbps }} Mbps</span>
              <span v-else class="text-muted">Unlimited</span>
            </td>
            <td class="col-status">
              <span class="status-indicator" :class="user.is_active_last_check ? 'status-active' : 'status-inactive'">
                {{ user.is_active_last_check ? 'Active' : 'Disabled' }}
              </span>
            </td>
            <td class="col-sync text-muted">{{ formatTime(user.synced_at) }}</td>
            <td class="col-actions">
              <button class="btn-action btn-torch" @click="$emit('inspect', user.username)" title="Inspect Traffic (Torch)">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;display:inline-block;vertical-align:middle;margin-right:4px;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg> Inspect
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Mobile Card View (Android-friendly, no horizontal scroll) -->
    <div class="mobile-card-list mobile-only">
      <template v-if="loading">
        <div v-for="n in 4" :key="'sk-'+n" class="mobile-data-card">
          <div class="skeleton-line" style="width: 60%; height: 18px;"></div>
          <div class="skeleton-line" style="width: 100%; height: 14px;"></div>
          <div class="skeleton-line" style="width: 45%; height: 36px;"></div>
        </div>
      </template>
      <div v-else-if="users.length === 0" class="mobile-data-card empty-state">
        No users found.
      </div>
      <div v-else v-for="user in users" :key="'m-'+user.id" class="mobile-data-card">
        <div class="mobile-data-card__header">
          <div style="min-width: 0;">
            <div class="mobile-data-card__title col-username">{{ user.username }}</div>
            <div class="mobile-data-card__sub" style="margin-top: 2px;">
              <span class="badge badge--profile">{{ user.profile || 'default' }}</span>
            </div>
          </div>
          <span class="status-indicator" :class="user.is_active_last_check ? 'status-active' : 'status-inactive'">
            {{ user.is_active_last_check ? 'Active' : 'Disabled' }}
          </span>
        </div>
        <div class="mobile-data-card__grid">
          <div class="mobile-data-card__field">
            <span class="mobile-data-card__label">Rate Limit</span>
            <span class="mobile-data-card__value">
              <span v-if="user.package_limit_mbps">{{ user.package_limit_mbps }} Mbps</span>
              <span v-else class="text-muted">Unlimited</span>
            </span>
          </div>
          <div class="mobile-data-card__field">
            <span class="mobile-data-card__label">Last Synced</span>
            <span class="mobile-data-card__value text-muted">{{ formatTime(user.synced_at) }}</span>
          </div>
        </div>
        <div class="mobile-data-card__actions">
          <button class="btn-action btn-torch" @click="$emit('inspect', user.username)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px;display:inline-block;vertical-align:middle;margin-right:6px;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            Inspect Live Traffic
          </button>
        </div>
      </div>
    </div>

    <div class="pagination" v-if="pagination.lastPage > 1">
      <button 
        :disabled="pagination.currentPage === 1 || loading" 
        @click="changePage(pagination.currentPage - 1)"
        class="page-btn"
      >
        &laquo; Prev
      </button>
      <span class="page-info">
        Page {{ pagination.currentPage }} of {{ pagination.lastPage }} 
        <span class="total-users">({{ pagination.total }} users)</span>
      </span>
      <button 
        :disabled="pagination.currentPage === pagination.lastPage || loading" 
        @click="changePage(pagination.currentPage + 1)"
        class="page-btn"
      >
        Next &raquo;
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import type { PppoeUser } from '../stores/routerStore'

const props = defineProps<{
  users: PppoeUser[]
  loading: boolean
  isSyncing: boolean
  pagination: {
    currentPage: number
    lastPage: number
    total: number
  }
}>()

const emit = defineEmits<{
  (e: 'search', query: string): void
  (e: 'page-change', page: number): void
  (e: 'force-sync'): void
  (e: 'inspect', username: string): void
}>()

const searchQuery = ref('')
let searchTimeout: ReturnType<typeof setTimeout> | null = null

function handleSearch() {
  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    emit('search', searchQuery.value)
  }, 300) // Debounce 300ms
}

function changePage(page: number) {
  emit('page-change', page)
}

function formatTime(dateString: string | null): string {
  if (!dateString) return '-'
  const date = new Date(dateString)
  return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })
}
</script>

<style scoped>
.user-table-container {
  display: flex;
  flex-direction: column;
  gap: 16px;
  height: 100%;
}

.user-table-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.search-box {
  position: relative;
  width: 300px;
}

.search-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.9rem;
  opacity: 0.5;
}

.search-input {
  width: 100%;
  background: var(--surface-1);
  border: 1px solid var(--border);
  color: var(--text-1);
  padding: 8px 12px 8px 36px;
  border-radius: 8px;
  font-family: var(--font-sans, inherit);
  font-size: 0.85rem;
  transition: all var(--transition, 0.2s);
}

.search-input:focus {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 2px var(--accent-dim);
}

.btn-sync {
  display: flex;
  align-items: center;
  gap: 6px;
  background: var(--info-dim);
  color: var(--info);
  border: 1px solid var(--info-dim);
  padding: 8px 16px;
  border-radius: 8px;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  transition: all var(--transition, 0.2s);
}

.btn-sync:hover:not(:disabled) {
  background: var(--info);
  color: var(--surface-0);
}

.btn-sync:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.spinning {
  animation: spin 1s linear infinite;
}

@keyframes spin {
  100% { transform: rotate(360deg); }
}

.table-wrapper {
  overflow-x: auto;
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: 12px;
  backdrop-filter: blur(16px);
}

.user-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  font-size: 0.85rem;
}

.user-table th {
  padding: 12px 16px;
  font-weight: 600;
  color: var(--text-2);
  border-bottom: 1px solid var(--border);
  text-transform: uppercase;
  letter-spacing: 0.05em;
  font-size: 0.75rem;
}

.user-table td {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
}

.user-table tr:last-child td {
  border-bottom: none;
}

.user-table tbody tr:hover {
  background: var(--card-bg-hover);
}

.col-username {
  font-weight: 600;
  color: var(--text-1);
}

.badge {
  padding: 4px 8px;
  border-radius: 6px;
  font-size: 0.75rem;
  font-weight: 500;
}

.badge--profile {
  background: var(--surface-2);
  color: var(--text-1);
}

.status-indicator {
  display: inline-flex;
  align-items: center;
  padding: 4px 8px;
  border-radius: 12px;
  font-size: 0.75rem;
  font-weight: 600;
}

.status-active {
  background: var(--success-dim);
  color: var(--success);
}

.status-inactive {
  background: var(--danger-dim);
  color: var(--danger);
}

.text-muted {
  color: var(--text-3);
}

.btn-action {
  background: transparent;
  border: 1px solid var(--border);
  color: var(--text-1);
  padding: 6px 10px;
  border-radius: 6px;
  font-size: 0.75rem;
  cursor: pointer;
  transition: all var(--transition, 0.2s);
}

.btn-torch:hover {
  border-color: var(--warning);
  color: var(--warning);
  background: var(--warning-dim);
}

.empty-state {
  text-align: center;
  padding: 40px !important;
  color: var(--text-3);
}

.skeleton-row .skeleton-line {
  height: 16px;
  background: linear-gradient(90deg, var(--skeleton-base) 25%, var(--skeleton-shine) 50%, var(--skeleton-base) 75%);
  background-size: 200% 100%;
  animation: shimmer 1.5s ease-in-out infinite;
  border-radius: 4px;
}

.pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 16px;
  margin-top: 8px;
}

.page-btn {
  background: var(--card-bg);
  border: 1px solid var(--border);
  color: var(--text-1);
  padding: 6px 12px;
  border-radius: 6px;
  cursor: pointer;
  transition: all var(--transition, 0.2s);
}

.page-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.page-info {
  font-size: 0.85rem;
  color: var(--text-2);
}

.total-users {
  color: var(--text-3);
  font-size: 0.75rem;
}

@media (max-width: 768px) {
  .user-table-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  .search-box {
    width: 100%;
  }
  .search-input {
    min-height: 44px;
  }
  .btn-sync {
    width: 100%;
    min-height: 44px;
    justify-content: center;
  }
  .pagination {
    gap: 8px;
  }
  .page-btn {
    min-height: 44px;
    padding: 8px 14px;
  }
  .page-info {
    font-size: 0.78rem;
    text-align: center;
  }
}
</style>
