import { defineStore } from 'pinia'
import api from '../utils/api'

export interface UpdateStatus {
  request_id?: string | null
  state: string
  message?: string
  current_version?: string
  target_version?: string | null
  progress_percent?: number
  updated_at?: string
  finished_at?: string
  log_tail?: string[]
}

export interface UpdateInfo {
  current_version: string
  channel: string
  latest_version: string | null
  update_available: boolean
  update_block_reason?: string | null
  update_compatible: boolean
  min_from_version: string | null
  requires_vpn_restart: boolean
  requires_acs_setup: boolean
  breaking_changes: string[]
  changelog_url: string | null
  update_command: string
  check_status: 'ok' | 'offline' | 'disabled' | string
  source: string | null
  checked_at: string | null
  updater_available: boolean
  update_status: UpdateStatus
}


function errorMessage(err: any, fallback: string): string {
  if (err.response?.status === 429) {
    const retryAfter = Number(err.response?.data?.retry_after || err.response?.headers?.['retry-after'] || 60)
    return `Terlalu banyak percobaan. Coba lagi dalam ${Math.max(1, retryAfter)} detik.`
  }
  return err.response?.data?.message || fallback
}

const activeStates = ['queued', 'checking', 'downloading', 'verifying', 'backing_up', 'updating', 'restarting']

export const useSystemUpdateStore = defineStore('systemUpdate', {
  state: () => ({
    info: null as UpdateInfo | null,
    checking: false,
    starting: false,
    error: '',
    pollTimer: null as ReturnType<typeof setTimeout> | null,
  }),
  getters: {
    status: (state): UpdateStatus => state.info?.update_status || { state: 'idle', message: 'Belum ada update dari web' },
    isUpdating(): boolean {
      return activeStates.includes(this.status.state)
    },
    canUpdate(): boolean {
      return !!this.info?.update_available
        && this.info.check_status === 'ok'
        && this.info.update_compatible
        && this.info.updater_available
        && !this.info.update_block_reason
        && !this.isUpdating
        && !this.starting
    },
  },
  actions: {
    async check(refresh = false) {
      if (this.checking) return this.info
      this.checking = true
      this.error = ''
      try {
        const res = await api.get<UpdateInfo>('/system/version', {
          params: refresh ? { refresh: 1 } : undefined,
          skipAuthRedirect: true,
        } as any)
        this.info = res.data
        if (this.isUpdating) this.schedulePoll()
        return this.info
      } catch (err: any) {
        this.error = errorMessage(err, 'Gagal memeriksa update. Periksa koneksi server ke internet.')
        throw err
      } finally {
        this.checking = false
      }
    },
    async startUpdate() {
      if (!this.canUpdate || !this.info?.latest_version) return
      this.starting = true
      this.error = ''
      try {
        const res = await api.post('/system/update', {
          confirm_version: this.info.latest_version,
        }, { skipAuthRedirect: true } as any)
        this.info.update_status = res.data.update_status
        this.schedulePoll(1000)
        return res.data
      } catch (err: any) {
        this.error = errorMessage(err, 'Gagal memulai update.')
        if (err.response?.data?.update_status && this.info) {
          this.info.update_status = err.response.data.update_status
        }
        throw err
      } finally {
        this.starting = false
      }
    },
    schedulePoll(delay = 3000) {
      if (this.pollTimer) clearTimeout(this.pollTimer)
      this.pollTimer = setTimeout(() => this.pollStatus(), delay)
    },
    async pollStatus() {
      try {
        const res = await api.get('/system/update/status', { skipAuthRedirect: true } as any)
        if (this.info) {
          this.info.current_version = res.data.current_version || this.info.current_version
          this.info.updater_available = !!res.data.updater_available
          this.info.update_status = res.data.update_status
        }
        if (this.isUpdating) {
          this.schedulePoll(3000)
        } else if (this.status.state === 'succeeded') {
          await this.check(true).catch(() => null)
        }
      } catch {
        // App and web restart during update. Keep polling instead of failing.
        if (this.info) {
          this.info.update_status = {
            ...this.info.update_status,
            state: 'restarting',
            message: 'Netsight sedang restart, menunggu layanan kembali',
            progress_percent: Math.max(this.info.update_status.progress_percent || 0, 85),
          }
        }
        this.schedulePoll(5000)
      }
    },
    stopPolling() {
      if (this.pollTimer) clearTimeout(this.pollTimer)
      this.pollTimer = null
    },
  },
})
