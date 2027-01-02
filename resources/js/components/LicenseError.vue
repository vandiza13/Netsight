<template>
  <transition name="fade">
    <div v-if="isVisible" class="license-modal-overlay">
      <div class="license-modal-content">
        <svg viewBox="0 0 400 120" xmlns="http://www.w3.org/2000/svg" class="brand-logo">
          <defs>
            <linearGradient id="loginBlueGrad" x1="0%" y1="0%" x2="100%" y2="0%">
              <stop offset="0%" stop-color="#06b6d4" />
              <stop offset="100%" stop-color="#3b82f6" />
            </linearGradient>
          </defs>
          <!-- Netsight Text -->
          <text x="200" y="75" font-family="'Montserrat', 'Inter', system-ui, sans-serif" font-weight="800" font-size="76" fill="#ffffff" text-anchor="middle" letter-spacing="-1.5">
            Nets<tspan fill="url(#loginBlueGrad)">i</tspan>ght
          </text>
          <!-- Tagline -->
          <g transform="translate(200, 104)">
            <line x1="-190" y1="-4" x2="-125" y2="-4" stroke="url(#loginBlueGrad)" stroke-width="2.5" />
            <text x="0" y="0" font-family="'Montserrat', 'Inter', system-ui, sans-serif" font-weight="700" font-size="12" fill="#9ca3af" text-anchor="middle" letter-spacing="2.5">
              INSPECT TRAFFIC. <tspan fill="url(#loginBlueGrad)">SOLVE FASTER.</tspan>
            </text>
            <line x1="125" y1="-4" x2="190" y2="-4" stroke="url(#loginBlueGrad)" stroke-width="2.5" />
          </g>
        </svg>
        
        <h2 class="title">Aktivasi Lisensi Netsight</h2>
        <p class="message">{{ errorMessage }}</p>

        <div v-if="trialActivated" class="trial-success">
          <strong>Trial 30 hari aktif.</strong>
          <p>Dashboard siap dibuka.</p>
          <button class="btn-activate" @click="reloadDashboard">Masuk Dashboard</button>
        </div>

        <div v-else-if="needsAdminLogin" class="trial-success">
          <strong>Login sebagai admin dulu.</strong>
          <p>Aktivasi lisensi dan trial hanya dapat dilakukan admin yang sudah login. Gunakan password admin dari akhir proses install.</p>
          <button class="btn-activate" @click="goToLogin">Login sebagai Admin</button>
        </div>

        <template v-else>
          <div class="activation-tabs" role="tablist" aria-label="Pilihan aktivasi">
            <button type="button" :class="{ active: mode === 'license' }" @click="mode = 'license'">Sudah Punya Kunci</button>
            <button type="button" :class="{ active: mode === 'trial' }" @click="mode = 'trial'">Trial 30 Hari</button>
          </div>

          <form v-if="mode === 'license'" @submit.prevent="submitLicense">
            <div class="input-group">
              <label for="license-key">Kunci Lisensi (License Key)</label>
              <input
                type="text"
                id="license-key"
                v-model.trim="licenseKey"
                placeholder="Masukkan kunci lisensi"
                autocomplete="off"
                :disabled="isLoading"
              />
            </div>
            <button class="btn-activate" type="submit" :disabled="!licenseKey || isLoading">
              <span v-if="!isLoading">Verifikasi dan Aktifkan</span>
              <span v-else>Memverifikasi...</span>
            </button>
          </form>

          <form v-else @submit.prevent="submitTrial">
            <div class="input-group">
              <label for="trial-business">Nama Usaha</label>
              <input id="trial-business" v-model.trim="trial.business_name" type="text" autocomplete="organization" maxlength="120" required :disabled="isLoading" />
            </div>
            <div class="input-group">
              <label for="trial-whatsapp">WhatsApp</label>
              <input id="trial-whatsapp" v-model.trim="trial.whatsapp" type="tel" autocomplete="tel" inputmode="tel" placeholder="08xxxxxxxxxx" maxlength="20" required :disabled="isLoading" />
            </div>
            <div class="input-group">
              <label for="trial-email">Email</label>
              <input id="trial-email" v-model.trim="trial.email" type="email" autocomplete="email" inputmode="email" placeholder="nama@usaha.com" maxlength="254" required :disabled="isLoading" />
            </div>
            <input v-model="trial.website" class="trial-honeypot" type="text" tabindex="-1" autocomplete="off" aria-hidden="true" />
            <button class="btn-activate" type="submit" :disabled="isLoading">
              <span v-if="!isLoading">Aktifkan Trial 30 Hari</span>
              <span v-else>Membuat Trial...</span>
            </button>
            <p class="trial-note">Tanpa kartu. Trial mulai saat aktivasi ini berhasil.</p>
          </form>

          <p v-if="submitError" class="submit-error">{{ submitError }}</p>
        </template>

        <div class="footer-contact">
          <p>Membutuhkan bantuan teknis? Hubungi <strong>Vandiza Tech Support</strong></p>
          <div class="contact-links">
            <a href="mailto:support@vandiza.com">
              <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-mail"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
              support@vandiza.com
            </a>
            <span class="divider">|</span>
            <a href="https://wa.me/6287758611756" target="_blank" rel="noopener noreferrer">
              <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-phone"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              087758611756
            </a>
          </div>
        </div>
      </div>
    </div>
  </transition>
