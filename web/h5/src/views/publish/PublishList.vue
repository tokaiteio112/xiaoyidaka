<template>
  <div class="publish-page">
    <van-nav-bar title="打卡任务管理" left-arrow fixed placeholder @click-left="goBack">
      <template #right>
        <span class="nav-link" @click="reload">刷新</span>
      </template>
    </van-nav-bar>

    <div class="scope-bar">
      <span>{{ admin.real_name || admin.username }}</span>
      <span class="scope-tag">{{ admin.is_school_level ? '校级' : (admin.org_name || '院级') }}</span>
    </div>

    <div class="search">
      <van-search
        v-model="keyword"
        placeholder="搜索打卡任务名称"
        shape="round"
        @search="reload"
        @clear="reload"
      />
      <select v-model="statusFilter" class="status-select" @change="reload">
        <option value="">全部状态</option>
        <option value="1">已发布</option>
        <option value="0">未发布</option>
      </select>
    </div>

    <van-pull-refresh v-model="refreshing" @refresh="reload">
      <van-skeleton v-if="loading" title :row="8" style="padding: 0 16px" />

      <template v-else>
        <div v-for="task in list" :key="task.id" class="p-card">
          <div class="p-head">
            <span class="p-title">{{ task.title }}</span>
            <span class="p-status" :class="task.status ? 'on' : 'off'">
              {{ task.status ? '已发布' : '未发布' }}
            </span>
          </div>

          <div class="p-date">
            <van-icon name="clock-o" />
            {{ task.start_date }} 至 {{ task.end_date }}
            <span class="p-phase" :class="task.phase">{{ task.phase_text }}</span>
          </div>

          <div class="p-meta">
            <span><van-icon name="friends-o" /> {{ task.participant_count }} 人参与</span>
            <span>{{ task.record_count }} 次打卡</span>
            <span v-if="task.owner_org_name" class="owner">{{ task.owner_org_name }}</span>
          </div>

          <div v-if="task.slots?.length" class="p-slots">
            <span v-for="s in task.slots" :key="s.id" class="p-slot">
              {{ s.name }} {{ s.start_time }}-{{ s.end_time }}
            </span>
          </div>

          <div class="p-actions">
            <button class="pa" @click="openRecords(task)">记录</button>
            <button class="pa" @click="goCommunity(task)">社区</button>
            <button class="pa" @click="goCommunity(task, 'rank')">排行</button>
            <button class="pa" @click="goRule(task)">规则</button>
            <button class="pa" v-if="task.can_edit" @click="edit(task)">编辑</button>
            <button class="pa" @click="copy(task)">复制</button>
            <button class="pa" v-if="task.can_toggle" @click="toggle(task)">
              {{ task.status ? '停用' : '启用' }}
            </button>
            <button class="pa danger" v-if="task.can_delete" @click="remove(task)">删除</button>
          </div>
        </div>

        <div v-if="finished && !list.length" class="empty">
          <BearMascot variant="empty" :size="116" />
          <p>{{ keyword ? '没有匹配的任务' : '还没有发布过打卡活动' }}</p>
          <p class="empty-hint">点右下角的 + 新建一个</p>
        </div>

        <div v-if="list.length && finished" class="list-end">共 {{ total }} 个任务</div>
      </template>
    </van-pull-refresh>

    <button class="fab" @click="create">
      <van-icon name="plus" size="24" />
    </button>

    <!-- 打卡内容弹层（手机上直接看，不进后台） -->
    <van-popup v-model:show="showRecords" position="bottom" round :style="{ height: '74vh' }">
      <div class="rec">
        <div class="rec-head">
          <span>{{ recordTask?.title }} · 打卡记录</span>
          <van-icon name="cross" @click="showRecords = false" />
        </div>

        <div class="rec-body">
          <div v-for="r in records" :key="r.id" class="rec-row">
            <div class="rec-top">
              <span class="rec-name">{{ r.real_name }}</span>
              <span class="rec-slot">{{ r.slot_name }}</span>
              <span class="rec-date">{{ r.checkin_date }}</span>
            </div>
            <div v-if="r.content" class="rec-content">{{ r.content }}</div>
            <div v-if="r.images?.length" class="rec-images">
              <img v-for="(img, i) in r.images" :key="i" :src="img" alt="" />
            </div>
          </div>

          <van-empty v-if="!records.length" description="还没有打卡记录" image-size="90" />
          <div v-if="records.length" class="rec-more">
            <van-button size="small" plain round :loading="recLoading" @click="loadRecords">
              加载更多
            </van-button>
          </div>
        </div>
      </div>
    </van-popup>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showConfirmDialog, showToast } from 'vant'
