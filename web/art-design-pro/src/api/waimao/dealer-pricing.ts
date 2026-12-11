import request from '@/utils/http'

export interface DealerPriceLevel {
  id: number
  name: string
  sort: number
  status: number
}

export interface DealerPricingChannel {
  id: number
  name: string
  mode: 'SHARED' | 'INDEPENDENT'
  customer_pricing_enabled: number
  manage_levels: boolean
  review_prices?: boolean
}

export interface DealerPriceRow {
  product_id: number
  product_no: string
  sku_no: string
  name_zh: string
  spec_zh: string
  unit_code: string
  dealer_standard_price: string
  suggested_retail_price: string
  price: string
  version_id: number | null
  starts_on: string | null
  ends_on: string | null
  effective_price: string
  price_source: string
  fallback_price: string
  fallback_price_source: string
}

export function fetchDealerPricingChannels() {
  return request.get<{ items: DealerPricingChannel[] }>({
    url: '/api/dealer-pricing/channels'
  })
}

export function fetchDealerPriceLevels(store_id: number) {
  return request.get<{ items: DealerPriceLevel[] }>({
    url: '/api/dealer-pricing/levels',
    params: { store_id }
  })
}

export function saveDealerPriceLevel(params: DealerPriceLevel & { store_id: number }) {
  return request.post<{ id: number }>({ url: '/api/dealer-pricing/levels/save', params })
}

export function deleteDealerPriceLevel(id: number, store_id: number) {
  return request.post<Record<string, never>>({
    url: '/api/dealer-pricing/levels/delete',
    params: { id, store_id }
  })
}

export function searchDealerPricingCustomers(params: {
  store_id: number
  page: number
  limit: number
  keyword: string
}) {
  return request.get<
    Api.Common.PaginatedResponse<{ id: number; name_zh: string; customer_no: string }>
  >({
    url: '/api/dealer-pricing/customers',
    params
  })
}

export function fetchDealerPrices(params: {
  store_id: number
  page: number
  limit: number
  keyword: string
  level_id: number
  customer_id: number
  on: string
}) {
  return request.get<Api.Common.PaginatedResponse<DealerPriceRow>>({
    url: '/api/dealer-pricing/prices',
    params
  })
}

export function saveDealerPrices(params: {
  store_id: number
  level_id: number
  customer_id: number
  items: Array<{
    product_id: number
    price: string
    version_id: number | null
    starts_on: string | null
    ends_on: string | null
  }>
}) {
  return request.post<{ saved_count: number; approval_id?: number }>({
    url: '/api/dealer-pricing/prices/save',
    params
  })
}

export interface DealerPriceApproval {
  id: number
  customer: string
  status: 'PENDING' | 'APPROVED' | 'REJECTED'
  created_at: string
  reason: string
  items: Array<{
    product_id: number
    price: string
    starts_on: string
    ends_on: string
    product?: string
  }>
}

export function fetchDealerPriceApprovals(store_id: number, page: number) {
  return request.get<Api.Common.PaginatedResponse<DealerPriceApproval>>({
    url: '/api/dealer-pricing/approvals',
    params: { store_id, page }
  })
}

export function reviewDealerPrice(id: number, decision: 'approve' | 'reject', reason: string) {
  return request.post({
    url: '/api/dealer-pricing/approvals/review',
    data: { id, decision, reason }
  })
}
