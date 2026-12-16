<template>
  <div class="community-page">
    <van-nav-bar
      title="打卡社区"
      left-arrow
      fixed
      placeholder
      @click-left="router.back()"
    >
      <template #right>
        <span class="nav-link" @click="router.push(`/tasks/${id}`)">打卡</span>
      </template>
    </van-nav-bar>

    <van-tabs v-model:active="active" sticky offset-top="46" @change="onTabChange">
      <van-tab title="打卡社区" name="community" />
      <van-tab title="打卡排行榜" name="rank" />
      <van-tab title="点赞排行榜" name="like" />
    </van-tabs>

    <!-- 社区 -->
    <template v-if="active === 'community'">
      <van-pull-refresh v-model="refreshing" @refresh="refreshCommunity">
        <van-list
          v-model:loading="loading"
          :finished="finished"
          :finished-text="list.length ? '没有更多了' : ''"
          :immediate-check="false"
          @load="loadCommunity"
        >
          <div v-for="item in list" :key="item.id" class="post">
            <div class="post-head">
              <div class="avatar">
                <img v-if="item.user?.avatar" :src="item.user.avatar" alt="" />
                <span v-else>{{ (item.user?.real_name || '?').slice(0, 1) }}</span>
              </div>
              <div class="post-user">
                <div class="post-name">
                  {{ item.user?.real_name || item.user?.nickname || '同学' }}
                  <span v-if="item.user?.gender" class="gender" :class="item.user.gender === 1 ? 'm' : 'f'">
                    {{ item.user.gender === 1 ? '♂' : '♀' }}
                  </span>
                  <span class="post-total">打卡 {{ item.user_total }} 次</span>
                </div>
                <div class="post-sub">
                  <span v-if="item.slot_name" class="slot-tag">{{ item.slot_name }}</span>
                  {{ item.user?.college }}
                </div>
              </div>
            </div>

            <div v-if="item.content" class="post-content">{{ item.content }}</div>

            <div v-if="item.images?.length" class="post-images" :class="{ single: item.images.length === 1 }">
              <van-image
                v-for="(src, i) in item.images"
                :key="src + i"
                :src="src"
                fit="cover"
                radius="8"
                class="post-img"
                @click="preview(item.images, i)"
              />
            </div>

            <div class="post-foot">
              <span class="post-time">{{ item.checkin_date }} {{ timeOf(item.created_at) }}</span>
              <button class="like-btn" :class="{ liked: item.liked }" @click="toggle(item)">
                <van-icon :name="item.liked ? 'like' : 'like-o'" />
                {{ item.like_count || '赞' }}
              </button>
            </div>
          </div>

          <div v-if="finished && !list.length" class="empty-tip">
            <BearMascot variant="empty" :size="110" />
            <p>还没有人打卡，来做第一个吧</p>
          </div>
        </van-list>
      </van-pull-refresh>
    </template>

    <!-- 排行榜 -->
    <template v-else>
      <div class="rank-head">
        <div class="rank-title">
          {{ active === 'rank' ? '打卡排行榜' : '点赞排行榜' }}
        </div>
        <div class="rank-sub">
          按{{ active === 'rank' ? '累计打卡次数' : '打卡内容累计获赞数' }}排序
        </div>
        <div class="rank-org" v-if="colleges.length">
          <select v-model="orgId" class="org-select" @change="loadRank">
            <option value="">全校</option>
            <option v-for="c in colleges" :key="c.org_id" :value="c.org_id">{{ c.name }}</option>
          </select>
        </div>
      </div>

      <div class="rank-list card">
        <div v-for="row in rankRows" :key="row.user_id" class="rank-row">
          <span class="rank-no" :class="'no' + row.rank">{{ row.rank }}</span>

          <div class="avatar sm">
            <img v-if="row.avatar" :src="row.avatar" alt="" />
            <span v-else>{{ (row.real_name || '?').slice(0, 1) }}</span>
          </div>

          <div class="rank-user">
            <div class="rank-name">
              {{ row.real_name || '同学' }}
              <span v-if="row.gender" class="gender" :class="row.gender === 1 ? 'm' : 'f'">
                {{ row.gender === 1 ? '♂' : '♀' }}
              </span>
            </div>
            <div class="rank-college">{{ row.college }}{{ row.college && row.class_name ? ' · ' : '' }}{{ row.class_name }}</div>
          </div>

          <div class="rank-score">
            <span class="score-num">{{ row.score }}</span>
            <span class="score-unit">{{ active === 'rank' ? '次' : '赞' }}</span>
          </div>
        </div>

        <div v-if="!rankRows.length" class="empty-tip">
          <BearMascot variant="empty" :size="104" />
          <p>{{ rankLoading ? '加载中…' : '还没有排行数据' }}</p>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showImagePreview, showToast } from 'vant'
