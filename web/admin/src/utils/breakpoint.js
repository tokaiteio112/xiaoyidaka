import { ref } from 'vue'

/**
 * 是否手机宽度
 *
 * 后台大部分页面是表格 + 表单，手机上要换一套布局（抽屉导航、标签上移、
 * 次要列隐藏）。与其在每个组件里各写一遍 matchMedia，这里统一维护一份：
 * 模块加载时监听一次，全应用共享同一个 ref。
 */
const QUERY = '(max-width: 767px)'

const mql = typeof window !== 'undefined' && window.matchMedia
  ? window.matchMedia(QUERY)
  : null

const isMobile = ref(mql ? mql.matches : false)

if (mql) {
  const onChange = (e) => { isMobile.value = e.matches }
  // Safari 13 及以下只有 addListener
  if (mql.addEventListener) mql.addEventListener('change', onChange)
  else mql.addListener(onChange)
}

export function useIsMobile() {
  return isMobile
}
