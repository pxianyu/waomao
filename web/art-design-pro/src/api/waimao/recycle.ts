import request from '@/utils/http'

export type RecycleEntityType = 'customer' | 'product' | 'purchase' | 'sales'
export type RecycleEndpoint = 'customers' | 'products' | 'procurement-orders' | 'sales-orders'

export interface RecycleOption {
  value: string | number
  label: string
}

export interface RecycleFilter {
  key: string
  label: string
  type?: 'text' | 'select'
  options?: RecycleOption[]
}

export interface RecycleColumn {
  key: string
  label: string
  minWidth?: number
  type?: 'text' | 'image'
  sortable?: boolean
}

export interface RecycleTableConfig {
  title: string
  entityType: RecycleEntityType
  endpoint: RecycleEndpoint
  filters?: RecycleFilter[]
  columns: RecycleColumn[]
  labelKeys: string[]
  selectionRestore?: boolean
  showRefresh?: boolean
  showIndex?: boolean
}

export interface RecyclePageParams {
  [key: string]: string | number | undefined
  page?: number
  limit?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface RecycleItem {
  [key: string]: string | number | null | undefined
  id: number
}

export interface RestoreRecycleParams {
  entityType: RecycleEntityType
  id: number
}

export type RecyclePage = Api.Common.PaginatedResponse<RecycleItem>

export function fetchRecycleList(endpoint: RecycleEndpoint, params: RecyclePageParams) {
  return request.get<RecyclePage>({
    url: `/api/recycle/${endpoint}`,
    params
  })
}

export function fetchRestoreRecycleItem(params: RestoreRecycleParams) {
  return request.post<Record<string, never>>({
    url: '/api/recycle/restore',
    params
  })
}
