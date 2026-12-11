import request from '@/utils/http'

export interface ProductUnitField {
  key: string
  label: string
  type?: 'text' | 'textarea'
  required?: boolean
}

export interface ProductUnitMeta {
  title: string
  searchFields: ProductUnitField[]
  columns: ProductUnitField[]
  formFields: ProductUnitField[]
  formDefaults: Record<string, string | number | undefined>
}

export interface ProductUnitItem {
  [key: string]: string | number | undefined
  id: number
  unit_name: string
  unit_code: string
  remark?: string
  created_by_name?: string
  created_at_display?: string
  updated_by_name?: string
  updated_at_display?: string
  updated_at?: string
}

export interface ProductUnitPayload {
  [key: string]: string | number | undefined
  id?: number
  unit_name?: string
  unit_code?: string
  remark?: string
}

export type ProductUnitPage = Api.Common.PaginatedResponse<ProductUnitItem>

export function fetchProductUnitMeta() {
  return request.get<ProductUnitMeta>({
    url: '/api/product/units/meta'
  })
}

export function fetchProductUnitList(params: Record<string, string | number>) {
  return request.get<ProductUnitPage>({
    url: '/api/product/units',
    params
  })
}

export function fetchProductUnitDetail(id: number) {
  return request.get<{ detail: ProductUnitPayload }>({
    url: '/api/product/units/detail',
    params: { id }
  })
}

export function fetchSaveProductUnit(params: ProductUnitPayload) {
  return request.post<Record<string, never>>({
    url: '/api/product/units/save',
    params
  })
}

export function fetchDeleteProductUnit(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/product/units/delete',
    params: { ids }
  })
}
