/**
 * HTTP 请求封装模块
 * 基于 Axios 封装的 HTTP 请求工具，提供统一的请求/响应处理
 *
 * ## 主要功能
 *
 * - 请求/响应拦截器（自动添加 Token、统一错误处理）
 * - 401 未授权自动登出（带防抖机制）
 * - 请求失败自动重试（可配置）
 * - 统一的成功/错误消息提示
 * - 支持 GET/POST/PUT/DELETE 等常用方法
 *
 * @module utils/http
 * @author Art Design Pro Team
 */

import axios, { AxiosRequestConfig, AxiosResponse, InternalAxiosRequestConfig } from 'axios'
import { useUserStore } from '@/store/modules/user'
import { ApiStatus } from './status'
import { HttpError, handleError, showError, showSuccess } from './error'
import { $t } from '@/locales'
import { BaseResponse } from '@/types'

/** 请求配置常量 */
const REQUEST_TIMEOUT = 15000
const LOGOUT_DELAY = 500
const MAX_RETRIES = 0
const RETRY_DELAY = 1000
const UNAUTHORIZED_DEBOUNCE_TIME = 3000

/** 401防抖状态 */
let isUnauthorizedErrorShown = false
let unauthorizedTimer: NodeJS.Timeout | null = null
let refreshPromise: Promise<string> | null = null

/** 扩展 AxiosRequestConfig */
interface ExtendedAxiosRequestConfig extends AxiosRequestConfig {
  showErrorMessage?: boolean
  showSuccessMessage?: boolean
  skipAuthRefresh?: boolean
  _retry?: boolean
}

interface AuthRetryRequestConfig extends InternalAxiosRequestConfig {
  skipAuthRefresh?: boolean
  _retry?: boolean
}

export interface DownloadResult {
  blob: Blob
  filename: string
}

interface DownloadRequestConfig extends ExtendedAxiosRequestConfig {
  fallbackFilename?: string
}

const { VITE_API_URL, VITE_WITH_CREDENTIALS } = import.meta.env

/** Axios实例 */
const axiosInstance = axios.create({
  timeout: REQUEST_TIMEOUT,
  baseURL: VITE_API_URL,
  withCredentials: VITE_WITH_CREDENTIALS === 'true',
  validateStatus: (status) => status >= 200 && status < 300,
  transformResponse: [
    (data, headers) => {
      const contentType = headers['content-type']
      if (typeof contentType === 'string' && contentType.includes('application/json')) {
        try {
          return JSON.parse(data)
        } catch {
          return data
        }
      }
      return data
    }
  ]
})

/** 请求拦截器 */
axiosInstance.interceptors.request.use(
  (request: InternalAxiosRequestConfig) => {
    const { accessToken } = useUserStore()
    if (accessToken) request.headers.set('Authorization', `Bearer ${accessToken}`)

    if (request.data instanceof URLSearchParams && !request.headers['Content-Type']) {
      request.headers.set('Content-Type', 'application/x-www-form-urlencoded;charset=UTF-8')
    } else if (
      request.data &&
      !(request.data instanceof FormData) &&
      !request.headers['Content-Type']
    ) {
      request.headers.set('Content-Type', 'application/x-www-form-urlencoded;charset=UTF-8')
      request.data = toFormUrlEncoded(request.data)
    }

    return request
  },
  (error) => {
    showError(createHttpError($t('httpMsg.requestConfigError'), ApiStatus.error))
    return Promise.reject(error)
  }
)

/** 响应拦截器 */
axiosInstance.interceptors.response.use(
  async (response: AxiosResponse<BaseResponse>) => {
    if (['blob', 'arraybuffer'].includes(String(response.config.responseType || ''))) {
      return response
    }

    const { code, msg } = response.data
    if (code === ApiStatus.success) return response
    if (code === ApiStatus.unauthorized) return retryWithFreshToken(response.config, msg)
    throw createHttpError(msg || $t('httpMsg.requestFailed'), code, response.data.data)
  },
  async (error) => {
    if (error.response?.status === ApiStatus.unauthorized) {
      return retryWithFreshToken(error.response.config, error.response.data?.msg)
    }
    if (error.response?.data instanceof Blob) {
      const message = await downloadErrorMessage(error.response.data)
      return Promise.reject(
        createHttpError(message || error.message, error.response.status || ApiStatus.error, message)
      )
    }
    return Promise.reject(handleError(error))
  }
)

