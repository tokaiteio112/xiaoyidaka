import { createRouter, createWebHashHistory } from 'vue-router'
import { getToken } from '../api/request'

const routes = [
  { path: '/login', name: 'login', component: () => import('../views/Login.vue'), meta: { public: true } },
  {
    path: '/',
    component: () => import('../layouts/MainLayout.vue'),
    redirect: '/dashboard',
    children: [
      { path: 'dashboard', name: 'dashboard', component: () => import('../views/Dashboard.vue'), meta: { title: '概览' } },
      { path: 'tasks', name: 'tasks', component: () => import('../views/TaskList.vue'), meta: { title: '打卡任务' } },
      { path: 'tasks/new', name: 'taskNew', component: () => import('../views/TaskEdit.vue'), meta: { title: '发布打卡任务' } },
      { path: 'tasks/:id/edit', name: 'taskEdit', component: () => import('../views/TaskEdit.vue'), meta: { title: '编辑打卡任务' } },
      { path: 'records', name: 'records', component: () => import('../views/RecordList.vue'), meta: { title: '打卡记录' } },
      { path: 'stats/checkin', name: 'statsCheckin', component: () => import('../views/StatsCheckin.vue'), meta: { title: '打卡排行' } },
      { path: 'stats/like', name: 'statsLike', component: () => import('../views/StatsLike.vue'), meta: { title: '点赞排行' } },
      { path: 'stats/views', name: 'statsViews', component: () => import('../views/StatsViews.vue'), meta: { title: '访问统计' } },
      { path: 'banners', name: 'banners', component: () => import('../views/BannerManage.vue'), meta: { title: '宣传位管理' } },
      { path: 'accounts', name: 'accounts', component: () => import('../views/Accounts.vue'), meta: { title: '用户权限' } },
      { path: 'config', name: 'config', component: () => import('../views/Settings.vue'), meta: { title: '打卡设置' } },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/dashboard' },
]

const router = createRouter({
  history: createWebHashHistory(),
  routes,
})

router.beforeEach((to) => {
  if (to.meta.public) return true
  if (!getToken()) return { path: '/login', query: { redirect: to.fullPath } }
  return true
})

export default router
