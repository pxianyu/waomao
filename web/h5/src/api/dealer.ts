import type { IUserInfoRes } from './types/login'
import { http } from '@/http/http'

export interface DealerChannel {
  id: number
  name: string
  mode: 'SHARED' | 'INDEPENDENT'
  abilities: string[]
}

export interface DealerProfile extends IUserInfoRes {
  customerName: string
  isMain: boolean
  announcement: string
  afterSalesEnabled: boolean
  afterSalesVisible: boolean
  channels: DealerChannel[]
  tax_mode: DealerTax['mode'] | null
}

export interface DealerTax {
  mode: 'INCLUSIVE' | 'EXCLUSIVE'
  rate: string
  amount: string
}

export function dealerTaxLabel(tax: DealerTax) {
  return `${tax.mode === 'INCLUSIVE' ? '已含税额' : '另加税额'}（${Number(tax.rate)}%）`
}

export interface DealerOrderUnit {
  unit_code: string
  price: string
  suggested_retail_price: string | null
  quantity_tiers?: Array<{ min_quantity: number, max_quantity: number | null, price: string }>
}

export interface DealerProduct extends DealerOrderUnit {
  id: number
  product_no: string
  sku_no: string
  name_zh: string
  spec_zh: string | null
  image_url?: string
  detail_html?: string
  attributes?: Array<{ id: number, name: string, value: string }>
  dealer_barcode?: string
  dealer_min_quantity?: number
  dealer_order_multiple?: number
  dealer_max_quantity?: number | null
  order_units?: Array<DealerOrderUnit & { factor: number }>
  price_tier_min_quantity?: number | null
}

export function dealerOrderStep(product: DealerProduct, factor: number) {
  const multiple = product.dealer_order_multiple ?? 1
  let divisor = multiple
  let remainder = factor
  // 订货数量换算后须为基本单位订货倍数的整数倍。
  while (remainder > 0) {
    const next = divisor % remainder
    divisor = remainder
    remainder = next
  }
  return multiple / divisor
}

export function dealerMinimumOrder(product: DealerProduct, factor = 1) {
  const step = dealerOrderStep(product, factor)
  return Math.ceil((product.dealer_min_quantity ?? 1) / factor / step) * step
}

export function dealerQuantityAllowed(product: DealerProduct, quantity: number) {
  return Number.isInteger(quantity) && quantity >= dealerMinimumOrder(product)
    && quantity <= (product.dealer_max_quantity ?? 999999) && quantity % (product.dealer_order_multiple ?? 1) === 0
}

export function dealerQuantityPrice(product: DealerOrderUnit, quantity: number) {
  const tier = product.quantity_tiers?.find(tier => quantity >= tier.min_quantity && (tier.max_quantity === null || quantity <= tier.max_quantity))
  return tier?.price ?? product.price
}

export function dealerQuantityRange(tier: NonNullable<DealerProduct['quantity_tiers']>[number], unit?: string) {
  const suffix = unit ? ` ${unit}` : ''
  if (tier.max_quantity === null)
    return `${tier.min_quantity}${suffix}起`
  const range = tier.max_quantity === tier.min_quantity ? String(tier.min_quantity) : `${tier.min_quantity}–${tier.max_quantity}`
  return range + suffix
}

export function formatDealerMoney(amount: string) {
  const [integer, decimals = ''] = amount.split('.')
  return `${integer}.${decimals.replace(/0+$/, '').padEnd(2, '0')}`
}

export interface DealerMember {
  id: number
  username: string
  name: string
  is_main: number
  enabled: number
  invitation_expires_at: string | null
  grants: Record<number, string[]>
}

export function activateDealer(invitation: string, password: string) {
  return http.post('/api/dealer/auth/activate', { invitation, password })
}

export function requestDealerApplication(data: { action: 'status' | 'submit', code: string, name?: string, username?: string, phone?: string }) {
  return http.post<{ status: 'INVITED' | 'PENDING' | 'APPROVED' | 'REJECTED', review_reason: string }>('/api/dealer/auth/application', data)
}

export interface DealerQuote {
  id: number
  dealer_store_id: number
  quotation_no: string
  quote_date: string
  version: number
  channel: string
  manufacturer: string
  format: { id: number, company: string, title: string }
  customer: string
  valid_until: string
  status: string
  total_amount: string
  other_fee_amount: string
  discount_amount: string
  final_amount: string
  tax?: DealerTax | null
  remark: string
  items: Array<DealerProduct & { quantity: number, amount: string, base_unit?: string, unit_factor?: number }>
}

