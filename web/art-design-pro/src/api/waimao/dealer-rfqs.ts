import request from '@/utils/http'

export interface DealerRfqItem {
  product_id: number
  product_no: string
  sku_no: string
  name_zh: string
  spec_zh: string | null
  unit_code: string
  quantity: number
  unit_price?: string
}

export interface DealerRfqMessage {
  id: number
  kind: 'MESSAGE' | 'QUOTE' | 'CLOSED'
  actor_type: 'DEALER' | 'EMPLOYEE'
  actor_id: number
  message: string | null
  version: number
  quote_id: number | null
  snapshot: { quote: Record<string, unknown>; total: string } | null
  created_at: string
}

export interface DealerRfq {
  id: number
  customer_id: number
  store_id: number
  status: 'PENDING' | 'QUOTED' | 'NEGOTIATING' | 'CONVERTED' | 'EXPIRED' | 'CLOSED'
  requested_date: string | null
  customer_po_no: string | null
  delivery_location: string | null
  requirement: string | null
  quote_id: number | null
  quote_version: number
  order_id: number | null
  items: DealerRfqItem[]
  messages?: DealerRfqMessage[]
  current_quote?: {
    id: number
    quotation_no: string
    customer: string
    channel: string
    status: string
    valid_until: string
    final_amount: string
    remark: string
    items: Array<{
      id: number
      product_id: number
      name_zh: string
      quantity: number
      price: string
      amount: string
    }>
  } | null
}

export interface DealerRfqPage {
  records: DealerRfq[]
  total: number
  current: number
  size: number
}

export function fetchDealerRfqs(params: {
  page: number
  limit: number
  status: string
  keyword: string
  store_id?: number
}) {
  return request.get<DealerRfqPage>({ url: '/api/dealer-rfqs', params })
}

export function fetchDealerRfq(id: number) {
  return request.get<{ rfq: DealerRfq }>({ url: '/api/dealer-rfqs', params: { id } })
}

export function sendDealerRfqMessage(id: number, message: string) {
  return request.post({ url: '/api/dealer-rfqs/message', data: { id, message } })
}

export function saveDealerRfqQuote(data: {
  id: number
  valid_until: string
  terms: string
  items: Array<{ product_id: number; unit_price: string }>
}) {
  return request.post<{ quote_id: number; quotation_no: string; status: string }>({
    url: '/api/dealer-rfqs/quote',
    data
  })
}

export function closeDealerRfq(id: number) {
  return request.post({ url: '/api/dealer-rfqs/close', data: { id } })
}

export function fetchDealerRfqMeta(params: {
  store_id?: number
  customer_id?: number
  keyword?: string
  page?: number
  limit?: number
}) {
  return request.get<{ channels?: Array<{ id: number; name: string }> }>({
    url: '/api/dealer-rfqs/meta',
    params
  })
}
