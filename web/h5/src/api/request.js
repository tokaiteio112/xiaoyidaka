import axios from 'axios'
import { showToast } from 'vant'

const request = axios.create({
  baseURL: '/api',
  timeout: 60000,
})

export function getToken() {
  return localStorage.getItem('h5_token') || ''
}

export function setToken(token) {
  if (token) localStorage.setItem('h5_token', token)
  else localStorage.removeItem('h5_token')
}

request.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers['X-Token'] = token
  return config
})

request.interceptors.response.use(
  (response) => {
    const data = response.data
    if (data instanceof Blob) return data
    if (data && data.code === 0) return data.data

    if (data?.code === 1001) {
      localStorage.removeItem('h5_token')
      localStorage.removeItem('h5_user')
      if (!location.hash.includes('/login')) {
        location.hash = '#/login'
      }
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
