import request from '@/utils/http'

export interface InventoryInboundOption {
  value: string | number
  label: string
}

export interface InventoryInboundField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: InventoryInboundOption[]
}

export interface InventoryPendingInboundMeta {
  title: string
  searchFields: InventoryInboundField[]
  warehouseOptions: InventoryInboundOption[]
  columns: InventoryInboundField[]
}

export interface InventoryPendingInboundPageParams {
  page?: number
  limit?: number
  bianhao?: string
  djdate?: string
  inbound_status?: string
  [key: string]: string | number | undefined
}

export interface InventoryPendingInboundItem {
  [key: string]: string | number | null | undefined
  id: number
  purchase_no?: string
  inbound_status_text?: string
  product_total_qty?: string | number
  received_total_qty?: string | number
  pending_total_qty?: string | number
  supplier_name?: string
  purchase_status_text?: string
  order_date?: string
  payment_status_text?: string
  expected_delivery_date?: string
  created_by_name?: string
  created_at?: string
}

export interface CreateInventoryInOrderResult {
  id?: number
  in_no?: string
  item_count?: number
}

export interface InventoryPendingInboundFormItem {
  purchase_order_item_id: number
  product_id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  pic?: string
  unit_name?: string
  order_qty: string | number
  received_qty: string | number
  pending_qty: string | number
  quantity: string | number
  remark?: string
}

export interface InventoryPendingInboundFormDefaults {
  purchase_order_id: number
  purchase_no?: string
  supplier_name?: string
  purchase_status_text?: string
  payment_status_text?: string
  order_date?: string
  warehouse_id: number
  in_date: string
  remark?: string
  items: InventoryPendingInboundFormItem[]
}

export interface InventoryPendingInboundFormPayload {
  title: string
  warehouse_options: InventoryInboundOption[]
  defaults: InventoryPendingInboundFormDefaults
}

export interface InventoryPendingInboundCreatePayload {
  purchase_order_id: number
  warehouse_id: number
  in_date: string
  remark?: string
  items: Array<{
    purchase_order_item_id: number
    quantity: string | number
    remark?: string
  }>
}

export type InventoryPendingInboundPage = Api.Common.PaginatedResponse<InventoryPendingInboundItem>

export interface InventoryInOrderMeta {
  title: string
  searchFields: InventoryInboundField[]
  warehouseOptions: InventoryInboundOption[]
  columns: InventoryInboundField[]
}

export interface InventoryInOrderPageParams {
  page?: number
  limit?: number
  bianhao?: string
  djdate?: string
  source_type?: string
  warehouse_name?: string
  beizhu?: string
  [key: string]: string | number | undefined
}

export interface InventoryInOrderItem {
  [key: string]: string | number | null | undefined
  id: number
  in_no?: string
  warehouse_name?: string
  in_date?: string
  source_no?: string
  source_type_text?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface InventoryInOrderDetailPayload {
  title: string
  subject: string
  meta?: {
    warehouse_name?: string
    in_date?: string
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

export type InventoryInOrderPage = Api.Common.PaginatedResponse<InventoryInOrderItem>
export type InventoryInOrderProductPage = Api.Common.PaginatedResponse<InventoryAuditProductItem>

export interface InventoryInOrderProductParams {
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
  spec_en?: string
  attr1?: string
  category_name?: string
  unit_name?: string
  stock_qty?: string | number
}

export interface InventoryInOrderSaveItem {
  product_id: number
  quantity: string
  remark?: string
}

export interface InventoryInOrderPayload {
  warehouse_id: number
  in_date: string
  remark?: string
  items: InventoryInOrderSaveItem[]
}

export function fetchInventoryPendingInboundMeta() {
  return request.get<InventoryPendingInboundMeta>({
    url: '/api/inventory/pending-inbound/meta'
  })
}

export function fetchInventoryPendingInboundList(params: InventoryPendingInboundPageParams) {
  return request.get<InventoryPendingInboundPage>({
    url: '/api/inventory/pending-inbound',
    params
  })
}

export function fetchInventoryPendingInboundForm(purchaseOrderId: number) {
  return request.get<{ payload: InventoryPendingInboundFormPayload }>({
    url: '/api/inventory/pending-inbound/form',
    params: { purchase_order_id: purchaseOrderId }
  })
}

export function fetchCreateInventoryInOrder(params: InventoryPendingInboundCreatePayload) {
  return request.post<CreateInventoryInOrderResult>({
    url: '/api/inventory/pending-inbound/create-order',
    params
  })
}

export function fetchInventoryInOrderMeta() {
  return request.get<InventoryInOrderMeta>({
    url: '/api/inventory/in-orders/meta'
  })
}

export function fetchInventoryInOrderList(params: InventoryInOrderPageParams) {
  return request.get<InventoryInOrderPage>({
    url: '/api/inventory/in-orders',
    params
  })
}

export function fetchInventoryInOrderDetail(id: number) {
  return request.get<{ payload: InventoryInOrderDetailPayload }>({
    url: '/api/inventory/in-orders/detail',
    params: { id }
  })
}

export function fetchInventoryInOrderProducts(params: InventoryInOrderProductParams) {
  return request.get<InventoryInOrderProductPage>({
    url: '/api/inventory/in-orders/products',
    params
  })
}

export function fetchSaveInventoryInOrder(params: InventoryInOrderPayload) {
  return request.post<{ id: number; in_no: string; item_count: number }>({
    url: '/api/inventory/in-orders/save',
    params
  })
}

export function fetchDeleteInventoryInOrder(ids: string) {
  return request.post<{ deleted: number }>({
    url: '/api/inventory/in-orders/delete',
    params: { ids }
  })
}
