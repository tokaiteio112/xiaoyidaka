<template>
  <div class="page-card">
    <div class="page-head">
      <h2>{{ isEdit ? '编辑打卡任务' : '发布打卡任务' }}</h2>
      <div>
        <el-button @click="$router.push('/tasks')">返回</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </div>
    </div>

    <el-alert
      v-if="!isSchoolLevel"
      type="info"
      :closable="false"
      show-icon
      title="发布人为院级账号时，任务归属自动落在本学院，只能由本学院维护。"
      style="margin-bottom: 14px"
    />

    <el-form :model="form" label-width="96px" v-loading="loading">
      <el-form-item label="活动名称" required>
        <el-input v-model="form.title" maxlength="40" show-word-limit placeholder="例如：21天早起打卡" />
      </el-form-item>

      <el-form-item label="打卡规则">
        <el-input
          v-model="form.rule_text"
          type="textarea"
          :rows="5"
          maxlength="1000"
          show-word-limit
          placeholder="说明打卡要求、奖励方式等，学生会在打卡规则页看到"
        />
      </el-form-item>

      <el-form-item label="封面图">
        <div class="cover-row">
          <div class="cover-box" :style="coverStyle">
            <img v-if="form.cover" :src="form.cover" alt="" class="cover-img" />
            <el-icon v-else size="26" color="#9db8cb"><Picture /></el-icon>
          </div>
          <div class="cover-actions">
            <el-upload
              :show-file-list="false"
              accept="image/*"
              :http-request="uploadCover"
            >
              <el-button :loading="uploading" :icon="Upload">上传封面</el-button>
            </el-upload>
            <el-button v-if="form.cover" link type="danger" @click="form.cover = ''">移除</el-button>
            <div class="muted">建议 16:9 横图，不上传时学生端显示小熊图案</div>
          </div>
        </div>
      </el-form-item>

      <el-form-item label="活动时间" required>
        <el-date-picker
          v-model="dateRange"
          type="daterange"
          value-format="YYYY-MM-DD"
          start-placeholder="开始日期"
          end-placeholder="结束日期"
          style="width: 100%"
        />
      </el-form-item>

      <el-form-item label="打卡频率">
        <el-radio-group v-model="form.freq_type">
          <el-radio :value="1">每天打卡一次</el-radio>
          <el-radio :value="2">自定义周几打卡</el-radio>
        </el-radio-group>

        <div v-if="form.freq_type === 2" class="weekday-row">
          <el-checkbox-group v-model="form.weekdays">
            <el-checkbox v-for="w in weekOptions" :key="w.value" :value="w.value">{{ w.label }}</el-checkbox>
          </el-checkbox-group>
        </div>
      </el-form-item>

      <el-form-item label="打卡时段" required>
        <div class="slots">
          <div v-for="(slot, i) in form.slots" :key="i" class="slot-row">
            <el-input v-model="slot.name" placeholder="时段名称，如 上班打卡" style="width: 190px" maxlength="20" />
            <el-time-picker
              v-model="slot.start_time"
              format="HH:mm"
              value-format="HH:mm"
              placeholder="开始时间"
              style="width: 140px"
            />
            <span class="to">至</span>
            <el-time-picker
              v-model="slot.end_time"
              format="HH:mm"
              value-format="HH:mm"
              placeholder="结束时间"
              style="width: 140px"
            />
            <el-button
              v-if="form.slots.length > 1"
              link
              type="danger"
              :icon="Delete"
              @click="form.slots.splice(i, 1)"
            />
          </div>

          <el-button :icon="Plus" @click="addSlot" style="margin-top: 2px">添加时段</el-button>
          <div class="muted slot-tip">
            一天可以设置多个时段，每个时段每人每天打一次。时段可跨零点，例如 22:00 至 02:00。
          </div>
        </div>
      </el-form-item>

      <el-form-item label="参与范围">
        <el-select
          v-model="form.scope_org_ids"
          multiple
          filterable
          clearable
          collapse-tags
          collapse-tags-tooltip
          placeholder="不选择 = 全校学生都可参与"
          style="width: 100%"
          :no-data-text="'暂无学院数据，学生登录后自动沉淀'"
        >
          <el-option v-for="c in colleges" :key="c.org_id" :label="c.name" :value="c.org_id" />
        </el-select>
        <div class="muted range-tip">
          留空表示全校可参与；勾选学院后，只有这些学院的学生能在打卡端看到该任务。
        </div>
      </el-form-item>

      <el-form-item label="发布状态">
        <el-radio-group v-model="form.status">
          <el-radio :value="1">保存并发布</el-radio>
          <el-radio :value="0">暂存为未发布</el-radio>
        </el-radio-group>
        <div class="muted range-tip">未发布的任务学生看不到；发布后学生可在打卡端参与。</div>
      </el-form-item>

      <el-form-item label="排序">
        <el-input-number v-model="form.sort" :min="0" :max="9999" />
        <span class="muted" style="margin-left: 10px">数字越小越靠前</span>
      </el-form-item>
    </el-form>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Delete, Plus, Upload } from '@element-plus/icons-vue'
