import request from '@/utils/http'
import type { WaimaoImportResult } from './import'

export interface QuotationOption {
  value: string | number
  label: string
}

export interface QuotationDictOption {
  item_value?: string | number
  item_label?: string
  label?: string
  value?: string | number
}

export interface QuotationField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number' | 'date' | 'customer'
  required?: boolean
  optionKey?: string
  options?: QuotationOption[]
}

export interface QuotationMeta {
  title: string
  searchFields: QuotationField[]
  columns: QuotationField[]
  formFields: QuotationField[]
}

export interface QuotationPageParams {
  page?: number
  limit?: number
  bianhao?: string
  custom_key?: string
  riqi?: string
  [key: string]: string | number | undefined
}

export interface QuotationItem {
  [key: string]: string | number | undefined
  id: number
  folder_path?: string
  quotation_no?: string
  customer_name?: string
  product_summary?: string
  trade_term_code?: string
  valid_until?: string
  currency_code?: string
  exchange_rate?: string | number
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  total_amount?: string | number
  final_amount?: string | number
  status_text?: string
  created_by?: string
  created_at?: string
}

export interface QuotationProductItem {
  [key: string]: string | number | undefined
  product_id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  unit_name?: string
  spec_en?: string
  inventory_qty?: string | number
  quantity?: string | number
  unit_price?: string | number
  amount?: string | number
  remark?: string
}

export interface QuotationDefaults {
  [key: string]: string | number | QuotationProductItem[] | undefined
  id?: number
  customer_id?: number
  customer_name?: string
  quote_date?: string
  valid_until?: string
  currency_code?: string
  exchange_rate?: string | number
  trade_term_code?: string
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  remark?: string
  folder_path?: string
  shuxing1?: string
  items?: QuotationProductItem[]
}

export interface QuotationDetailPayload {
  type: string
  title: string
  defaults: QuotationDefaults
  options: Record<string, QuotationDictOption[]>
}

export interface QuotationTemplateRow {
  [key: string]: string | number | undefined
  template_id: number
  type_label?: string
  template_name?: string
  export_name?: string
  created_by?: string
  action_label?: string
}

export interface QuotationTemplateSection {
  title: string
  headers: string[]
  rows: QuotationTemplateRow[]
}

export interface QuotationTemplatePayload {
  title: string
  summary_label?: string
  summary_value?: string
  sections: QuotationTemplateSection[]
}

export interface QuotationExportTask {
  [key: string]: string | number | null | string[] | Record<string, string> | undefined
  id: number
  dataset?: string
  status?: string
  selected_ids?: string[]
  filter_params?: Record<string, string>
  file_path?: string
  file_name?: string
  row_count?: number
  error_message?: string
  created_at?: string
  finished_at?: string
}

export type QuotationImportMode = 'new_product' | 'product_no' | 'sku_no'

export interface QuotationImportResult extends WaimaoImportResult {
  created_quotations: number
  created_products: number
  would_create_products?: number
  created_items: number
  quotation_ids: number[]
  quotation_nos: string[]
  preview_documents?: QuotationImportPreviewDocument[]
}

export interface QuotationImportPreviewDocument {
  index: number
  customer_id: number
  quote_date: string
  valid_until: string
  currency_code?: string
  items_count: number
  created_products: number
}

export interface QuotationImportImage {
  name: string
  path: string
  preview_url: string
}

export interface QuotationImportImageResult {
  uploaded: QuotationImportImage[]
  image_map: Record<string, string>
}

export interface QuotationPrintItem {
  [key: string]: string | number | undefined
  product_no?: string
  sku_no?: string
  name_en?: string
  unit_code?: string
  spec_en?: string
  unit_price?: string | number
  quantity?: string | number
  amount?: string | number
  remark?: string
}

export interface QuotationPrintRow {
  [key: string]: string | number | QuotationPrintItem[] | undefined
  id: number
  quotation_no?: string
  customer_name?: string
  trade_term_code?: string
  valid_until?: string
  currency_code?: string
  exchange_rate?: string | number
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  total_amount?: string | number
  final_amount?: string | number
  remark?: string
  items?: QuotationPrintItem[]
}

export interface QuotationPayload {
  [key: string]: string | number | QuotationProductItem[] | undefined
  id?: number
  customer_id?: number
  quote_date?: string
  valid_until?: string
  currency_code?: string
  exchange_rate?: string | number
  trade_term_code?: string
  receipt_method_code?: string
  loading_port_code?: string
  destination_port_code?: string
  other_fee_amount?: string | number
  discount_amount?: string | number
  remark?: string
  folder_path?: string
  shuxing1?: string
  items?: QuotationProductItem[]
}

