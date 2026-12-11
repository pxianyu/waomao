/**
 * v-auth 权限指令
 *
 * 基于当前路由 meta.authList 控制 DOM 显示，支持相对动作和完整权限标识。
 */

import { router } from '@/router'
import { App, Directive, DirectiveBinding } from 'vue'

export type AuthDirective = Directive<HTMLElement, string>

function checkAuthPermission(el: HTMLElement, binding: DirectiveBinding<string>): void {
  const currentRoute = router.currentRoute.value
  const pageAuthMark = String(currentRoute.meta.authMark || '')
  const authList = (currentRoute.meta.authList as Array<{ authMark: string }>) || []
  const hasPermission =
    (pageAuthMark !== '' && binding.value === pageAuthMark) ||
    authList.some((item) => {
      const authMark = String(item.authMark || '')
      if (!authMark) return false
      return (
        authMark === binding.value ||
        (pageAuthMark !== '' && `${pageAuthMark}.${authMark}` === binding.value)
      )
    })

  if (!hasPermission) {
    removeElement(el)
  }
}

function removeElement(el: HTMLElement): void {
  if (el.parentNode) {
    el.parentNode.removeChild(el)
  }
}

const authDirective: AuthDirective = {
  mounted: checkAuthPermission,
  updated: checkAuthPermission
}

export function setupAuthDirective(app: App): void {
  app.directive('auth', authDirective)
}
