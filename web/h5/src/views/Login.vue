<template>
  <div class="login-page">
    <div class="hero">
      <div class="hero-circle c1"></div>
      <div class="hero-circle c2"></div>
      <div class="hero-circle c3"></div>

      <div class="hero-inner">
        <div class="bear-wrap">
          <BearMascot variant="hero" :size="118" float halo />
        </div>

        <h1 class="brand-name">小易打卡</h1>
        <p class="brand-line">
          <span class="dot"></span>
          {{ site.school_name || '我要坚持来打卡，每天进步一点点' }}
        </p>
      </div>
    </div>

    <div class="card login-card">
      <div v-if="site.yiban_enabled" class="yiban-block">
        <div class="yiban-head">
          <BearMascot variant="logo" :size="40" />
          <div class="yiban-tip">用易班账号登录，打卡记录自动记入你的易班档案</div>
        </div>
        <van-button type="primary" block round size="large" :loading="loading" @click="loginByYiban">
          易班账号一键登录
        </van-button>
      </div>

      <template v-if="!site.yiban_enabled">
        <div class="pending">
          <div class="pending-icon">
            <BearMascot variant="head" :size="52" />
          </div>
          <div class="pending-body">
            <div class="pending-title">易班登录尚未开通</div>
            <div class="pending-desc">
              学校易班开放平台应用审核通过后，在后台「打卡设置」填写 AppID 与 AppSecret，
              同学们即可用易班账号一键登录打卡。
            </div>
          </div>
        </div>
      </template>

      <!-- 开发调试 -->
      <template v-if="site.debug">
        <van-divider v-if="site.yiban_enabled">开发调试</van-divider>

        <van-button
          v-if="!devMode"
          plain
          block
          round
          size="small"
          style="margin-top: 12px"
          @click="devMode = true"
        >
          使用测试账号登录
        </van-button>

        <template v-else>
          <div class="dev-head">
            <span>测试账号登录</span>
            <van-icon name="cross" @click="devMode = false" />
          </div>

          <van-form @submit="doDevLogin">
            <van-cell-group inset>
              <van-field v-model="devForm.yb_user_id" label="易班ID" placeholder="任意数字，如 10086" required />
              <van-field v-model="devForm.real_name" label="姓名" placeholder="张三" required />
              <van-field v-model="devForm.student_no" label="学号" placeholder="2023010101" />
              <van-field v-model="devForm.college" label="学院" placeholder="计算机学院" />
              <van-field v-model="devForm.class_name" label="班级" placeholder="软件工程2301" />
            </van-cell-group>
            <div style="margin: 16px 0">
              <van-button type="primary" block round native-type="submit" :loading="loading">
                进入系统
              </van-button>
            </div>
          </van-form>
        </template>
      </template>
    </div>

    <div class="footer">
      <div class="footer-line"></div>
      <p>{{ site.school_name || 'XX大学' }} · 小易打卡</p>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showToast } from 'vant'
import { devLogin, exchangeTicket, siteInfo } from '../api'
import { setToken } from '../api/request'
import { setUser } from '../utils/user'
import BearMascot from '../components/BearMascot.vue'

const route = useRoute()
const router = useRouter()

const loading = ref(false)
const devMode = ref(false)
const site = reactive({ name: '小易打卡', school_name: '', logo: '', yiban_enabled: true, debug: false })

const devForm = reactive({
  yb_user_id: String(Math.floor(Math.random() * 90000) + 10000),
  real_name: '张三',
  student_no: '2023010101',
  college: '计算机学院',
  class_name: '软件工程2301',
})

/**
 * 登录后去哪
 *
 * - 有 redirect：回原页面
 * - 管理员：先到入口页选「打卡端 / 发布端」
 * - 普通学生：直接进打卡首页
 */
function afterLogin(user, redirect) {
  if (redirect) return router.replace(redirect)
  if (user?.is_admin) return router.replace('/entry')
  return router.replace('/')
}

function loginByYiban() {
  loading.value = true
  const redirect = route.query.redirect || ''
  window.location.href = '/api/auth/yiban' + (redirect ? '?redirect=' + encodeURIComponent(redirect) : '')
}