export function fetchDealerQuotes(page: number, filters: { id?: number, keyword?: string, status?: string } = {}) {
  return http.get<{ records: DealerQuote[], total: number }>('/api/dealer/quotes', { page, ...filters })
}

export function fetchSharedDealerQuote(share: string) {
  return http.post<DealerQuote>('/api/dealer/quotes/shared', { share }, undefined, undefined, { skipDealerAuth: true, hideErrorToast: true })
}

export function changeDealerQuote(id: number, action: 'accept' | 'decline') {
  return http.post<{ status: string }>('/api/dealer/quotes/change', { id, action })
}

export interface CartLine { product_id: number, quantity: number, unit_code?: string }

/** 基本单位沿用商品 ID，包装单位单独勾选和结算。 */
export function dealerCartKey(line: Pick<CartLine, 'product_id' | 'unit_code'>) {
  return line.unit_code ? `${line.product_id}:${line.unit_code}` : String(line.product_id)
}

export interface DealerCart {
  items: Array<CartLine & { product: DealerProduct | null, amount: string | null, unit_factor?: number }>
  subtotal: string
}

export function dealerPaidQuantity(item: DealerOrderPreview['items'][number]) {
  return item.order_quantity ?? item.quantity - (item.gift_quantity ?? 0)
}

export interface DealerAddress { id: number, recipient: string, phone: string, address: string }

export function fetchDealerAddresses(store_id: number, checkout = false) {
  return http.get<{ items: DealerAddress[] }>('/api/dealer/addresses', { store_id, checkout })
}

export function saveDealerAddress(store_id: number, address: DealerAddress) {
  return http.post<{ id: number }>('/api/dealer/addresses/save', { store_id, ...address })
}

export function deleteDealerAddress(store_id: number, id: number) {
  return http.post('/api/dealer/addresses/delete', { store_id, id })
}

export interface DealerOrderPreview {
  items: Array<DealerProduct & {
    quantity: number
    amount: string
    gift_quantity?: number
    order_unit?: string
    order_quantity?: number
    order_price?: string
    unit_factor?: number
    order_lines?: Array<{ unit_code: string, unit_factor: number, order_quantity: number, order_price: string, amount: string }>
  }>
  subtotal: string
  fees: string
  discount: string
  promotion?: { id: number, name: string, gift?: { name: string, quantity: number, unit: string } }
  total: string
  tax?: DealerTax | null
  exchange_credit?: string
  exchange_difference?: string
  credit?: {
    enabled: boolean
    credit_limit: string
    payment_terms_days: number
    block_overdue: boolean
    pending_amount: string
    receivable_amount: string
    overdue_amount: string
    occupied_amount: string
    available_amount: string
    can_submit?: boolean
  }
  is_temporary_transfer?: boolean
  preview_key: string
}

export interface DealerOrder extends Omit<DealerOrderPreview, 'preview_key' | 'items'> {
  id: number
  dealer_store_id: number
  sales_no: string
  order_date: string
  sales_status_code: string
  shipping_status: string
  payment_status: string
  channel: string
  source: string
  is_temporary_transfer?: boolean
  delivery: 'DELIVERY' | 'PICKUP'
  recipient: string
  phone: string
  address: string
  remark: string
  requested_date?: string | null
  customer_po_no?: string | null
  quote_id?: number | null
  exchange_return_id?: number
  exchange_original_no?: string
  revisions: DealerOrderRevision[]
  cancel_request?: { status: 'PENDING' | 'REJECTED' | 'APPROVED', reason: string, review_reason?: string } | null
  items: Array<DealerOrderPreview['items'][number] & { shipped_quantity?: number, cancelled_quantity?: number }>
}

export interface DealerOrderRevision {
  version: number
  status: 'PENDING' | 'APPROVED' | 'REJECTED'
  reason: string
  review_reason?: string
  requested_at: string
  previous_total: string
  total: string
  previous_items: Array<Pick<DealerProduct, 'id' | 'name_zh' | 'unit_code'> & { quantity: number }>
  items: DealerOrderRevision['previous_items']
}

export function reviseDealerOrder(id: number, reason: string, items: CartLine[]) {
  return http.post<DealerOrder>('/api/dealer/orders/revise', { id, reason, items })
}

export interface DealerOrderInput {
  store_id: number
  quote_id: number
  reorder_id?: number
  items: CartLine[]
}

