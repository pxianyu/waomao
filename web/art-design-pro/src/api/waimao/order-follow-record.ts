import request from '@/utils/http'

export type OrderFollowRecordDomain = 'sales' | 'purchase'

export interface OrderFollowRecordMeta {
  title: string
  orderLabel: string
}

export interface OrderFollowRecord {
  id: number
  order_id: number
  order_no: string
  follow_at: string
  content: string
  created_by_name: string
  created_at: string
  updated_by_name: string
  updated_at: string
}

export interface OrderFollowRecordParams {
  page?: number
  limit?: number
  order_no?: string
}

export interface OrderFollowRecordPayload {
  id: number
  follow_at: string
  content: string
}

export type OrderFollowRecordPage = Api.Common.PaginatedResponse<OrderFollowRecord>

const basePath = (domain: OrderFollowRecordDomain) =>
  domain === 'sales' ? '/api/sales-orders/follow-records' : '/api/procurement/orders/follow-records'

export function fetchOrderFollowRecordMeta(domain: OrderFollowRecordDomain) {
  return request.get<OrderFollowRecordMeta>({ url: `${basePath(domain)}/meta` })
}

export function fetchOrderFollowRecords(
  domain: OrderFollowRecordDomain,
  params: OrderFollowRecordParams
) {
  return request.get<OrderFollowRecordPage>({ url: basePath(domain), params })
}

export function fetchOrderFollowRecordDetail(domain: OrderFollowRecordDomain, id: number) {
  return request.get<{ detail: OrderFollowRecord }>({
    url: `${basePath(domain)}/detail`,
    params: { id }
  })
}

export function fetchUpdateOrderFollowRecord(
  domain: OrderFollowRecordDomain,
  data: OrderFollowRecordPayload
) {
  return request.post<{ detail: OrderFollowRecord }>({
    url: `${basePath(domain)}/save`,
    data
  })
}

export function fetchDeleteOrderFollowRecords(domain: OrderFollowRecordDomain, ids: number[]) {
  return request.post<{ deleted_count: number }>({
    url: `${basePath(domain)}/delete`,
    data: { ids }
  })
}