export type QuotationPage = Api.Common.PaginatedResponse<QuotationItem>
export type QuotationProductPage = Api.Common.PaginatedResponse<QuotationProductItem>

export function fetchQuotationMeta() {
  return request.get<QuotationMeta>({
    url: '/api/quotations/meta'
  })
}

export function fetchQuotationList(params: QuotationPageParams) {
  return request.get<QuotationPage>({
    url: '/api/quotations',
    params
  })
}

export function fetchQuotationDetail(id = 0, customerId = 0) {
  return request.get<{ payload: QuotationDetailPayload }>({
    url: '/api/quotations/detail',
    params: { id, customer_id: customerId }
  })
}

export function fetchQuotationCustomers(keyword: string) {
  return request.get<{ items: QuotationOption[] }>({
    url: '/api/quotations/customers',
    params: { keyword }
  })
}

export function fetchQuotationProducts(params: Record<string, string | number>) {
  return request.get<QuotationProductPage>({
    url: '/api/quotations/products',
    params
  })
}

export function fetchSaveQuotation(params: QuotationPayload) {
  return request.post<{ id: number; quotation_no: string }>({
    url: '/api/quotations/save',
    params
  })
}

export function fetchDeleteQuotation(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/quotations/delete',
    params: { ids }
  })
}

export function fetchCloneQuotation(id: number) {
  return request.post<{ quotation: QuotationItem }>({
    url: '/api/quotations/clone',
    params: { id }
  })
}

export function fetchQuotationBatchPrint(ids: number[]) {
  return request.get<{ rows: QuotationPrintRow[] }>({
    url: '/api/quotations/batch-print',
    params: { ids: ids.join(',') }
  })
}

export function fetchDownloadQuotationImportTemplate(mode: QuotationImportMode) {
  return request.download({
    url: '/api/quotations/import-template',
    params: { mode },
    fallbackFilename: `quotation-import-${mode}.xls`
  })
}

export function fetchUploadQuotationImportImages(files: File[]) {
  const data = new FormData()
  files.forEach((file) => data.append('images[]', file))

  return request.post<QuotationImportImageResult>({
    url: '/api/quotations/import-images',
    data
  })
}

export function fetchImportQuotations(
  file: File,
  mode: QuotationImportMode,
  imageMap: Record<string, string>
) {
  const data = new FormData()
  data.append('file', file)
  data.append('mode', mode)
  data.append('image_map_json', JSON.stringify(imageMap))

  return request.post<QuotationImportResult>({
    url: '/api/quotations/import',
    data
  })
}

export function fetchPreviewImportQuotations(
  file: File,
  mode: QuotationImportMode,
  imageMap: Record<string, string>
) {
  const data = new FormData()
  data.append('file', file)
  data.append('mode', mode)
  data.append('image_map_json', JSON.stringify(imageMap))

  return request.post<QuotationImportResult>({
    url: '/api/quotations/import-preview',
    data
  })
}

export function fetchQuotationTemplates(id: number) {
  return request.get<QuotationTemplatePayload>({
    url: '/api/quotations/templates',
    params: { id }
  })
}

export async function fetchDownloadQuotationTemplate(id: number, templateId: number) {
  return request.download({
    url: '/api/quotations/templates/download',
    params: { id, template_id: templateId },
    fallbackFilename: `quotation-${id}-${templateId}.xls`
  })
}

export function fetchCreateQuotationExportRange(
  params: QuotationPageParams & { num1: number; num2: number }
) {
  return request.post<QuotationExportTask>({
    url: '/api/quotations/export-range',
    params
  })
}

export function fetchQuotationExportTasks(params: {
  page?: number
  limit?: number
  status?: string
}) {
  return request.get<Api.Common.PaginatedResponse<QuotationExportTask>>({
    url: '/api/quotations/export-tasks',
    params
  })
}

export function retryQuotationExportTask(taskId: number) {
  return request.post<QuotationExportTask>({
    url: '/api/quotations/export-tasks/retry',
    params: { task_id: taskId }
  })
}

export function downloadQuotationExportTask(taskId: number) {
  return request.download({
    url: '/api/quotations/export-tasks/download',
    params: { task_id: taskId },
    fallbackFilename: `quotation-${taskId}.csv`
  })
}
