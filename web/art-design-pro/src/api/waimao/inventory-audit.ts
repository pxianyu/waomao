import request from '@/utils/http'

export interface InventoryAuditOption {
  value: string | number
  label: string
}

export interface InventoryAuditField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: InventoryAuditOption[]
}

export interface InventoryAuditMeta {
  title: string
  searchFields: InventoryAuditField[]
  warehouseOptions: InventoryAuditOption[]
  columns: InventoryAuditField[]
}

export interface InventoryAuditPageParams {
  page?: number
  limit?: number
  keyword?: string
  [key: string]: string | number | undefined
}

export interface InventoryAuditItem {
  [key: string]: string | number | null | undefined
  id: number
  audit_no?: string
  status?: string
  status_text?: string
  warehouse_name?: string
  audit_date?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface InventoryAuditProductParams {
  page?: number
  limit?: number
  warehouse_id?: number
  keyword?: string
  name_zh?: string
  spec_en?: string
  attr1?: string
  batch_keyword?: string
  category_id?: number
  [key: string]: string | number | undefined
}

export interface InventoryAuditProductItem {
  [key: string]: string | number | null | undefined
  id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  pic?: string
  pic_url?: string
  spec_en?: string
  hs_code?: string
  attr1?: string
  package_unit?: string
  inner_qty?: string | number
  volume_m3?: string | number
  gross_weight?: string | number
  net_weight?: string | number
  category_name?: string
  unit_name?: string
  stock_qty?: string | number
}

export interface InventoryAuditSaveItem {
  product_id: number
  actual_qty: string
  remark?: string
}

export interface InventoryAuditPayload {
  warehouse_id: number
  remark?: string
  items: InventoryAuditSaveItem[]
}

export interface InventoryAuditDetailPayload {
  title: string
  summary: Array<{ label: string; value: string }>
  headers: string[]
  rows: Array<Array<string | number | null>>
}

export type InventoryAuditPage = Api.Common.PaginatedResponse<InventoryAuditItem>
export type InventoryAuditProductPage = Api.Common.PaginatedResponse<InventoryAuditProductItem>

export function fetchInventoryAuditMeta() {
  return request.get<InventoryAuditMeta>({
    url: '/api/inventory/audits/meta'
  })
}

export function fetchInventoryAuditList(params: InventoryAuditPageParams) {
  return request.get<InventoryAuditPage>({
    url: '/api/inventory/audits',
    params
  })
}

export function fetchInventoryAuditDetail(id: number) {
  return request.get<{ payload: InventoryAuditDetailPayload }>({
    url: '/api/inventory/audits/detail',
    params: { id }
  })
}

export function fetchInventoryAuditProducts(params: InventoryAuditProductParams) {
  return request.get<InventoryAuditProductPage>({
    url: '/api/inventory/audits/products',
    params
  })
}

export function fetchSaveInventoryAudit(params: InventoryAuditPayload) {
  return request.post<{ id: number; audit_no: string; item_count: number }>({
    url: '/api/inventory/audits/save',
    params
  })
}

export function fetchDeleteInventoryAudit(ids: number[]) {
  return request.post<{ deleted: number }>({
    url: '/api/inventory/audits/delete',
    params: { ids: ids.join(',') }
  })
}

export function fetchImportInventoryAudit(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<{ id: number; audit_no: string; item_count: number }>({
    url: '/api/inventory/audits/import',
    data
  })
}
