import request from '@/utils/http'
import type { WaimaoImportResult } from './import'

export interface SupplierOption {
  value: string | number
  label: string
}

export interface SupplierField {
  key: string
  label: string
  width?: number
  type?: 'text' | 'textarea' | 'select'
  required?: boolean
  options?: SupplierOption[]
}

export interface SupplierMeta {
  title: string
  searchFields: SupplierField[]
  columns: SupplierField[]
  formFields: SupplierField[]
  formDefaults: Record<string, string | number | undefined>
}

export interface SupplierItem {
  [key: string]: string | number | undefined
  id: number
  supplier_no?: string
  name: string
  type_code?: string
  type_name?: string
  contact_name?: string
  phone?: string
  address?: string
  bank_name?: string
  bank_account?: string
  taxpayer_no?: string
  product_info?: string
  updated_at_display?: string
}

export interface SupplierPayload {
  [key: string]: string | number | undefined
  id?: number
  name?: string
  type_code?: string
  contact_name?: string
  phone?: string
  address?: string
  bank_name?: string
  bank_account?: string
  taxpayer_no?: string
  folder_path?: string
  remark?: string
}

export type SupplierPage = Api.Common.PaginatedResponse<SupplierItem>

export interface SupplierSummaryItem {
  [key: string]: string | number | undefined
  id: number
  supplier_id?: number
  supplier_no?: string
  supplier_name?: string
  product_id?: number
  product_no?: string
  sku_no?: string
  supplier_sku?: string
  name_zh?: string
  name_en?: string
  category_name?: string
  unit_name?: string
  purchase_price?: string | number
  tax_rate?: string | number
  currency_code?: string
  min_order_qty?: string | number
  lead_time_days?: string | number
  is_default?: string | number
  is_default_text?: string
  rel_remark?: string
  updated_by_name?: string
  updated_at_display?: string
}

export type SupplierSummaryPage = Api.Common.PaginatedResponse<SupplierSummaryItem>

export interface SupplierFileResult {
  blob: Blob
  filename: string
}

export interface SupplierImportResult extends WaimaoImportResult {
  inserted: number
  updated: number
}

export interface SupplierSummaryRelationPayload {
  supplier_id: number
  product_id?: number
  product_no?: string
  sku_no?: string
  supplier_sku?: string
  purchase_price?: string | number
  tax_rate?: string | number
  currency_code?: string
  min_order_qty?: string | number
  lead_time_days?: string | number
  is_default?: number
  remark?: string
}

export interface SupplierFieldConfig {
  id: number
  field_key: string
  field_type: string
  field_label_zh: string
  field_label_en: string
  width: number
  enabled: number
  list_visible: number
  search_visible: number
  sort: number
  label_editable: number
}

export interface SupplierFieldConfigPayload {
  scene: string
  title: string
  note: string
  mode: string
  rows: SupplierFieldConfig[]
}

export function fetchSupplierMeta() {
  return request.get<SupplierMeta>({
    url: '/api/product/suppliers/meta'
  })
}

export function fetchSupplierList(params: Record<string, string | number>) {
  return request.get<SupplierPage>({
    url: '/api/product/suppliers',
    params
  })
}

export function fetchSupplierDetail(id: number) {
  return request.get<{ detail: SupplierPayload }>({
    url: '/api/product/suppliers/detail',
    params: { id }
  })
}

export function fetchSupplierFieldConfigs() {
  return request.get<SupplierFieldConfigPayload>({
    url: '/api/product/suppliers/field-configs'
  })
}

export function fetchSaveSupplierFieldConfig(params: SupplierFieldConfig) {
  return request.post<SupplierFieldConfigPayload>({
    url: '/api/product/suppliers/field-configs/save',
    params
  })
}

export function fetchMoveSupplierFieldConfig(id: number, direction: 'up' | 'down') {
  return request.post<SupplierFieldConfigPayload>({
    url: '/api/product/suppliers/field-configs/move',
    params: { id, direction }
  })
}

export function fetchSupplierSummary(params: Record<string, string | number>) {
  return request.get<SupplierSummaryPage>({
    url: '/api/product/suppliers/summary',
    params
  })
}

export function fetchSupplierSummaryImportTemplate() {
  return request.download({
    url: '/api/product/suppliers/summary/import-template',
    fallbackFilename: 'supplier_summary.csv'
  })
}

export function fetchSupplierImportTemplate() {
  return request.download({
    url: '/api/product/suppliers/import-template',
    fallbackFilename: 'supplier_import_template.csv'
  })
}

export function fetchImportSupplierSummary(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<SupplierImportResult>({
    url: '/api/product/suppliers/summary/import',
    data
  })
}

export function fetchPreviewImportSupplierSummary(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<SupplierImportResult>({
    url: '/api/product/suppliers/summary/import-preview',
    data
  })
}

export function fetchExportSupplierSummary(params: Record<string, string | number>) {
  return request.download({
    url: '/api/product/suppliers/summary/export',
    params,
    fallbackFilename: 'supplier_summary.csv'
  })
}

export function fetchImportSuppliers(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<{ inserted: number; updated: number; updated_by: number }>({
    url: '/api/product/suppliers/import',
    data
  })
}

export function fetchPreviewImportSuppliers(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<SupplierImportResult>({
    url: '/api/product/suppliers/import-preview',
    data
  })
}

export function fetchExportCurrentSuppliers(params: Record<string, string | number>) {
  return request.download({
    url: '/api/product/suppliers/export-current',
    params,
    fallbackFilename: 'suppliers.csv'
  })
}

export function fetchExportAllSuppliers(params: Record<string, string | number>) {
  return request.download({
    url: '/api/product/suppliers/export-all',
    params,
    fallbackFilename: 'suppliers.csv'
  })
}

export function fetchExportSelectedSuppliers(ids: string) {
  const body = new URLSearchParams()
  body.set('ids', ids)

  return request.download({
    url: '/api/product/suppliers/export-selected',
    method: 'POST',
    data: body,
    fallbackFilename: 'suppliers.csv'
  })
}

export function fetchBulkUpdateSupplierType(ids: string, typeCode: string) {
  return request.post<{ updated: number }>({
    url: '/api/product/suppliers/bulk-type',
    params: { ids, type_code: typeCode }
  })
}

export function fetchSaveSupplierSummaryRelation(params: SupplierSummaryRelationPayload) {
  return request.post<{ result: string }>({
    url: '/api/product/suppliers/summary/relation/save',
    params
  })
}

export function fetchDeleteSupplierSummaryRelation(id: number, supplierId: number) {
  return request.post<Record<string, never>>({
    url: '/api/product/suppliers/summary/relation/delete',
    params: { id, supplier_id: supplierId }
  })
}

export function fetchSaveSupplier(params: SupplierPayload) {
  return request.post<Record<string, never>>({
    url: '/api/product/suppliers/save',
    params
  })
}

export function fetchDeleteSupplier(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/product/suppliers/delete',
    params: { ids }
  })
}
