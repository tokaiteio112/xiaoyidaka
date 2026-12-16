<template>
  <div class="edit-page">
    <van-nav-bar
      :title="isEdit ? '编辑打卡活动' : '发布打卡活动'"
      left-arrow
      fixed
      placeholder
      @click-left="back"
    />

    <van-skeleton v-if="loading" title :row="10" style="padding: 16px" />

    <template v-else>
      <div class="section">
        <div class="section-title">基本信息</div>

        <div class="field">
          <label class="label">活动名称 <i class="req">*</i></label>
          <input v-model="form.title" class="input" maxlength="40" placeholder="例如：21天早起打卡" />
          <span class="counter">{{ form.title.length }}/40</span>
        </div>

        <div class="field">
          <label class="label">打卡规则</label>
          <textarea
            v-model="form.rule_text"
            class="textarea"
            rows="4"
            maxlength="1000"
            placeholder="说明打卡要求、奖励方式等，学生会在打卡规则页看到"
          ></textarea>
        </div>

        <div class="field">
          <label class="label">封面图</label>
          <div class="cover-row">
            <div class="cover-box" :style="coverStyle" @click="pickCover">
              <BearMascot v-if="!form.cover" variant="head" :size="44" />
              <span v-else class="cover-change">更换</span>
            </div>
            <div class="cover-tip">
              建议 16:9 横图，不上传也可以，卡片会显示小熊图案
              <span v-if="form.cover" class="clear-cover" @click="form.cover = ''">移除</span>
            </div>
          </div>
          <input ref="coverInput" type="file" accept="image/*" hidden @change="onCoverChange" />
        </div>

        <div class="field">
          <label class="label">活动时间 <i class="req">*</i></label>
          <div class="date-row">
            <input v-model="form.start_date" type="date" class="input date" />
            <span class="to">至</span>
            <input v-model="form.end_date" type="date" class="input date" />
          </div>
        </div>
      </div>

      <div class="section">
        <div class="section-title">打卡频率</div>

        <div class="freq-row">
          <button class="freq-btn" :class="{ on: form.freq_type === 1 }" @click="form.freq_type = 1">
            每天打卡一次
          </button>
          <button class="freq-btn" :class="{ on: form.freq_type === 2 }" @click="form.freq_type = 2">
            自定义周几打卡
          </button>
        </div>

        <div v-if="form.freq_type === 2" class="weekday-row">
          <button
            v-for="w in weekOptions"
            :key="w.value"
            class="wd"
            :class="{ on: form.weekdays.includes(w.value) }"
            @click="toggleWeekday(w.value)"
          >
            {{ w.label }}
          </button>
        </div>
      </div>

      <div class="section">
        <div class="section-title">
          打卡时段
          <span class="section-note">至少一个；一天可以有多个时段，每个时段都能打一次</span>
        </div>

        <div v-for="(slot, i) in form.slots" :key="i" class="slot-card">
          <div class="slot-head">
            <span class="slot-index">时段 {{ i + 1 }}</span>
            <van-icon
              v-if="form.slots.length > 1"
              name="delete-o"
              class="slot-del"
              @click="form.slots.splice(i, 1)"
            />
          </div>

          <div class="slot-line">
            <input v-model="slot.name" class="input" maxlength="20" placeholder="时段名称，如 上班打卡" />
          </div>

          <div class="slot-line time">
            <input v-model="slot.start_time" type="time" class="input time-input" />
            <span class="to">至</span>
            <input v-model="slot.end_time" type="time" class="input time-input" />
          </div>
        </div>

        <button class="add-slot" @click="addSlot">
          <van-icon name="plus" /> 添加时段
        </button>
      </div>

      <div class="section">
        <div class="section-title">
          参与范围
          <span class="section-note">{{ form.scope_org_ids.length ? `已选 ${form.scope_org_ids.length} 个学院` : '不选 = 全校学生都可参与' }}</span>
        </div>

        <div v-if="!colleges.length" class="org-empty">
          暂无学院数据。学生登录后会自动沉淀学院，届时可在这里选择。
        </div>

        <div v-else class="org-grid">
          <button
            v-for="c in colleges"
            :key="c.org_id"
            class="org-chip"
            :class="{ on: form.scope_org_ids.includes(c.org_id) }"
            @click="toggleOrg(c.org_id)"
          >
            {{ c.name }}
          </button>
        </div>
      </div>

      <div class="section">
        <div class="section-title">发布状态</div>
        <div class="freq-row">
          <button class="freq-btn" :class="{ on: form.status === 1 }" @click="form.status = 1">
            保存并发布
          </button>
          <button class="freq-btn" :class="{ on: form.status === 0 }" @click="form.status = 0">
            暂存为未发布
          </button>
        </div>
        <p class="status-tip">
          未发布的任务学生看不到；发布后学生可在打卡端参与。
        </p>
      </div>

      <div class="bottom-pad"></div>

      <div class="bottom-bar">
        <van-button plain round @click="back">取消</van-button>
        <van-button type="primary" round :loading="saving" @click="save">保存</van-button>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showToast } from 'vant'
