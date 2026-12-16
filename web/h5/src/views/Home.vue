<template>
  <div class="home">
    <!-- 顶部主视觉 -->
    <div class="hero">
      <div class="hero-deco d1"></div>
      <div class="hero-deco d2"></div>

      <div class="hero-top">
        <div class="hero-title">
          <div class="slogan">我要坚持来打卡</div>
          <div class="slogan-sub">每天进步一点点</div>
        </div>
        <div class="hero-bear">
          <BearMascot variant="hero" :size="92" halo />
        </div>
      </div>
    </div>

    <!-- 个人统计（放在 hero 外面：hero 有 overflow:hidden，卡片会被切掉下半截） -->
    <div class="stats">
      <div class="stat-day">
        <div class="stat-week">{{ weekday }}</div>
        <div class="stat-date">{{ ymdDot(date) }}</div>
      </div>
      <div class="stat-item">
        <div class="stat-num">{{ todayDone }}</div>
        <div class="stat-label">今日打卡</div>
      </div>
      <div class="stat-item">
        <div class="stat-num">{{ totalDone }}</div>
        <div class="stat-label">历史打卡</div>
      </div>
      <div class="stat-user" @click="showActions = true">
        <van-icon name="user-circle-o" size="24" />
      </div>
    </div>

    <!-- 宣传位 -->
    <div v-if="banners.length" class="banners">
      <div
        v-for="banner in banners"
        :key="banner.id"
        class="banner"
        :style="banner.image ? { backgroundImage: `url(${banner.image})` } : null"
        @click="openBanner(banner)"
      >
        <template v-if="!banner.image">
          <div class="banner-text">
            <div class="banner-title">{{ banner.title }}</div>
            <div v-if="banner.subtitle" class="banner-sub">{{ banner.subtitle }}</div>
          </div>
          <BearMascot variant="head" :size="46" class="banner-bear" />
        </template>
      </div>
    </div>

    <!-- 任务列表 -->
    <div class="section-head">
      <span class="section-title">我的打卡任务</span>
      <span class="section-count">{{ tasks.length }} 个</span>
    </div>

    <van-pull-refresh v-model="refreshing" @refresh="load">
      <van-skeleton v-if="firstLoading" title :row="6" style="padding: 0 16px" />

      <template v-else>
        <div
          v-for="task in tasks"
          :key="task.id"
          class="task-card"
          :class="{ dim: task.phase === 'ended' }"
          @click="goDetail(task.id)"
        >
          <div class="task-main">
            <div class="task-head">
              <div class="task-title">{{ task.title }}</div>
              <span class="phase" :class="task.phase">{{ task.phase_text }}</span>
            </div>

            <div class="task-date">
              <van-icon name="clock-o" />
              {{ task.start_date }} 至 {{ task.end_date }}
            </div>

            <div class="task-links" @click.stop>
              <router-link v-if="communityEnabled" :to="`/tasks/${task.id}/community`" class="tlink">社区</router-link>
              <router-link v-if="communityEnabled" :to="`/tasks/${task.id}/community?tab=rank`" class="tlink">排行</router-link>
              <router-link :to="`/tasks/${task.id}/calendar`" class="tlink">打卡日历</router-link>
              <router-link :to="`/tasks/${task.id}`" class="tlink">打卡规则</router-link>
            </div>

            <div class="task-meta">
              <span class="person"><van-icon name="friends-o" /> {{ task.participant_count }}人参与活动</span>
              <span class="slots" v-if="task.slot_names?.length">{{ task.slot_names.join(' · ') }}</span>
            </div>
          </div>

          <div class="task-side">
            <div class="cover" :style="coverStyle(task)">
              <BearMascot v-if="!task.cover" variant="head" :size="40" />
            </div>
            <div class="progress" :class="{ done: task.today_total && task.today_done >= task.today_total }">
              <span class="p-num">{{ task.today_done }}/{{ task.today_total }}</span>
              <span class="p-arrow"><van-icon name="arrow" /></span>
            </div>
          </div>
        </div>

        <div v-if="!tasks.length" class="empty">
          <BearMascot variant="empty" :size="120" />
          <p class="empty-text">暂时还没有可以参与的任务</p>
          <p class="empty-hint">学校发布新的打卡活动后会出现在这里</p>
        </div>
      </template>
    </van-pull-refresh>

    <div class="footer-tip">小易打卡 · 每天一点点</div>

    <van-action-sheet
      v-model:show="showActions"
      :actions="actions"
      cancel-text="取消"
      @select="onAction"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showConfirmDialog, showToast } from 'vant'
