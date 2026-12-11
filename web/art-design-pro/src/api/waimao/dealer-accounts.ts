import request from '@/utils/http'

export interface DealerAccountRow {
  id: number
  customer_no: string
  name_zh: string
  dealer_status: string
  account: {
    id: number
    name: string
    username: string
    enabled: number
    invitation_expires_at: string | null
  } | null
}

export function fetchDealerAccounts(params: {
  page: number
  limit: number
  keyword: string
  applications?: number
}) {
  return request.get<Api.Common.PaginatedResponse<DealerAccountRow>>({
    url: '/api/dealer-accounts',
    params
  })
}

export interface DealerApplication {
  id: number
  status: 'INVITED' | 'PENDING' | 'APPROVED' | 'REJECTED' | 'EXPIRED'
  name: string
  username: string
  phone: string
  review_reason: string
  expires_at: string
}

export function fetchDealerApplications(customer_id: number) {
  return request.get<{ records: DealerApplication[] }>({
    url: '/api/dealer-accounts/application',
    params: { customer_id }
  })
}

export function processDealerApplication(data: {
  customer_id: number
  action: 'issue' | 'approve' | 'reject'
  id?: number
  reason?: string
}) {
  return request.post<{ code?: string; invitation?: string }>({
    url: '/api/dealer-accounts/application',
    data
  })
}

export function saveDealerAccount(data: {
  id: number
  customer_id: number
  action: 'invite' | 'reset' | 'disable' | 'enable'
  username?: string
  name?: string
}) {
  return request.post<{ id: number; invitation: string | null }>({
    url: '/api/dealer-accounts/save',
    data
  })
}
