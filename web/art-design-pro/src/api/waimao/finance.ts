import request from '@/utils/http'

export interface WaimaoFinanceOption {
  value: string | number
  label: string
}

export interface WaimaoFinanceUserOption {
  id: number
  name: string
}

export interface WaimaoFinanceField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: WaimaoFinanceOption[]
}

export interface WaimaoFinancePageMeta {
  title: string
  searchFields: WaimaoFinanceField[]
  columns: WaimaoFinanceField[]
}

export interface WaimaoFinancePageParams {
  page?: number
  limit?: number
  source_order_no?: string
  order_date?: string
  payment_date?: string
  supplier_keyword?: string
  customer_keyword?: string
  owner_name?: string
  payee_name?: string
  payment_type_code?: string
  remark?: string
  keyword?: string
  [key: string]: string | number | undefined
}

export type WaimaoFinanceExportScene =
  | 'purchase-payables'
  | 'purchase-paid'
  | 'sales-receivables'
  | 'sales-receipts'
  | 'sales-payables'
  | 'sales-payments'
  | 'order-profits'

export type WaimaoFinanceExportScope = 'current' | 'selected' | 'all'

export interface WaimaoFinanceExportParams extends WaimaoFinancePageParams {
  scene: WaimaoFinanceExportScene
  scope: WaimaoFinanceExportScope
  ids?: string
  num1?: string
  num2?: string
}

export interface WaimaoFinancePurchasePayableItem {
  [key: string]: string | number | null | undefined
  id: number
  source_order_no?: string
  total_amount?: string | number
  paid_amount?: string | number
  pending_amount?: string | number
  supplier_name?: string
  status_text?: string
  order_date?: string
  expected_delivery_date?: string
  created_by_name?: string
  created_at?: string
}

export interface WaimaoFinancePurchasePaidItem {
  [key: string]: string | number | null | undefined
  id: number
  source_order_no?: string
  payment_date?: string
  payee_name?: string
  bank_name?: string
  account_no?: string
  settlement_account_name?: string
  payment_type_text?: string
  amount?: string | number
  remark?: string
  supplier_name?: string
  status_text?: string
  order_date?: string
  expected_delivery_date?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceSalesReceivableItem {
  [key: string]: string | number | null | undefined
  id: number
  source_order_no?: string
  total_amount?: string | number
  received_amount?: string | number
  pending_amount?: string | number
  customer_name?: string
  status_text?: string
  trade_term_code?: string
  order_date?: string
  delivery_date?: string
  currency_code?: string
  receipt_method_code?: string
  created_by_name?: string
  created_at?: string
}

export interface WaimaoFinanceSalesReceiptItem {
  [key: string]: string | number | null | undefined
  id: number
  source_order_no?: string
  amount?: string | number
  amount_cny?: string | number
  settlement_account_name?: string
  receipt_type_code?: string
  payment_date?: string
  customer_name?: string
  status_text?: string
  trade_term_code?: string
  currency_code?: string
  receipt_method_code?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceSalesPayableItem {
  [key: string]: string | number | null | undefined
  id: number
  payable_id?: number
  sales_order_id?: number
  source_order_no?: string
  total_amount?: string | number
  paid_amount?: string | number
  pending_amount?: string | number
  payee_name?: string
  account_name?: string
  bank_name?: string
  account_no?: string
  settlement_account_name?: string
  payment_date?: string
  amount?: string | number
  payment_type_code?: string
  remark?: string
  customer_name?: string
  status_text?: string
  trade_term_code?: string
  order_date?: string
  delivery_date?: string
  currency_code?: string
  receipt_method_code?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceSalesPaymentItem {
  [key: string]: string | number | null | undefined
  id: number
  payable_id?: number
  sales_order_id?: number
  source_order_no?: string
  payee_name?: string
  account_name?: string
  bank_name?: string
  account_no?: string
  settlement_account_name?: string
  payment_date?: string
  amount?: string | number
  payment_type_code?: string
  remark?: string
  customer_name?: string
  status_text?: string
  trade_term_code?: string
  order_date?: string
  delivery_date?: string
  currency_code?: string
  receipt_method_code?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceOrderProfitItem {
  [key: string]: string | number | null | undefined
  id: number
  sales_order_id: number
  sales_no?: string
  order_date?: string
  customer_name?: string
  order_amount?: string | number
  order_amount_cny?: string | number
  purchase_total_amount?: string | number
  estimated_profit_amount?: string | number
  received_total_amount?: string | number
  received_total_amount_cny?: string | number
  order_paid_amount?: string | number
  actual_purchase_cost_amount?: string | number
  realtime_profit_amount?: string | number
  tax_rebate_amount?: string | number
  profit_with_rebate?: string | number
  commission_total_amount?: string | number
  realtime_profit_after_commission?: string | number
  profit_with_rebate_after_commission?: string | number
  owner_user_name?: string
}

export interface WaimaoFinanceOrderProfitReceipt {
  [key: string]: string | number | null | undefined
  id: number
  settlement_account_name?: string
  receipt_type_code?: string
  payment_date?: string
  amount?: string | number
  exchange_rate?: string | number
  amount_cny?: string | number
  remark?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceOrderProfitPayment {
  [key: string]: string | number | null | undefined
  id: number
  payee_name?: string
  account_name?: string
  bank_name?: string
  account_no?: string
  is_paid_text?: string
  settlement_account_name?: string
  payment_date?: string
  amount?: string | number
  payment_type_code?: string
  remark?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceOrderProfitCommission {
  [key: string]: string | number | null | undefined
  id: number
  user_id?: number
  user_name?: string
  other_name?: string
  commission_rate?: string | number
  commission_amount?: string | number
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface WaimaoFinanceOrderProfitDetail {
  summary: WaimaoFinanceOrderProfitItem
  receipts: WaimaoFinanceOrderProfitReceipt[]
  payments: WaimaoFinanceOrderProfitPayment[]
  receipt_total: string | number
  payment_total: string | number
}

export interface WaimaoFinanceOrderProfitCommissionList {
  summary: WaimaoFinanceOrderProfitItem
  records: WaimaoFinanceOrderProfitCommission[]
}

export interface WaimaoFinanceOrderProfitCommissionPayload {
  snapshot_id: number
  record_id?: number
  user_id: number
  other_name?: string
  commission_rate: number
  commission_amount: number
  remark?: string
}

export type WaimaoFinancePage<T> = Api.Common.PaginatedResponseWith<
  T,
  {
    summary?: string | null
    footerSummary?: {
      label?: string
      label_key?: string
      values?: Record<string, string | number>
    } | null
  }
>

export function fetchFinancePurchasePayableMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/purchase-payables/meta'
  })
}

export function fetchFinancePurchasePayableList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinancePurchasePayableItem>>({
    url: '/api/finance/purchase-payables',
    params
  })
}

export function fetchDownloadFinanceExport(params: WaimaoFinanceExportParams) {
  return request.download({
    url: '/api/finance/export',
    method: 'POST',
    data: params,
    fallbackFilename: `finance-${params.scene}-${params.scope}.csv`
  })
}

export function fetchFinancePurchasePaidMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/purchase-paid/meta'
  })
}

