import request from '@/utils/http'

export interface SalesOrderOption {
  value: string | number
  label: string
}

export interface SalesOrderDictOption {
  item_value?: string | number
  item_label?: string
  label?: string
  value?: string | number
}

export interface SalesOrderField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number' | 'date' | 'customer'
  required?: boolean
  optionKey?: string
  options?: SalesOrderOption[]
}

export interface SalesOrderMeta {
  title: string
  statusViews: SalesOrderOption[]
  searchFields: SalesOrderField[]
  columns: SalesOrderField[]
  formFields: SalesOrderField[]
}

export interface SalesOrderPageParams {
  page?: number
  limit?: number
  bianhao?: string
  custom_key?: string
  djdate?: string
  [key: string]: string | number | undefined
}

export interface SalesOrderItem {
  [key: string]: string | number | undefined
  id: number
  folder_path?: string
  sales_no?: string
  customer_name?: string
  product_summary?: string
  sales_status_text?: string
  shipping_status_text?: string
  payment_status_text?: string
  procurement_status_text?: string
  final_amount?: string | number
  owner_name?: string
  remark?: string
  updated_at?: string
}

export interface SalesOrderProductItem {
  [key: string]: string | number | undefined
  id?: number
  product_id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  unit_name?: string
  spec_en?: string
  inventory_qty?: string | number
  quantity?: string | number
  unit_price?: string | number
  amount?: string | number
  remark?: string
}

export interface SalesOrderDefaults {
  [key: string]: string | number | SalesOrderProductItem[] | undefined
  id?: number
  customer_id?: number
  quotation_id?: number
  customer_name?: string
  order_date?: string
  delivery_date?: string
  currency_code?: string
  exchange_rate?: string | number
  sales_status_code?: string
  trade_term_code?: string
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  transport_method_code?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  maitou?: string
  remark?: string
  folder_path?: string
  shuxing1?: string
  items?: SalesOrderProductItem[]
}

export interface SalesOrderDetailPayload {
  type: string
  title: string
  defaults: SalesOrderDefaults
  options: Record<string, SalesOrderDictOption[]>
}

export interface SalesOrderTemplateRow {
  [key: string]: string | number | undefined
  template_id: number
  type_label?: string
  template_name?: string
  export_name?: string
  created_by?: string
  action_label?: string
}

export interface SalesOrderTemplateSection {
  title: string
  headers: string[]
  rows: SalesOrderTemplateRow[]
}

export interface SalesOrderTemplatePayload {
  title: string
  summary_label?: string
  summary_value?: string
  sections: SalesOrderTemplateSection[]
}

export interface SalesOrderFollowLog {
  id: number
  follow_at?: string
  content?: string
  created_by_name?: string
  created_at?: string
}

export interface SalesOrderFollowPayload {
  sales_order: {
    id: number
    sales_no?: string
    customer_name?: string
  }
  items: SalesOrderFollowLog[]
}

export interface SalesOrderPurchaseSummary {
  purchase_order_count: number
  sales_total_qty_text?: string
  purchased_total_qty_text?: string
  procurement_status_override?: string
  procurement_status_text?: string
}

export interface SalesOrderFlowSection {
  title: string
  headers: string[]
  rows: SalesOrderFlowCell[][]
}

export type SalesOrderFlowCell =
  | string
  | number
  | {
      type: 'image'
      src: string
      alt?: string
    }

export interface SalesOrderPurchasePayload {
  sales_order: {
    id: number
    sales_no?: string
  }
  summary: SalesOrderPurchaseSummary
  status_options: SalesOrderOption[]
  sections: SalesOrderFlowSection[]
}

export interface SalesOrderShippingPayload {
  layout: 'sales_order_shipping'
  title: string
  subject: string
  record_count_text: string
  status_text: string
  status_select_options: SalesOrderOption[]
  sales_order_id: number
  sections: SalesOrderFlowSection[]
}

export interface SalesOrderOutboundPayload {
  layout: 'sales_order_outbound'
  title: string
  subject: string
  record_count_text: string
  status_text: string
  sections: SalesOrderFlowSection[]
}

export interface SalesOrderFinanceSection {
  title: string
  headers: string[]
  rows: Array<Array<string | number>>
  row_ids?: number[]
  editable?: boolean
  deletable?: boolean
  summary?: Array<{
    label: string
    value: string
  }>
}

