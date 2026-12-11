import request from '@/utils/http'

export interface ProcurementField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: ProcurementOption[]
}

export interface ProcurementOption {
  value: string | number
  label: string
}

export interface ProcurementSupplierOption {
  value: number
  label: string
}

export interface ProcurementPendingMeta {
  title: string
  searchFields: ProcurementField[]
  columns: ProcurementField[]
}

export interface ProcurementOrderField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number' | 'date' | 'supplier' | 'readonly'
  required?: boolean
  optionKey?: string
  options?: ProcurementOption[]
}

export interface ProcurementOrderMeta {
  title: string
  searchFields: ProcurementOrderField[]
  columns: ProcurementOrderField[]
  formFields: ProcurementOrderField[]
}

export interface ProcurementOrderBoard {
  total_orders: number
  pending_orders: number
  completed_orders: number
  total_amount: string
}

export interface ProcurementPendingPageParams {
  page?: number
  limit?: number
  bianhao?: string
  custom_key?: string
  djdate?: string
  purchase_status?: string
  [key: string]: string | number | undefined
}

export interface ProcurementPendingItem {
  [key: string]: string | number | undefined
  id: number
  sales_no?: string
  customer_name?: string
  order_date?: string
  delivery_date?: string
  product_total_qty?: string | number
  purchased_total_qty?: string | number
  pending_total_qty?: string | number
  procurement_status_text?: string
  sales_status_text?: string
  receipt_status_text?: string
  created_by_name?: string
}

export interface ProcurementOrderItem {
  [key: string]: string | number | undefined
  id: number
  folder_path?: string
  purchase_no?: string
  sales_no?: string
  supplier_id?: number
  supplier_name?: string
  product_summary?: string
  purchase_status_text?: string
  payment_status_text?: string
  detail_amount?: string | number
  total_amount?: string | number
  other_fee_amount?: string | number
  discount_amount?: string | number
  created_by_name?: string
  created_at?: string
}

export interface ProcurementOrderTemplateRow {
  [key: string]: string | number | undefined
  template_id: number
  type_label?: string
  template_name?: string
  export_name?: string
  created_by?: string
  action_label?: string
}

export interface ProcurementOrderTemplateSection {
  title: string
  headers: string[]
  rows: ProcurementOrderTemplateRow[]
}

export interface ProcurementOrderTemplatePayload {
  title: string
  summary_label?: string
  summary_value?: string
  sections: ProcurementOrderTemplateSection[]
}

export interface ProcurementOrderProductItem {
  [key: string]: string | number | undefined
  id?: number
  product_id: number
  product_no?: string
  sku_no?: string
  supplier_sku?: string
  name_zh?: string
  pic?: string
  unit_code?: string
  unit_name?: string
  purchase_price?: string | number
  supplier_price?: string | number
  unit_price?: string | number
  order_qty?: string | number
  purchased_qty?: string | number
  current_purchase_qty?: string | number
  quantity?: string | number
  inventory_qty?: string | number
  amount?: string | number
}

export interface ProcurementOrderDefaults {
  [key: string]: string | number | ProcurementOrderProductItem[] | undefined
  id?: number
  sales_order_id?: number
  sales_no?: string
  supplier_id?: number
  supplier_name?: string
  purchase_status_code?: string
  order_date?: string
  expected_delivery_date?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  total_amount?: string | number
  remark?: string
  folder_path?: string
  items?: ProcurementOrderProductItem[]
}

export interface ProcurementOrderDetailPayload {
  title: string
  submit_label: string
  status_options: ProcurementOption[]
  defaults: ProcurementOrderDefaults
}

