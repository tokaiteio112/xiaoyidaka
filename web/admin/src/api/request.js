import axios from 'axios'
import { ElMessage } from 'element-plus'

const request = axios.create({
  baseURL: '/admin-api',
  timeout: 60000,
})

export function getToken() {
  return localStorage.getItem('admin_token') || ''
}

request.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers['Admin-Token'] = token
  return config
})

request.interceptors.response.use(
  (response) => {
    const data = response.data
    // 导出这类文件下载直接返回
    if (data instanceof Blob) return data

    if (data && data.code === 0) return data.data

    const code = data?.code
    if (code === 1001) {
      localStorage.removeItem('admin_token')
      localStorage.removeItem('admin_info')
      if (!location.hash.includes('/login')) location.href = '/manage/#/login'
    }
    ElMessage.error(data?.msg || '请求失败')
    return Promise.reject(new Error(data?.msg || '请求失败'))
  },
  (error) => {
    const status = error.response?.status
    if (status === 401) {
      localStorage.removeItem('admin_token')
      localStorage.removeItem('admin_info')
      if (!location.hash.includes('/login')) location.href = '/manage/#/login'
    }
    ElMessage.error(error.response?.data?.msg || error.message || '网络异常')
    return Promise.reject(error)
  },
)

export default request
