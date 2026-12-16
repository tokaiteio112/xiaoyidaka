<template>
  <div class="page-card">
    <div class="page-head">
      <h2>用户权限</h2>
      <el-button type="primary" :icon="Plus" @click="openCreate">新增账号</el-button>
    </div>

    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom: 14px"
      title="绑定易班 ID 后，该学生用易班登录手机端就能进入「发布端」发布打卡任务。院级账号只能管理本院账号。"
    />

    <el-table :data="list" v-loading="loading" border stripe>
      <el-table-column prop="username" label="登录账号" width="130" />
      <el-table-column label="姓名" width="120">
        <template #default="{ row }">{{ row.real_name || '—' }}</template>
      </el-table-column>
      <el-table-column label="归属" min-width="140">
        <template #default="{ row }">
          <el-tag size="small" :type="row.org_id ? 'warning' : 'info'" effect="plain">
            {{ row.org_id ? (row.org_name || '院级') : '校级' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" prop="phone" label="手机号" width="130">
        <template #default="{ row }">{{ row.phone || '—' }}</template>
      </el-table-column>
      <el-table-column label="绑定易班 ID" width="140">
        <template #default="{ row }">
          <span v-if="row.yb_user_id">{{ row.yb_user_id }}</span>
          <span v-else class="muted">未绑定</span>
        </template>
      </el-table-column>
      <el-table-column v-if="!isMobile" label="最近登录" width="140">
        <template #default="{ row }">{{ row.last_login_at?.slice(0, 16) || '—' }}</template>
      </el-table-column>
      <el-table-column label="状态" width="90" align="center">
        <template #default="{ row }">
          <el-tag size="small" :type="row.status ? 'success' : 'info'">{{ row.status ? '启用' : '禁用' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" :width="isMobile ? 120 : 210" align="center">
        <template #default="{ row }">
          <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
          <el-dropdown trigger="click" @command="(cmd) => onCommand(cmd, row)">
            <el-button link type="primary">更多<el-icon><ArrowDown /></el-icon></el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item command="reset">重置密码</el-dropdown-item>
                <el-dropdown-item command="toggle">{{ row.status ? '禁用' : '启用' }}</el-dropdown-item>
                <el-dropdown-item command="delete" divided>删除</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog v-model="dialogVisible" :title="editing ? '编辑账号' : '新增账号'" :width="isMobile ? '92%' : '520px'">
      <el-form :model="form" label-width="96px">
        <el-form-item label="登录账号" required>
          <el-input v-model="form.username" :disabled="!!editing" maxlength="50" placeholder="字母 / 数字" />
        </el-form-item>
        <el-form-item v-if="!editing" label="登录密码" required>
          <el-input v-model="form.password" type="password" show-password placeholder="至少 6 位" />
        </el-form-item>
        <el-form-item label="姓名">
          <el-input v-model="form.real_name" maxlength="30" placeholder="真实姓名" />
        </el-form-item>
        <el-form-item label="手机号">
          <el-input v-model="form.phone" maxlength="20" placeholder="可选" />
        </el-form-item>
        <el-form-item label="归属学院">
          <el-select
            v-model="form.org_id"
            filterable
            clearable
            placeholder="留空 = 校级管理员"
            style="width: 100%"
            :disabled="!isSchoolLevel"
          >
            <el-option v-for="c in colleges" :key="c.org_id" :label="c.name" :value="c.org_id" />
          </el-select>
          <div class="muted hint">留空表示校级管理员，可管理全校任务；选择学院则为院级管理员。</div>
        </el-form-item>
        <el-form-item label="绑定易班ID">
          <el-input v-model="form.yb_user_id" maxlength="40" placeholder="学生易班用户 ID，绑定后可在手机端发布" />
        </el-form-item>
        <el-form-item v-if="editing" label="状态">
          <el-switch v-model="form.status" :active-value="1" :inactive-value="0" active-text="启用" inactive-text="禁用" />
        </el-form-item>
      </el-form>

      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, ArrowDown } from '@element-plus/icons-vue'
import {
  accountCreate, accountDelete, accountList, accountResetPassword,
  accountUpdate, orgColleges,
} from '../api'
import { useIsMobile } from '../utils/breakpoint'

const isMobile = useIsMobile()

const admin = JSON.parse(localStorage.getItem('admin_info') || '{}')
const isSchoolLevel = computed(() => admin.is_school_level === true)

const list = ref([])
const colleges = ref([])
const loading = ref(false)
const saving = ref(false)
const dialogVisible = ref(false)
const editing = ref(null)

const form = reactive({
  username: '', password: '', real_name: '', phone: '', org_id: '', yb_user_id: '', status: 1,
})

async function load() {
  loading.value = true
  try {
    const data = await accountList()
    list.value = data.list || []
  } finally {
    loading.value = false
  }
}

function resetForm() {
  Object.assign(form, {
    username: '', password: '', real_name: '', phone: '', org_id: '', yb_user_id: '', status: 1,
  })
}

function openCreate() {
  editing.value = null
  resetForm()
  if (!isSchoolLevel.value) form.org_id = admin.org_id || ''
  dialogVisible.value = true
}

function openEdit(row) {
  editing.value = row.id
  Object.assign(form, {
    username: row.username,
    password: '',
    real_name: row.real_name || '',
    phone: row.phone || '',
    org_id: row.org_id || '',
    yb_user_id: row.yb_user_id || '',
    status: Number(row.status),
  })
  dialogVisible.value = true
}

async function save() {
  if (!editing.value) {
    if (!form.username.trim()) return ElMessage.warning('请填写登录账号')
    if (form.password.length < 6) return ElMessage.warning('密码至少 6 位')
  }

  saving.value = true
  try {
    if (editing.value) {
      await accountUpdate(editing.value, {
        real_name: form.real_name,
        phone: form.phone,
        org_id: form.org_id,
        yb_user_id: form.yb_user_id,
        status: form.status,
      })
    } else {
      await accountCreate({ ...form })
    }
    ElMessage.success('已保存')
    dialogVisible.value = false
    load()
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    saving.value = false
  }
}

async function onCommand(cmd, row) {
  if (cmd === 'reset') {
    let password = ''
    try {
      const res = await ElMessageBox.prompt('请输入新密码（至少 6 位）', '重置密码', {
        inputPattern: /^.{6,}$/,
        inputErrorMessage: '密码至少 6 位',
      })
      password = res.value
    } catch (e) {
      return
    }
    await accountResetPassword(row.id, password)
    ElMessage.success('密码已重置')
    return
  }

  if (cmd === 'toggle') {
    const next = row.status ? 0 : 1
    try {
      await ElMessageBox.confirm(next ? '启用后该账号可以登录。' : '禁用后该账号无法登录。', next ? '启用账号' : '禁用账号')
    } catch (e) {
      return
    }
    await accountUpdate(row.id, { status: next })
    ElMessage.success('已更新')
    return load()
  }

  if (cmd === 'delete') {
    try {
      await ElMessageBox.confirm(`删除账号「${row.username}」？删除后无法登录后台。`, '删除账号', { type: 'warning' })
    } catch (e) {
      return
    }
    await accountDelete(row.id)
    ElMessage.success('已删除')
    return load()
  }
}

onMounted(async () => {
  load()
  orgColleges()
    .then((rows) => { colleges.value = rows || [] })
    .catch(() => {})
})
</script>

<style scoped>
.hint { font-size: 12px; margin-top: 4px; line-height: 1.6; }
</style>
