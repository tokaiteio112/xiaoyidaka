<template>
  <div class="page-card">
    <div class="page-head">
      <h2>打卡排行榜</h2>
      <el-button :icon="Download" :loading="exporting" :disabled="!taskId" @click="exportCsv">导出排行</el-button>
    </div>

    <div class="toolbar">
      <el-select v-model="taskId" placeholder="选择打卡任务" filterable style="width: 260px" @change="load">
        <el-option v-for="t in tasks" :key="t.id" :label="t.title" :value="t.id" />
      </el-select>
      <el-select v-model="orgId" placeholder="全校" clearable filterable style="width: 180px" @change="load">
        <el-option v-for="c in colleges" :key="c.org_id" :label="c.name" :value="c.org_id" />
      </el-select>
    </div>

    <el-empty v-if="!taskId" description="请选择要查看的任务" />

    <template v-else>
      <el-row :gutter="14" class="summary">
        <el-col :xs="12" :sm="6">
          <div class="mini">
            <div class="mini-value">{{ data.summary?.participant_count ?? 0 }}</div>
            <div class="mini-label">参与人数</div>
          </div>
        </el-col>
        <el-col :xs="12" :sm="6">
          <div class="mini">
            <div class="mini-value">{{ data.summary?.record_count ?? 0 }}</div>
            <div class="mini-label">累计打卡次数</div>
          </div>
        </el-col>
      </el-row>

      <div class="sub-card" v-if="data.by_college?.length">
        <h3>按学院汇总</h3>
        <el-table :data="data.by_college" size="small" border>
          <el-table-column prop="college" label="学院" min-width="160" />
          <el-table-column prop="users" label="人数" width="100" align="center" />
          <el-table-column prop="records" label="打卡次数" width="110" align="center" />
        </el-table>
      </div>

      <div class="sub-card">
        <h3>打卡排行榜 <span class="muted">（按累计打卡次数）</span></h3>
        <el-table :data="data.ranking || []" v-loading="loading" border stripe>
          <el-table-column prop="rank" label="名次" width="70" align="center">
            <template #default="{ row }">
              <span class="rank-no" :class="'r' + row.rank">{{ row.rank }}</span>
            </template>
          </el-table-column>
          <el-table-column label="姓名" min-width="120">
            <template #default="{ row }">
              <div class="user-cell">
                <el-avatar :size="26" class="avatar">{{ (row.real_name || '?').slice(0, 1) }}</el-avatar>
                {{ row.real_name }}
              </div>
            </template>
          </el-table-column>
          <el-table-column v-if="!isMobile" prop="student_no" label="学号" width="130" />
          <el-table-column v-if="!isMobile" prop="college" label="学院" width="140" show-overflow-tooltip />
          <el-table-column v-if="!isMobile" prop="class_name" label="班级" width="140" show-overflow-tooltip />
          <el-table-column prop="score" label="打卡次数" width="100" align="center">
            <template #default="{ row }"><b class="score">{{ row.score }}</b></template>
          </el-table-column>
        </el-table>
      </div>
    </template>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'
import { orgColleges, statsCheckin, statsCheckinExport, taskList } from '../api'
import { useIsMobile } from '../utils/breakpoint'

const route = useRoute()
const isMobile = useIsMobile()

const tasks = ref([])
const colleges = ref([])
const taskId = ref(route.query.task_id ? Number(route.query.task_id) : '')
const orgId = ref('')
const data = reactive({ summary: {}, by_college: [], ranking: [] })
const loading = ref(false)
const exporting = ref(false)

async function load() {
  if (!taskId.value) return
  loading.value = true
  try {
    const res = await statsCheckin({ task_id: taskId.value, org_id: orgId.value })
    data.summary = res.summary || {}
    data.by_college = res.by_college || []
    data.ranking = res.ranking || []
  } finally {
    loading.value = false
  }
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
  exporting.value = true
  try {
    const blob = await statsCheckinExport({ task_id: taskId.value, org_id: orgId.value })
    downloadBlob(blob, `打卡排行榜_${new Date().toISOString().slice(0, 10)}.csv`)
    ElMessage.success('已导出')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    exporting.value = false
  }
}

onMounted(async () => {
  taskList({ page: 1, pageSize: 100 })
    .then((res) => {
      tasks.value = res.list || []
      if (!taskId.value && tasks.value.length) {
        taskId.value = tasks.value[0].id
      }
      load()
    })
    .catch(() => {})

  orgColleges()
    .then((rows) => { colleges.value = rows || [] })
    .catch(() => {})
})
</script>

<style scoped>
.summary { margin-bottom: 6px; }
.summary .el-col { margin-bottom: 10px; }

.mini { background: #f7fafd; border-radius: 8px; padding: 14px 16px; }
.mini-value { font-size: 22px; font-weight: 700; color: var(--brand); }
.mini-label { font-size: 12px; color: #909399; margin-top: 4px; }

.sub-card { margin-top: 6px; }
.sub-card h3 { font-size: 15px; margin: 16px 0 10px; }

.rank-no {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 6px;
  font-size: 12px;
  font-weight: 700;
  background: #f2f5f8;
  color: #8b98a4;
}

.rank-no.r1 { background: linear-gradient(140deg, #ffd666, #ffb020); color: #fff; }
.rank-no.r2 { background: linear-gradient(140deg, #d6e0e8, #aab8c4); color: #fff; }
.rank-no.r3 { background: linear-gradient(140deg, #f2c9a4, #d9995f); color: #fff; }

.user-cell { display: flex; align-items: center; gap: 7px; }
.avatar { background: var(--brand); flex: none; }
.score { color: var(--brand); }
</style>
