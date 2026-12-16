<template>
  <div>
    <el-row :gutter="14">
      <el-col :xs="12" :sm="6" v-for="card in cards" :key="card.label">
        <div class="stat">
          <div class="stat-value">{{ card.value }}</div>
          <div class="stat-label">{{ card.label }}</div>
        </div>
      </el-col>
    </el-row>

    <el-row :gutter="14">
      <el-col :xs="24" :sm="14">
        <div class="page-card">
          <div class="page-head"><h2>近 7 日打卡趋势</h2></div>
          <div class="chart">
            <div v-for="item in trend" :key="item.date" class="bar-wrap">
              <div class="bar" :style="{ height: barHeight(item.count) }">
                <span class="bar-num">{{ item.count }}</span>
              </div>
              <div class="bar-label">{{ item.date.slice(5) }}</div>
            </div>
          </div>
        </div>
      </el-col>

      <el-col :xs="24" :sm="10">
        <div class="page-card">
          <div class="page-head"><h2>最新打卡</h2></div>
          <el-empty v-if="!data.recent?.length" description="暂无打卡" :image-size="80" />
          <div v-for="item in data.recent" :key="item.id" class="recent">
            <el-avatar :size="26" class="avatar">{{ (item.real_name || '?').slice(0, 1) }}</el-avatar>
            <div class="recent-body">
              <div class="recent-title">{{ item.real_name }} · {{ item.task_title }}</div>
              <div class="recent-sub">{{ item.college || '—' }} · {{ item.created_at?.slice(5, 16) }}</div>
            </div>
          </div>
        </div>
      </el-col>
    </el-row>

    <!-- 管理入口 -->
    <div class="page-card quick">
      <div class="page-head"><h2>快捷入口</h2></div>
      <div class="quick-grid">
        <router-link to="/tasks" class="quick-item">
          <el-icon size="26"><Tickets /></el-icon>
          <span>打卡任务</span>
        </router-link>
        <router-link to="/records" class="quick-item">
          <el-icon size="26"><Document /></el-icon>
          <span>打卡记录</span>
        </router-link>
        <router-link to="/stats/checkin" class="quick-item">
          <el-icon size="26"><Medal /></el-icon>
          <span>打卡排行</span>
        </router-link>
        <router-link to="/accounts" class="quick-item">
          <el-icon size="26"><UserFilled /></el-icon>
          <span>用户权限</span>
        </router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { Document, Medal, Tickets, UserFilled } from '@element-plus/icons-vue'
import { dashboard } from '../api'

const data = ref({})

const cards = computed(() => [
  { label: '任务总数', value: data.value.task_total ?? 0 },
  { label: '进行中任务', value: data.value.task_active ?? 0 },
  { label: '累计打卡', value: data.value.record_total ?? 0 },
  { label: '今日打卡', value: data.value.today_total ?? 0 },
])

const trend = computed(() => data.value.trend || [])
const maxCount = computed(() => Math.max(1, ...trend.value.map((t) => t.count)))

function barHeight(count) {
  const h = Math.max(6, Math.round((count / maxCount.value) * 150))
  return h + 'px'
}

onMounted(async () => {
  data.value = await dashboard()
})
</script>

<style scoped>
.stat {
  background: #fff;
  border-radius: 8px;
  padding: 20px 22px;
  margin-bottom: 14px;
}

.el-col { margin-bottom: 14px; }

.stat-value { font-size: 28px; font-weight: 700; color: var(--brand); line-height: 1.2; }
.stat-label { font-size: 13px; color: #909399; margin-top: 6px; }

@media (max-width: 767px) {
  .stat { padding: 14px 16px; }
  .stat-value { font-size: 22px; }
  .stat-label { font-size: 12px; margin-top: 4px; }

  .chart { height: 160px; gap: 6px; padding: 10px 0 0; }
  .bar-num { font-size: 11px; top: -18px; }
  .bar-label { font-size: 11px; margin-top: 6px; white-space: nowrap; transform: scale(0.92); }
}

.chart {
  height: 190px;
  display: flex;
  align-items: flex-end;
  gap: 18px;
  padding: 10px 6px 0;
}

.bar-wrap { flex: 1; text-align: center; display: flex; flex-direction: column; justify-content: flex-end; }

.bar {
  background: linear-gradient(180deg, #57c0f5, #1ba0e6);
  border-radius: 4px 4px 0 0;
  position: relative;
  transition: height 0.3s;
}

.bar-num { position: absolute; top: -20px; left: 0; right: 0; font-size: 12px; color: #606266; }
.bar-label { font-size: 12px; color: #909399; margin-top: 8px; }

.recent {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 0;
  border-bottom: 1px dashed #eef1f5;
}

.recent:last-child { border-bottom: none; }
.avatar { background: var(--brand); flex: none; }
.recent-body { min-width: 0; flex: 1; }
.recent-title { font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.recent-sub { font-size: 11.5px; color: #a0a6ad; margin-top: 2px; }

.quick-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 10px;
}

.quick-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 16px 6px;
  border-radius: 10px;
  background: #f7fafd;
  color: var(--brand);
  font-size: 12.5px;
}

@media (max-width: 767px) {
  .quick-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>
