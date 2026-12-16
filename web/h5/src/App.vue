<template>
  <router-view />
</template>

<script setup>
import { logout } from './api'

// 暴露给全局（调试用）
window.__h5Logout = async () => {
  try { await logout() } catch (e) { /* ignore */ }
  localStorage.removeItem('h5_token')
  localStorage.removeItem('h5_user')
  localStorage.removeItem('publish_token')
  location.hash = '#/login'
}
</script>
