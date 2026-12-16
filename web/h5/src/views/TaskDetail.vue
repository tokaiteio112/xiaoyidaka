<template>
  <div class="detail-page">
    <van-nav-bar
      title="打卡规则"
      left-arrow
      fixed
      placeholder
      @click-left="router.back()"
    >
      <template #right>
        <span class="nav-link" @click="router.push(`/tasks/${id}/community`)">社区</span>
      </template>
    </van-nav-bar>

    <van-skeleton v-if="loading" title :row="8" style="padding: 20px 16px" />

    <template v-else-if="task">
      <!-- 封面 / 标题 -->
      <div class="cover" :style="coverStyle">
        <div class="cover-mask">
          <div class="cover-title">{{ task.title }}</div>
          <div class="cover-sub">
            <span class="phase" :class="task.phase">{{ task.phase_text }}</span>
            <span class="cover-date">{{ task.start_date }} 至 {{ task.end_date }}</span>
          </div>
          <div class="cover-meta">
            <span><van-icon name="friends-o" /> {{ task.participant_count }} 人参与</span>
            <span><van-icon name="passed" /> 我已打卡 {{ task.my_total }} 次</span>
          </div>
        </div>
      </div>

      <!-- 今日时段 -->
      <div class="card">
        <div class="card-head">
          <span class="card-title">今日打卡</span>
          <span class="today">{{ todayText }}</span>
        </div>

        <div v-if="!task.is_checkin_day" class="not-day">
          <van-icon name="info-o" />
          今天不是这个任务的打卡日
        </div>

        <div
          v-for="slot in task.slots"
          :key="slot.id"
          class="slot-row"
          :class="{
            checked: slot.checked,
            closed: !slot.checked && !slot.in_window,
          }"
        >
          <div class="slot-info">
            <div class="slot-name">{{ slot.name }}</div>
            <div class="slot-time">{{ slot.start_time }} - {{ slot.end_time }}</div>
          </div>
          <span v-if="slot.checked" class="slot-state done"><van-icon name="success" /> 已打卡</span>
          <span v-else-if="slot.in_window" class="slot-state open">可打卡</span>
          <span v-else class="slot-state off">未到时间</span>
        </div>
      </div>

      <!-- 规则 -->
      <div class="card">
        <div class="card-head"><span class="card-title">活动规则</span></div>
        <div class="rule-text">{{ task.rule_text || '暂无特别说明，按活动要求打卡即可。' }}</div>
      </div>

      <!-- 入口 -->
      <div class="links card">
        <router-link :to="`/tasks/${id}/calendar`" class="link-item">
          <van-icon name="calendar-o" size="18" />
          <span>打卡日历</span>
        </router-link>
        <router-link :to="`/tasks/${id}/community`" class="link-item">
          <van-icon name="friends-o" size="18" />
          <span>打卡社区</span>
        </router-link>
        <router-link :to="`/tasks/${id}/community?tab=rank`" class="link-item">
          <van-icon name="bar-chart-o" size="18" />
          <span>排行榜</span>
        </router-link>
      </div>

      <div class="bottom-pad"></div>

      <div class="bottom-bar">
        <van-button
          round
          block
          type="primary"
          size="large"
          :disabled="!canSubmit"
          @click="openSheet"
        >
          {{ bottomText }}
        </van-button>
      </div>

      <!-- 打卡弹层 -->
      <van-popup v-model:show="sheetShow" position="bottom" round :style="{ maxHeight: '86vh' }">
        <div class="sheet">
          <div class="sheet-head">
            <span class="sheet-title">打卡</span>
            <van-icon name="cross" size="16" class="sheet-close" @click="sheetShow = false" />
          </div>

          <!-- 选时段 -->
          <template v-if="!activeSlot">
            <div class="sheet-hint">请选择要打卡的时段</div>
            <div
              v-for="slot in openSlots"
              :key="slot.id"
              class="sheet-slot"
              @click="pickSlot(slot)"
            >
              <div>
                <div class="slot-name">{{ slot.name }}</div>
                <div class="slot-time">{{ slot.start_time }} - {{ slot.end_time }}</div>
              </div>
              <van-icon name="arrow" />
            </div>
            <van-empty v-if="!openSlots.length" description="当前没有可打卡的时段" image-size="90" />
            <div class="sheet-pad"></div>
          </template>

          <!-- 填写内容 -->
          <template v-else>
            <div class="sheet-picked">
              <van-icon name="clock-o" />
              {{ activeSlot.name }} {{ activeSlot.start_time }}-{{ activeSlot.end_time }}
              <span class="repick" @click="activeSlot = null">重新选择</span>
            </div>

            <van-field
              v-model="form.content"
              rows="3"
              autosize
              type="textarea"
              maxlength="500"
              show-word-limit
              :placeholder="contentRequired ? '打卡内容（必填）' : '今天打卡了什么呢？写点什么吧'"
              class="content-field"
            />

            <div class="upload-block">
              <div class="upload-label">
                打卡照片
                <span class="upload-hint">最多 {{ maxImages }} 张</span>
              </div>
              <van-uploader
                v-model="fileList"
                :max-count="maxImages"
                accept="image/*"
                :after-read="afterRead"
                :before-delete="beforeDelete"
                multiple
              >
                <div class="upload-btn">
                  <van-icon name="photograph" size="20" />
                  <span>上传</span>
                </div>
              </van-uploader>
            </div>

            <div class="sheet-actions">
              <van-button plain round @click="sheetShow = false">取消</van-button>
              <van-button type="primary" round :loading="submitting" @click="submit">提交</van-button>
            </div>
            <div class="sheet-pad"></div>
          </template>
        </div>
      </van-popup>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showToast } from 'vant'