async function doDevLogin() {
  if (!devForm.yb_user_id || !devForm.real_name) {
    return showToast('请填写易班ID和姓名')
  }

  loading.value = true
  try {
    const data = await devLogin({ ...devForm, nickname: devForm.real_name })
    setToken(data.token)
    setUser(data.user)
    showToast('登录成功')
    afterLogin(data.user, route.query.redirect)
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  // 易班授权回调后回到 /h5/?ticket=xx#/login
  // ticket 在 # 前面的真实 query string 里（浏览器只有这样才能触发整页加载），
  // 所以要从 location.search 读，不能只读 route.query
  const search = new URLSearchParams(window.location.search)
  const ticket = String(search.get('ticket') || route.query.ticket || '')
  const redirect = String(search.get('redirect') || route.query.redirect || '')

  if (ticket) {
    loading.value = true
    try {
      const data = await exchangeTicket(ticket)
      setToken(data.token)
      setUser(data.user)
      // 换完把 ticket 从地址栏抹掉，避免刷新时重复兑换
      window.history.replaceState({}, '', window.location.pathname + '#/login')
      afterLogin(data.user, redirect)
      return
    } catch (e) {
      showToast(e.message || '易班登录失败，请重试')
    } finally {
      loading.value = false
    }
  }

  const err = search.get('err') || route.query.err
  if (err) {
    showToast(String(err))
    window.history.replaceState({}, '', window.location.pathname + '#/login')
  }

  try {
    Object.assign(site, await siteInfo())
    if (!site.yiban_enabled && site.debug) devMode.value = true
  } catch (e) {
    /* 使用默认值 */
  }
})
</script>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: linear-gradient(180deg, #eef8ff 0%, #fff 42%);
}

.hero {
  height: 330px;
  background: linear-gradient(158deg, #38b6f2 0%, #1ba0e6 42%, #0a5c8c 100%);
  position: relative;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 0 0 36px 36px;
}

.hero::after {
  content: '';
  position: absolute;
  inset: auto 0 0 0;
  height: 90px;
  background: linear-gradient(180deg, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0.28));
  pointer-events: none;
}

.hero-circle {
  position: absolute;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.10);
}

.c1 { width: 270px; height: 270px; top: -104px; right: -78px; }
.c2 { width: 190px; height: 190px; bottom: -92px; left: -56px; background: rgba(255, 255, 255, 0.07); }
.c3 { width: 90px; height: 90px; top: 32px; left: 26px; background: rgba(255, 255, 255, 0.07); }

.hero-inner {
  position: relative;
  text-align: center;
  color: #fff;
  z-index: 1;
  padding: 0 24px;
}

.bear-wrap {
  width: 148px;
  height: 172px;
  margin: 0 auto 4px;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  position: relative;
}

.bear-wrap::before {
  content: '';
  position: absolute;
  inset: 10px -4px 0 -4px;
  border-radius: 50%;
  background: radial-gradient(circle at 50% 62%, rgba(255, 255, 255, 0.5) 0%, rgba(255, 255, 255, 0.16) 52%, rgba(255, 255, 255, 0) 74%);
}

.brand-name {
  font-size: 26px;
  font-weight: 700;
  letter-spacing: 3px;
  margin: 2px 0 10px;
  text-shadow: 0 2px 10px rgba(8, 70, 110, 0.28);
}

.brand-line {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  margin: 0;
  padding: 5px 14px;
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.16);
  backdrop-filter: blur(6px);
  letter-spacing: 0.5px;
}

.brand-line .dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #8fe3ff;
  box-shadow: 0 0 8px rgba(143, 227, 255, 0.9);
}

.login-card {
  margin: -34px 16px 0;
  box-shadow: 0 10px 34px rgba(13, 122, 181, 0.13);
  padding: 20px 18px;
  border-radius: 18px;
  position: relative;
  z-index: 2;
  background: #fff;
}

.yiban-block .yiban-head {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 14px;
  padding: 8px 10px;
  background: linear-gradient(100deg, #f2faff, #eaf6ff);
  border-radius: 10px;
}

.yiban-tip {
  font-size: 12px;
  color: #4c7f9e;
  line-height: 1.6;
}

.pending {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  background: #f7fafd;
  border: 1px solid #e3eef8;
  border-radius: 12px;
  padding: 12px 14px 14px;
  color: #3b6a8c;
}

.pending-icon {
  flex: none;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: #eaf4fc;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.pending-body { padding-top: 2px; }
.pending-title { font-size: 14px; font-weight: 600; margin-bottom: 5px; }
.pending-desc { font-size: 12px; line-height: 1.75; color: #6b8ba3; }

.dev-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 14px;
  font-weight: 600;
  margin: 16px 0 12px;
  color: #303133;
}

.footer {
  margin-top: auto;
  text-align: center;
  font-size: 12px;
  color: #b6c2cd;
  padding: 22px 0 28px;
}

.footer-line {
  width: 34px;
  height: 2px;
  border-radius: 2px;
  background: #dbe6ef;
  margin: 0 auto 12px;
}

.footer p { margin: 0; }
</style>
