<template>
  <div id="netsight-app" :class="{ 'netsight-app--mapping': route.path === '/mapping' }">
    <TrialBanner v-if="showLicenseUi" />
    <router-view v-slot="{ Component, route }">
      <transition :name="(route.meta.transition || 'fade')" mode="out-in">
        <component :is="Component" :key="route.path" />
      </transition>
    </router-view>
    <MobileBottomNav v-if="showMobileNav" />
    <ToastNotification />
    <LicenseError v-if="showLicenseUi" />
    <UpdateBanner />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from './stores/authStore'
import MobileBottomNav from './components/MobileBottomNav.vue'
import ToastNotification from './components/ToastNotification.vue'
import LicenseError from './components/LicenseError.vue'
import UpdateBanner from './components/UpdateBanner.vue'
import TrialBanner from './components/TrialBanner.vue'

const route = useRoute()
const auth = useAuthStore()

const showMobileNav = computed(() => {
  return auth.isAuthenticated && route.path !== '/login' && route.path !== '/onboarding'
})

// Lisensi baru ditampilkan sesudah akun awal aman. Login dan onboarding
// tidak boleh ditimpa banner atau modal lisensi tanpa aksi trial di layar.
const showLicenseUi = computed(() => route.path !== '/login' && route.path !== '/onboarding')

</script>

<style scoped>
#netsight-app {
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--bg-primary);
  color: var(--text-primary);
}

#netsight-app.netsight-app--mapping {
  display: flex;
  flex-direction: column;
  height: 100vh;
  height: 100dvh;
  min-height: 0;
  overflow: hidden;
}

#netsight-app.netsight-app--mapping > .dashboard {
  flex: 1 1 auto;
  min-height: 0;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.3s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

.slide-enter-active,
.slide-leave-active {
  transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
}
.slide-enter-from {
  opacity: 0;
  transform: translateX(24px);
}
.slide-leave-to {
  opacity: 0;
  transform: translateX(-24px);
}
</style>
