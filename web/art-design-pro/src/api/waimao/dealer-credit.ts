import request from '@/utils/http'

export interface DealerCreditChannel {
  id: number
  name: string
  mode: 'SHARED' | 'INDEPENDENT'
}

export interface DealerCreditRow {
  customer_id: number
  customer_no: string
  customer_name: string
  accounting_store_id: number
  enabled: number
  credit_limit: string
  payment_terms_days: number
  block_overdue: number
  pending_amount: string
  receivable_amount: string
  overdue_amount: string
  occupied_amount: string
  available_amount: string
  updated_at: string
}

export function fetchDealerCreditChannels() {
  return request.get<{ items: DealerCreditChannel[] }>({ url: '/api/dealer-credit/channels' })
}

export function fetchDealerCredit(params: {
  store_id: number
  page: number
  limit: number
  keyword: string
}) {
  return request.get<{ items: DealerCreditRow[]; total: number }>({
    url: '/api/dealer-credit',
    params
  })
}

export function saveDealerCredit(data: {
  store_id: number
  customer_id: number
  enabled: number
  credit_limit: string
  payment_terms_days: number
  block_overdue: number
}) {
  return request.post<{ id: number }>({ url: '/api/dealer-credit/save', data })
}
