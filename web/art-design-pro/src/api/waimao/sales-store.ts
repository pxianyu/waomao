import request from '@/utils/http'

export interface SalesStore {
  id: number
  name: string
  mode: 'SHARED' | 'INDEPENDENT'
  enabled: number
  address: string
  contact: string
  manager_id: number
  commission_enabled: number
  customer_pricing_enabled: number
  receipt_account?: { name: string; bank: string; number: string } | null
}

export interface StoreCustomer {
  id: number
  name_zh: string
  customer_no: string
  dealer_status: string
  level_id: number | null
  commission_enabled: number
}

export interface StoreOption {
  id: number
  label: string
}

export function fetchSalesStores(page = 1, limit = 20) {
  return request.get<Api.Common.PaginatedResponse<SalesStore>>({
    url: '/api/stores',
    params: { page, limit }
  })
}

export function fetchStore(id: number) {
  return request.get<{ store: SalesStore; member_ids: number[]; product_ids: number[] }>({
    url: '/api/stores/detail',
    params: { id }
  })
}

export function fetchStoreOptions(
  kind: 'employee' | 'product' | 'customer',
  keyword = '',
  ids?: number[]
) {
  return request.get<{ items: StoreOption[] }>({
    url: '/api/stores/options',
    params: { kind, keyword, ids: ids?.join(',') }
  })
}

export function saveStore(data: SalesStore & { member_ids: number[]; product_ids: number[] }) {
  return request.post<{ id: number }>({
    url: '/api/stores/save',
    headers: { 'Content-Type': 'application/json' },
    data
  })
}

export function fetchStoreCustomers(store_id: number, page: number, keyword: string) {
  return request.get<Api.Common.PaginatedResponse<StoreCustomer>>({
    url: '/api/channel-customers',
    params: { store_id, page, keyword }
  })
}

export function fetchStoreCustomerLevels(store_id: number) {
  return request.get<{ items: Array<{ value: string; label: string }> }>({
    url: '/api/channel-customers/levels',
    params: { store_id }
  })
}

export function saveStoreCustomer(data: {
  store_id: number
  customer_id: number
  level_id: number | null
  commission_enabled: number
  reason: string
  remove: boolean
}) {
  return request.post({
    url: '/api/channel-customers/save',
    data: { ...data, remove: Number(data.remove) }
  })
}