/** 统一创建HttpError */
function createHttpError(message: string, code: number, data?: unknown) {
  return new HttpError(message, code, { data })
}

/** 处理401错误（带防抖） */
function handleUnauthorizedError(message?: string): never {
  const error = createHttpError(message || $t('httpMsg.unauthorized'), ApiStatus.unauthorized)

  if (!isUnauthorizedErrorShown) {
    isUnauthorizedErrorShown = true
    logOut()

    unauthorizedTimer = setTimeout(resetUnauthorizedError, UNAUTHORIZED_DEBOUNCE_TIME)

    showError(error, true)
    throw error
  }

  throw error
}

/** 重置401防抖状态 */
function resetUnauthorizedError() {
  isUnauthorizedErrorShown = false
  if (unauthorizedTimer) clearTimeout(unauthorizedTimer)
  unauthorizedTimer = null
}

async function retryWithFreshToken(config: AuthRetryRequestConfig, message?: string) {
  if (config.skipAuthRefresh || config._retry) {
    handleUnauthorizedError(message)
  }

  config._retry = true

  try {
    const accessToken = await refreshAccessToken()
    config.headers.set('Authorization', `Bearer ${accessToken}`)
    return axiosInstance.request(config)
  } catch {
    handleUnauthorizedError(message)
  }
}

async function refreshAccessToken(): Promise<string> {
  const userStore = useUserStore()
  if (!userStore.refreshToken) {
    throw createHttpError($t('httpMsg.unauthorized'), ApiStatus.unauthorized)
  }

  if (!refreshPromise) {
    refreshPromise = (async () => {
      const response = (await axiosInstance.request({
        url: '/api/auth/refresh',
        method: 'POST',
        data: { refreshToken: userStore.refreshToken },
        skipAuthRefresh: true
      } as ExtendedAxiosRequestConfig)) as AxiosResponse<BaseResponse<Api.Auth.LoginResponse>>

      const payload = response.data.data
      if (response.data.code !== ApiStatus.success || !payload?.accessToken) {
        throw createHttpError(
          response.data.msg || $t('httpMsg.unauthorized'),
          ApiStatus.unauthorized
        )
      }

      userStore.setToken(payload.accessToken, payload.refreshToken)
      userStore.setUserInfo(payload.user)
      userStore.setLoginStatus(true)

      return payload.accessToken
    })().finally(() => {
      refreshPromise = null
    })
  }

  return refreshPromise
}

/** 退出登录函数 */
function logOut() {
  setTimeout(() => {
    useUserStore().logOut()
  }, LOGOUT_DELAY)
}

/** 是否需要重试 */
function shouldRetry(statusCode: number) {
  return [
    ApiStatus.requestTimeout,
    ApiStatus.internalServerError,
    ApiStatus.badGateway,
    ApiStatus.serviceUnavailable,
    ApiStatus.gatewayTimeout
  ].includes(statusCode)
}

/** 请求重试逻辑 */
async function retryRequest<T>(
  config: ExtendedAxiosRequestConfig,
  retries: number = MAX_RETRIES
): Promise<T> {
  try {
    return await request<T>(config)
  } catch (error) {
    if (retries > 0 && error instanceof HttpError && shouldRetry(error.code)) {
      await delay(RETRY_DELAY)
      return retryRequest<T>(config, retries - 1)
    }
    throw error
  }
}