export interface SalesOrderReceiptPayload {
  sales_order: {
    id: number
    sales_no?: string
  }
  summary: {
    customer_count: number
    customer_amount_text?: string
    customer_rmb_amount_text?: string
    purchase_count: number
    purchase_amount_text?: string
    receipt_status?: string
    receipt_status_text?: string
    total_amount?: string
  }
  receipt_status_options: SalesOrderOption[]
  customer_rows: SalesOrderReceiptRow[]
  purchase_rows: SalesOrderPurchaseCostRow[]
  tax_rebate_amount: string | number
}

export interface SalesOrderReceiptRow {
  id: number
  no: number
  settlement_account_name?: string
  receipt_type_text?: string
  payment_date?: string
  amount?: string | number
  exchange_rate?: string | number
  rmb_amount?: string | number
  voucher_image?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface SalesOrderPaymentPayload {
  sales_order: {
    id: number
    sales_no?: string
  }
  summary: {
    general_count: number
    purchase_count: number
    general_amount_text?: string
    purchase_amount_text?: string
  }
  purchase_cost_amount: string | number
  general_rows: SalesOrderPaymentRow[]
  purchase_rows: SalesOrderPurchaseCostRow[]
}

export interface SalesOrderPaymentRow {
  id: number
  no: number
  payee_name?: string
  account_name?: string
  bank_name?: string
  account_no?: string
  is_paid?: number
  is_paid_text?: string
  settlement_account_name?: string
  payment_date?: string
  amount?: string | number
  payment_type_text?: string
  voucher_image?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface SalesOrderPurchaseCostRow {
  id: number
  no: number
  purchase_no?: string
  supplier_name?: string
  purchase_status_text?: string
  order_date?: string
  expected_delivery_date?: string
  total_amount?: string | number
  remark?: string
  updated_by_name?: string
  updated_at?: string
}

export interface SalesOrderExportTask {
  [key: string]: string | number | null | string[] | Record<string, string> | undefined
  id: number
  dataset?: string
  status?: string
  selected_ids?: string[]
  filter_params?: Record<string, string>
  file_path?: string
  file_name?: string
  row_count?: number
  error_message?: string
  created_at?: string
  finished_at?: string
}

export interface SalesOrderReceiptFormPayload {
  sales_order_id: number
  payment_id: number
  sales_no?: string
  remaining_amount?: string
  settlement_account_id?: number
  payment_date?: string
  amount?: string | number
  exchange_rate?: string | number
  rmb_amount?: string
  receipt_type_code?: string
  remark?: string
  voucher_image?: string
  settlement_accounts: SalesOrderOption[]
  receipt_types: SalesOrderOption[]
}

export interface SalesOrderPaymentFormPayload {
  sales_order_id: number
  payment_id: number
  sales_no?: string
  payee_name?: string
  payee_account_name?: string
  payee_bank_name?: string
  payee_account_no?: string
  settlement_account_id?: number
  payment_date?: string
  amount?: string | number
  payment_type_code?: string
  is_paid?: string | number
  remark?: string
  voucher_image?: string
  service_providers: SalesOrderPaymentServiceProviderOption[]
  settlement_accounts: SalesOrderOption[]
  payment_types: SalesOrderOption[]
  paid_flags: SalesOrderOption[]
}

export interface SalesOrderPaymentServiceProviderOption extends SalesOrderOption {
  provider_no?: string
  name: string
  account_name?: string
  bank_name?: string
  account_no?: string
  contact_name?: string
  phone?: string
}

export interface SalesOrderCreatePurchaseResult {
  purchase_order?: {
    id?: number
    purchase_no?: string
  }
  item_count?: number
  sales_no?: string
}

export interface SalesOrderPayload {
  [key: string]: string | number | SalesOrderProductItem[] | undefined
  id?: number
  customer_id?: number
  quotation_id?: number
  order_date?: string
  delivery_date?: string
  currency_code?: string
  exchange_rate?: string | number
  sales_status_code?: string
  trade_term_code?: string
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  transport_method_code?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  maitou?: string
  remark?: string
  folder_path?: string
  shuxing1?: string
  items?: SalesOrderProductItem[]
}

export type SalesOrderPage = Api.Common.PaginatedResponse<SalesOrderItem>
export type SalesOrderProductPage = Api.Common.PaginatedResponse<SalesOrderProductItem>

export function fetchSalesOrderMeta() {
  return request.get<SalesOrderMeta>({
    url: '/api/sales-orders/meta'
  })
}

export function fetchSalesOrderList(params: SalesOrderPageParams) {
  return request.get<SalesOrderPage>({
    url: '/api/sales-orders',
    params
  })
}

export function fetchSalesOrderDetail(id = 0, customerId = 0) {
  return request.get<{ payload: SalesOrderDetailPayload }>({
    url: '/api/sales-orders/detail',
    params: { id, customer_id: customerId }
  })
}

export function fetchSalesOrderFromQuotation(quotationId: number) {
  return request.get<{ payload: SalesOrderDetailPayload }>({
    url: '/api/sales-orders/from-quotation',
    params: { id: quotationId }
  })
}

export function fetchSalesOrderFromSample(sampleOrderId: number) {
  return request.get<{ payload: SalesOrderDetailPayload }>({
    url: '/api/sales-orders/from-sample',
    params: { id: sampleOrderId }
  })
}

export function fetchSalesOrderCustomers(keyword: string) {
  return request.get<{ items: SalesOrderOption[] }>({
    url: '/api/sales-orders/customers',
    params: { keyword }
  })
}

export function fetchSalesOrderProducts(params: Record<string, string | number>) {
  return request.get<SalesOrderProductPage>({
    url: '/api/sales-orders/products',
    params
  })
}

export function fetchSaveSalesOrder(params: SalesOrderPayload) {
  return request.post<{ id: number; sales_no: string }>({
    url: '/api/sales-orders/save',
    params
  })
}

export function fetchSaveSalesOrderRemark(params: { id: number; remark: string }) {
  return request.post<{ id: number }>({
    url: '/api/sales-orders/remark/save',
    params
  })
}

export function fetchDeleteSalesOrder(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/sales-orders/delete',
    params: { ids }
  })
}

