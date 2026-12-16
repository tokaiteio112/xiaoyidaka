import { publisherToken } from './index'
import request, { getPublishToken, setPublishToken } from './publish'

export { getPublishToken, setPublishToken }

/**
 * 用当前的易班登录态换发布端令牌
 *
 * 手机端发布端没有独立登录页：用户已经用易班登录过打卡端，
 * 这里把 X-Token 换成 Admin-Token（复用后台权限模型）。
 * 当前易班 ID 没被后台绑定成管理员时，接口返回 403。
 */
export async function ensurePublishToken() {
  const existing = getPublishToken()
  if (existing) return existing

  const data = await publisherToken()   // 走 /api，带 X-Token
  setPublishToken(data.token)
  localStorage.setItem('publish_admin', JSON.stringify(data.admin || {}))
  return data.token
}

/**
 * 进入发布端时统一准备：令牌 + 账号信息
 *
 * 令牌是上次会话留下的就直接用，但账号信息要重新拉一次，
 * 否则顶部角色标签会显示成旧账号（截图里出现过「院级」）。
 */
export async function preparePublish() {
  await ensurePublishToken()
  try {
    return await refreshPublishAdmin()
  } catch (e) {
    // 令牌是上次会话留下的、已经过期：换一张新的再试一次
    if (e?.code !== 1001) throw e
    setPublishToken('')
    await ensurePublishToken()
    return refreshPublishAdmin()
  }
}

export function getPublishAdmin() {
  try {
    return JSON.parse(localStorage.getItem('publish_admin') || '{}')
  } catch (e) {
    return {}
  }
}

/**
 * 拉一次发布端账号信息
 *
 * 令牌可能来自上一次会话，缓存里的 publish_admin 会缺失或过期
 * （比如后台改了权限、绑定了新的易班 ID），页面头部应该以接口为准。
 */
export async function refreshPublishAdmin() {
  const data = await request.get('/profile')
  localStorage.setItem('publish_admin', JSON.stringify(data || {}))
  return data || {}
}

export const taskList = (params) => request.get('/tasks', { params })
export const taskRead = (id) => request.get(`/tasks/${id}`)
export const taskSave = (data, id) =>
  id ? request.put(`/tasks/${id}`, data) : request.post('/tasks', data)
export const taskToggle = (id, status) => request.post(`/tasks/${id}/toggle`, { status })
export const taskCopy = (id) => request.post(`/tasks/${id}/copy`)
export const taskDelete = (id) => request.delete(`/tasks/${id}`)
export const taskSort = (items) => request.post('/tasks/sort', { items })

export const collegeList = () => request.get('/orgs/colleges')

export const uploadImage = (file, scene = 'cover') => {
  const fd = new FormData()
  fd.append('file', file)
  fd.append('scene', scene)
  return request.post('/uploads', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
}