import { collegeList, taskRead, taskSave, uploadImage } from '../api'

const route = useRoute()
const router = useRouter()

const id = Number(route.params.id || 0)
const isEdit = computed(() => id > 0)

const admin = JSON.parse(localStorage.getItem('admin_info') || '{}')
const isSchoolLevel = computed(() => admin.is_school_level === true)

const loading = ref(false)
const saving = ref(false)
const uploading = ref(false)
const colleges = ref([])
const dateRange = ref([])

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
  sort: 0,
})

const coverStyle = computed(() => {
  if (form.cover) return {}
  return { background: 'linear-gradient(140deg,#eaf7ff,#cfeafd)' }
})

function addSlot() {
  form.slots.push({ name: '', start_time: '00:00', end_time: '23:59' })
}

async function uploadCover({ file }) {
  uploading.value = true
  try {
    const saved = await uploadImage(file, 'cover')
    form.cover = saved.path
    ElMessage.success('封面已上传')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    uploading.value = false
  }
}

function validate() {
  if (!form.title.trim()) return '请填写活动名称'
  if (!dateRange.value?.[0] || !dateRange.value?.[1]) return '请选择活动起止日期'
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
  if (err) return ElMessage.warning(err)

  saving.value = true
  try {
    const payload = {
      title: form.title.trim(),
      rule_text: form.rule_text,
      cover: form.cover,
      start_date: dateRange.value[0],
      end_date: dateRange.value[1],
      freq_type: form.freq_type,
      weekdays: form.freq_type === 2 ? [...form.weekdays].sort((a, b) => a - b) : [],
      slots: form.slots.filter((s) => s.name.trim() !== '').map((s) => ({
        name: s.name.trim(),
        start_time: s.start_time,
        end_time: s.end_time,
      })),
      scope_org_ids: form.scope_org_ids,
      status: form.status,
      sort: form.sort,
    }
    await taskSave(payload, isEdit.value ? id : 0)
    ElMessage.success('已保存')
    router.push('/tasks')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  loading.value = true
  try {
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
        sort: Number(data.sort) || 0,
      })
      dateRange.value = [form.start_date, form.end_date]
      if (!form.slots.length) form.slots = [{ name: '打卡', start_time: '00:00', end_time: '23:59' }]
    } else {
      const today = new Date()
      const end = new Date(today.getTime() + 20 * 86400000)
      dateRange.value = [ymd(today), ymd(end)]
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
.cover-row { display: flex; gap: 14px; align-items: flex-start; }

.cover-box {
  width: 168px;
  height: 96px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex: none;
}

.cover-img { width: 100%; height: 100%; object-fit: cover; }

.cover-actions { display: flex; flex-direction: column; gap: 8px; }
.cover-actions :deep(.el-upload) { display: block; }
.cover-actions .muted { font-size: 12px; }

.weekday-row { width: 100%; margin-top: 6px; }
.weekday-row :deep(.el-checkbox) { margin-right: 12px; }

.slots { width: 100%; }
.slot-row { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; flex-wrap: wrap; }
.to { color: #909399; font-size: 13px; }
.slot-tip { font-size: 12px; margin-top: 6px; }
.range-tip { font-size: 12px; margin-top: 4px; width: 100%; }
</style>
