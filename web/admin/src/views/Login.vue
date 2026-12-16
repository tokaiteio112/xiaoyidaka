<template>
  <div class="login-page">
    <div class="login-box">
      <div class="login-brand">
        <div class="logo">
          <img :src="bearAvatar" alt="小易" />
        </div>
        <h1>小易打卡 · 管理后台</h1>
        <p>易班 · 校园线上打卡轻应用</p>
      </div>

      <el-form :model="form" @submit.prevent>
        <el-form-item>
          <el-input v-model="form.username" size="large" placeholder="请输入账号" :prefix-icon="User" />
        </el-form-item>
        <el-form-item>
          <el-input
            v-model="form.password"
            size="large"
            type="password"
            placeholder="请输入密码"
            show-password
            :prefix-icon="Lock"
            @keyup.enter="submit"
          />
        </el-form-item>
        <el-button type="primary" size="large" style="width: 100%" :loading="loading" @click="submit">
          登 录
        </el-button>
      </el-form>

      <p class="tip">
        校级 / 院级管理员可登录后台发布打卡任务<br />
        绑定易班账号的发布人可在手机端直接发布
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { User, Lock } from '@element-plus/icons-vue'
import { ElMessage } from 'element-plus'
import { login } from '../api'
import bearAvatar from '../assets/bear-avatar.png'

const router = useRouter()
const route = useRoute()

const form = ref({ username: '', password: '' })
const loading = ref(false)

async function submit() {
  if (!form.value.username || !form.value.password) {
    ElMessage.warning('请输入账号和密码')
    return
  }

  loading.value = true
  try {
    const data = await login(form.value)
    localStorage.setItem('admin_token', data.token)
    localStorage.setItem('admin_info', JSON.stringify(data.admin))
    ElMessage.success('登录成功')
    router.replace(route.query.redirect || '/dashboard')
  } catch (e) {
    // 拦截器已提示
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #38b6f2 0%, #1ba0e6 46%, #0a5c8c 100%);
}

.login-box {
  width: 380px;
  max-width: calc(100vw - 32px);
  background: #fff;
  border-radius: 14px;
  padding: 36px 32px 26px;
  box-shadow: 0 18px 50px rgba(6, 52, 82, 0.26);
}

@media (max-width: 767px) {
  .login-page { padding: 20px 0; align-items: flex-start; }
  .login-box { padding: 28px 20px 20px; border-radius: 14px; }
  .logo { width: 54px; height: 54px; margin-bottom: 12px; }
  .login-brand h1 { font-size: 18px; }
  .login-brand { margin-bottom: 20px; }
}

.login-brand { text-align: center; margin-bottom: 26px; }

.logo {
  width: 62px;
  height: 62px;
  margin: 0 auto 16px;
  border-radius: 50%;
  background: #eaf7ff;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 14px rgba(27, 160, 230, 0.18);
}

.logo img { width: 100%; height: 100%; object-fit: cover; }

.login-brand h1 { font-size: 20px; margin: 0 0 6px; }
.login-brand p { margin: 0; font-size: 13px; color: #909399; }

.tip { text-align: center; font-size: 12px; color: #b1b3b8; margin: 18px 0 0; line-height: 1.7; }
</style>