export function fetchFinancePurchasePaidList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinancePurchasePaidItem>>({
    url: '/api/finance/purchase-paid',
    params
  })
}

export function fetchDeleteFinancePurchasePaid(ids: string) {
  return request.post<{ deleted_count: number }>({
    url: '/api/finance/purchase-paid/delete',
    params: { ids }
  })
}

export function fetchFinanceSalesReceivableMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/sales-receivables/meta'
  })
}

export function fetchFinanceSalesReceivableList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinanceSalesReceivableItem>>({
    url: '/api/finance/sales-receivables',
    params
  })
}

export function fetchFinanceSalesReceiptMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/sales-receipts/meta'
  })
}

export function fetchFinanceSalesReceiptList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinanceSalesReceiptItem>>({
    url: '/api/finance/sales-receipts',
    params
  })
}

export function fetchDeleteFinanceSalesReceipt(ids: string) {
  return request.post<{ deleted_count: number }>({
    url: '/api/finance/sales-receipts/delete',
    params: { ids }
  })
}

export function fetchFinanceSalesPayableMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/sales-payables/meta'
  })
}

export function fetchFinanceSalesPayableList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinanceSalesPayableItem>>({
    url: '/api/finance/sales-payables',
    params
  })
}

export function fetchFinanceSalesPaymentMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/sales-payments/meta'
  })
}

export function fetchFinanceSalesPaymentList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinanceSalesPaymentItem>>({
    url: '/api/finance/sales-payments',
    params
  })
}

export function fetchDeleteFinanceSalesPayment(ids: string) {
  return request.post<{ deleted_count: number }>({
    url: '/api/finance/sales-payments/delete',
    params: { ids }
  })
}

export function fetchFinanceOrderProfitMeta() {
  return request.get<WaimaoFinancePageMeta>({
    url: '/api/finance/order-profits/meta'
  })
}

export function fetchFinanceOrderProfitList(params: WaimaoFinancePageParams) {
  return request.get<WaimaoFinancePage<WaimaoFinanceOrderProfitItem>>({
    url: '/api/finance/order-profits',
    params
  })
}

export function fetchFinanceOrderProfitUsers() {
  return request.get<{ users: WaimaoFinanceUserOption[] }>({
    url: '/api/finance/order-profits/users'
  })
}

export function fetchFinanceOrderProfitDetail(id: number) {
  return request.get<WaimaoFinanceOrderProfitDetail>({
    url: '/api/finance/order-profits/detail',
    params: { id }
  })
}

export function fetchFinanceOrderProfitCommissions(snapshotId: number) {
  return request.get<WaimaoFinanceOrderProfitCommissionList>({
    url: '/api/finance/order-profits/commissions',
    params: { snapshot_id: snapshotId }
  })
}

export function fetchSaveFinanceOrderProfitCommission(
  params: WaimaoFinanceOrderProfitCommissionPayload
) {
  return request.post<Record<string, string | number | null>>({
    url: '/api/finance/order-profits/commissions/save',
    params
  })
}

export function fetchDeleteFinanceOrderProfitCommissions(snapshotId: number, ids: string) {
  return request.post<{ deleted: number }>({
    url: '/api/finance/order-profits/commissions/delete',
    params: {
      snapshot_id: snapshotId,
      ids
    }
  })
}

export function fetchDownloadFinanceOrderProfitCommissions(snapshotId: number) {
  return request.download({
    url: '/api/finance/order-profits/commissions/export',
    method: 'GET',
    params: { snapshot_id: snapshotId },
    fallbackFilename: `order-profit-commissions-${snapshotId}.csv`
  })
}
