import request from '@/utils/http'

export interface CustomerFollowRecordOption {
  value: string | number
  label: string
}

export interface CustomerFollowRecordMeta {
  title: string
  followMethodOptions: CustomerFollowRecordOption[]
}

export interface CustomerFollowRecord {
  id: number
  customer_id: number
  customer_no: string
  customer_name: string
  follow_method_code: string
  follow_method_name: string
  follow_at: string
  content: string
  created_by_name: string
  created_at: string
  updated_by_name: string
  updated_at: string
}

export interface CustomerFollowRecordParams {
  page?: number
  limit?: number
  customer_no?: string
  customer_name?: string
  follow_method_code?: string
}

export interface CustomerFollowRecordPayload {
  id: number
  follow_method_code: string
  follow_at: string
  content: string
}

export type CustomerFollowRecordPage = Api.Common.PaginatedResponse<CustomerFollowRecord>

export function fetchCustomerFollowRecordMeta() {
  return request.get<CustomerFollowRecordMeta>({
    url: '/api/customers/follow-records/meta'
  })
}

export function fetchCustomerFollowRecords(params: CustomerFollowRecordParams) {
  return request.get<CustomerFollowRecordPage>({
    url: '/api/customers/follow-records',
    params
  })
}

export function fetchCustomerFollowRecordDetail(id: number) {
  return request.get<{ detail: CustomerFollowRecord }>({
    url: '/api/customers/follow-records/detail',
    params: { id }
  })
}

export function fetchUpdateCustomerFollowRecord(data: CustomerFollowRecordPayload) {
  return request.post<{ detail: CustomerFollowRecord }>({
    url: '/api/customers/follow-records/save',
    data
  })
}

export function fetchDeleteCustomerFollowRecords(ids: number[]) {
  return request.post<{ deleted_count: number }>({
    url: '/api/customers/follow-records/delete',
    data: { ids }
  })
}

export function downloadAllCustomerFollowRecords(params: CustomerFollowRecordParams) {
  return request.download({
    url: '/api/customers/follow-records/export-all',
    params,
    fallbackFilename: 'customer-follow-records.csv'
  })
}

export function downloadSelectedCustomerFollowRecords(ids: number[]) {
  return request.download({
    url: '/api/customers/follow-records/export-selected',
    method: 'POST',
    data: { ids },
    fallbackFilename: 'customer-follow-records.csv'
  })
}
