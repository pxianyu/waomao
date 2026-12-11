import request from '@/utils/http'

export interface DealerQuoteItem {
  gift_quantity?: number
  id: number
  name_zh: string
  sku_no: string
  spec_zh: string
  unit_code: string
  base_unit?: string
  price: string
  suggested_retail_price: string | null
  quantity: number
  order_unit?: string
  order_quantity?: number
  order_price?: string
  unit_factor?: number
  order_lines?: Array<{
    unit_code: string
    unit_factor: number
    order_quantity: number
    order_price: string
    amount: string
  }>
  shipped_quantity?: number
  cancelled_quantity?: number
  amount: string
}

export interface DealerQuoteProduct {
  id: number
  name_zh: string
  unit_code: string
  price: string
  dealer_min_quantity: number
  dealer_order_multiple: number
  dealer_max_quantity: number | null
  order_units?: Array<{
    unit_code: string
    factor: number
    price: string
    quantity_tiers: DealerQuoteProduct['quantity_tiers']
  }>
  quantity_tiers: Array<{ min_quantity: number; max_quantity: number | null; price: string }>
}

export interface DealerQuote {
  id: number
  dealer_store_id: number
  customer_id: number
  is_owner: boolean
  quotation_no: string
  version: number
  status: string
  manufacturer: string
  format: { id: number; company: string; title: string }
  channel: string
  customer: string
  quote_date: string
  valid_until: string
  currency_code: string
  total_amount: string
  discount_amount: string
  other_fee_amount: string
  final_amount: string
  tax?: DealerOrderTax | null
  remark: string
  items: DealerQuoteItem[]
}

export interface DealerOrderTax {
  mode: 'INCLUSIVE' | 'EXCLUSIVE'
  rate: string
  amount: string
}

export function dealerOrderTaxLabel(tax: DealerOrderTax) {
  return `${tax.mode === 'INCLUSIVE' ? '已含税额' : '另加税额'}（${Number(tax.rate)}%）`
}

export function fetchDealerQuotes(params: { page: number; keyword: string; status: string }) {
  return request.get<Api.Common.PaginatedResponse<DealerQuote>>({
    url: '/api/dealer-quotes',
    params
  })
}

export function fetchDealerQuoteChannels() {
  return request.get<{
    channels: Array<{ id: number; name: string }>
    default_valid_until: string
    templates: Array<{ id: number; name: string }>
    default_template_id: number
  }>({
    url: '/api/dealer-quotes/meta'
  })
}

export function fetchQuoteCustomers(store_id: number, keyword: string) {
  return request.get<{ customers: Array<{ id: number; name_zh: string; customer_no: string }> }>({
    url: '/api/dealer-quotes/meta',
    params: { store_id, keyword }
  })
}

export function fetchQuoteProducts(
  store_id: number,
  customer_id: number,
  keyword: string,
  product_ids?: number[]
) {
  return request.get<{ records: DealerQuoteProduct[] }>({
    url: '/api/dealer-quotes/meta',
    params: { store_id, customer_id, keyword, product_ids, limit: product_ids?.length || 30 }
  })
}

export function saveDealerQuote(data: {
  id: number
  store_id: number
  customer_id: number
  template_id: number
  valid_until: string
  fees: string
  discount: string
  terms: string
  items: Array<{ product_id: number; quantity: number; unit_code?: string }>
}) {
  return request.post<{ id: number; quotation_no: string }>({
    url: '/api/dealer-quotes/save',
    data
  })
}

export function changeDealerQuote(id: number, action: 'publish' | 'revoke') {
  return request.post<{ share: string | null }>({
    url: '/api/dealer-quotes/change',
    data: { id, action }
  })
}

export interface DealerQuoteTemplate {
  id: number
  name: string
  company: string
  title: string
  subject: string
  body: string
  pdf: boolean
  xlsx: boolean
  enabled: boolean
  is_default: boolean
}

export function fetchDealerQuoteTemplates(params: {
  page: number
  limit: number
  keyword: string
}) {
  return request.get<{
    standard: DealerQuoteTemplate
    records: DealerQuoteTemplate[]
    total: number
  }>({
    url: '/api/dealer-quote-templates',
    params
  })
}

export function saveDealerQuoteTemplate(
  data: Omit<DealerQuoteTemplate, 'is_default'> & { standard: boolean }
) {
  return request.post<{ id: number }>({
    url: '/api/dealer-quote-templates/save',
    headers: { 'Content-Type': 'application/json' },
    data
  })
}

export function changeDealerQuoteTemplate(id: number, action: 'default' | 'delete') {
  return request.post({ url: '/api/dealer-quote-templates/change', data: { id, action } })
}

export interface DealerQuoteMail {
  to: string
  cc: string
  subject: string
  body: string
  pdf: boolean
  xlsx: boolean
}

export interface DealerQuoteMailRecord extends DealerQuoteMail {
  id: number
  version: number
  at: string
  template: string
}

/** 选用现行模板时重新展开邮件文案，空值沿用报价模板快照。 */
export function fetchDealerQuoteMail(id: number, template_id: number | null) {
  return request.get<DealerQuoteMail & { templates: Array<{ id: number; name: string }> }>({
    url: '/api/dealer-quotes/document',
    params: { id, template_id }
  })
}

/** 获取原报价的草稿历史。 */
export function fetchDealerQuoteMailHistory(id: number) {
  return request.get<{ records: DealerQuoteMailRecord[] }>({
    url: '/api/dealer-quotes/document',
    params: { id, format: 'mail-history' }
  })
}

export function downloadDealerQuoteMail(
  id: number,
  mail: DealerQuoteMail,
  template_id: number | null
) {
  return request.download({
    url: '/api/dealer-quotes/document',
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    data: { id, ...mail, template_id },
    fallbackFilename: '报价邮件.eml'
  })
}

export function downloadDealerQuotePdf(id: number) {
  return request.download({
    url: '/api/dealer-quotes/document',
    params: { id, format: 'pdf' },
    fallbackFilename: '报价单.pdf'
  })
}
