<template>
  <div class="page-card">
    <div class="page-head">
      <h2>宣传位管理</h2>
      <el-button type="primary" :icon="Plus" @click="openCreate">新增宣传位</el-button>
    </div>

    <el-alert
      type="info"
      :closable="false"
      show-icon
      title="宣传位显示在打卡端首页顶部。可以只填文字，也可以上传图片封面。"
      style="margin-bottom: 14px"
    />

    <el-table :data="list" v-loading="loading" border stripe>
      <el-table-column label="图片" width="110" align="center">
        <template #default="{ row }">
          <el-image v-if="row.image" :src="row.image" fit="cover" class="thumb" :preview-src-list="[row.image]" preview-teleported />
          <span v-else class="muted">文字</span>
        </template>
      </el-table-column>
      <el-table-column prop="title" label="标语" min-width="180" show-overflow-tooltip />
      <el-table-column v-if="!isMobile" prop="subtitle" label="副标语" min-width="200" show-overflow-tooltip />
      <el-table-column v-if="!isMobile" prop="link_url" label="链接" min-width="160" show-overflow-tooltip />
      <el-table-column prop="sort" label="排序" width="70" align="center" />
      <el-table-column label="状态" width="90" align="center">
        <template #default="{ row }">
          <el-tag size="small" :type="row.status ? 'success' : 'info'">{{ row.status ? '显示' : '隐藏' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="150" align="center">
        <template #default="{ row }">
          <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
          <el-button link type="danger" @click="remove(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog v-model="dialogVisible" :title="editing ? '编辑宣传位' : '新增宣传位'" :width="isMobile ? '92%' : '480px'">
      <el-form :model="form" label-width="80px">
        <el-form-item label="标语" required>
          <el-input v-model="form.title" maxlength="100" show-word-limit placeholder="例如：我要坚持来打卡，每天进步一点点" />
        </el-form-item>
        <el-form-item label="副标语">
          <el-input v-model="form.subtitle" maxlength="200" placeholder="可选" />
        </el-form-item>
        <el-form-item label="图片">
          <div class="cover-row">
            <div class="cover-box">
              <img v-if="form.image" :src="form.image" alt="" class="cover-img" />
            </div>
            <div class="cover-actions">
              <el-upload :show-file-list="false" accept="image/*" :http-request="uploadBanner">
                <el-button :loading="uploading" :icon="Upload">上传图片</el-button>
              </el-upload>
              <el-button v-if="form.image" link type="danger" @click="form.image = ''">移除</el-button>
            </div>
          </div>
        </el-form-item>
        <el-form-item label="链接">
          <el-input v-model="form.link_url" placeholder="点击后跳转的地址，可选" />
        </el-form-item>
        <el-form-item label="排序">
          <el-input-number v-model="form.sort" :min="0" :max="9999" />
          <span class="muted" style="margin-left: 10px">数字越小越靠前</span>
        </el-form-item>
        <el-form-item label="状态">
          <el-switch v-model="form.status" :active-value="1" :inactive-value="0" active-text="显示" inactive-text="隐藏" />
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
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Upload } from '@element-plus/icons-vue'
import { bannerCreate, bannerDelete, bannerList, bannerUpdate, uploadImage } from '../api'
import { useIsMobile } from '../utils/breakpoint'

const isMobile = useIsMobile()

const list = ref([])
const loading = ref(false)
const uploading = ref(false)
const saving = ref(false)
const dialogVisible = ref(false)
const editing = ref(null)

const form = reactive({ title: '', subtitle: '', image: '', link_url: '', sort: 0, status: 1 })

async function load() {
  loading.value = true
  try {
    const data = await bannerList()
    list.value = data.list || []
  } finally {
    loading.value = false
  }
}

function resetForm() {
  Object.assign(form, { title: '', subtitle: '', image: '', link_url: '', sort: 0, status: 1 })
}

function openCreate() {
  editing.value = null
  resetForm()
  dialogVisible.value = true
}

function openEdit(row) {
  editing.value = row.id
  Object.assign(form, {
    title: row.title || '',
    subtitle: row.subtitle || '',
    image: row.image || '',
    link_url: row.link_url || '',
    sort: Number(row.sort) || 0,
    status: Number(row.status),
  })
  dialogVisible.value = true
}

async function uploadBanner({ file }) {
  uploading.value = true
  try {
    const saved = await uploadImage(file, 'banner')
    form.image = saved.path
    ElMessage.success('图片已上传')
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    uploading.value = false
  }
}

async function save() {
  if (!form.title.trim()) return ElMessage.warning('请填写标语')

  saving.value = true
  try {
    if (editing.value) {
      await bannerUpdate(editing.value, { ...form })
    } else {
      await bannerCreate({ ...form })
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

async function remove(row) {
  try {
    await ElMessageBox.confirm(`删除宣传位「${row.title}」？`, '删除', { type: 'warning' })
  } catch (e) {
    return
  }
  await bannerDelete(row.id)
  ElMessage.success('已删除')
  load()
}

onMounted(load)
</script>

<style scoped>
.thumb { width: 78px; height: 44px; border-radius: 4px; }

.cover-row { display: flex; gap: 12px; align-items: flex-start; }
.cover-box { width: 150px; height: 62px; border-radius: 6px; background: #f5f8fb; overflow: hidden; }
.cover-img { width: 100%; height: 100%; object-fit: cover; }
.cover-actions { display: flex; flex-direction: column; gap: 6px; }
</style>