export function fetchCloneSalesOrder(id: number) {
  return request.post<{ salesOrder: SalesOrderItem }>({
    url: '/api/sales-orders/clone',
    params: { id }
  })
}

export function fetchSalesOrderPurchaseInfo(id: number) {
  return request.get<SalesOrderPurchasePayload>({
    url: '/api/sales-orders/purchase-info',
    params: { id }
  })
}

export function fetchSalesOrderPurchaseSuppliers(keyword: string) {
  return request.get<{ items: SalesOrderOption[] }>({
    url: '/api/sales-orders/purchase-suppliers',
    params: { keyword }
  })
}

export function fetchCreateSalesOrderPurchase(params: {
  sales_order_id: number
  supplier_id: number
}) {
  return request.post<SalesOrderCreatePurchaseResult>({
    url: '/api/sales-orders/purchase/create',
    params
  })
}

export function fetchUpdateSalesOrderPurchaseStatus(params: {
  sales_order_id: number
  status: string
}) {
  return request.post<{
    id: number
    procurement_status_override?: string
    procurement_status_text?: string
  }>({
    url: '/api/sales-orders/purchase/status',
    params
  })
}

export function fetchSalesOrderShippingInfo(id: number) {
  return request.get<SalesOrderShippingPayload>({
    url: '/api/sales-orders/shipping-info',
    params: { id }
  })
}

export function fetchUpdateSalesOrderShippingStatus(params: {
  sales_order_id: number
  status: string
}) {
  return request.post<{
    id: number
    shipping_status: string
    shipping_status_text: string
  }>({
    url: '/api/sales-orders/shipping/status',
    params
  })
}

export function fetchSalesOrderOutboundInfo(id: number) {
  return request.get<SalesOrderOutboundPayload>({
    url: '/api/sales-orders/outbound-info',
    params: { id }
  })
}

export function fetchSalesOrderReceiptInfo(id: number) {
  return request.get<SalesOrderReceiptPayload>({
    url: '/api/sales-orders/receipt-info',
    params: { id }
  })
}

export function fetchSalesOrderPaymentInfo(id: number) {
  return request.get<SalesOrderPaymentPayload>({
    url: '/api/sales-orders/payment-info',
    params: { id }
  })
}

export function fetchSalesOrderReceiptForm(id: number, paymentId = 0) {
  return request.get<{ form: SalesOrderReceiptFormPayload }>({
    url: '/api/sales-orders/receipt-form',
    params: { id, payment_id: paymentId }
  })
}

function buildVoucherFormData(params: object) {
  const data = new FormData()
  Object.entries(params).forEach(([key, value]) => {
    if (key === 'voucher_file') {
      if (value instanceof File) data.append(key, value)
      return
    }
    data.append(key, String(value ?? ''))
  })
  return data
}