export interface ProcurementOrderPaymentRow {
  [key: string]: string | number | undefined
  id: number
  no?: number
  payee_name?: string
  bank_name?: string
  account_no?: string
  settlement_account_name?: string
  amount?: string | number
  payment_type_text?: string
  payment_date?: string
  voucher_image?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface ProcurementOrderPaymentPayload {
  purchase_order_id: number
  purchase_no?: string
  total_amount?: string | number
  payment_status?: string
  payment_status_options: ProcurementOption[]
  sum_amount?: string | number
  rows: ProcurementOrderPaymentRow[]
}

export interface ProcurementOrderPaymentFormPayload {
  purchase_order_id: number
  payment_id: number
  purchase_no?: string
  remaining_amount?: string | number
  payee_name?: string
  payee_account_name?: string
  payee_bank_name?: string
  payee_account_no?: string
  settlement_account_id?: number
  payment_date?: string
  amount?: string | number
  payment_type_code?: string
  remark?: string
  voucher_image?: string
  settlement_accounts: ProcurementOption[]
  payment_types: ProcurementOption[]
}

export interface ProcurementOrderInboundInfoPayload {
  title: string
  subject?: string
  purchase_no?: string
  inbound_count?: number
  inbound_status?: string
  stats: Array<{ label: string; value: string | number }>
  sections: Array<{
    title: string
    headers: string[]
    rows: Array<Array<string | number | null>>
  }>
}

export interface ProcurementOrderFollowPayload {
  title: string
  purchase_no: string
  supplier_name?: string
  headers: string[]
  rows: string[][]
}

export interface ProcurementOrderPageParams {
  page?: number
  limit?: number
  bianhao?: string
  supplier_key?: string
  djdate?: string
  fukuan_status?: string
  status_view?: string
  [key: string]: string | number | undefined
}

export interface ProcurementOrderPayload {
  [key: string]: string | number | ProcurementOrderProductItem[] | undefined
  id?: number
  supplier_id?: number
  sales_order_id?: number
  order_date?: string
  expected_delivery_date?: string
  purchase_status_code?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  remark?: string
  folder_path?: string
  shuxing1?: string
  items?: ProcurementOrderProductItem[]
}

export type ProcurementPendingPage = Api.Common.PaginatedResponse<ProcurementPendingItem>
export type ProcurementOrderPage = Api.Common.PaginatedResponse<ProcurementOrderItem>
export type ProcurementOrderProductPage = Api.Common.PaginatedResponse<ProcurementOrderProductItem>

export function fetchProcurementPendingMeta() {
  return request.get<ProcurementPendingMeta>({
    url: '/api/procurement/pending/meta'
  })
}

export function fetchProcurementPendingList(params: ProcurementPendingPageParams) {
  return request.get<ProcurementPendingPage>({
    url: '/api/procurement/pending',
    params
  })
}

export function fetchProcurementSuppliers(keyword: string) {
  return request.get<{ items: ProcurementSupplierOption[] }>({
    url: '/api/procurement/pending/suppliers',
    params: { keyword }
  })
}

export function fetchProcurementOrderMeta() {
  return request.get<ProcurementOrderMeta>({
    url: '/api/procurement/orders/meta'
  })
}

export function fetchProcurementOrderList(params: ProcurementOrderPageParams) {
  return request.get<ProcurementOrderPage>({
    url: '/api/procurement/orders',
    params
  })
}

export function fetchProcurementOrderBoard() {
  return request.get<ProcurementOrderBoard>({
    url: '/api/procurement/orders/board'
  })
}

export function fetchProcurementOrderDetail(id = 0, salesOrderId = 0) {
  return request.get<{ payload: ProcurementOrderDetailPayload }>({
    url: '/api/procurement/orders/detail',
    params: { id, sales_order_id: salesOrderId }
  })
}

export function fetchProcurementOrderSuppliers(keyword: string) {
  return request.get<{ items: ProcurementSupplierOption[] }>({
    url: '/api/procurement/orders/suppliers',
    params: { keyword }
  })
}

export function fetchProcurementOrderProducts(params: Record<string, string | number>) {
  return request.get<ProcurementOrderProductPage>({
    url: '/api/procurement/orders/products',
    params
  })
}

export function fetchProcurementOrderSalesItems(salesOrderId: number, supplierId: number) {
  return request.get<{ items: ProcurementOrderProductItem[] }>({
    url: '/api/procurement/orders/sales-items',
    params: { sales_order_id: salesOrderId, supplier_id: supplierId }
  })
}

export function fetchSaveProcurementOrder(params: ProcurementOrderPayload) {
  return request.post<{ id: number; purchase_no: string }>({
    url: '/api/procurement/orders/save',
    data: params,
    headers: { 'Content-Type': 'application/json' }
  })
}

export function fetchDeleteProcurementOrder(ids: string) {
  return request.post<{ deleted: number }>({
    url: '/api/procurement/orders/delete',
    params: { ids }
  })
}

export function fetchCloneProcurementOrder(id: number) {
  return request.post<{ order: ProcurementOrderItem; item_count: number }>({
    url: '/api/procurement/orders/clone',
    params: { id }
  })
}

export function fetchDownloadProcurementOrderMerge(ids: number[]) {
  return request.download({
    url: '/api/procurement/orders/export-merge',
    method: 'POST',
    data: { ids: ids.join(',') },
    fallbackFilename: 'procurement-orders.csv'
  })
}

export function fetchProcurementOrderTemplates(id: number) {
  return request.get<ProcurementOrderTemplatePayload>({
    url: '/api/procurement/orders/templates',
    params: { id }
  })
}

export function fetchDownloadProcurementOrderTemplate(id: number, templateId: number) {
  return request.download({
    url: '/api/procurement/orders/templates/download',
    params: { id, template_id: templateId },
    fallbackFilename: `procurement-order-${id}-${templateId}.xls`
  })
}

export function fetchProcurementOrderInboundInfo(id: number) {
  return request.get<ProcurementOrderInboundInfoPayload>({
    url: '/api/procurement/orders/inbound-info',
    params: { id }
  })
}

export function fetchProcurementOrderFollowInfo(id: number) {
  return request.get<ProcurementOrderFollowPayload>({
    url: '/api/procurement/orders/follow-info',
    params: { id }
  })
}

export function fetchSaveProcurementOrderFollow(params: {
  purchase_order_id: number
  follow_date: string
  content: string
}) {
  return request.post<{ id: number }>({
    url: '/api/procurement/orders/follow/save',
    params
  })
}

export function fetchProcurementOrderPaymentInfo(id: number) {
  return request.get<ProcurementOrderPaymentPayload>({
    url: '/api/procurement/orders/payment-info',
    params: { id }
  })
}

export function fetchProcurementOrderPaymentForm(id: number, paymentId = 0) {
  return request.get<{ form: ProcurementOrderPaymentFormPayload }>({
    url: '/api/procurement/orders/payment-form',
    params: { id, payment_id: paymentId }
  })
}

export function fetchSaveProcurementOrderPayment(params: {
  purchase_order_id: number
  payment_id: number
  payee_name?: string
  payee_account_name?: string
  payee_bank_name?: string
  payee_account_no?: string
  settlement_account_id: number
  payment_date: string
  amount: string | number
  payment_type_code: string
  remark?: string
  voucher_image?: string
  voucher_file?: File | null
}) {
  const data = new FormData()
  Object.entries(params).forEach(([key, value]) => {
    if (key === 'voucher_file') {
      if (value instanceof File) data.append(key, value)
      return
    }
    data.append(key, String(value ?? ''))
  })

  return request.post<{ id: number }>({
    url: '/api/procurement/orders/payment/save',
    data
  })
}

export function fetchDeleteProcurementOrderPayment(params: {
  purchase_order_id: number
  ids: string
}) {
  return request.post<{ deleted: number }>({
    url: '/api/procurement/orders/payment/delete',
    params
  })
}

export function fetchUpdateProcurementOrderPaymentStatus(params: {
  purchase_order_id: number
  status: string
}) {
  return request.post<Record<string, never>>({
    url: '/api/procurement/orders/payment/status',
    params
  })
}
