<template>
  <div class="page-card">
    <div class="page-head">
      <h2>打卡设置</h2>
      <el-button type="primary" :loading="saving" @click="save">保存</el-button>
    </div>

    <el-form :model="items" label-width="130px" v-loading="loading" class="section">
      <h3 class="sec-title">基础信息</h3>
      <el-form-item label="应用名称">
        <el-input v-model="items.name" maxlength="40" placeholder="小易打卡" />
      </el-form-item>
      <el-form-item label="学校名称">
        <el-input v-model="items.school_name" maxlength="60" placeholder="显示在登录页与页脚" />
      </el-form-item>
      <el-form-item label="站点 Logo">
        <el-input v-model="items.logo" placeholder="图片地址，可选" />
      </el-form-item>
    </el-form>

    <el-form :model="items" label-width="130px" class="section">
      <h3 class="sec-title">打卡规则</h3>
      <el-form-item label="单次最多图片">
        <el-input-number v-model="items.max_images" :min="1" :max="20" />
        <span class="muted" style="margin-left: 10px">学生打卡时最多上传几张照片</span>
      </el-form-item>
      <el-form-item label="必须填写内容">
        <el-switch v-model="contentRequired" />
        <span class="muted" style="margin-left: 10px">开启后，打卡必须填写文字内容；关闭时内容或图片二选一即可</span>
      </el-form-item>
      <el-form-item label="打卡社区">
        <el-switch v-model="communityOn" />
        <span class="muted" style="margin-left: 10px">关闭后学生端不显示社区、排行榜入口</span>
      </el-form-item>
    </el-form>

    <el-form :model="yiban" label-width="130px" class="section" v-loading="loading">
      <h3 class="sec-title">易班开放平台</h3>
      <el-alert
        :type="yiban.enabled ? 'success' : 'warning'"
        :closable="false"
        show-icon
        :title="yiban.enabled ? '易班登录已启用' : '易班登录尚未启用，请填写 AppID 与 AppSecret'"
        style="margin-bottom: 14px"
      />

      <el-form-item label="AppID">
        <el-input v-model="yiban.app_id" placeholder="易班开放平台 AppID" />
      </el-form-item>
      <el-form-item label="AppSecret">
        <el-input
          v-model="yiban.app_secret"
          type="password"
          show-password
          :placeholder="yiban.app_secret_set ? '已设置，留空表示不修改' : '易班开放平台 AppSecret'"
        />
      </el-form-item>
      <el-form-item label="回调地址">
        <el-input v-model="yiban.callback" placeholder="https://你的域名/api/auth/callback" />
        <div class="muted hint">需与易班开放平台里填写的回调地址一致。</div>
      </el-form-item>
      <el-form-item label="轻应用地址">
        <el-input v-model="yiban.station_url" placeholder="http://f.yiban.cn/iappXXXX，可选" />
      </el-form-item>
      <el-form-item label="学校 ID">
        <el-input v-model="yiban.school_id" placeholder="易班学校 ID，可选" />
      </el-form-item>
    </el-form>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { configRead, configSave } from '../api'

const loading = ref(false)
const saving = ref(false)

const items = reactive({
  name: '',
  school_name: '',
  logo: '',
  max_images: 9,
  content_required: '0',
  community_enabled: '1',
})

const yiban = reactive({
  app_id: '',
  app_secret: '',
  app_secret_set: false,
  callback: '',
  station_url: '',
  school_id: '',
  enabled: false,
})

const contentRequired = computed({
  get: () => items.content_required === '1',
  set: (v) => { items.content_required = v ? '1' : '0' },
})

const communityOn = computed({
  get: () => items.community_enabled === '1',
  set: (v) => { items.community_enabled = v ? '1' : '0' },
})

async function load() {
  loading.value = true
  try {
    const data = await configRead()
    Object.assign(items, {
      name: data.items?.name || '',
      school_name: data.items?.school_name || '',
      logo: data.items?.logo || '',
      max_images: Number(data.items?.max_images || 9) || 9,
      content_required: data.items?.content_required === '1' ? '1' : '0',
      community_enabled: data.items?.community_enabled === '1' ? '1' : '0',
    })
    Object.assign(yiban, data.yiban || {})
    yiban.app_secret = ''
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  try {
    await configSave({
      items: {
        name: items.name,
        school_name: items.school_name,
        logo: items.logo,
        max_images: String(items.max_images),
        content_required: items.content_required,
        community_enabled: items.community_enabled,
      },
      yiban: {
        app_id: yiban.app_id,
        callback: yiban.callback,
        station_url: yiban.station_url,
        school_id: yiban.school_id,
        // 留空 = 不修改，避免一保存就把 Secret 清掉
        ...(yiban.app_secret ? { app_secret: yiban.app_secret } : {}),
      },
    })
    ElMessage.success('已保存')
    load()
  } catch (e) {
    /* 拦截器已提示 */
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.section { margin-bottom: 26px; }
.sec-title { font-size: 15px; margin: 4px 0 14px; padding-left: 8px; border-left: 3px solid var(--brand); }
.hint { font-size: 12px; margin-top: 4px; }
</style>
