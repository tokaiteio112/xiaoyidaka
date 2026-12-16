import request from './request'

export { getToken, setToken } from './request'

// 登录
export const siteInfo = () => request.get('/site')
export const devLogin = (data) => request.post('/auth/dev-login', data)
export const exchangeTicket = (ticket) => request.get('/auth/ticket', { params: { ticket } })
export const me = () => request.get('/auth/me')
export const logout = () => request.post('/auth/logout')

// 打卡端
export const taskList = () => request.get('/tasks')
export const taskDetail = (id) => request.get(`/tasks/${id}`)
export const taskCalendar = (id, month) => request.get(`/tasks/${id}/calendar`, { params: { month } })
export const taskSlots = (id) => request.get(`/tasks/${id}/slots`)

export const submitCheckin = (data) => request.post('/checkin', data)

export const community = (id, params) => request.get(`/tasks/${id}/community`, { params })
export const ranking = (id, params) => request.get(`/tasks/${id}/ranking`, { params })
export const likeRanking = (id, params) => request.get(`/tasks/${id}/like-ranking`, { params })
export const toggleLike = (recordId, action) => request.post(`/records/${recordId}/like`, { action })
export const collegeList = () => request.get('/orgs/colleges')

// 发布端：易班账号换后台令牌
export const publisherToken = () => request.post('/publisher/token')

// 上传
export const uploadImage = (file, scene = 'checkin') => {
  const fd = new FormData()
  fd.append('file', file)
  fd.append('scene', scene)
  return request.post('/uploads', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
}