import { preparePublish, getPublishAdmin } from '../../api/publishApi'
import request from '../../api/publish'
import BearMascot from '../../components/BearMascot.vue'

const router = useRouter()

const admin = ref(getPublishAdmin())
const list = ref([])
const total = ref(0)
const keyword = ref('')
const statusFilter = ref('')
const loading = ref(true)
const refreshing = ref(false)
const finished = ref(true)

const showRecords = ref(false)
const recordTask = ref(null)
const records = ref([])
const recPage = ref(1)
const recLoading = ref(false)
const recFinished = ref(false)

function goBack() {
  router.replace('/entry')
}

async function reload() {
  loading.value = true
  try {
    admin.value = await preparePublish()
    const data = await request.get('/tasks', {
      params: {
        keyword: keyword.value,
        status: statusFilter.value,
        page: 1,
        pageSize: 100,
      },
    })
    list.value = data.list || []
    total.value = data.total || 0
  } catch (e) {
    /* 拦截器已提示；403 时提示无权限 */
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

function create() {
  router.push('/publish/new')
}

function edit(task) {
  router.push(`/publish/${task.id}/edit`)
}

async function toggle(task) {
  const next = task.status ? 0 : 1
  const label = next ? '启用' : '停用'
  try {
    await showConfirmDialog({
      title: `${label}任务`,
      message: next
        ? '启用后学生就能在打卡端看到并参与这个任务。'
        : '停用后学生将看不到这个任务，已有的打卡记录会保留。',
    })
  } catch (e) {
    return
  }

  try {
    const res = await request.post(`/tasks/${task.id}/toggle`, { status: next })
    task.status = res.status
    showToast(`已${label}`)
  } catch (e) {
    /* ignore */
  }
}

async function copy(task) {
  try {
    await showConfirmDialog({
      title: '复制任务',
      message: '会克隆规则、日期和时段，不带打卡记录。复制后是未发布状态。',
    })
  } catch (e) {
    return
  }

  try {
    const res = await request.post(`/tasks/${task.id}/copy`)
    showToast('已复制')
    router.push(`/publish/${res.id}/edit`)
  } catch (e) {
    /* ignore */
  }
}

async function remove(task) {
  try {
    await showConfirmDialog({
      title: '删除任务',
      message: `「${task.title}」下的 ${task.record_count} 条打卡记录会一并删除，无法恢复。`,
      confirmButtonText: '确认删除',
      confirmButtonColor: '#ee0a24',
    })
  } catch (e) {
    return
  }

  try {
    await request.delete(`/tasks/${task.id}`)
    showToast('已删除')
    reload()
  } catch (e) {
    /* ignore */
  }
}

function goCommunity(task, tab) {
  router.push(`/tasks/${task.id}/community${tab ? '?tab=' + tab : ''}`)
}

function goRule(task) {
  router.push(`/tasks/${task.id}`)
}

async function openRecords(task) {
  recordTask.value = task
  records.value = []
  recPage.value = 1
  recFinished.value = false
  showRecords.value = true
  await loadRecords()
}

async function loadRecords() {
  if (recFinished.value) return
  recLoading.value = true
  try {
    const data = await request.get('/records', {
      params: { task_id: recordTask.value.id, page: recPage.value, pageSize: 10 },
    })
    const rows = data.list || []
    records.value = [...records.value, ...rows]
    recPage.value += 1
    recFinished.value = rows.length === 0 || records.value.length >= data.total
  } catch (e) {
    recFinished.value = true
  } finally {
    recLoading.value = false
  }
}

onMounted(reload)
</script>

<style scoped>
.publish-page {
  min-height: 100vh;
  background: var(--bg);
  padding-bottom: calc(90px + var(--safe-bottom));
}

.nav-link { font-size: 13px; color: var(--brand); }

.scope-bar {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  color: var(--text-3);
  padding: 10px 16px 0;
}

.scope-tag {
  background: var(--brand-light);
  color: var(--brand);
  border-radius: 6px;
  padding: 1px 7px;
  font-size: 11px;
}

.search { display: flex; align-items: center; gap: 8px; padding-right: 12px; }
.search :deep(.van-search) { flex: 1; padding: 10px 8px 10px 12px; background: transparent; }

.status-select {
  border: 1px solid #dce8f2;
  background: #fff;
  color: var(--text-2);
  font-size: 12px;
  padding: 6px 10px;
  border-radius: 8px;
  font-family: inherit;
}

.p-card {
  background: #fff;
  border-radius: 13px;
  margin: 10px 12px;
  padding: 13px;
  box-shadow: 0 2px 9px rgba(20, 50, 80, 0.05);
}

.p-head { display: flex; align-items: center; gap: 8px; }

.p-title {
  flex: 1;
  font-size: 15px;
  font-weight: 600;
  color: var(--text);
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.p-status {
  flex: none;
  font-size: 10px;
  border-radius: 5px;
  padding: 1px 7px;
  color: #fff;
}

.p-status.on { background: var(--ok); }
.p-status.off { background: #b7c3cd; }

.p-date {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 11.5px;
  color: var(--text-3);
  margin-top: 6px;
}

.p-phase { font-size: 10px; color: #c0ccd6; }

.p-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  font-size: 11px;
  color: var(--text-3);
  margin-top: 7px;
}

.p-meta span { display: inline-flex; align-items: center; gap: 3px; }
.owner { color: #c87a06; }

.p-slots { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }

.p-slot {
  font-size: 10.5px;
  color: #12608c;
  background: #eaf6ff;
  border-radius: 6px;
  padding: 2px 7px;
}

.p-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
  padding-top: 9px;
  border-top: 1px solid #f3f6f9;
}

.pa {
  border: none;
  background: var(--brand-light);
  color: var(--brand);
  border-radius: 7px;
  padding: 4px 10px;
  font-size: 11.5px;
  font-family: inherit;
}

.pa.danger { background: #fdecee; color: #ee0a24; }

.empty { text-align: center; padding: 40px 20px; color: var(--text-3); font-size: 13px; }
.empty .bear { margin: 0 auto; }
.empty p { margin: 8px 0 0; }
.empty-hint { font-size: 11.5px; color: #b7c3cd; }

.list-end { text-align: center; font-size: 11.5px; color: #b7c3cd; padding: 6px 0 12px; }

.fab {
  position: fixed;
  right: 18px;
  bottom: calc(24px + var(--safe-bottom));
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: none;
  background: linear-gradient(140deg, #3cb9f3, #1088cd);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 6px 18px rgba(16, 136, 205, 0.4);
  z-index: 20;
}

/* 记录弹层 */
.rec { height: 100%; display: flex; flex-direction: column; }

.rec-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 15px 16px 10px;
  font-size: 14.5px;
  font-weight: 600;
  color: #fff;
  border-bottom: 1px solid #f3f6f9;
  color: var(--text);
}

.rec-body { flex: 1; overflow-y: auto; padding: 12px 16px calc(16px + var(--safe-bottom)); }

.rec-row { background: #f8fafc; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; }

.rec-top { display: flex; align-items: center; gap: 8px; font-size: 12px; }
.rec-name { font-weight: 600; color: var(--text); }
.rec-slot { color: #12608c; background: #eaf6ff; border-radius: 5px; padding: 0 6px; font-size: 10.5px; }
.rec-date { margin-left: auto; color: var(--text-3); font-size: 11px; }

.rec-content { font-size: 12.5px; color: var(--text-2); margin-top: 6px; line-height: 1.65; }

.rec-images { display: flex; gap: 6px; margin-top: 7px; flex-wrap: wrap; }
.rec-images img { width: 62px; height: 62px; border-radius: 7px; object-fit: cover; }

.rec-more { text-align: center; padding: 8px 0 0; }
</style>
