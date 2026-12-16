<template>
  <el-container class="layout">
    <!-- 桌面：左侧固定导航 -->
    <el-aside v-if="!isMobile" width="216px" class="aside">
      <div class="brand">
        <img class="mark" :src="bearAvatar" alt="小易" />
        <span class="name">小易打卡</span>
      </div>

      <el-menu
        :default-active="activeMenu"
        router
        class="menu"
        background-color="#0f2b3d"
        text-color="#c9d6de"
        active-text-color="#fff"
      >
        <el-menu-item v-for="item in menus" :key="item.index" :index="item.index">
          <el-icon><component :is="item.icon" /></el-icon><span>{{ item.label }}</span>
        </el-menu-item>
      </el-menu>
    </el-aside>

    <el-container class="body">
      <el-header class="header">
        <!-- 手机：抽屉导航 -->
        <el-icon v-if="isMobile" class="menu-toggle" :size="22" @click="drawer = true">
          <Expand />
        </el-icon>
        <div class="crumb">{{ title }}</div>
        <el-dropdown @command="onCommand">
          <span class="user">
            <el-avatar :size="28" class="avatar">{{ initial }}</el-avatar>
            <span class="user-name">{{ admin.real_name || admin.username }}</span>
            <!-- 两级发布：先看清自己是校级还是院级，再看列表 -->
            <el-tag size="small" :type="admin.is_school_level ? 'info' : 'warning'" effect="plain">
              {{ admin.is_school_level ? '校级' : (admin.org_name || '院级') }}
            </el-tag>
            <el-icon><ArrowDown /></el-icon>
          </span>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item command="logout">退出登录</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </el-header>

      <el-main class="main">
        <router-view />
      </el-main>
    </el-container>

    <!-- 手机抽屉：同一份菜单，点完自动收起 -->
    <el-drawer
      v-model="drawer"
      direction="ltr"
      size="228px"
      :with-header="false"
      class="nav-drawer"
    >
      <div class="drawer-inner">
        <div class="brand">
          <img class="mark" :src="bearAvatar" alt="小易" />
          <span class="name">小易打卡</span>
        </div>
        <el-menu
          :default-active="activeMenu"
          router
          class="menu"
          background-color="#0f2b3d"
          text-color="#c9d6de"
          active-text-color="#fff"
          @select="drawer = false"
        >
          <el-menu-item v-for="item in menus" :key="item.index" :index="item.index">
            <el-icon><component :is="item.icon" /></el-icon><span>{{ item.label }}</span>
          </el-menu-item>
        </el-menu>
      </div>
    </el-drawer>
  </el-container>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessageBox } from 'element-plus'
import {
  ArrowDown, Calendar, DataLine, Expand, Medal, Picture, Setting, Tickets, UserFilled, View,
} from '@element-plus/icons-vue'
import { logout, profile } from '../api'
import { useIsMobile } from '../utils/breakpoint'
import bearAvatar from '../assets/bear-avatar.png'

const route = useRoute()
const router = useRouter()
const isMobile = useIsMobile()

const admin = ref(JSON.parse(localStorage.getItem('admin_info') || '{}'))
const drawer = ref(false)

// localstorage 里的资料可能过期（后台刚改了学院/权限），开机校正一次
onMounted(async () => {
  try {
    const fresh = await profile()
    admin.value = fresh
    localStorage.setItem('admin_info', JSON.stringify(fresh))
  } catch (e) {
    /* 令牌失效时由 request 拦截器跳登录 */
  }
})

const title = computed(() => route.meta.title || '小易打卡')
const activeMenu = computed(() => '/' + (route.path.split('/')[1] || 'dashboard'))
const initial = computed(() => (admin.value.real_name || admin.value.username || '管').slice(0, 1))

const isSchoolLevel = computed(() => admin.value.is_school_level === true)

// 桌面侧栏和手机抽屉共用一份菜单定义，省得两边漏改
const menus = computed(() => {
  const list = [
    { index: '/dashboard', label: '概览', icon: DataLine },
    { index: '/tasks', label: '打卡任务', icon: Tickets },
    { index: '/records', label: '打卡记录', icon: Tickets },
    { index: '/stats/checkin', label: '打卡排行', icon: Medal },
    { index: '/stats/like', label: '点赞排行', icon: View },
    { index: '/stats/views', label: '访问统计', icon: Calendar },
  ]
  // 宣传位与系统设置是校级专属能力，院级打开只会收到 403
  if (isSchoolLevel.value) list.push({ index: '/banners', label: '宣传位', icon: Picture })
  list.push({ index: '/accounts', label: '用户权限', icon: UserFilled })
  if (isSchoolLevel.value) list.push({ index: '/config', label: '打卡设置', icon: Setting })
  return list
})

async function onCommand(cmd) {
  if (cmd !== 'logout') return
  await ElMessageBox.confirm('确定退出登录吗？', '提示', { type: 'warning' })
  try { await logout() } catch (e) { /* 忽略 */ }
  localStorage.removeItem('admin_token')
  localStorage.removeItem('admin_info')
  router.replace('/login')
}
</script>

<style scoped>
.layout { height: 100vh; height: 100dvh; }

.aside { background: #0f2b3d; display: flex; flex-direction: column; }

.brand {
  height: 60px;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 0 20px;
  color: #fff;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  flex: none;
}

.mark {
  width: 30px; height: 30px; flex: none;
  border-radius: 50%; background: #eaf7ff; object-fit: cover;
}

.name { font-size: 15px; letter-spacing: 1px; }

.menu { border: none; flex: 1; }
.menu :deep(.el-menu-item.is-active) { background: var(--brand) !important; }

.header {
  background: #fff;
  display: flex;
  align-items: center;
  gap: 10px;
  border-bottom: 1px solid #e9edf2;
  flex: none;
}

.menu-toggle { cursor: pointer; color: #303133; flex: none; }

.crumb { font-size: 15px; font-weight: 600; flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.user { display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 14px; flex: none; }
.avatar { background: var(--brand); }

.main { padding: 18px; overflow-y: auto; -webkit-overflow-scrolling: touch; }

.drawer-inner { height: 100%; background: #0f2b3d; display: flex; flex-direction: column; }
.drawer-inner .brand { padding-left: 16px; }

/* 手机：整体收窄间距，顶部栏别把标题挤没了 */
@media (max-width: 767px) {
  .header { padding: 0 12px; height: 50px; }
  .crumb { font-size: 15px; }
  .user-name { display: none; }
  .main { padding: 10px; }
}
</style>

<style>
/* 抽屉里的菜单是 el-drawer 的子节点，scoped 够不到，单独给一份 */
.nav-drawer .el-drawer__body { padding: 0; }
.nav-drawer .el-menu { border-right: none; }
.nav-drawer .el-menu-item.is-active { background: var(--brand) !important; }
</style>
