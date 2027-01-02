<template>
  <div v-if="banner" class="trial-banner">{{ banner }}</div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import api from '../utils/api'

const banner = ref('')
const route = useRoute()

async function checkLicense() {
  if (route.path === '/login' || route.path === '/onboarding') {
    banner.value = ''
    return
  }
  try {
    const response = await api.get('/settings/license-check')
    banner.value = response.data.banner || ''
  } catch {
    banner.value = ''
  }
}

onMounted(checkLicense)
watch(() => route.path, checkLicense)
</script>

<style scoped>
.trial-banner {
  position: sticky;
  top: 0;
  z-index: 40;
  padding: 8px 16px;
  text-align: center;
  font-size: 14px;
  font-weight: 600;
  color: #451a03;
  background: #fbbf24;
}
</style>
