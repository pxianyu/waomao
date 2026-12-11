import request from '@/utils/http'

export interface WarehousePageParams {
  page?: number
  limit?: number
  bianhao?: string
  name?: string
  lxr?: string
  tel?: string
  youbian?: string
  address?: string
  beizhu?: string
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface WarehouseItem {
  id: number
  warehouse_no: string
  name: string
  contact_name?: string
  phone?: string
  zip_code?: string
  address?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WarehousePayload {
  id?: number
  bianhao?: string
  name: string
  lxr?: string
  tel?: string
  youbian?: string
  address?: string
  beizhu?: string
}

export type WarehousePage = Api.Common.PaginatedResponse<WarehouseItem>

export function fetchWarehouseList(params: WarehousePageParams) {
  return request.get<WarehousePage>({
    url: '/api/inventory/warehouses',
    params
  })
}

export function fetchSaveWarehouse(params: WarehousePayload) {
  return request.post<Record<string, never>>({
    url: '/api/inventory/warehouses/save',
    params
  })
}

export function fetchDeleteWarehouse(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/inventory/warehouses/delete',
    params: { ids }
  })
}
