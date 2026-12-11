import request from '@/utils/http'

export interface OperationLogItem {
  id: number
  operator: string
  action: string
  content: string
  result: 'SUCCESS' | 'FAIL'
  created_at: string
}

export interface OperationLogParams {
  page?: number
  limit?: number
  keyword?: string
}

export function fetchOperationLogs(params: OperationLogParams) {
  return request.get<Api.Common.PaginatedResponse<OperationLogItem>>({
    url: '/api/system/operation-logs',
    params
  })
}