import { logout, me, taskList } from '../api'
import { getUser, setUser, weekdayText, ymd, ymdDot } from '../utils/user'
import BearMascot from '../components/BearMascot.vue'

const router = useRouter()

const tasks = ref([])
const banners = ref([])
const date = ref(ymd())
const weekday = ref(weekdayText())
const todayDone = ref(0)
const totalDone = ref(0)
const refreshing = ref(false)
const firstLoading = ref(true)
const showActions = ref(false)
const communityEnabled = ref(true)

const user = ref(getUser())

/**
 * 管理员手机上多一个「进入发布端」；
 * 普通学生只有退出登录。
 */
const actions = computed(() => {
  const list = []
  if (user.value?.is_admin) {
    list.push({ name: '发布打卡活动', key: 'publish', icon: 'edit' })
  }
  list.push({ name: '退出登录', key: 'logout', icon: 'close' })
  return list
})

function coverStyle(task) {
  if (task.cover) {
    return { backgroundImage: `url(${task.cover})`, backgroundSize: 'cover', backgroundPosition: 'center' }
  }
  return { background: 'linear-gradient(140deg,#eaf7ff,#cfeafd)' }
}

async function load() {
  try {
    const data = await taskList()
    tasks.value = data.tasks || []
    banners.value = data.banners || []
    date.value = data.date || ymd()
    weekday.value = data.weekday || weekdayText()
    todayDone.value = data.today_done || 0
    totalDone.value = data.total_done || 0
    communityEnabled.value = data.community_enabled !== false
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    refreshing.value = false
    firstLoading.value = false
  }
}

function goDetail(id) {
  router.push(`/tasks/${id}`)
}

function openBanner(banner) {
  if (banner.link_url) {
    window.location.href = banner.link_url
  }
}

async function onAction(action) {
  showActions.value = false

  if (action.key === 'publish') {
    return router.push('/publish')
  }

  if (action.key === 'logout') {
    try {
      await showConfirmDialog({ title: '退出登录', message: '确定要退出当前账号吗？' })
    } catch (e) {
      return
    }
    try { await logout() } catch (e) { /* ignore */ }
    localStorage.removeItem('h5_token')
    localStorage.removeItem('h5_user')
    localStorage.removeItem('publish_token')
    router.replace('/login')
  }
}

onMounted(async () => {
  load()

  // 本地缓存的用户可能过期（后台刚绑定了发布权限），校正一次
  try {
    const fresh = await me()
    user.value = fresh
    setUser(fresh)
  } catch (e) {
    /* ignore */
  }
})
</script>

<style scoped>
.home {
  min-height: 100vh;
  background: var(--bg);
  padding-bottom: calc(28px + var(--safe-bottom));
}

.hero {
  position: relative;
  padding: calc(18px + var(--safe-top)) 16px 0;
  background: linear-gradient(160deg, #3fb8f2 0%, #1ba0e6 46%, #0a6fa8 100%);
  border-radius: 0 0 22px 22px;
  overflow: hidden;
}

.hero-deco {
  position: absolute;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.09);
  pointer-events: none;
}

.d1 { width: 190px; height: 190px; top: -86px; right: -52px; }
.d2 { width: 120px; height: 120px; top: 46px; left: -56px; background: rgba(255, 255, 255, 0.07); }

.hero-top {
  position: relative;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  color: #fff;
  min-height: 78px;
}

.slogan { font-size: 17px; font-weight: 700; letter-spacing: 1px; }
.slogan-sub { font-size: 12px; opacity: 0.88; margin-top: 5px; letter-spacing: 0.5px; }

.hero-bear { margin-top: -6px; }

