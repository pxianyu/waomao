import request from '@/utils/http'

export interface CompetitorOption {
  value: string | number
  label: string
}

export interface CompetitorField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select'
  required?: boolean
  options?: CompetitorOption[]
}

export interface CompetitorMeta {
  title: string
  searchFields: CompetitorField[]
  columns: CompetitorField[]
  formFields: CompetitorField[]
  formDefaults: Record<string, string | number | undefined>
}

export interface CompetitorFieldConfig {
  id: number
  field_key: string
  field_type: string
  field_label_zh: string
  width: number
  enabled: number
  list_visible: number
  search_visible: number
  label_editable: number
}

export interface CompetitorFieldConfigPayload {
  scene: string
  title: string
  note: string
  rows: CompetitorFieldConfig[]
}

export interface CompetitorItem {
  [key: string]: string | number | undefined
  id: number
  competitor_no?: string
  name: string
  company_type?: string
  main_products?: string
  company_address?: string
  business_platform?: string
  website?: string
  updated_at?: string
}

export interface CompetitorPayload {
  [key: string]: string | number | undefined
  id?: number
  name?: string
  company_type?: string
  main_products?: string
  company_address?: string
  strength_scale?: string
  business_platform?: string
  website?: string
  remark?: string
}

export type CompetitorPage = Api.Common.PaginatedResponse<CompetitorItem>

export interface CompetitorSummaryDetail {
  title: string
  subject: string
  headers: string[]
  rows: string[][]
  note?: string
}

export interface CompetitorImportResult {
  inserted: number
  updated: number
  updated_by: number
}

export function fetchCompetitorMeta() {
  return request.get<CompetitorMeta>({
    url: '/api/product/competitors/meta'
  })
}

export function fetchCompetitorList(params: Record<string, string | number>) {
  return request.get<CompetitorPage>({
    url: '/api/product/competitors',
    params
  })
}

export function fetchCompetitorDetail(id: number) {
  return request.get<{ detail: CompetitorPayload }>({
    url: '/api/product/competitors/detail',
    params: { id }
  })
}

export function fetchCompetitorFieldConfigs() {
  return request.get<CompetitorFieldConfigPayload>({
    url: '/api/product/competitors/field-configs'
  })
}

export function fetchSaveCompetitorFieldConfig(params: Record<string, string | number>) {
  return request.post<CompetitorFieldConfigPayload>({
    url: '/api/product/competitors/field-configs/save',
    params
  })
}

export function fetchMoveCompetitorFieldConfig(id: number, direction: 'up' | 'down') {
  return request.post<CompetitorFieldConfigPayload>({
    url: '/api/product/competitors/field-configs/move',
    params: { id, direction }
  })
}

export function fetchCompetitorSummaryDetail(id: number) {
  return request.get<{ detail: CompetitorSummaryDetail }>({
    url: '/api/product/competitors/summary/detail',
    params: { id }
  })
}

export function fetchImportCompetitors(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<CompetitorImportResult>({
    url: '/api/product/competitors/import',
    data
  })
}

export function fetchExportCurrentCompetitors(params: Record<string, string | number>) {
  return request.download({
    url: '/api/product/competitors/export-current',
    params,
    fallbackFilename: 'competitors.csv'
  })
}

export function fetchExportAllCompetitors(params: Record<string, string | number>) {
  return request.download({
    url: '/api/product/competitors/export-all',
    params,
    fallbackFilename: 'competitors.csv'
  })
}

export function fetchExportSelectedCompetitors(ids: string) {
  const body = new URLSearchParams()
  body.set('ids', ids)

  return request.download({
    url: '/api/product/competitors/export-selected',
    method: 'POST',
    data: body,
    fallbackFilename: 'competitors.csv'
  })
}

export function fetchSaveCompetitor(params: CompetitorPayload) {
  return request.post<Record<string, never>>({
    url: '/api/product/competitors/save',
    params
  })
}

export function fetchDeleteCompetitor(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/product/competitors/delete',
    params: { ids }
  })
}
