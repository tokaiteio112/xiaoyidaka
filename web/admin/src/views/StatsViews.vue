<template>
  <div class="page-card">
    <div class="page-head">
      <h2>访问统计</h2>
    </div>

    <el-row :gutter="14">
      <el-col :xs="12" :sm="6">
        <div class="stat">
          <div class="stat-value">{{ data.summary?.pv ?? 0 }}</div>
          <div class="stat-label">累计访问（PV）</div>
        </div>
      </el-col>
      <el-col :xs="12" :sm="6">
        <div class="stat">
          <div class="stat-value">{{ data.summary?.uv ?? 0 }}</div>
          <div class="stat-label">访问人数（UV）</div>
        </div>
      </el-col>
    </el-row>

    <div class="page-card inner">
      <div class="page-head"><h2>近 7 日访问趋势</h2></div>
      <div class="chart">
        <div v-for="item in trend" :key="item.date" class="bar-wrap">
          <div class="bar" :style="{ height: barHeight(item.pv) }">
            <span class="bar-num">{{ item.pv }}</span>
          </div>
          <div class="bar-label">{{ item.date.slice(5) }}</div>
        </div>
      </div>
      <div class="legend muted">柱高为 PV；UV 统计的是去重后的访问人数</div>
    </div>

    <div class="page-card inner">
      <div class="page-head"><h2>任务访问 TOP</h2></div>
      <el-empty v-if="!data.by_task?.length" description="暂无访问数据" :image-size="80" />
      <el-table v-else :data="data.by_task" border stripe size="small">
        <el-table-column prop="title" label="任务" min-width="200" show-overflow-tooltip />
        <el-table-column prop="pv" label="PV" width="100" align="center" />
        <el-table-column prop="uv" label="UV" width="100" align="center" />
      </el-table>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { statsViews } from '../api'

const data = ref({})

const trend = computed(() => data.value.trend || [])
const maxPv = computed(() => Math.max(1, ...trend.value.map((t) => t.pv)))

function barHeight(pv) {
  const h = Math.max(6, Math.round((pv / maxPv.value) * 150))
  return h + 'px'
}

onMounted(async () => {
  data.value = await statsViews()
})
</script>

<style scoped>
.stat {
  background: #fff;
  border-radius: 8px;
  padding: 20px 22px;
  margin-bottom: 14px;
}

.stat-value { font-size: 28px; font-weight: 700; color: var(--brand); line-height: 1.2; }
.stat-label { font-size: 13px; color: #909399; margin-top: 6px; }

.inner { margin-top: 14px; background: #fbfdff; border: 1px solid #eef3f8; }
.inner .page-head { margin-bottom: 10px; }
.inner .page-head h2 { font-size: 15px; }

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
.legend { font-size: 12px; margin-top: 6px; }

@media (max-width: 767px) {
  .stat { padding: 14px 16px; }
  .stat-value { font-size: 22px; }
  .chart { height: 160px; gap: 6px; padding: 10px 0 0; }
  .bar-num { font-size: 11px; top: -18px; }
  .bar-label { font-size: 11px; margin-top: 6px; }
}
</style>
