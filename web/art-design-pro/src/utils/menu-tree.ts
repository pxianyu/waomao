import type { AppRouteRecord } from '@/types/router'

export const hasMenuPath = (items: AppRouteRecord[], path: string): boolean => {
  return items.some((item) => item.path === path || hasMenuPath(item.children || [], path))
}

export const hasMenuAuth = (items: AppRouteRecord[], path: string, authMark: string): boolean => {
  return items.some((item) => {
    if (item.path === path) {
      return (item.meta?.authList || []).some((auth) => auth.authMark === authMark)
    }
    return hasMenuAuth(item.children || [], path, authMark)
  })
}

export const findMenuPathByAuthMark = (
  items: AppRouteRecord[],
  authMark: string
): string | undefined => {
  for (const item of items) {
    if (item.meta?.authMark === authMark && item.path) {
      return item.path
    }

    const childPath = findMenuPathByAuthMark(item.children || [], authMark)
    if (childPath) {
      return childPath
    }
  }

  return undefined
}