import { community, collegeList, likeRanking, ranking, toggleLike } from '../api'
import BearMascot from '../components/BearMascot.vue'

const route = useRoute()
const router = useRouter()
const id = Number(route.params.id)

const active = ref(String(route.query.tab || 'community'))

// 社区
const list = ref([])
const page = ref(1)
const loading = ref(false)
const finished = ref(false)
const refreshing = ref(false)

// 排行
const rankRows = ref([])
const rankLoading = ref(false)
const orgId = ref('')
const colleges = ref([])

function timeOf(value) {
  const s = String(value || '')
  return s.length >= 16 ? s.slice(11, 16) : ''
}

function preview(images, start) {
  showImagePreview({ images, startPosition: start, closeable: true })
}

async function loadCommunity() {
  loading.value = true
  try {
    const data = await community(id, { page: page.value, pageSize: 10 })
    list.value = page.value === 1 ? data.list : [...list.value, ...data.list]
    finished.value = list.value.length >= data.total
    page.value += 1
  } catch (e) {
    finished.value = true
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

function refreshCommunity() {
  page.value = 1
  list.value = []
  finished.value = false
  loadCommunity()
}

async function toggle(item) {
  const action = item.liked ? 'unlike' : 'like'
  try {
    const res = await toggleLike(item.id, action)
    item.liked = res.liked
    item.like_count = res.like_count
  } catch (e) {
    /* 拦截器已提示 */
  }
}

async function loadRank() {
  rankLoading.value = true
  rankRows.value = []
  try {
    const fn = active.value === 'rank' ? ranking : likeRanking
    const params = orgId.value ? { org_id: orgId.value } : {}
    rankRows.value = (await fn(id, params)) || []
  } catch (e) {
    showToast('排行榜加载失败')
  } finally {
    rankLoading.value = false
  }
}

function onTabChange(name) {
  if (name === 'community') {
    if (!list.value.length) refreshCommunity()
  } else {
    loadRank()
  }
}

onMounted(() => {
  if (active.value === 'community') loadCommunity()
  else loadRank()

  // 学院筛选：拿不到就保持隐藏，不影响排行榜
  collegeList()
    .then((rows) => { colleges.value = rows || [] })
    .catch(() => {})
})
</script>

<style scoped>
.community-page { min-height: 100vh; background: var(--bg); padding-bottom: 28px; }

.nav-link { font-size: 13px; color: var(--brand); }

/* ------- 社区 ------- */
.post {
  background: #fff;
  border-radius: 13px;
  margin: 10px 12px;
  padding: 13px;
  box-shadow: 0 2px 9px rgba(20, 50, 80, 0.04);
}

.post-head { display: flex; gap: 9px; }

.avatar {
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(140deg, #bfe6fb, #8fd2f4);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 15px;
  font-weight: 600;
}

.avatar.sm { width: 34px; height: 34px; font-size: 13px; }
.avatar img { width: 100%; height: 100%; object-fit: cover; }

.post-user { flex: 1; min-width: 0; }

.post-name {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--text);
  display: flex;
  align-items: center;
  gap: 5px;
}

.gender { font-size: 10px; }
.gender.m { color: #2f9fe0; }
.gender.f { color: #f06292; }

.post-total {
  font-size: 10.5px;
  font-weight: 400;
  color: var(--brand);
  background: var(--brand-light);
  border-radius: 6px;
  padding: 1px 6px;
  margin-left: auto;
}

.post-sub {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 11px;
  color: var(--text-3);
  margin-top: 4px;
}

.slot-tag {
  color: #12608c;
  background: #eaf6ff;
  border-radius: 5px;
  padding: 1px 6px;
}

.post-content {
  font-size: 13.5px;
  line-height: 1.72;
  color: var(--text-2);
  margin-top: 9px;
  white-space: pre-wrap;
  word-break: break-word;
}

.post-images {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 5px;
  margin-top: 9px;
}

.post-images.single { grid-template-columns: minmax(0, 62%); }

.post-img {
  width: 100%;
  aspect-ratio: 1 / 1;
  border-radius: 8px;
  overflow: hidden;
}

.post-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 10px;
  padding-top: 9px;
  border-top: 1px solid #f2f5f8;
}

.post-time { font-size: 11px; color: #b3bfca; }

.like-btn {
  border: none;
  background: none;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12.5px;
  color: #9aa7b3;
  font-family: inherit;
  padding: 2px 4px;
}

.like-btn.liked { color: #f06292; }

/* ------- 排行 ------- */
.rank-head {
  padding: 16px 16px 8px;
  text-align: center;
}

.rank-title { font-size: 16px; font-weight: 700; color: var(--text); }
.rank-sub { font-size: 11.5px; color: var(--text-3); margin-top: 4px; }

.rank-org { margin-top: 10px; }

.org-select {
  appearance: none;
  border: 1px solid #dce8f2;
  background: #fff;
  color: var(--text-2);
  font-size: 12px;
  padding: 6px 26px 6px 12px;
  border-radius: 18px;
  font-family: inherit;
  background-image: linear-gradient(45deg, transparent 50%, #9aa7b3 50%),
    linear-gradient(135deg, #9aa7b3 50%, transparent 50%);
  background-position: calc(100% - 15px) 50%, calc(100% - 10px) 50%;
  background-size: 5px 5px, 5px 5px;
  background-repeat: no-repeat;
}

.rank-list { padding: 4px 12px; }

.rank-row {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 11px 0;
  border-bottom: 1px solid #f4f7fa;
}

.rank-row:last-child { border-bottom: none; }

.rank-no {
  flex: none;
  width: 22px;
  height: 22px;
  border-radius: 7px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 700;
  color: #8b98a4;
  background: #f2f5f8;
}

.rank-no.no1 { background: linear-gradient(140deg, #ffd666, #ffb020); color: #fff; }
.rank-no.no2 { background: linear-gradient(140deg, #d6e0e8, #aab8c4); color: #fff; }
.rank-no.no3 { background: linear-gradient(140deg, #f2c9a4, #d9995f); color: #fff; }

.rank-user { flex: 1; min-width: 0; }

.rank-name {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--text);
  display: flex;
  align-items: center;
  gap: 4px;
}

.rank-college {
  font-size: 11px;
  color: var(--text-3);
  margin-top: 3px;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.rank-score { flex: none; text-align: right; }
.score-num { font-size: 17px; font-weight: 700; color: var(--brand); }
.score-unit { font-size: 10.5px; color: var(--text-3); margin-left: 2px; }

.empty-tip {
  text-align: center;
  padding: 34px 16px;
  color: var(--text-3);
  font-size: 12.5px;
}

.empty-tip .bear { margin: 0 auto; }
.empty-tip p { margin: 8px 0 0; }
</style>
