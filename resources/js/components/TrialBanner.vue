<template>
  <div v-if="banner" class="trial-banner">{{ banner }}</div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import axios from 'axios'

const banner = ref('')

onMounted(async () => {
  try {
    const response = await axios.get('/api/settings/license-check')
    banner.value = response.data.banner || ''
  } catch {
    banner.value = ''
  }
})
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
