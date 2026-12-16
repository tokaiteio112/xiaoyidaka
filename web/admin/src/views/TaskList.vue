<template>
  <div class="page-card">
    <div class="page-head">
      <h2>打卡任务</h2>
      <el-button type="primary" :icon="Plus" @click="$router.push('/tasks/new')">发布打卡任务</el-button>
    </div>

    <el-alert
      v-if="!isSchoolLevel"
      type="info"
      :closable="false"
      show-icon
      title="院级账号只能看到并管理本学院发布的任务；删除任务只有校级管理员可以操作。"
      style="margin-bottom: 14px"
    />

    <div class="toolbar">
      <el-input v-model="query.keyword" placeholder="搜索任务名称" clearable style="width: 240px" @keyup.enter="load" />
      <el-select v-model="query.status" placeholder="全部状态" clearable style="width: 140px" @change="load">
        <el-option label="已发布" :value="1" />
        <el-option label="未发布" :value="0" />
      </el-select>
      <el-button :icon="Search" @click="load">查询</el-button>
    </div>

    <el-table :data="list" v-loading="loading" border stripe>
      <el-table-column v-if="!isMobile" prop="id" label="序号" width="70" align="center" />
      <el-table-column label="任务名称" :min-width="isMobile ? 160 : 240">
        <template #default="{ row }">
          <div class="name-cell">
            <el-image v-if="row.cover" :src="row.cover" fit="cover" class="cover" />
            <div class="name-body">
              <div class="title">
                {{ row.title }}
                <el-tag size="small" :type="row.owner_org_id ? 'warning' : 'info'" effect="plain" class="org-tag">
                  {{ row.owner_org_id ? (row.owner_org_name || '院级') : '校级' }}
                </el-tag>
              </div>
              <div class="muted">{{ row.start_date }} ~ {{ row.end_date }}</div>
              <div v-if="row.slots?.length" class="slots">
                <span v-for="s in row.slots" :key="s.id" class="slot">{{ s.name }} {{ s.start_time }}-{{ s.end_time }}</span>
              </div>
              <div v-if="isMobile" class="m-tags">
                <el-tag size="small" :type="row.status ? 'success' : 'info'">{{ row.status ? '已发布' : '未发布' }}</el-tag>
                <el-tag size="small" type="warning" effect="plain">{{ row.phase_text }}</el-tag>
              </div>
            </div>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" label="参与人数" width="100" align="center">
        <template #default="{ row }">{{ row.participant_count }}</template>
      </el-table-column>
      <el-table-column v-if="!isMobile" label="打卡次数" width="100" align="center">
        <template #default="{ row }">{{ row.record_count }}</template>
      </el-table-column>
      <el-table-column v-if="!isMobile" label="状态" width="100" align="center">
        <template #default="{ row }">
          <el-tag size="small" :type="row.status ? 'success' : 'info'">{{ row.status ? '已发布' : '未发布' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" label="进度" width="90" align="center">
        <template #default="{ row }">
          <el-tag size="small" effect="plain" :type="phaseType(row.phase)">{{ row.phase_text }}</el-tag>
        </template>
      </el-table-column>

      <el-table-column label="操作" :width="isMobile ? 116 : 300" :fixed="isMobile ? false : 'right'" align="center">
        <template #default="{ row }">
          <el-button v-if="isMobile" link type="primary" @click="$router.push(`/records?task_id=${row.id}`)">记录</el-button>
          <el-dropdown trigger="click" @command="(cmd) => onCommand(cmd, row)">
            <el-button link type="primary">{{ isMobile ? '更多' : '更多操作' }}<el-icon><ArrowDown /></el-icon></el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item v-if="!isMobile" command="records">打卡记录</el-dropdown-item>
                <el-dropdown-item command="stats">打卡排行</el-dropdown-item>
                <el-dropdown-item command="like">点赞排行</el-dropdown-item>
                <el-dropdown-item command="edit" :disabled="!row.can_edit" divided>编辑</el-dropdown-item>
                <el-dropdown-item command="copy">复制任务</el-dropdown-item>
                <el-dropdown-item command="toggle" :disabled="!row.can_toggle">
                  {{ row.status ? '停用' : '启用' }}
                </el-dropdown-item>
                <el-dropdown-item command="delete" :disabled="!row.can_delete" divided>删除</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination
      v-model:current-page="query.page"
      v-model:page-size="query.pageSize"
      :total="total"
      :layout="isMobile ? 'prev, pager, next' : 'total, sizes, prev, pager, next'"
      :pager-count="isMobile ? 5 : 7"
      :page-sizes="[15, 30, 50]"
      style="margin-top: 16px; justify-content: flex-end"
      @change="load"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { taskCopy, taskDelete, taskList, taskToggle } from '../api'
import { useIsMobile } from '../utils/breakpoint'

const router = useRouter()
const isMobile = useIsMobile()

const admin = JSON.parse(localStorage.getItem('admin_info') || '{}')
const isSchoolLevel = computed(() => admin.is_school_level === true)

const query = reactive({ keyword: '', status: '', page: 1, pageSize: 15 })
const list = ref([])
const total = ref(0)
const loading = ref(false)

function phaseType(phase) {
  return { ongoing: 'success', upcoming: 'warning', ended: 'info' }[phase] || 'info'
}

async function load() {
  loading.value = true
  try {
    const data = await taskList(query)
    list.value = data.list
    total.value = data.total
  } finally {
    loading.value = false
  }
}

async function onCommand(cmd, row) {
  if (cmd === 'records') return router.push(`/records?task_id=${row.id}`)
  if (cmd === 'stats') return router.push(`/stats/checkin?task_id=${row.id}`)
  if (cmd === 'like') return router.push(`/stats/like?task_id=${row.id}`)

  if (cmd === 'edit') {
    if (!row.can_edit) return ElMessage.warning('校级账号只能停用院级任务，不能修改内容')
    return router.push(`/tasks/${row.id}/edit`)
  }

  if (cmd === 'copy') {
    try {
      await ElMessageBox.confirm('会克隆规则、日期和时段，不带打卡记录，复制后为未发布状态。', '复制任务')
    } catch (e) {
      return
    }
    const data = await taskCopy(row.id)
    ElMessage.success('已复制')
    return router.push(`/tasks/${data.id}/edit`)
  }

  if (cmd === 'toggle') {
    if (!row.can_toggle) return ElMessage.warning('只能启停自己学院的任务')
    const next = row.status ? 0 : 1
    const label = next ? '启用' : '停用'
    try {
      await ElMessageBox.confirm(
        next ? '启用后学生能在打卡端看到并参与这个任务。' : '停用后学生将看不到这个任务，已有记录保留。',
        `${label}任务`,
      )
    } catch (e) {
      return
    }
    await taskToggle(row.id, next)
    ElMessage.success(`已${label}`)
    return load()
  }

  if (cmd === 'delete') {
    if (!row.can_delete) return ElMessage.warning('只有校级管理员可以删除任务')
    try {
      await ElMessageBox.confirm(
        `「${row.title}」下的 ${row.record_count} 条打卡记录和点赞会一并删除，无法恢复。确定删除？`,
        '删除任务',
        { type: 'warning', confirmButtonText: '确认删除', confirmButtonClass: 'el-button--danger' },
      )
    } catch (e) {
      return
    }
    await taskDelete(row.id)
    ElMessage.success('已删除')
    return load()
  }
}

onMounted(load)
</script>

<style scoped>
.name-cell { display: flex; gap: 10px; align-items: center; }
.cover { width: 54px; height: 40px; border-radius: 4px; flex: none; }
.name-body { min-width: 0; }
.title { font-size: 14px; }
.org-tag { margin-left: 6px; vertical-align: middle; }

.slots { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
.slot { font-size: 11px; color: #12608c; background: #eaf6ff; border-radius: 4px; padding: 0 5px; }

.m-tags { margin-top: 5px; display: flex; gap: 5px; flex-wrap: wrap; }
</style>
