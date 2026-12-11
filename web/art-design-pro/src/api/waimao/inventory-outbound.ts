import request from '@/utils/http'

export interface InventoryOutboundOption {
  value: string | number
  label: string
}

export interface InventoryOutboundField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: InventoryOutboundOption[]
}

export interface InventoryPendingOutboundMeta {
  title: string
  searchFields: InventoryOutboundField[]
  warehouseOptions: InventoryOutboundOption[]
  columns: InventoryOutboundField[]
}

export interface InventoryPendingOutboundPageParams {
  page?: number
  limit?: number
  bianhao?: string
  djdate?: string
  outbound_status?: string
  [key: string]: string | number | undefined
}

export interface InventoryPendingOutboundItem {
  [key: string]: string | number | null | undefined
  id: number
  sales_no?: string
  outbound_status_text?: string
  product_total_qty?: string | number
  outbound_total_qty?: string | number
  pending_total_qty?: string | number
  customer_name?: string
  sales_status_text?: string
  shipping_status_text?: string
  order_date?: string
  delivery_date?: string
  created_by_name?: string
  created_at?: string
}

export interface CreateInventoryOutOrderResult {
  id?: number
  out_no?: string
  item_count?: number
}

export interface InventoryPendingOutboundFormItem {
  sales_order_item_id: number
  product_id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  unit_name?: string
  unit_code?: string
  spec_zh?: string
  order_qty: string | number
  stock_qty: string | number
  outbound_qty: string | number
  pending_qty: string | number
  quantity: string | number
  remark?: string
}

export interface InventoryPendingOutboundFormDefaults {
  sales_order_id: number
  sales_no?: string
  customer_name?: string
  sales_status_text?: string
  shipping_status_text?: string
  order_date?: string
  warehouse_id: number
  out_date: string
  remark?: string
  items: InventoryPendingOutboundFormItem[]
}

export interface InventoryPendingOutboundFormPayload {
  title: string
  warehouse_options: InventoryOutboundOption[]
  defaults: InventoryPendingOutboundFormDefaults
}

export interface InventoryPendingOutboundCreatePayload {
  sales_order_id: number
  warehouse_id: number
  out_date: string
  remark?: string
  items: Array<{
    sales_order_item_id: number
    quantity: string | number
    remark?: string
  }>
}

export type InventoryPendingOutboundPage =
  Api.Common.PaginatedResponse<InventoryPendingOutboundItem>

export interface InventoryOutOrderMeta {
  title: string
  searchFields: InventoryOutboundField[]
  warehouseOptions: InventoryOutboundOption[]
  productCategoryOptions: InventoryOutboundOption[]
  columns: InventoryOutboundField[]
}

export interface InventoryOutOrderPageParams {
  page?: number
  limit?: number
  bianhao?: string
  djdate?: string
  source_type?: string
  warehouse_name?: string
  beizhu?: string
  [key: string]: string | number | undefined
}

export interface InventoryOutOrderItem {
  [key: string]: string | number | null | undefined
  id: number
  out_no?: string
  warehouse_name?: string
  out_date?: string
  source_no?: string
  source_type_text?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface InventoryOutOrderDetailPayload {
  title: string
  subject: string
  meta?: {
    warehouse_name?: string
    out_date?: string
    remark?: string
    created_by_name?: string
    created_at?: string
    updated_by_name?: string
    updated_at?: string
  }
  headers: string[]
  rows: Array<Array<string | number | null>>
  note?: string
}

export type InventoryOutOrderPage = Api.Common.PaginatedResponse<InventoryOutOrderItem>
export type InventoryOutOrderProductPage =
  Api.Common.PaginatedResponse<InventoryOutOrderProductItem>

export interface InventoryOutOrderProductParams {
  page?: number
  limit?: number
  warehouse_id?: number
  keyword?: string
  name_zh?: string
  spec_zh?: string
  attr1?: string
  batch_keyword?: string
  category_id?: number
  [key: string]: string | number | undefined
}

export interface InventoryOutOrderProductItem {
  [key: string]: string | number | null | undefined
  id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  spec_zh?: string
  attr1?: string
  category_name?: string
  unit_name?: string
  stock_qty?: string | number
}

export interface InventoryOutOrderSaveItem {
  product_id: number
  quantity: string
  remark?: string
}

export interface InventoryOutOrderPayload {
  warehouse_id: number
  out_date: string
  remark?: string
  customer_name?: string
  items: InventoryOutOrderSaveItem[]
}

export function fetchInventoryPendingOutboundMeta() {
  return request.get<InventoryPendingOutboundMeta>({
    url: '/api/inventory/pending-outbound/meta'
  })
}

export function fetchInventoryPendingOutboundList(params: InventoryPendingOutboundPageParams) {
  return request.get<InventoryPendingOutboundPage>({
    url: '/api/inventory/pending-outbound',
    params
  })
}

export function fetchInventoryPendingOutboundForm(salesOrderId: number, warehouseId?: number) {
  return request.get<{ payload: InventoryPendingOutboundFormPayload }>({
    url: '/api/inventory/pending-outbound/form',
    params: {
      sales_order_id: salesOrderId,
      warehouse_id: warehouseId
    }
  })
}

export function fetchCreateInventoryOutOrder(payload: InventoryPendingOutboundCreatePayload) {
  return request.post<CreateInventoryOutOrderResult>({
    url: '/api/inventory/pending-outbound/create-order',
    params: payload
  })
}

export function fetchInventoryOutOrderMeta() {
  return request.get<InventoryOutOrderMeta>({
    url: '/api/inventory/out-orders/meta'
  })
}

export function fetchInventoryOutOrderList(params: InventoryOutOrderPageParams) {
  return request.get<InventoryOutOrderPage>({
    url: '/api/inventory/out-orders',
    params
  })
}

export function fetchInventoryOutOrderDetail(id: number) {
  return request.get<{ payload: InventoryOutOrderDetailPayload }>({
    url: '/api/inventory/out-orders/detail',
    params: { id }
  })
}

export function fetchInventoryOutOrderProducts(params: InventoryOutOrderProductParams) {
  return request.get<InventoryOutOrderProductPage>({
    url: '/api/inventory/out-orders/products',
    params
  })
}

export function fetchSaveInventoryOutOrder(params: InventoryOutOrderPayload) {
  return request.post<{ id: number; out_no: string; item_count: number }>({
    url: '/api/inventory/out-orders/save',
    params
  })
}

export function fetchDeleteInventoryOutOrder(ids: string) {
  return request.post<{ deleted: number }>({
    url: '/api/inventory/out-orders/delete',
    params: { ids }
  })
}