</template>

<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../utils/api'
import { useAuthStore } from '../stores/authStore'

const isVisible = ref(false)
const errorMessage = ref('Netsight sudah terpasang. Masukkan kunci lisensi atau aktifkan trial 30 hari untuk membuka dashboard.')
const mode = ref<'license' | 'trial'>('trial')
const licenseKey = ref('')
const trialActivated = ref(false)
const router = useRouter()
const auth = useAuthStore()
const needsAdminLogin = computed(() => !auth.isAuthenticated || !auth.isAdmin)
const trial = ref({ business_name: '', whatsapp: '', email: '', website: '' })
const isLoading = ref(false)
const submitError = ref('')

const handleLicenseExpired = (event: Event) => {
  const customEvent = event as CustomEvent
  if (customEvent.detail) {
    errorMessage.value = customEvent.detail
  }
  // Instalasi baru langsung melihat form Trial 30 Hari. Lisensi lama yang
  // habis langsung melihat input kunci, tab lain tetap tersedia.
  mode.value = errorMessage.value.includes('sudah terpasang') ? 'trial' : 'license'
  submitError.value = ''
  isVisible.value = true
}

onMounted(() => {
  window.addEventListener('netsight-license-expired', handleLicenseExpired)
})

onUnmounted(() => {
  window.removeEventListener('netsight-license-expired', handleLicenseExpired)
})

const reloadDashboard = () => window.location.reload()

const goToLogin = () => {
  isVisible.value = false
  if (router.currentRoute.value.path !== '/login') {
    router.push('/login')
  }
}

const handleUnauthorized = (error: any): boolean => {
  if (error.response?.status === 401) {
    submitError.value = 'Sesi admin berakhir. Login sebagai admin dulu untuk aktivasi.'
    goToLogin()
    return true
  }
  return false
}

const submitLicense = async () => {
  isLoading.value = true
  submitError.value = ''

  try {
    const response = await api.post('/settings/license', {
      license_key: licenseKey.value
    })

    if (response.data.success) {
      reloadDashboard()
    }
  } catch (error: any) {
    if (!handleUnauthorized(error)) {
      submitError.value = error.response?.data?.message || 'Gagal menyimpan lisensi. Pastikan lisensi valid.'
    }
  } finally {
    isLoading.value = false
  }
}

const submitTrial = async () => {
  isLoading.value = true
  submitError.value = ''

  try {
    const response = await api.post('/settings/trial-request', trial.value)

    if (response.data.success) {
      // Kunci trial tidak ditampilkan di layar; aktivasi sudah tersimpan server.
      trialActivated.value = true
      errorMessage.value = 'Dashboard siap dibuka.'
    }
  } catch (error: any) {
    if (!handleUnauthorized(error)) {
      const data = error.response?.data
      const firstError = data?.errors ? Object.values(data.errors).flat()[0] : null
      submitError.value = firstError || data?.message || 'Trial belum dapat dibuat. Coba lagi sebentar.'
    }
  } finally {
    isLoading.value = false
  }
}
</script>

<style scoped>
.license-modal-overlay {
  position: fixed;
  inset: 0;
  width: 100%;
  min-height: 100vh;
  min-height: 100dvh;
  padding: 16px;
  overflow-y: auto;
  overscroll-behavior: contain;
  background: rgba(15, 23, 42, 0.85);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  z-index: 99999;
  display: flex;
  align-items: center;
  justify-content: center;
}

