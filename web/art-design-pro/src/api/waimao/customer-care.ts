import request from '@/utils/http'

export interface CarePlan {
  quick?: boolean
  previous_action?: string
  risk_state?: string
  tier: string
  interval: number
  cycle: number
  lead: number
  preferences: string
  sensitivity: string
  decision_maker: string
  buyer: string
  competitors: string
  share?: string
  profit?: string
  attributed_profit?: string
  attribution_source?: string
  source: string
  method: string
  purpose: string
  situation: string
  need: string
  solution: string
  result: string
  risk: string
  opportunity: string
  next_date: string
  next_action: string
  cost: string
  minutes: number
}

export interface CareCustomer {
  id: number
  version: number
  name: string
  owner: string | null
  last_follow: string | null
  last_sale: string
  forecast: string | null
  amount: string | null
  growth: number | null
  cost: string
  minutes: number
  ltv: string | null
  plan: CarePlan | null
  tasks: string[]
  signals: string[]
}

export interface CareReport {
  draft_scope: string
  items: CareCustomer[]
  owners: Record<string, string>
  total: number
  since: string
  today: string
  tiers: Record<string, number>
  purposes: string[]
  metrics: {
    due: number
    risk: number
    minutes: number
    cost: string
    handling: number[]
    recovery: number[]
    conversion: number[] | null
    churn?: number[]
    maintenance_return: { profit: string; ratio: string } | null
    coverage: number[]
    completion: number[]
    timely: number[]
    retention?: number[]
    repeat?: number[]
    activation?: number[]
    growth?: number | null
  }
}

export function fetchCare(params: {
  days: number
  keyword: string
  owner_id: string
  focus: string
  page: number
}) {
  return request.get<CareReport>({ url: '/api/customers/care', params })
}

export function recordCare(params: CarePlan & { customer_id: number; version: number }) {
  return request.post({ url: '/api/customers/care', params })
}
