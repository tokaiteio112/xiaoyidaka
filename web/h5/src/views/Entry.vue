<template>
  <div class="entry-page">
    <div class="sky">
      <div class="cloud c1"></div>
      <div class="cloud c2"></div>
      <div class="sun"></div>
      <div class="bear-sit">
        <BearMascot variant="hero" :size="102" halo />
      </div>
    </div>

    <div class="entry-body">
      <h1 class="entry-title">每日打卡引导页</h1>
      <p class="entry-sub">{{ user.real_name || user.nickname }}，今天想做什么？</p>

      <button class="entry-btn checkin" @click="router.replace('/')">
        <span class="btn-icon"><van-icon name="passed" size="22" /></span>
        <span class="btn-text">
          <span class="btn-title">打卡端</span>
          <span class="btn-desc">参加打卡活动，记录每天的坚持</span>
        </span>
        <van-icon name="arrow" class="btn-arrow" />
      </button>

      <button class="entry-btn publish" @click="goPublish">
        <span class="btn-icon"><van-icon name="edit" size="21" /></span>
        <span class="btn-text">
          <span class="btn-title">发布端</span>
          <span class="btn-desc">{{ scopeText || '发布和管理打卡活动' }}</span>
        </span>
        <van-icon name="arrow" class="btn-arrow" />
      </button>

      <div class="entry-scope" v-if="user.is_admin">
        <van-icon name="shield-o" />
        {{ user.admin_org_name || '校级管理员' }} · {{ user.can_delete_task ? '可删除任务' : '不能删除任务' }}
      </div>

      <div class="entry-footer">小易打卡 · 易班线上打卡轻应用</div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { me } from '../api'
import { getUser, setUser } from '../utils/user'
import BearMascot from '../components/BearMascot.vue'

const router = useRouter()
const user = ref(getUser())

const scopeText = computed(() => {
  if (!user.value?.is_admin) return ''
  return user.value.is_school_level ? '校级发布权限 · 全校任务' : `${user.value.admin_org_name || '本学院'} 打卡活动`
})

/** 非管理员的账号不该看到这一页，直接回打卡端 */
function goPublish() {
  if (!user.value?.is_admin) {
    router.replace('/')
    return
  }
  router.push('/publish')
}

// 管理员刚在后台绑定了易班 ID，缓存里的 is_admin 可能还是旧的
onMounted(async () => {
  try {
    const fresh = await me()
    user.value = fresh
    setUser(fresh)
  } catch (e) {
    /* 拦截器已处理 1001 */
  }
})
</script>

<style scoped>
.entry-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: #fff;
}

.sky {
  height: 300px;
  background: linear-gradient(175deg, #59c4f5 0%, #1ba0e6 58%, #0b78b3 100%);
  position: relative;
  overflow: hidden;
  border-radius: 0 0 50% 50% / 0 0 8% 8%;
}

.sky::after {
  content: '';
  position: absolute;
  left: 50%;
  bottom: -1px;
  transform: translateX(-50%);
  width: 130%;
  height: 70px;
  background: #fff;
  border-radius: 50% 50% 0 0 / 100% 100% 0 0;
}

.cloud {
  position: absolute;
  background: rgba(255, 255, 255, 0.17);
  border-radius: 50%;
}

.c1 { width: 150px; height: 150px; top: -56px; left: -40px; }
.c2 { width: 96px; height: 96px; top: 34px; right: -26px; background: rgba(255, 255, 255, 0.12); }

.sun {
  position: absolute;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  top: 28px;
  right: 46px;
  background: radial-gradient(circle, rgba(255, 244, 190, 0.95), rgba(255, 236, 150, 0.24) 68%, transparent 72%);
}

.bear-sit {
  position: absolute;
  left: 50%;
  bottom: 24px;
  transform: translateX(-50%);
  z-index: 1;
  animation: sit-float 4s ease-in-out infinite;
}

@keyframes sit-float {
  0%, 100% { transform: translateX(-50%) translateY(0); }
  50%      { transform: translateX(-50%) translateY(-6px); }
}

.entry-body {
  flex: 1;
  padding: 4px 22px 0;
  display: flex;
  flex-direction: column;
  align-items: stretch;
}

.entry-title {
  text-align: center;
  font-size: 20px;
  font-weight: 700;
  color: #17313f;
  letter-spacing: 1px;
  margin: 2px 0 6px;
}

.entry-sub {
  text-align: center;
  font-size: 12.5px;
  color: var(--text-3);
  margin: 0 0 22px;
}

.entry-btn {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  border: none;
  border-radius: 14px;
  padding: 15px 16px;
  margin-bottom: 14px;
  font-family: inherit;
  text-align: left;
  background: #fff;
  box-shadow: 0 6px 20px rgba(22, 96, 140, 0.10);
  border: 1px solid #e8f1f8;
  transition: transform 0.12s ease;
  cursor: pointer;
}

.entry-btn:active { transform: scale(0.985); }

.entry-btn.checkin .btn-icon {
  background: linear-gradient(140deg, #3cb9f3, #1088cd);
  box-shadow: 0 4px 12px rgba(27, 160, 230, 0.34);
}

.entry-btn.publish .btn-icon {
  background: linear-gradient(140deg, #34c98a, #109b64);
  box-shadow: 0 4px 12px rgba(25, 179, 107, 0.3);
}

.btn-icon {
  flex: none;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
}

.btn-text { flex: 1; display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.btn-title { font-size: 15.5px; font-weight: 600; color: #1f2d3d; }
.btn-desc { font-size: 11.5px; color: var(--text-3); overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.btn-arrow { color: #c2cfda; }

.entry-scope {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 11.5px;
  color: #6d8ba1;
  background: #f5fafd;
  border-radius: 9px;
  padding: 8px 12px;
  margin-top: 6px;
}

.entry-footer {
  margin-top: auto;
  text-align: center;
  font-size: 11px;
  color: #c6d2dc;
  padding: 26px 0 calc(18px + var(--safe-bottom));
  letter-spacing: 1px;
}
</style>
