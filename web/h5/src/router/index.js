import { createRouter, createWebHashHistory } from 'vue-router'
import { getToken } from '../api/request'

const routes = [
  { path: '/login', name: 'login', component: () => import('../views/Login.vue'), meta: { public: true } },
  { path: '/entry', name: 'entry', component: () => import('../views/Entry.vue'), meta: { title: '选择入口' } },

  // 打卡端
  { path: '/', name: 'home', component: () => import('../views/Home.vue'), meta: { title: '我的打卡任务' } },
  { path: '/tasks/:id', name: 'taskDetail', component: () => import('../views/TaskDetail.vue'), meta: { title: '打卡规则' } },
  { path: '/tasks/:id/calendar', name: 'calendar', component: () => import('../views/Calendar.vue'), meta: { title: '打卡日历' } },
  { path: '/tasks/:id/community', name: 'community', component: () => import('../views/Community.vue'), meta: { title: '社区 / 排行' } },

  // 发布端（用后台接口，令牌由 Publisher 换取）
  { path: '/publish', name: 'publishList', component: () => import('../views/publish/PublishList.vue'), meta: { title: '打卡任务管理' } },
  { path: '/publish/new', name: 'publishNew', component: () => import('../views/publish/PublishEdit.vue'), meta: { title: '发布打卡活动' } },
  { path: '/publish/:id/edit', name: 'publishEdit', component: () => import('../views/publish/PublishEdit.vue'), meta: { title: '编辑打卡活动' } },

  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({
  history: createWebHashHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach((to) => {
  if (to.meta.public) return true
  if (!getToken()) return { path: '/login', query: { redirect: to.fullPath } }
  return true
})

export default router