.license-modal-content {
  background: var(--bg-secondary, #1e293b);
  border: 1px solid rgba(255, 255, 255, 0.1);
  padding: clamp(22px, 6vw, 40px);
  border-radius: 16px;
  width: 100%;
  max-width: 480px;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
  text-align: center;
  color: var(--text-primary, #f8fafc);
  position: relative;
  overflow: hidden;
  animation: modalEnter 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

@keyframes modalEnter {
  0% {
    opacity: 0;
    transform: translateY(40px) scale(0.95);
  }
  100% {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.license-modal-content::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 4px;
  background: linear-gradient(90deg, #06b6d4, #3b82f6);
}

.icon-container {
  display: inline-flex;
  padding: 16px;
  background: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  border-radius: 50%;
  margin-bottom: 20px;
}

.title {
  font-size: 24px;
  font-weight: 700;
  margin-bottom: 12px;
  margin-top: 0;
}

.message {
  color: var(--text-secondary, #94a3b8);
  margin-bottom: 30px;
  line-height: 1.5;
}

.input-group {
  text-align: left;
  margin-bottom: 24px;
}

.input-group label {
  display: block;
  font-size: 14px;
  font-weight: 500;
  margin-bottom: 8px;
  color: var(--text-secondary, #94a3b8);
}

.input-group input {
  width: 100%;
  padding: 12px 16px;
  background: rgba(0, 0, 0, 0.2);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  color: white;
  font-size: 16px;
  outline: none;
  transition: all 0.3s;
  box-sizing: border-box;
}

.input-group input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.25);
}

.btn-activate {
  width: 100%;
  padding: 14px;
  background: #3b82f6;
  color: white;
  border: none;
  border-radius: 8px;
  font-size: 16px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s;
  box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}

.btn-activate:hover:not(:disabled) {
  background: #2563eb;
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(59, 130, 246, 0.4);
}

.btn-activate:disabled {
  background: #475569;
  box-shadow: none;
  cursor: not-allowed;
  opacity: 0.7;
  transform: none;
}

.activation-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  margin-bottom: 24px;
  padding: 4px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 10px;
  background: rgba(0, 0, 0, 0.2);
}

.activation-tabs button {
  min-height: 44px;
  border: 0;
  border-radius: 7px;
  background: transparent;
  color: var(--text-secondary, #94a3b8);
  font-weight: 600;
  cursor: pointer;
}

.activation-tabs button.active {
  background: #3b82f6;
  color: white;
}

.trial-note {
  color: var(--text-secondary, #94a3b8);
  font-size: 13px;
  margin: 14px 0 0;
}

.trial-honeypot {
  position: absolute;
  left: -9999px;
  opacity: 0;
}

.trial-success {
  text-align: left;
  padding: 18px;
  border: 1px solid rgba(34, 197, 94, 0.35);
  border-radius: 10px;
  background: rgba(34, 197, 94, 0.08);
}

.trial-success p {
  color: var(--text-secondary, #94a3b8);
  line-height: 1.5;
}

.submit-error {
  color: #ef4444;
  font-size: 14px;
  margin-top: 16px;
  animation: shake 0.5s cubic-bezier(.36,.07,.19,.97) both;
}

@keyframes shake {
  10%, 90% { transform: translate3d(-1px, 0, 0); }
  20%, 80% { transform: translate3d(2px, 0, 0); }
  30%, 50%, 70% { transform: translate3d(-3px, 0, 0); }
  40%, 60% { transform: translate3d(3px, 0, 0); }
}

.brand-logo {
  height: 52px;
  margin: 0 auto 24px auto;
  display: block;
  animation: logoFloat 6s ease-in-out infinite;
}

@keyframes logoFloat {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-8px); }
}

.footer-contact {
  margin-top: 32px;
  padding-top: 20px;
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  font-size: 13px;
  color: var(--text-secondary, #94a3b8);
}

.footer-contact p {
  margin: 0 0 12px 0;
}

.footer-contact strong {
  color: #e2e8f0;
}

.contact-links {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 12px;
}

.contact-links a {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #3b82f6;
  text-decoration: none;
  font-weight: 500;
  transition: all 0.2s;
}

.contact-links a:hover {
  color: #60a5fa;
  transform: translateY(-1px);
}

.divider {
  color: rgba(255, 255, 255, 0.1);
  font-size: 12px;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.4s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

@media (max-width: 640px) {
  .license-modal-content {
    padding: 28px 20px;
    border-radius: 14px;
  }

  .brand-logo {
    height: 44px;
    margin-bottom: 18px;
  }

  .title {
    font-size: 20px;
  }

  .message {
    font-size: 14px;
    margin-bottom: 22px;
  }

  .btn-activate {
    min-height: 48px;
  }

  .contact-links {
    flex-direction: column;
    gap: 8px;
  }

  .contact-links .divider {
    display: none;
  }

  .contact-links a {
    min-height: 40px;
    padding: 4px 12px;
  }
}
</style>
