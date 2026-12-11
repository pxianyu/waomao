import request from '@/utils/http'

export interface SettlementAccountOption {
  value: string | number
  label: string
}

export interface SettlementAccountField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'choice'
  options?: SettlementAccountOption[]
}

export interface SettlementAccountMeta {
  title: string
  searchFields: SettlementAccountField[]
  columns: SettlementAccountField[]
  formFields: SettlementAccountField[]
  formDefaults: Record<string, string | number>
}

export interface SettlementAccountPageParams {
  page?: number
  limit?: number
  name?: string
  zhanghu?: string
  yw_zbase_bizhong_id?: string
  bankname?: string
  wangdian?: string
  swiftcode?: string
  address?: string
  moren_flg?: string
  beizhu?: string
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface SettlementAccountItem {
  [key: string]: string | number | undefined
  id: number
  moren_flg?: string
  name: string
  zhanghu?: string
  yw_zbase_bizhong_id?: string
  bankname?: string
  wangdian?: string
  swiftcode?: string
  address?: string
  beizhu?: string
  create_user?: string
  create_time?: string
  update_user?: string
  update_time?: string
}

export interface SettlementAccountPayload {
  [key: string]: string | number | undefined
  id?: number
  name: string
  zhanghu?: string
  yw_zbase_bizhong_id?: string
  bankname?: string
  wangdian?: string
  swiftcode?: string
  address?: string
  moren_flg?: string
  beizhu?: string
}

export type SettlementAccountPage = Api.Common.PaginatedResponse<SettlementAccountItem>

export function fetchSettlementAccountMeta() {
  return request.get<SettlementAccountMeta>({
    url: '/api/masterdata/settlement-accounts/meta'
  })
}

export function fetchSettlementAccountList(params: SettlementAccountPageParams) {
  return request.get<SettlementAccountPage>({
    url: '/api/masterdata/settlement-accounts',
    params
  })
}

export function fetchSaveSettlementAccount(params: SettlementAccountPayload) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/settlement-accounts/save',
    params
  })
}

export function fetchDeleteSettlementAccount(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/settlement-accounts/delete',
    params: { ids }
  })
}
