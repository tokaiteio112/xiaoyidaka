import axios from 'axios'
import { showToast } from 'vant'

/**
 * 发布端请求层
 *
 * 发布端复用后台接口 /admin-api/*，令牌由 /api/publisher/token 换取，
 * 存在 publish_token 里，和打卡端的 h5_token 互不干扰。
 */
const request = axios.create({
  baseURL: '/admin-api',
  timeout: 60000,
})

export function getPublishToken() {
  return localStorage.getItem('publish_token') || ''
}

export function setPublishToken(token) {
  if (token) localStorage.setItem('publish_token', token)
  else localStorage.removeItem('publish_token')
}

request.interceptors.request.use((config) => {
  const token = getPublishToken()
  if (token) config.headers['Admin-Token'] = token
  return config
})

request.interceptors.response.use(
  (response) => {
    const data = response.data
    if (data instanceof Blob) return data
    if (data && data.code === 0) return data.data

    if (data?.code === 1001) {
      // 后台令牌过期：回打卡首页，重新进发布端时会再换一次
      setPublishToken('')
      localStorage.removeItem('publish_admin')
      if (!location.hash.includes('/publish')) location.hash = '#/'
    } else {
      showToast(data?.msg || '请求失败')
    }
    return Promise.reject(Object.assign(new Error(data?.msg || '请求失败'), { code: data?.code }))
  },
  (error) => {
    const msg = error.response?.data?.msg || error.message || '网络异常'
    showToast(msg)
    return Promise.reject(error)
  },
)

export default request