import { submitCheckin, taskDetail, uploadImage } from '../api'
import { weekdayText, ymd } from '../utils/user'

const route = useRoute()
const router = useRouter()

const id = Number(route.params.id)
const task = ref(null)
const loading = ref(true)
const sheetShow = ref(false)
const activeSlot = ref(null)
const submitting = ref(false)
const maxImages = ref(9)
const contentRequired = ref(false)
const fileList = ref([])

const form = reactive({ content: '' })

const todayText = computed(() => `${ymd()} ${weekdayText()}`)

const coverStyle = computed(() => {
  const cover = task.value?.cover
  if (cover) {
    return { backgroundImage: `url(${cover})` }
  }
  return { background: 'linear-gradient(150deg,#43bbf3,#0d7ab5)' }
})

const openSlots = computed(() => (task.value?.slots || []).filter((s) => !s.checked && s.in_window))

const canSubmit = computed(() => {
  if (!task.value) return false
  if (!task.value.can_checkin) return false
  return openSlots.value.length > 0
})

const bottomText = computed(() => {
  if (!task.value) return '打卡'
  if (task.value.phase === 'upcoming') return '活动还未开始'
  if (task.value.phase === 'ended') return '活动已结束'
  if (!task.value.is_checkin_day) return '今天不是打卡日'
  if (task.value.slots?.length && task.value.slots.every((s) => s.checked)) return '今日已全部打卡'
  if (!openSlots.value.length) return '当前不在打卡时段'
  return '去打卡'
})

function openSheet() {
  if (!canSubmit.value) return showToast(bottomText.value)
  activeSlot.value = null
  form.content = ''
  fileList.value = []
  sheetShow.value = true
}

function pickSlot(slot) {
  activeSlot.value = slot
}

async function afterRead(item) {
  const items = Array.isArray(item) ? item : [item]
  for (const it of items) {
    it.status = 'uploading'
    it.message = '上传中'
    it.loading = true
    try {
      const saved = await uploadImage(it.file, 'checkin')
      it.url = saved.url
      it.path = saved.path
      it.status = 'done'
      it.message = ''
    } catch (e) {
      it.status = 'failed'
      it.message = '上传失败'
    } finally {
      it.loading = false
    }
  }
}

function beforeDelete() {
  return true
}

async function submit() {
  if (!activeSlot.value) return showToast('请选择打卡时段')

  const images = fileList.value.filter((f) => f.path && f.status !== 'failed').map((f) => f.path)
  if (!form.content.trim() && !images.length) {
    return showToast('请填写打卡内容或上传照片')
  }
  if (contentRequired.value && !form.content.trim()) {
    return showToast('请填写打卡内容')
  }
  if (fileList.value.some((f) => f.status === 'uploading')) {
    return showToast('照片还在上传中，请稍等')
  }

  submitting.value = true
  try {
    await submitCheckin({
      task_id: id,
      slot_id: activeSlot.value.id,
      content: form.content.trim(),
      images,
    })
    showToast('打卡成功')
    sheetShow.value = false
    await load()
  } finally {
    submitting.value = false
  }
}

async function load() {
  loading.value = true
  try {
    const data = await taskDetail(id)
    task.value = data
    maxImages.value = data.max_images || 9
    contentRequired.value = data.content_required === true
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    loading.value = false
  }
}

onMounted(load)

// 同页切换任务（例如从社区返回）时重新拉
watch(() => route.params.id, (v) => {
  if (v && Number(v) !== id) router.replace('/')
})
</script>

<style scoped>
.detail-page {
  min-height: 100vh;
  background: var(--bg);
  padding-bottom: calc(84px + var(--safe-bottom));
}

.nav-link { font-size: 13px; color: var(--brand); }

