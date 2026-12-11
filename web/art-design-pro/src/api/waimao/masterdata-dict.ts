import request from '@/utils/http'

export type MasterDataDictScene =
  | 'loading-port'
  | 'destination-port'
  | 'receipt-method'
  | 'trade-term'
  | 'currency'
  | 'sales-status'
  | 'purchase-status'
  | 'outbound-status'
  | 'inventory-audit-status'
  | 'payment-type'
  | 'receipt-type'
  | 'transport-mode'

export interface MasterDataDictOption {
  value: string | number
  label: string
}

export interface MasterDataDictField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'number' | 'color' | 'select' | 'choice'
  width?: number
  options?: MasterDataDictOption[]
}

export interface MasterDataDictMeta {
  scene: string
  title: string
  listTitle: string
  searchFields: MasterDataDictField[]
  columns: MasterDataDictField[]
  formFields: MasterDataDictField[]
  formDefaults: Record<string, string | number>
}

export interface MasterDataDictPageParams {
  page?: number
  limit?: number
  name?: string
  ename?: string
  beizhu?: string
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface MasterDataDictItem {
  [key: string]: string | number | undefined
  id: number
  name: string
  sort?: number
  sortnumber?: number
  color?: string
  ename?: string
  beizhu?: string
  create_user?: string
  create_time?: string
  update_user?: string
  update_time: string
}

export interface MasterDataDictPayload {
  [key: string]: string | number | undefined
  id?: number
  name: string
}

export type MasterDataDictPage = Api.Common.PaginatedResponse<MasterDataDictItem>

export function fetchMasterDataDictMeta(scene: MasterDataDictScene) {
  return request.get<MasterDataDictMeta>({
    url: `/api/masterdata/dicts/${scene}/meta`
  })
}

export function fetchMasterDataDictList(
  scene: MasterDataDictScene,
  params: MasterDataDictPageParams
) {
  return request.get<MasterDataDictPage>({
    url: `/api/masterdata/dicts/${scene}`,
    params
  })
}

export function fetchSaveMasterDataDict(scene: MasterDataDictScene, params: MasterDataDictPayload) {
  return request.post<Record<string, never>>({
    url: `/api/masterdata/dicts/${scene}/save`,
    params
  })
}

export function fetchDeleteMasterDataDict(scene: MasterDataDictScene, ids: string) {
  return request.post<Record<string, never>>({
    url: `/api/masterdata/dicts/${scene}/delete`,
    params: { ids }
  })
}
