import request from '@/utils/http'

export interface ServiceProviderOption {
  value: string | number
  label: string
}

export interface ServiceProviderField {
  key: string
  label: string
  width?: number
  type?: 'text' | 'textarea' | 'select' | 'choice'
  options?: ServiceProviderOption[]
}

export interface ServiceProviderFieldConfig {
  id: number
  field_key: string
  field_type: string
  field_label_zh: string
  width: number
  enabled: number
  list_visible: number
  label_editable: number
}

export interface ServiceProviderFieldConfigPayload {
  scene: string
  title: string
  note: string
  rows: ServiceProviderFieldConfig[]
}

export interface ServiceProviderMeta {
  title: string
  searchFields: ServiceProviderField[]
  columns: ServiceProviderField[]
  formFields: ServiceProviderField[]
}

export interface ServiceProviderPageParams {
  page?: number
  limit?: number
  fuwushang_type_id?: string
  name?: string
  lianxiren?: string
  tel?: string
  website?: string
  other2?: string
  other3?: string
  youbian?: string
  fax?: string
  address?: string
  beizhu?: string
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface ServiceProviderItem {
  [key: string]: string | number | undefined
  id: number
  bianhao?: string
  fuwushang_type_id?: string
  name: string
  lianxiren?: string
  tel?: string
  website?: string
  other2?: string
  other3?: string
  youbian?: string
  fax?: string
  address?: string
  beizhu?: string
  create_user?: string
  create_time?: string
  update_user?: string
  update_time?: string
}

export interface ServiceProviderPayload {
  [key: string]: string | number | undefined
  id?: number
  fuwushang_type_id?: string
  name: string
  lianxiren?: string
  other2?: string
  other3?: string
  tel?: string
  website?: string
  youbian?: string
  fax?: string
  address?: string
  beizhu?: string
}

export type ServiceProviderPage = Api.Common.PaginatedResponse<ServiceProviderItem>

export function fetchServiceProviderMeta() {
  return request.get<ServiceProviderMeta>({
    url: '/api/masterdata/service-providers/meta'
  })
}

export function fetchServiceProviderList(params: ServiceProviderPageParams) {
  return request.get<ServiceProviderPage>({
    url: '/api/masterdata/service-providers',
    params
  })
}

export function fetchServiceProviderFieldConfigs() {
  return request.get<ServiceProviderFieldConfigPayload>({
    url: '/api/masterdata/service-providers/field-configs'
  })
}

export function fetchSaveServiceProviderFieldConfig(params: Record<string, string | number>) {
  return request.post<ServiceProviderFieldConfigPayload>({
    url: '/api/masterdata/service-providers/field-configs/save',
    params
  })
}

export function fetchMoveServiceProviderFieldConfig(id: number, direction: 'up' | 'down') {
  return request.post<ServiceProviderFieldConfigPayload>({
    url: '/api/masterdata/service-providers/field-configs/move',
    params: { id, direction }
  })
}

export function fetchSaveServiceProvider(params: ServiceProviderPayload) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/service-providers/save',
    params
  })
}

export function fetchDeleteServiceProvider(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/service-providers/delete',
    params: { ids }
  })
}
