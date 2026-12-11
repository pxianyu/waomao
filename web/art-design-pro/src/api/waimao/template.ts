import request from '@/utils/http'

export interface TemplateOption {
  value: string | number
  label: string
}

export interface TemplateField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select'
}

export interface TemplateMeta {
  title: string
  searchFields: TemplateField[]
  columns: TemplateField[]
  typeOptions: TemplateOption[]
}

export interface TemplatePageParams {
  page?: number
  limit?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
  template_name?: string
  remark?: string
}

export interface TemplateItem {
  [key: string]: string | number | boolean | undefined
  id: number
  template_label: string
  template_name: string
  template_type: string
  remark?: string
  created_by_name?: string
  created_at?: string
}

export interface TemplateDetail extends TemplateItem {
  storage_path: string
  mime_type: string
  file_size: number
  file_exists: boolean
}

export interface TemplatePayload {
  [key: string]: string | number | undefined
  id?: number
  template_label: string
  template_name: string
  template_type: string
  remark?: string
  storage_path: string
  mime_type?: string
  file_size?: number
}

export interface TemplateUploadResult {
  storage_path: string
  template_name: string
  mime_type: string
  file_size: number
}

export interface TemplateDictionaryCard {
  title: string
  entries: string[]
}

export interface TemplateDictionarySection {
  title: string
  cards: TemplateDictionaryCard[]
}

export interface TemplateDictionary {
  title: string
  sections: TemplateDictionarySection[]
}

export interface TemplateGuideStep {
  headline: string
  tips: string[]
}

export interface TemplateGuide {
  title: string
  lead: string
  intro: string
  steps: TemplateGuideStep[]
}

export type TemplatePage = Api.Common.PaginatedResponse<TemplateItem>

export function fetchTemplateMeta() {
  return request.get<TemplateMeta>({
    url: '/api/masterdata/templates/meta'
  })
}

export function fetchTemplateList(params: TemplatePageParams) {
  return request.get<TemplatePage>({
    url: '/api/masterdata/templates',
    params
  })
}

export function fetchTemplatePreview(id: number) {
  return request.get<TemplateDetail>({
    url: '/api/masterdata/templates/preview',
    params: { id }
  })
}

export function fetchTemplateDictionary() {
  return request.get<TemplateDictionary>({
    url: '/api/masterdata/templates/dictionary'
  })
}

export function fetchTemplateGuide() {
  return request.get<TemplateGuide>({
    url: '/api/masterdata/templates/guide'
  })
}

export function fetchUploadTemplate(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<TemplateUploadResult>({
    url: '/api/masterdata/templates/upload',
    data
  })
}

export function fetchSaveTemplate(params: TemplatePayload) {
  return request.post<{ id: number }>({
    url: '/api/masterdata/templates/save',
    params
  })
}

export function fetchDeleteTemplate(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/masterdata/templates/delete',
    params: { ids }
  })
}

export async function fetchDownloadTemplate(id: number) {
  return request.download({
    url: '/api/masterdata/templates/download',
    params: { id },
    fallbackFilename: `template-${id}.xlsx`
  })
}