export function fetchDealerCart(store_id: number) {
  return http.get<{ items: CartLine[] }>('/api/dealer/cart', { store_id })
}

export function fetchDealerCartDetails(store_id: number) {
  return http.get<DealerCart>('/api/dealer/cart', { store_id, details: '1' })
}

export function saveDealerCart(store_id: number, items: CartLine[], previous: CartLine[]) {
  const expected_items = previous.map(({ product_id, unit_code, quantity }) => ({ product_id, unit_code, quantity }))
  return http.post('/api/dealer/cart', { store_id, items, expected_items }, undefined, undefined, { hideErrorToast: true })
}

export interface DealerCartImport {
  items: Array<CartLine & Pick<DealerProduct, 'dealer_min_quantity' | 'dealer_order_multiple' | 'dealer_max_quantity'> & { name: string, sku: string, unit: string, base_unit: string, unit_factor: number, cart_quantity: number, merged_quantity: number, unit_price: string, amount: string }>
  errors: Array<{ line: number, source: string, message: string }>
  preview_key: string | null
}

export async function previewDealerCartImport(store_id: number, text: string, file?: File, planning = false) {
  const url = '/api/dealer/cart'
  const action = 'preview_import'
  if (!file)
    return http.post<DealerCartImport>(url, { store_id, action, text, planning: planning ? 1 : 0 })

  const response = await new Promise<UniApp.UploadFileSuccessCallbackResult>((resolve, reject) => {
    uni.uploadFile({
      url,
      files: [{ name: 'file', file }],
      formData: { store_id: String(store_id), action },
      success: resolve,
      fail: failure => reject(new Error(failure.errMsg)),
    })
  })
  const result = JSON.parse(response.data) as { code: number, msg: string, data: DealerCartImport }
  if (result.code !== 0)
    throw new Error(result.msg)
  return result.data
}

export function addDealerCartImport(store_id: number, items: CartLine[], preview_key: string) {
  return http.post('/api/dealer/cart', { store_id, items, preview_key, action: 'import' })
}

export function previewDealerOrder(input: DealerOrderInput) {
  return http.post<DealerOrderPreview>('/api/dealer/orders/preview', input)
}

export function submitDealerOrder(input: DealerOrderInput & {
  from_cart: boolean
  address_id?: number
  preview_key: string
  request_id: string
  delivery: 'DELIVERY' | 'PICKUP'
  recipient: string
  phone: string
  address: string
  remark: string
  requested_date: string
  customer_po_no: string
}) {
  return http.post<{ id: number, sales_no: string, status: string }>('/api/dealer/orders/submit', input, undefined, undefined, { hideErrorToast: true })
}

export function fetchDealerOrders(page: number, filters: { id?: number, store_id?: number, product_id?: number, unit_code?: string, confirmed?: 1, quote_id?: number, limit?: number, keyword?: string, status?: string, from?: string, to?: string } = {}) {
  return http.get<{ records: DealerOrder[], total: number }>('/api/dealer/orders', { page, ...filters })
}

export interface DealerPurchaseStatistics {
  from: string
  to: string
  order_count: number
  order_amount: string
  shipped_amount: string
  total: number
  records: Array<{ product_id: number, unit_code: string | null, name: string | null, quantity: string, subtotal: string }>
}

/** 查询当前账号获授权渠道内的采购商品与发货统计。 */
export function fetchDealerPurchaseStatistics(storeId: number, page = 1, from?: string, to?: string, limit?: number) {
  return http.get<DealerPurchaseStatistics>('/api/dealer/purchase-statistics', {
    store_id: storeId,
    page,
    limit,
    ...(from && to ? { from, to } : {}),
  }, undefined, { hideErrorToast: true })
}

export function cancelDealerOrder(id: number, reason: string) {
  return http.post<{ status: string, cancel_request: DealerOrder['cancel_request'] }>('/api/dealer/orders/cancel', { id, reason })
}

export interface DealerShipment {
  id: number
  replacement_return_id: number | null
  carrier: string
  tracking_no: string
  created_at: string
  received_at: string | null
  items: DealerOrderPreview['items']
}

export function fetchDealerShipments(id: number) {
  return http.get<{ items: DealerShipment[] }>('/api/dealer/orders/shipments', { id })
}

export function receiveDealerShipment(id: number, shipment_id: number) {
  return http.post<{ status: string }>('/api/dealer/orders/receive', { id, shipment_id })
}