export function fetchSaveSalesOrderReceipt(params: {
  sales_order_id: number
  payment_id: number
  settlement_account_id: number
  receipt_type_code: string
  payment_date: string
  amount: string | number
  exchange_rate: string | number
  remark?: string
  voucher_image?: string
  voucher_file?: File | null
}) {
  return request.post<{ id: number }>({
    url: '/api/sales-orders/receipt/save',
    data: buildVoucherFormData(params)
  })
}

export function fetchDeleteSalesOrderReceipt(params: { sales_order_id: number; ids: string }) {
  return request.post<{ deleted: number }>({
    url: '/api/sales-orders/receipt/delete',
    params
  })
}

export function fetchUpdateSalesOrderReceiptStatus(params: {
  sales_order_id: number
  status: string
}) {
  return request.post<{ status: string }>({
    url: '/api/sales-orders/receipt/status',
    params
  })
}

export function fetchUpdateSalesOrderTaxRebate(params: {
  sales_order_id: number
  tax_rebate_amount: string | number
}) {
  return request.post<{ tax_rebate_amount: string | number }>({
    url: '/api/sales-orders/receipt/tax-rebate',
    params
  })
}

export function fetchSalesOrderPaymentForm(id: number, paymentId = 0) {
  return request.get<{ form: SalesOrderPaymentFormPayload }>({
    url: '/api/sales-orders/payment-form',
    params: { id, payment_id: paymentId }
  })
}

export function fetchSaveSalesOrderPayment(params: {
  sales_order_id: number
  payment_id: number
  payee_name?: string
  payee_account_name?: string
  payee_bank_name?: string
  payee_account_no?: string
  settlement_account_id: number
  payment_date: string
  amount: string | number
  payment_type_code: string
  is_paid: string | number
  remark?: string
  voucher_image?: string
  voucher_file?: File | null
}) {
  return request.post<{ id: number }>({
    url: '/api/sales-orders/payment/save',
    data: buildVoucherFormData(params)
  })
}

export function fetchDeleteSalesOrderPayment(params: { sales_order_id: number; ids: string }) {
  return request.post<{ deleted: number }>({
    url: '/api/sales-orders/payment/delete',
    params
  })
}

export function fetchSaveSalesOrderPurchaseCost(params: {
  sales_order_id: number
  purchase_cost_amount: string | number
}) {
  return request.post<{ purchase_cost_amount: string }>({
    url: '/api/sales-orders/payment/purchase-cost',
    params
  })
}

export function fetchSalesOrderFollowLogs(id: number) {
  return request.get<SalesOrderFollowPayload>({
    url: '/api/sales-orders/follow-logs',
    params: { id }
  })
}

export function fetchSaveSalesOrderFollow(params: {
  sales_order_id: number
  follow_at: string
  content: string
}) {
  return request.post<{ id: number }>({
    url: '/api/sales-orders/follow/save',
    params
  })
}

export function fetchSalesOrderTemplates(id: number) {
  return request.get<SalesOrderTemplatePayload>({
    url: '/api/sales-orders/templates',
    params: { id }
  })
}

export async function fetchDownloadSalesOrderTemplate(id: number, templateId: number) {
  return request.download({
    url: '/api/sales-orders/templates/download',
    params: { id, template_id: templateId },
    fallbackFilename: `sales-order-${id}-${templateId}.xls`
  })
}

export function fetchCreateSalesOrderExportRange(
  params: SalesOrderPageParams & { ids?: string; num1?: number; num2?: number }
) {
  return request.post<SalesOrderExportTask>({
    url: '/api/sales-orders/export-range',
    params
  })
}

export function fetchSalesOrderExportTasks(params: {
  page?: number
  limit?: number
  status?: string
}) {
  return request.get<Api.Common.PaginatedResponse<SalesOrderExportTask>>({
    url: '/api/sales-orders/export-tasks',
    params
  })
}

export function retrySalesOrderExportTask(taskId: number) {
  return request.post<SalesOrderExportTask>({
    url: '/api/sales-orders/export-tasks/retry',
    params: { task_id: taskId }
  })
}

export function downloadSalesOrderExportTask(taskId: number) {
  return request.download({
    url: '/api/sales-orders/export-tasks/download',
    params: { task_id: taskId },
    fallbackFilename: `sales-order-${taskId}.csv`
  })
}
