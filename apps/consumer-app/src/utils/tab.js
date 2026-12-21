const TAB_PATHS = new Set([
  '/pages/home/index',
  '/pages/mall/index',
  '/pages/video/index',
  '/pages/tasks/index',
  '/pages/mine/index',
])

/** 打开五栏页：优先 switchTab 保活，避免整页卸载白屏 */
export function openTabPage(url) {
  const path = String(url || '').split('?')[0]
  if (!TAB_PATHS.has(path)) {
    uni.navigateTo({ url })
    return
  }
  uni.switchTab({
    url: path,
    fail: () => uni.reLaunch({ url: path }),
  })
}

export function isTabPage(url) {
  return TAB_PATHS.has(String(url || '').split('?')[0])
}

/**
 * H5 custom tabBar: hide native bar when present.
 * Non-tab pages reject with `{ errMsg: 'hideTabBar:fail not TabBar page' }` —
 * that plain object becomes an unhandled rejection / pageerror if fail is omitted.
 */
export function safeHideTabBar() {
  if (typeof uni === 'undefined' || typeof uni.hideTabBar !== 'function') return
  try {
    uni.hideTabBar({
      animation: false,
      fail: () => { /* expected on non-tab routes */ },
    })
  } catch {
    /* sync environments without tabBar */
  }
}