/** 延迟函数 */
function delay(ms: number) {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

function toFormUrlEncoded(data: unknown): URLSearchParams | unknown {
  if (!isPlainObject(data)) {
    return data
  }

  const params = new URLSearchParams()
  Object.entries(data).forEach(([key, value]) => {
    appendFormValue(params, key, value)
  })

  return params
}

function appendFormValue(params: URLSearchParams, key: string, value: unknown): void {
  if (value === undefined || value === null) {
    return
  }

  if (Array.isArray(value)) {
    value.forEach((item, index) => {
      appendFormValue(params, `${key}[${index}]`, item)
    })
    return
  }

  if (isPlainObject(value)) {
    Object.entries(value).forEach(([childKey, childValue]) => {
      appendFormValue(params, `${key}[${childKey}]`, childValue)
    })
    return
  }

  params.append(key, value instanceof Date ? value.toISOString() : String(value))
}

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return Object.prototype.toString.call(value) === '[object Object]'
}

/** 请求函数 */
async function request<T = any>(config: ExtendedAxiosRequestConfig): Promise<T> {
  // POST | PUT 参数自动填充
  if (
    ['POST', 'PUT'].includes(config.method?.toUpperCase() || '') &&
    config.params &&
    !config.data
  ) {
    config.data = config.params
    config.params = undefined
  }

  try {
    const res = await axiosInstance.request<BaseResponse<T>>(config)

    // 显示成功消息
    if (config.showSuccessMessage && res.data.msg) {
      showSuccess(res.data.msg)
    }

    return res.data.data as T
  } catch (error) {
    if (error instanceof HttpError && error.code !== ApiStatus.unauthorized) {
      const showMsg = config.showErrorMessage !== false
      showError(error, showMsg)
    }
    return Promise.reject(error)
  }
}

async function download(config: DownloadRequestConfig): Promise<DownloadResult> {
  const fallbackFilename = config.fallbackFilename || 'download'

  try {
    const res = await axiosInstance.request<Blob>({
      ...config,
      method: config.method || 'GET',
      responseType: 'blob',
      transformResponse: [(data) => data]
    })

    // Webman 的业务错误可能仍使用 HTTP 200，附件响应须区别于错误 JSON。
    if (res.data.type.includes('application/json') && !res.headers['content-disposition']) {
      throw createHttpError(await downloadErrorMessage(res.data), ApiStatus.error)
    }

    return {
      blob: res.data,
      filename: resolveDownloadFilename(res.headers['content-disposition'], fallbackFilename)
    }
  } catch (error) {
    if (error instanceof HttpError && error.code !== ApiStatus.unauthorized) {
      showError(error, config.showErrorMessage !== false)
    }
    return Promise.reject(error)
  }
}

async function downloadErrorMessage(data: Blob): Promise<string> {
  const text = (await data.text()).trim()
  if (text === '') {
    return ''
  }

  try {
    const json = JSON.parse(text) as { msg?: unknown }
    return typeof json.msg === 'string' && json.msg.trim() !== '' ? json.msg : text
  } catch {
    return text
  }
}

function resolveDownloadFilename(disposition: unknown, fallbackFilename: string) {
  if (typeof disposition !== 'string' || disposition === '') {
    return fallbackFilename
  }

  const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i)
  if (utf8Match?.[1]) {
    return decodeURIComponent(utf8Match[1])
  }

  const asciiMatch = disposition.match(/filename="?([^";]+)"?/i)
  if (asciiMatch?.[1]) {
    return decodeURIComponent(asciiMatch[1])
  }

  return fallbackFilename
}

/** API方法集合 */
const api = {
  get<T>(config: ExtendedAxiosRequestConfig) {
    return retryRequest<T>({ ...config, method: 'GET' })
  },
  post<T>(config: ExtendedAxiosRequestConfig) {
    return retryRequest<T>({ ...config, method: 'POST' })
  },
  put<T>(config: ExtendedAxiosRequestConfig) {
    return retryRequest<T>({ ...config, method: 'PUT' })
  },
  del<T>(config: ExtendedAxiosRequestConfig) {
    return retryRequest<T>({ ...config, method: 'DELETE' })
  },
  request<T>(config: ExtendedAxiosRequestConfig) {
    return retryRequest<T>(config)
  },
  download(config: DownloadRequestConfig) {
    return download(config)
  }
}

export default api
