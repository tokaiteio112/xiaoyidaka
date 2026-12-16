<template>
  <div class="page-card">
    <div class="page-head">
      <h2>打卡记录</h2>
      <div>
        <el-button :icon="Download" :loading="exporting" @click="exportCsv">导出 CSV</el-button>
      </div>
    </div>

    <div class="toolbar">
      <el-select v-model="query.task_id" placeholder="全部任务" clearable filterable style="width: 220px" @change="reload">
        <el-option v-for="t in tasks" :key="t.id" :label="t.title" :value="t.id" />
      </el-select>
      <el-input v-model="query.keyword" placeholder="姓名 / 学号" clearable style="width: 200px" @keyup.enter="reload" />
      <el-select v-model="query.college" placeholder="全部学院" clearable filterable style="width: 180px" @change="reload">
        <el-option v-for="c in colleges" :key="c.org_id" :label="c.name" :value="c.name" />
      </el-select>
      <el-date-picker
        v-model="dateRange"
        type="daterange"
        value-format="YYYY-MM-DD"
        start-placeholder="开始日期"
        end-placeholder="结束日期"
        style="width: 250px"
        @change="reload"
      />
      <el-button :icon="Search" @click="reload">查询</el-button>
    </div>

    <el-table :data="list" v-loading="loading" border stripe>
      <el-table-column v-if="!isMobile" label="打卡人" min-width="150">
        <template #default="{ row }">
          <div class="user-cell">
            <el-avatar :size="30" class="avatar">{{ (row.real_name || '?').slice(0, 1) }}</el-avatar>
            <div>
              <div>{{ row.real_name }}</div>
              <div class="muted">{{ row.student_no || '—' }}</div>
            </div>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" prop="task_title" label="任务" min-width="150" show-overflow-tooltip />
      <el-table-column v-if="!isMobile" prop="college" label="学院" width="130" show-overflow-tooltip />
      <el-table-column v-if="!isMobile" prop="class_name" label="班级" width="130" show-overflow-tooltip />
      <el-table-column prop="slot_name" label="时段" width="110" />
      <el-table-column prop="checkin_date" label="打卡日期" width="110" />
      <el-table-column label="内容" :min-width="isMobile ? 120 : 200">
        <template #default="{ row }">
          <div class="content-cell">
            <div v-if="row.content" class="content-text">{{ row.content }}</div>
            <div v-if="row.images?.length" class="thumbs">
              <el-image
                v-for="(img, i) in row.images.slice(0, 3)"
                :key="i"
                :src="img"
                :preview-src-list="row.images"
                :initial-index="i"
                fit="cover"
                class="thumb"
                preview-teleported
              />
              <span v-if="row.images.length > 3" class="muted">+{{ row.images.length - 3 }}</span>
            </div>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" prop="like_count" label="获赞" width="70" align="center" />
      <el-table-column v-if="!isMobile" label="提交时间" width="140">
        <template #default="{ row }">{{ row.created_at?.slice(5, 16) }}</template>
      </el-table-column>
      <el-table-column label="操作" width="80" align="center">
        <template #default="{ row }">
          <el-button link type="danger" @click="remove(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination
      v-model:current-page="query.page"
      v-model:page-size="query.pageSize"
      :total="total"
      :layout="isMobile ? 'prev, pager, next' : 'total, sizes, prev, pager, next'"
      :pager-count="isMobile ? 5 : 7"
      :page-sizes="[15, 30, 50, 100]"
      style="margin-top: 16px; justify-content: flex-end"
      @change="load"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Download, Search } from '@element-plus/icons-vue'
import { orgColleges, recordDelete, recordExport, recordList, taskList } from '../api'
import { useIsMobile } from '../utils/breakpoint'

const route = useRoute()
const isMobile = useIsMobile()

const admin = JSON.parse(localStorage.getItem('admin_info') || '{}')
const canDelete = computed(() => admin.is_school_level === true)

const tasks = ref([])
const colleges = ref([])
const dateRange = ref([])
const list = ref([])
const total = ref(0)
const loading = ref(false)
const exporting = ref(false)

const query = reactive({
  task_id: route.query.task_id ? Number(route.query.task_id) : '',
  keyword: '',
  college: '',
  date_from: '',
  date_to: '',
  page: 1,
  pageSize: 15,
})

function syncDates() {
  query.date_from = dateRange.value?.[0] || ''
  query.date_to = dateRange.value?.[1] || ''
}

async function load() {
  syncDates()
  loading.value = true
  try {
    const params = { ...query }
    if (!params.task_id) delete params.task_id
    const data = await recordList(params)
    list.value = data.list
    total.value = data.total
  } finally {
    loading.value = false
  }
}

function reload() {
  query.page = 1
  load()
}

async function remove(row) {
  if (!canDelete.value) {
    return ElMessage.warning('只有校级管理员可以删除打卡记录')
  }
  try {
    await ElMessageBox.confirm(
      `删除「${row.real_name}」在 ${row.checkin_date} 的这条打卡记录？删除后无法恢复。`,
      '删除记录',
      { type: 'warning', confirmButtonText: '确认删除' },
    )
  } catch (e) {
    return
  }
  await recordDelete(row.id)
  ElMessage.success('已删除')
  load()
}

function downloadBlob(blob, filename) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function exportCsv() {
  syncDates()
  exporting.value = true
  try {
    const params = { ...query }
    delete params.page
    delete params.pageSize
    if (!params.task_id) delete params.task_id
    const blob = await recordExport(params)
    downloadBlob(blob, `打卡记录_${new Date().toISOString().slice(0, 10)}.csv`)
    ElMessage.success('已导出')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    exporting.value = false
  }
}

onMounted(async () => {
  load()

  taskList({ page: 1, pageSize: 100 })
    .then((data) => { tasks.value = data.list || [] })
    .catch(() => {})

  // 记录里的 college 是学生资料里的学院名，筛选用名称匹配
  orgColleges()
    .then((rows) => { colleges.value = rows || [] })
    .catch(() => {})
})
</script>

<style scoped>
.user-cell { display: flex; align-items: center; gap: 8px; }
.avatar { background: var(--brand); flex: none; }
.content-cell { font-size: 13px; }
.content-text { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.thumbs { display: flex; gap: 5px; margin-top: 4px; align-items: center; }
.thumb { width: 34px; height: 34px; border-radius: 4px; }
</style>
