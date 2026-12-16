<template>
  <div class="calendar-page">
    <van-nav-bar
      title="打卡日历"
      left-arrow
      fixed
      placeholder
      @click-left="router.back()"
    />

    <div class="month-bar">
      <button class="month-btn" :disabled="monthIndex <= 0" @click="shift(-1)">
        <van-icon name="arrow-left" />
      </button>
      <div class="month-text">{{ monthLabel }}</div>
      <button class="month-btn" :disabled="monthIndex >= 11" @click="shift(1)">
        <van-icon name="arrow" />
      </button>
    </div>

    <div class="summary card">
      <div class="sum-item">
        <div class="sum-num">{{ monthDone }}</div>
        <div class="sum-label">本月打卡</div>
      </div>
      <div class="sum-item">
        <div class="sum-num">{{ checkedDays }}</div>
        <div class="sum-label">打卡天数</div>
      </div>
      <div class="sum-item">
        <div class="sum-num">{{ expectedDays }}</div>
        <div class="sum-label">应打卡日</div>
      </div>
    </div>

    <div class="glass card">
      <div class="week-head">
        <span v-for="w in weekNames" :key="w" class="week-cell">{{ w }}</span>
      </div>

      <div class="grid">
        <span v-for="n in firstOffset" :key="'b' + n" class="cell blank"></span>

        <div
          v-for="day in days"
          :key="day.date"
          class="cell"
          :class="cellClass(day)"
        >
          <span class="day-num">{{ Number(day.date.slice(8)) }}</span>
          <span v-if="day.done > 0" class="day-mark">
            <van-icon v-if="day.total && day.done >= day.total" name="success" />
            <span v-else class="dot"></span>
          </span>
          <span class="day-count" v-if="day.done > 0">{{ day.done }}</span>
        </div>
      </div>

      <div class="legend">
        <span class="lg"><i class="lg-cell done"></i>已打满</span>
        <span class="lg"><i class="lg-cell part"></i>部分打卡</span>
        <span class="lg"><i class="lg-cell should"></i>应打卡</span>
        <span class="lg"><i class="lg-cell miss"></i>漏打</span>
      </div>
    </div>

    <div class="tip">
      <BearMascot variant="gift" :size="70" />
      <p>坚持打卡，每一步都算数</p>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { taskCalendar } from '../api'
import { ymd } from '../utils/user'
import BearMascot from '../components/BearMascot.vue'

const route = useRoute()
const router = useRouter()
const id = Number(route.params.id)

const weekNames = ['日', '一', '二', '三', '四', '五', '六']

// 从任务开始月起最多回看 12 个月，锚到今天所在月
const today = new Date()
const baseYear = today.getFullYear()
const baseMonth = today.getMonth() // 0-11
const monthIndex = ref(0)
const days = ref([])
const monthDone = ref(0)

const monthKey = computed(() => {
  const d = new Date(baseYear, baseMonth - monthIndex.value, 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
})

const monthLabel = computed(() => {
  const [y, m] = monthKey.value.split('-')
  return `${y} 年 ${Number(m)} 月`
})

const firstOffset = computed(() => {
  if (!days.value.length) return 0
  const [y, m, d] = days.value[0].date.split('-').map(Number)
  return new Date(y, m - 1, d).getDay()
})

const checkedDays = computed(() => days.value.filter((d) => d.done > 0).length)
const expectedDays = computed(() => days.value.filter((d) => d.is_checkin_day).length)

function cellClass(day) {
  const isToday = day.date === ymd()
  const classes = {
    today: isToday,
    done: day.done > 0 && day.total > 0 && day.done >= day.total,
    part: day.done > 0 && day.done < day.total,
    should: day.done === 0 && day.is_checkin_day && day.date <= ymd(),
    miss: day.done === 0 && day.is_checkin_day && day.date < ymd(),
  }
  // miss 和 should 视觉一致，保留 miss 便于后续区分
  return classes
}

function shift(step) {
  const next = monthIndex.value + step
  if (next < 0 || next > 11) return
  monthIndex.value = next
  load()
}

async function load() {
  try {
    const data = await taskCalendar(id, monthKey.value)
    days.value = data.days || []
    monthDone.value = data.total_month_done || 0
  } catch (e) {
    /* 拦截器已提示 */
  }
}

onMounted(load)
</script>

<style scoped>
.calendar-page { min-height: 100vh; background: var(--bg); padding-bottom: 28px; }

.month-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  padding: 14px 0 12px;
}

.month-btn {
  width: 30px;
  height: 30px;
  border-radius: 50%;
  border: none;
  background: #fff;
  color: var(--brand);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 2px 8px rgba(20, 60, 90, 0.08);
}

.month-btn:disabled { color: #d2dbe3; box-shadow: none; }

.month-text { font-size: 15px; font-weight: 600; color: var(--text); min-width: 108px; text-align: center; }

.summary {
  display: flex;
  text-align: center;
  margin-top: 0;
}

.sum-item { flex: 1; }
.sum-num { font-size: 21px; font-weight: 700; color: var(--brand); line-height: 1.2; }
.sum-label { font-size: 11.5px; color: var(--text-3); margin-top: 4px; }

.glass { padding: 12px 10px 14px; }

.week-head {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  margin-bottom: 6px;
}

.week-cell {
  text-align: center;
  font-size: 11.5px;
  color: var(--text-3);
}

.grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 6px 4px;
}

.cell {
  position: relative;
  aspect-ratio: 1 / 1;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f7fafd;
  color: var(--text-2);
  font-size: 13px;
}

.cell.blank { background: transparent; }

.cell.should { background: #eef7ff; color: #2a86bb; }
.cell.miss { background: #f3f6f9; color: #c0ccd6; }
.cell.done { background: linear-gradient(140deg, #37c98c, #12a862); color: #fff; font-weight: 600; }
.cell.part { background: #fff2e2; color: #d97a11; font-weight: 600; }

.cell.today { box-shadow: inset 0 0 0 2px var(--brand); }

.day-num { line-height: 1; }

.day-count {
  position: absolute;
  right: 4px;
  bottom: 3px;
  font-size: 9.5px;
  opacity: 0.85;
}

.day-mark {
  position: absolute;
  top: 4px;
  right: 4px;
  font-size: 9px;
  display: flex;
}

.day-mark .dot {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: currentColor;
}

.legend {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
  margin-top: 14px;
  font-size: 11px;
  color: var(--text-3);
}

.lg { display: inline-flex; align-items: center; gap: 4px; }

.lg-cell {
  width: 11px;
  height: 11px;
  border-radius: 3px;
  display: inline-block;
}

.lg-cell.done { background: linear-gradient(140deg, #37c98c, #12a862); }
.lg-cell.part { background: #fff2e2; border: 1px solid #f5d3a8; }
.lg-cell.should { background: #eef7ff; border: 1px solid #cfe8f9; }
.lg-cell.miss { background: #f3f6f9; border: 1px solid #e2e9ef; }

.tip {
  text-align: center;
  padding: 18px 20px 0;
  color: var(--text-3);
  font-size: 12px;
}

.tip .bear { margin: 0 auto; }
.tip p { margin: 6px 0 0; }
</style>