import {
  collegeList, preparePublish, taskRead, taskSave, uploadImage,
} from '../../api/publishApi'
import BearMascot from '../../components/BearMascot.vue'

const route = useRoute()
const router = useRouter()

const id = Number(route.params.id || 0)
const isEdit = computed(() => id > 0)

const loading = ref(true)
const saving = ref(false)
const colleges = ref([])
const coverInput = ref(null)

const weekOptions = [
  { value: 1, label: '周一' },
  { value: 2, label: '周二' },
  { value: 3, label: '周三' },
  { value: 4, label: '周四' },
  { value: 5, label: '周五' },
  { value: 6, label: '周六' },
  { value: 7, label: '周日' },
]

const form = reactive({
  title: '',
  rule_text: '',
  cover: '',
  start_date: '',
  end_date: '',
  freq_type: 1,
  weekdays: [],
  slots: [{ name: '打卡', start_time: '00:00', end_time: '23:59' }],
  scope_org_ids: [],
  status: 1,
})

const coverStyle = computed(() => {
  if (form.cover) {
    return { backgroundImage: `url(${form.cover})`, backgroundSize: 'cover', backgroundPosition: 'center' }
  }
  return { background: 'linear-gradient(140deg,#eaf7ff,#cfeafd)' }
})

function toggleWeekday(v) {
  const idx = form.weekdays.indexOf(v)
  if (idx >= 0) form.weekdays.splice(idx, 1)
  else form.weekdays.push(v)
  form.weekdays.sort((a, b) => a - b)
}

function toggleOrg(orgId) {
  const idx = form.scope_org_ids.indexOf(orgId)
  if (idx >= 0) form.scope_org_ids.splice(idx, 1)
  else form.scope_org_ids.push(orgId)
}

function addSlot() {
  form.slots.push({ name: '', start_time: '00:00', end_time: '23:59' })
}

function pickCover() {
  coverInput.value?.click()
}

async function onCoverChange(e) {
  const file = e.target.files?.[0]
  e.target.value = ''
  if (!file) return
  try {
    const saved = await uploadImage(file, 'cover')
    form.cover = saved.path
  } catch (err) {
    showToast('封面图上传失败')
  }
}

function back() {
  router.push('/publish')
}

function validate() {
  if (!form.title.trim()) return '请填写活动名称'
  if (!form.start_date || !form.end_date) return '请选择活动起止日期'
  if (form.start_date > form.end_date) return '结束日期不能早于开始日期'
  if (form.freq_type === 2 && !form.weekdays.length) return '自定义周几至少要选一天'
  const slots = form.slots.filter((s) => s.name.trim() !== '')
  if (!slots.length) return '请至少填写一个打卡时段'
  for (const s of slots) {
    if (!s.start_time || !s.end_time) return '请填写每个时段的开始和结束时间'
  }
  return ''
}

async function save() {
  const err = validate()
  if (err) return showToast(err)

  saving.value = true
  try {
    await preparePublish()
    const payload = {
      title: form.title.trim(),
      rule_text: form.rule_text,
      cover: form.cover,
      start_date: form.start_date,
      end_date: form.end_date,
      freq_type: form.freq_type,
      weekdays: form.freq_type === 2 ? form.weekdays : [],
      slots: form.slots.filter((s) => s.name.trim() !== '').map((s) => ({
        name: s.name.trim(),
        start_time: s.start_time,
        end_time: s.end_time,
      })),
      scope_org_ids: form.scope_org_ids,
      status: form.status,
    }
    await taskSave(payload, isEdit.value ? id : 0)
    showToast('已保存')
    router.replace('/publish')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  try {
    await preparePublish()   // 令牌 + 账号信息一起刷新，过期会自动换新

    collegeList()
      .then((rows) => { colleges.value = rows || [] })
      .catch(() => {})

    if (isEdit.value) {
      const data = await taskRead(id)
      Object.assign(form, {
        title: data.title || '',
        rule_text: data.rule_text || '',
        cover: data.cover || '',
        start_date: String(data.start_date || '').slice(0, 10),
        end_date: String(data.end_date || '').slice(0, 10),
        freq_type: Number(data.freq_type) || 1,
        weekdays: (data.weekdays || []).map(Number),
        slots: (data.slots || []).map((s) => ({
          name: s.name,
          start_time: String(s.start_time),
          end_time: String(s.end_time),
        })),
        scope_org_ids: (data.scope_org_ids || []).map(String),
        status: Number(data.status),
      })
      if (!form.slots.length) form.slots = [{ name: '打卡', start_time: '00:00', end_time: '23:59' }]
    } else {
      const today = new Date()
      const end = new Date(today.getTime() + 20 * 86400000)
      form.start_date = ymd(today)
      form.end_date = ymd(end)
    }
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    loading.value = false
  }
})

function ymd(d) {
  const p = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}
</script>

<style scoped>
.edit-page {
  min-height: 100vh;
  background: var(--bg);
  padding-bottom: calc(80px + var(--safe-bottom));
}

