/**
 * 本地缓存的当前用户
 *
 * 页面头部要显示姓名/学院，每页都请求一次 /auth/me 太浪费。
 * 登录成功时会写一份；Layout 挂载时再刷一次校正。
 */
const KEY = 'h5_user'

export function getUser() {
  try {
    return JSON.parse(localStorage.getItem(KEY) || '{}')
  } catch (e) {
    return {}
  }
}

export function setUser(user) {
  if (user) localStorage.setItem(KEY, JSON.stringify(user))
  else localStorage.removeItem(KEY)
}

/** 今天星期几（中文） */
export function weekdayText(date = new Date()) {
  return ['星期日', '星期一', '星期二', '星期三', '星期四', '星期五', '星期六'][date.getDay()]
}

/** 2026-05-19 */
export function ymd(date = new Date()) {
  const p = (n) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${p(date.getMonth() + 1)}-${p(date.getDate())}`
}

/** 2026.05.19 */
export function ymdDot(value) {
  return String(value || '').replace(/-/g, '.')
}

/** 2026-05-19 18:30:21 → 05-19 18:30 */
export function shortTime(value) {
  const s = String(value || '')
  if (s.length < 16) return s
  return s.slice(5, 16)
}

/** 性别：1男 2女 */
export function genderText(g) {
  return Number(g) === 1 ? '男' : Number(g) === 2 ? '女' : ''
}