.stats {
  position: relative;
  display: flex;
  align-items: center;
  gap: 6px;
  background: #fff;
  border-radius: 14px;
  padding: 12px 14px;
  margin: -24px 16px 0;
  box-shadow: 0 6px 20px rgba(9, 84, 128, 0.16);
}

.stat-day {
  padding-right: 12px;
  margin-right: 4px;
  border-right: 1px solid var(--line);
  min-width: 72px;
}

.stat-week { font-size: 13px; font-weight: 600; color: var(--text); }
.stat-date { font-size: 11px; color: var(--text-3); margin-top: 3px; }

.stat-item { flex: 1; text-align: center; }
.stat-num { font-size: 19px; font-weight: 700; color: var(--brand); line-height: 1.15; }
.stat-label { font-size: 11px; color: var(--text-3); margin-top: 3px; }

.stat-user {
  color: #b9c6d2;
  padding-left: 4px;
  display: flex;
  align-items: center;
}

.banners { padding: 22px 12px 0; }

.banner {
  border-radius: 12px;
  min-height: 68px;
  margin-bottom: 10px;
  padding: 12px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  background-size: cover;
  background-position: center;
  background-color: #eaf6ff;
  overflow: hidden;
}

.banner-title { font-size: 14px; font-weight: 600; color: #12608c; }
.banner-sub { font-size: 12px; color: #4f83a2; margin-top: 5px; }
.banner-bear { flex: none; margin: -8px -4px -10px 8px; opacity: 0.96; }

.section-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  padding: 8px 16px 2px;
}

.section-title { font-size: 15px; font-weight: 700; color: var(--text); }
.section-count { font-size: 12px; color: var(--text-3); }

.task-card {
  display: flex;
  gap: 10px;
  background: #fff;
  border-radius: 14px;
  margin: 10px 12px;
  padding: 13px 12px;
  box-shadow: 0 2px 10px rgba(20, 50, 80, 0.05);
}

.task-card.dim { opacity: 0.62; }

.task-main { flex: 1; min-width: 0; }

.task-head { display: flex; align-items: center; gap: 8px; }

.task-title {
  font-size: 15px;
  font-weight: 600;
  color: var(--text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.phase {
  flex: none;
  font-size: 10px;
  padding: 1px 6px;
  border-radius: 5px;
  color: #fff;
  background: #b7c3cd;
}

.phase.ongoing { background: var(--ok); }
.phase.upcoming { background: var(--warn); }

.task-date {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  color: var(--text-3);
  margin-top: 6px;
}

.task-links {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 8px;
}

.tlink {
  font-size: 11.5px;
  color: var(--brand);
  padding: 2px 8px;
  border-radius: 8px;
  background: var(--brand-light);
}

.task-meta {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  font-size: 11px;
  color: var(--text-3);
}

.person { display: inline-flex; align-items: center; gap: 3px; flex: none; }
.slots { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }

.task-side {
  flex: none;
  width: 76px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}

.cover {
  width: 64px;
  height: 64px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  background-size: cover;
  background-position: center;
}

.progress {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  color: #fff;
  background: linear-gradient(120deg, #ff9d3d, #ff7a1a);
  border-radius: 20px;
  padding: 3px 9px;
  box-shadow: 0 2px 8px rgba(255, 122, 26, 0.28);
}

.progress.done { background: linear-gradient(120deg, #26c97c, #12a862); box-shadow: 0 2px 8px rgba(18, 168, 98, 0.26); }

.p-num { font-weight: 600; letter-spacing: 0.3px; }
.p-arrow { display: inline-flex; font-size: 10px; opacity: 0.9; }

.empty { text-align: center; padding: 36px 20px 10px; }
.empty .bear { margin: 0 auto; }
.empty-text { font-size: 14px; font-weight: 600; color: var(--text-2); margin: 10px 0 0; }
.empty-hint { font-size: 12px; color: var(--text-3); margin: 6px 0 0; }

.footer-tip {
  text-align: center;
  font-size: 11px;
  color: #c3ced8;
  padding: 18px 0 0;
  letter-spacing: 1px;
}
</style>
