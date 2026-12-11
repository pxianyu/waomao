import request from '@/utils/http'

export interface InventoryStockOption {
  value: string | number
  label: string
}

export interface InventoryStockField {
  key: string
  label: string
  type?: 'text' | 'warehouse' | 'select'
  placeholder?: string
  options?: InventoryStockOption[]
}

export interface InventoryStockMeta {
  title: string
  searchFields: InventoryStockField[]
  warehouseOptions: InventoryStockOption[]
  columns: InventoryStockField[]
}

export interface InventoryStockPageParams {
  page?: number
  limit?: number
  keyword?: string
  attr1?: string
  warehouse_id?: string
  category_id?: string
  sort_by?: string
  sort_order?: string
  [key: string]: string | number | undefined
}

export interface InventoryStockItem {
  [key: string]: string | number | null | undefined
  id: string
  product_no?: string
  detail_text?: string
  pic?: string
  pic_url?: string
  warehouse_name?: string
  stock_qty?: string | number
  sku_no?: string
  name_zh?: string
  name_en?: string
  category_name?: string
  unit_name?: string
  spec_en?: string
  hs_code?: string
  purchase_price?: string | number
  sales_price?: string | number
  attr1?: string
  package_unit?: string
  inner_qty?: string | number
  volume_m3?: string | number
  gross_weight?: string | number
  net_weight?: string | number
}

export interface InventoryStockSummary {
  stock_total?: string | number
  summary_text?: string
}

export type InventoryStockPage = Api.Common.PaginatedResponseWith<
  InventoryStockItem,
  {
    summary?: InventoryStockSummary | null
  }
>

export interface InventoryStockDetailPayload {
  title: string
  subject: string
  headers: string[]
  rows: Array<Array<string | number | null>>
  note?: string
}

export type InventoryStockMovementType = 'inbound' | 'outbound'

export interface InventoryStockMovementParams {
  page?: number
  limit?: number
  document_keyword?: string
  date?: string
  warehouse_id?: string
  source_type?: string
  order_remark?: string
  product_keyword?: string
  product_name?: string
  spec?: string
  item_remark?: string
  created_by?: string
  [key: string]: string | number | undefined
}

export interface InventoryStockMovementColumn {
  key: string
  label: string
}

export interface InventoryStockMovementPage {
  records: InventoryStockItem[]
  current: number
  size: number
  total: number
  columns: InventoryStockMovementColumn[]
}

export function fetchInventoryStockMeta() {
  return request.get<InventoryStockMeta>({
    url: '/api/inventory/stocks/meta'
  })
}

export function fetchInventoryStockList(params: InventoryStockPageParams) {
  return request.get<InventoryStockPage>({
    url: '/api/inventory/stocks',
    params
  })
}

export function fetchInventoryStockDetail(id: string) {
  return request.get<{ payload: InventoryStockDetailPayload }>({
    url: '/api/inventory/stocks/detail',
    params: { id }
  })
}

export function downloadInventoryStockExport(params: InventoryStockPageParams) {
  return request.download({
    url: '/api/inventory/stocks/export',
    params,
    fallbackFilename: 'inventory-stocks.csv'
  })
}

export function downloadInventoryAuditTemplate(params: InventoryStockPageParams) {
  return request.download({
    url: '/api/inventory/stocks/audit-template',
    params,
    fallbackFilename: 'inventory-audit-template.csv'
  })
}

export function fetchInventoryStockMovementDetails(
  type: InventoryStockMovementType,
  params: InventoryStockMovementParams
) {
  return request.get<InventoryStockMovementPage>({
    url: `/api/inventory/stocks/${type}-details`,
    params
  })
}