/** 各端售后列表、详情和申请使用相同的业务名称。 */
export const dealerReturnKinds = {
  RETURN: '常规退货',
  QUALITY: '质量退货',
  REFUND_ONLY: '仅退款',
  EXCHANGE: '换货',
  SHORT: '少发补货',
  DAMAGED: '破损补发',
}

export const dealerReturnStatuses = {
  PENDING: '待审核',
  APPROVED: '待验收',
  REJECTED: '已拒绝',
  REFUND_PENDING: '待退款',
  COMPLETED: '已完成',
  REPLACEMENT_PENDING: '待补发',
  RESHIPPED: '补发待签收',
  EXCHANGE_READY: '待登记换出单',
  EXCHANGE_ORDERED: '换出单待履约',
}

export interface DealerReturn {
  id: number
  shipment_id: number
  kind: keyof typeof dealerReturnKinds
  status: keyof typeof dealerReturnStatuses
  reason: string
  amount: string
  refund_amount: string
  has_attachment: number
  exchange_order_id: number | null
  exchange_order_no: string | null
  exchange_order_status: string | null
  exchange_difference: string | null
  items: Array<{ id: number, name_zh: string, unit_code: string, quantity: number }>
}

export function fetchDealerReturns(order_id: number) {
  return http.get<{ items: DealerReturn[] }>('/api/dealer/orders/returns', { order_id })
}

/** 查询当前经销商订单范围内的售后记录。 */
export function fetchDealerReturnList(query: { page: number, keyword?: string, status?: string, month?: string }) {
  return http.get<{ records: Array<DealerReturn & { order_id: number, sales_no: string, created_at: string }>, total: number }>(
    '/api/dealer/orders/returns',
    { ...query, limit: 10 },
  )
}

export function fetchDealerReturnAttachment(order_id: number, attachment_id: number) {
  return http.get<{ attachment: string }>('/api/dealer/orders/returns', { order_id, attachment_id })
}

export function applyDealerReturn(input: { order_id: number, shipment_id: number, request_id: string, kind: DealerReturn['kind'], reason: string, items: CartLine[], attachment?: string }) {
  return http.post<{ id: number }>('/api/dealer/orders/returns', input)
}

export interface DealerReport {
  channels: Array<{ dealer_store_id: number, channel: string, submitted_orders: number, submitted_amount: string, cancelled_orders: string, confirmed_orders: string, confirmed_amount: string, ordering_dealers: number }>
  quantities: Array<{ product_id: number, unit_code: string, name: string, quantity: string, subtotal: string }>
  shipments: Array<{ accounting_store_id: number, shipments: number, gross_shipped_amount: string }>
  shipped_quantities: Array<{ product_id: number, unit_code: string, name: string, quantity: string, replaced_quantity: string }>
  affected_quantities: Array<{ product_id: number, unit_code: string, name: string, cancelled_quantity: number, returned_quantity: number }>
  after_sales: Array<{ dealer_store_id: number, accepted_returns: string, credited_amount: string, refunded_amount: string }>
  balances: Array<{
    accounting_store_id: number
    receivable: string
    received: string
    outstanding: string
    overdue: string
    not_due: string
    overdue_1_30: string
    overdue_31_60: string
    overdue_61_90: string
    overdue_over_90: string
    no_due_date: string
  }>
  bills: Array<{ id: number, order_id: number, dealer_store_id: number, sales_no: string, receivable_no: string, total_amount: string, received_amount: string, due_date: string | null }>
  bill_count: number
  from: string
  to: string
  updated_at: string
}

type StatementKind = 'SHIPMENT' | 'ALLOCATION' | 'REVERSAL' | 'CREDIT' | 'REFUND'

export interface DealerStatement {
  from: string
  to: string
  updated_at: string
  opening_balance: string
  closing_balance: string
  totals: Record<StatementKind, string>
  entries: Array<{
    kind: StatementKind
    entry_id: number
    occurred_at: string
    order_id: number
    sales_no: string
    receivable_no: string
    shipment_id: number
    amount: string
    balance_change: string
  }>
}

export function fetchDealerStatement(store_id: number, from: string, to: string) {
  return http.get<DealerStatement>('/api/dealer/reports', { store_id, from, to, statement: 1 }, undefined, { hideErrorToast: true })
}

export interface DealerReceiptAccount {
  name: string
  bank: string
  number: string
  key: string
}

