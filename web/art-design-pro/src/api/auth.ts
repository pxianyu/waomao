import request from '@/utils/http'

/**
 * 登录
 * @param params 登录参数
 * @returns 登录响应
 */
export function fetchLogin(params: Api.Auth.LoginParams) {
  return request.post<Api.Auth.LoginResponse>({
    url: '/api/auth/login',
    params
  })
}

/**
 * 注册体验套餐租户
 */
export function fetchRegister(params: Api.Auth.RegisterParams) {
  return request.post<Api.Auth.RegisterResponse>({
    url: '/api/auth/register',
    params
  })
}

/**
 * 退出登录
 */
export function fetchLogout() {
  return request.post<Record<string, never>>({
    url: '/api/auth/logout'
  })
}

/**
 * 刷新 token
 * @param params 刷新参数
 * @returns 登录响应
 */

/**
 * 获取用户信息
 * @returns 用户信息
 */
export function fetchGetUserInfo() {
  return request.get<Api.Auth.UserInfo>({
    url: '/api/user/info'
  })
}

/**
 * 获取平台用户信息
 */
export function fetchGetPlatformUserInfo() {
  return request.get<Api.Auth.UserInfo>({
    url: '/api/platform/user/info'
  })
}