.cover {
  height: 168px;
  background-size: cover;
  background-position: center;
  display: flex;
  align-items: flex-end;
  position: relative;
  overflow: hidden;
}

.cover-mask {
  width: 100%;
  padding: 26px 16px 14px;
  background: linear-gradient(180deg, rgba(6, 55, 84, 0), rgba(6, 55, 84, 0.72));
  color: #fff;
}

.cover-title { font-size: 18px; font-weight: 700; letter-spacing: 0.5px; }

.cover-sub {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 7px;
}

.phase {
  font-size: 10px;
  padding: 1px 7px;
  border-radius: 5px;
  background: #b7c3cd;
}

.phase.ongoing { background: var(--ok); }
.phase.upcoming { background: var(--warn); }

.cover-date { font-size: 11.5px; opacity: 0.92; }

.cover-meta {
  display: flex;
  gap: 16px;
  margin-top: 8px;
  font-size: 11.5px;
  opacity: 0.9;
}

.cover-meta span { display: inline-flex; align-items: center; gap: 3px; }

.card-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin-bottom: 10px;
}

.card-title { font-size: 14.5px; font-weight: 700; color: var(--text); }
.today { font-size: 11.5px; color: var(--text-3); }

.not-day {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 12.5px;
  color: #b07a1b;
  background: #fff8e9;
  border-radius: 8px;
  padding: 9px 12px;
  margin-bottom: 8px;
}

.slot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 11px 12px;
  border-radius: 10px;
  background: #f7fafd;
  margin-bottom: 8px;
  border: 1px solid transparent;
}

.slot-row:last-child { margin-bottom: 0; }
.slot-row.checked { background: #eefbf4; border-color: #d3f3e1; }
.slot-row.closed { background: #f8f9fb; }

.slot-name { font-size: 14px; font-weight: 600; color: var(--text); }
.slot-time { font-size: 11.5px; color: var(--text-3); margin-top: 3px; }

.slot-state {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 11.5px;
  padding: 3px 9px;
  border-radius: 20px;
}

.slot-state.done { color: #0f9b5d; background: #e2f8ec; }
.slot-state.open { color: #fff; background: linear-gradient(120deg, #ff9d3d, #ff7a1a); }
.slot-state.off { color: #9aa7b3; background: #eef1f5; }

.rule-text {
  font-size: 13px;
  line-height: 1.85;
  color: var(--text-2);
  white-space: pre-wrap;
  word-break: break-word;
}

.links {
  display: flex;
  gap: 8px;
}

.link-item {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 10px 4px;
  border-radius: 10px;
  background: #f7fafd;
  color: var(--brand);
  font-size: 11.5px;
}

.bottom-bar {
  position: fixed;
  left: 50%;
  transform: translateX(-50%);
  bottom: 0;
  width: 100%;
  max-width: 640px;
  padding: 10px 16px calc(10px + var(--safe-bottom));
  background: #fff;
  box-shadow: 0 -2px 14px rgba(20, 50, 80, 0.07);
  z-index: 10;
}

/* ---- 弹层 ---- */
.sheet { padding: 0 16px; }

.sheet-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 15px 0 10px;
  position: sticky;
  top: 0;
  background: #fff;
  z-index: 2;
}

.sheet-title { font-size: 15.5px; font-weight: 700; color: var(--text); }
.sheet-close { color: var(--text-3); }

.sheet-hint { font-size: 12px; color: var(--text-3); margin-bottom: 10px; }

.sheet-slot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 13px 14px;
  border-radius: 11px;
  background: #f7fafd;
  margin-bottom: 9px;
  color: #a8b6c2;
}

.sheet-picked {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 12.5px;
  color: #12608c;
  background: #eaf6ff;
  border-radius: 9px;
  padding: 9px 12px;
}

.repick {
  margin-left: auto;
  color: var(--brand);
  text-decoration: underline;
  font-size: 11.5px;
}

.content-field {
  margin-top: 12px;
  padding: 10px 12px;
  background: #f7fafd;
  border-radius: 10px;
}

.upload-block { margin-top: 14px; }
.upload-label { font-size: 13px; color: var(--text-2); margin-bottom: 9px; }
.upload-hint { font-size: 11.5px; color: var(--text-3); margin-left: 6px; }

.upload-btn {
  width: 72px;
  height: 72px;
  border-radius: 10px;
  border: 1px dashed #cfdbe6;
  background: #f7fafd;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  font-size: 11px;
  color: #9aa7b3;
}

.sheet-actions {
  display: flex;
  gap: 10px;
  margin-top: 16px;
}

.sheet-actions .van-button { flex: 1; }
.sheet-pad { height: calc(14px + var(--safe-bottom)); }
</style>