export interface DealerVoucher {
  id: number
  store_id: number
  can_correct: number
  amount: string
  allocated: string
  unallocated: string | null
  reference: string
  payment_date: string
  status: 'PENDING' | 'CONFIRMED' | 'REJECTED'
  reason: string
  has_attachment: number
  receipt_account: DealerReceiptAccount | null
}

export function fetchDealerReport(store_id: number, page: number, from?: string, to?: string, products?: 1) {
  return http.get<DealerReport>('/api/dealer/reports', { store_id, page, products, ...(from && to ? { from, to } : {}) })
}

export function fetchDealerVouchers(store_id: number, page = 1) {
  return http.get<{ records: DealerVoucher[], total: number, unallocated: string, pending_amount: string, receipt_account: DealerReceiptAccount | null }>(
    '/api/dealer/finance/vouchers',
    { store_id, page },
  )
}

export function fetchDealerVoucherAttachment(store_id: number, attachment_id: number) {
  return http.get<{ attachment: string }>('/api/dealer/finance/vouchers', { store_id, attachment_id })
}

export function registerDealerVoucher(store_id: number, data: { amount: string, reference: string, payment_date: string, attachment?: string, receipt_account_key?: string, replaces_id?: number }) {
  return http.post<{ id: number, status: 'PENDING' | 'CONFIRMED' }>('/api/dealer/finance/vouchers/register', { store_id, ...data })
}

export interface DealerBrand { id: number, name: string }

export function fetchDealerCatalog(store_id: number, keyword: string, page: number, category_id: number, product_id?: number, brand_id?: number, includeUnits = false) {
  return http.get<{ records: DealerProduct[], total: number, current: number, size: number, categories: Array<{ id: number, name: string }>, brands: DealerBrand[] }>(
    '/api/dealer/catalog',
    { store_id, keyword, page, category_id, product_id, brand_id, include_order_units: includeUnits ? 1 : undefined },
  )
}

export interface DealerRfq {
  id: number
  store_id: number
  status: string
  requested_date: string | null
  customer_po_no: string | null
  delivery_location: string | null
  requirement: string | null
  quote_id: number | null
  quote_version: number
  order_id: number | null
  current_quote: Pick<DealerQuote, 'id' | 'status' | 'valid_until' | 'final_amount' | 'items'> | null
  items: Array<{
    product_id: number
    product_no: string
    sku_no: string
    name_zh: string
    spec_zh: string | null
    unit_code: string
    quantity: number
    target_price: string | null
    unit_price?: string
  }>
  messages: Array<{
    id: number
    kind: 'MESSAGE' | 'QUOTE' | 'CLOSED'
    actor_type: 'DEALER' | 'EMPLOYEE'
    message: string | null
    version: number
    quote_id: number | null
    created_at: string
  }>
}

/** 查询本人有权访问的询价列表。 */
export function fetchDealerRfqs(params: { page: number, status: string, keyword: string }) {
  return http.get<{ records: DealerRfq[], total: number }>('/api/dealer/rfqs', params)
}

/** 读取一张询价及其当前报价和协商记录。 */
export function fetchDealerRfq(id: number) {
  return http.get<{ rfq: DealerRfq }>('/api/dealer/rfqs', { id })
}

/** 提交经销商当前渠道的询价。 */
export function createDealerRfq(data: Record<string, unknown>) {
  return http.post<{ id: number }>('/api/dealer/rfqs', data)
}

/** 在经销商询价下增加协商留言。 */
export function messageDealerRfq(id: number, message: string) {
  return http.post<void>('/api/dealer/rfqs/message', { id, message })
}

/** 关闭未转成订货单的询价。 */
export function closeDealerRfq(id: number) {
  return http.post<void>('/api/dealer/rfqs/close', { id })
}

/** 接受与询价关联的当前有效报价。 */
export function acceptDealerRfq(id: number, quote_id: number) {
  return http.post<void>('/api/dealer/rfqs/accept', { id, quote_id })
}

export function fetchDealerMembers() {
  return http.get<{ items: DealerMember[] }>('/api/dealer/members')
}

export function fetchDealerContact(storeId: number) {
  return http.get<{ channel: string, name: string | null, phone: string | null }>('/api/dealer/contact', { store_id: storeId })
}

export function saveDealerMember(data: {
  id: number
  action: 'invite' | 'grant' | 'reset' | 'disable' | 'enable'
  name?: string
  username?: string
  grants?: Record<number, string[]>
}) {
  return http.post<{ id: number, invitation: string | null }>('/api/dealer/members/save', data)
}
