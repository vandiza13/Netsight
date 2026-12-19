<template>
  <div id="netsight-app">
    <router-view v-slot="{ Component, route }">
      <transition :name="(route.meta.transition || 'fade')" mode="out-in">
        <component :is="Component" :key="route.path" />
      </transition>
    </router-view>
    <MobileBottomNav v-if="showMobileNav" />
    <ToastNotification />
    <LicenseError />
    <UpdateBanner />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import { useAuthStore } from './stores/authStore'
import MobileBottomNav from './components/MobileBottomNav.vue'
import ToastNotification from './components/ToastNotification.vue'
import LicenseError from './components/LicenseError.vue'
import UpdateBanner from './components/UpdateBanner.vue'

const route = useRoute()
const auth = useAuthStore()

const showMobileNav = computed(() => {
  return auth.isAuthenticated && route.path !== '/login' && route.path !== '/onboarding'
})

onMounted(() => {
  // Ping backend to immediately trigger LicenseGuardMiddleware
  axios.get('/api/settings/license-check').catch(() => {
    // Interceptor will handle 403 LICENSE_EXPIRED
  })
})
</script>

<style scoped>
#netsight-app {
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--bg-primary);
  color: var(--text-primary);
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
