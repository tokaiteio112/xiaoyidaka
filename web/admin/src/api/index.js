import request from './request'

export { getToken } from './request'

export const login = (data) => request.post('/login', data)
export const logout = () => request.post('/logout')
export const profile = () => request.get('/profile')

export const dashboard = () => request.get('/dashboard')

export const uploadImage = (file, scene = 'cover') => {
  const fd = new FormData()
  fd.append('file', file)
  fd.append('scene', scene)
  return request.post('/uploads', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
}

// 打卡任务
export const taskList = (params) => request.get('/tasks', { params })
export const taskRead = (id) => request.get(`/tasks/${id}`)
export const taskSave = (data, id) =>
  id ? request.put(`/tasks/${id}`, data) : request.post('/tasks', data)
export const taskDelete = (id) => request.delete(`/tasks/${id}`)
export const taskToggle = (id, status) => request.post(`/tasks/${id}/toggle`, { status })
export const taskCopy = (id) => request.post(`/tasks/${id}/copy`)
export const taskSort = (items) => request.post('/tasks/sort', { items })

// 打卡记录
export const recordList = (params) => request.get('/records', { params })
export const recordRead = (id) => request.get(`/records/${id}`)
export const recordDelete = (id) => request.delete(`/records/${id}`)
export const recordExport = (params) =>
  request.get('/records/export', { params, responseType: 'blob' })

// 统计
export const statsCheckin = (params) => request.get('/stats/checkin', { params })
export const statsCheckinExport = (params) =>
  request.get('/stats/checkin/export', { params, responseType: 'blob' })
export const statsLike = (params) => request.get('/stats/like', { params })
export const statsLikeExport = (params) =>
  request.get('/stats/like/export', { params, responseType: 'blob' })
export const statsViews = () => request.get('/stats/views')

// 宣传位
export const bannerList = () => request.get('/banners')
export const bannerCreate = (data) => request.post('/banners', data)
export const bannerUpdate = (id, data) => request.put(`/banners/${id}`, data)
export const bannerDelete = (id) => request.delete(`/banners/${id}`)

// 组织 / 账号 / 设置
export const orgColleges = () => request.get('/orgs/colleges')
export const collegeList = orgColleges
export const orgList = () => request.get('/orgs')

export const accountList = () => request.get('/accounts')
export const accountCreate = (data) => request.post('/accounts', data)
export const accountUpdate = (id, data) => request.put(`/accounts/${id}`, data)
export const accountDelete = (id) => request.delete(`/accounts/${id}`)
export const accountResetPassword = (id, password) =>
  request.post(`/accounts/${id}/reset-password`, { password })

export const configRead = () => request.get('/config')
export const configSave = (data) => request.put('/config', data)