.section {
  background: #fff;
  border-radius: 13px;
  margin: 10px 12px;
  padding: 14px;
  box-shadow: 0 2px 9px rgba(20, 50, 80, 0.04);
}

.section-title {
  font-size: 14.5px;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 12px;
}

.section-note {
  display: block;
  font-size: 11px;
  font-weight: 400;
  color: var(--text-3);
  margin-top: 4px;
  line-height: 1.55;
}

.field { position: relative; margin-bottom: 14px; }
.field:last-child { margin-bottom: 0; }

.label { display: block; font-size: 12.5px; color: var(--text-2); margin-bottom: 7px; }
.req { color: #ee0a24; font-style: normal; }

.input {
  width: 100%;
  border: 1px solid #e4ecf3;
  background: #f9fbfd;
  border-radius: 9px;
  padding: 9px 12px;
  font-size: 13.5px;
  color: var(--text);
  font-family: inherit;
  outline: none;
  box-sizing: border-box;
}

.input:focus { border-color: var(--brand); background: #fff; }

.textarea {
  width: 100%;
  border: 1px solid #e4ecf3;
  background: #f9fbfd;
  border-radius: 9px;
  padding: 10px 12px;
  font-size: 13px;
  line-height: 1.7;
  color: var(--text);
  font-family: inherit;
  resize: vertical;
  outline: none;
  box-sizing: border-box;
}

.counter {
  position: absolute;
  right: 10px;
  bottom: -16px;
  font-size: 10.5px;
  color: #b7c3cd;
}

.cover-row { display: flex; gap: 12px; align-items: center; }

.cover-box {
  width: 104px;
  height: 62px;
  border-radius: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex: none;
  position: relative;
}

.cover-change {
  position: absolute;
  inset: auto 0 0 0;
  text-align: center;
  font-size: 10.5px;
  color: #fff;
  background: rgba(0, 0, 0, 0.42);
  padding: 2px 0;
}

.cover-tip { font-size: 11px; color: var(--text-3); line-height: 1.7; }
.clear-cover { display: block; color: var(--brand); margin-top: 4px; }

.date-row { display: flex; align-items: center; gap: 8px; }
.date { flex: 1; }
.to { color: var(--text-3); font-size: 12px; flex: none; }

.freq-row { display: flex; gap: 8px; }

.freq-btn {
  flex: 1;
  padding: 11px 8px;
  border-radius: 10px;
  border: 1px solid #e4ecf3;
  background: #f9fbfd;
  font-size: 12.5px;
  color: var(--text-2);
  font-family: inherit;
}

.freq-btn.on {
  border-color: var(--brand);
  background: var(--brand-light);
  color: var(--brand-dark);
  font-weight: 600;
}

.weekday-row { display: flex; gap: 6px; margin-top: 12px; }

.wd {
  flex: 1;
  padding: 8px 0;
  border-radius: 8px;
  border: 1px solid #e4ecf3;
  background: #f9fbfd;
  font-size: 12px;
  color: var(--text-2);
  font-family: inherit;
}

.wd.on { background: var(--brand); border-color: var(--brand); color: #fff; }

.slot-card {
  border: 1px solid #e8f0f7;
  background: #fbfdfe;
  border-radius: 10px;
  padding: 10px 11px;
  margin-bottom: 9px;
}

.slot-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
}

.slot-index { font-size: 11.5px; color: var(--text-3); }
.slot-del { color: #ee0a24; }

.slot-line { margin-bottom: 8px; }
.slot-line:last-child { margin-bottom: 0; }
.slot-line.time { display: flex; align-items: center; gap: 8px; }
.time-input { flex: 1; }

.add-slot {
  width: 100%;
  border: 1px dashed #c9dceb;
  background: #f7fbff;
  color: var(--brand);
  border-radius: 10px;
  padding: 10px 0;
  font-size: 12.5px;
  font-family: inherit;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
}

.org-empty { font-size: 11.5px; color: var(--text-3); line-height: 1.7; }

.org-grid { display: flex; flex-wrap: wrap; gap: 7px; }

.org-chip {
  padding: 6px 12px;
  border-radius: 16px;
  border: 1px solid #e4ecf3;
  background: #f9fbfd;
  font-size: 12px;
  color: var(--text-2);
  font-family: inherit;
}

.org-chip.on { background: var(--brand); border-color: var(--brand); color: #fff; }

.status-tip { font-size: 11px; color: var(--text-3); margin: 10px 0 0; line-height: 1.6; }

.bottom-pad { height: 10px; }

.bottom-bar {
  position: fixed;
  left: 50%;
  transform: translateX(-50%);
  bottom: 0;
  width: 100%;
  max-width: 640px;
  display: flex;
  gap: 10px;
  padding: 10px 16px calc(10px + var(--safe-bottom));
  background: #fff;
  box-shadow: 0 -2px 14px rgba(20, 50, 80, 0.07);
  z-index: 10;
}

.bottom-bar .van-button { flex: 1; }
</style>
