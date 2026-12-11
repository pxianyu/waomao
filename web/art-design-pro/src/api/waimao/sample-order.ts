import request from '@/utils/http'

export interface SampleOrderOption {
  value: string | number
  label: string
}

export interface SampleOrderDictOption {
  item_value?: string | number
  item_label?: string
  label?: string
  value?: string | number
}

export interface SampleOrderField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number' | 'date' | 'customer' | 'service_provider'
  required?: boolean
  optionKey?: string
  options?: SampleOrderOption[]
}

export interface SampleOrderMeta {
  title: string
  statusViews: SampleOrderOption[]
  searchFields: SampleOrderField[]
  columns: SampleOrderField[]
  formFields: SampleOrderField[]
}

export interface SampleOrderPageParams {
  page?: number
  limit?: number
  sample_no?: string
  sample_date?: string
  customer_keyword?: string
  logistics_no?: string
  receiver_info?: string
  remark_keyword?: string
  status_view?: string
  [key: string]: string | number | undefined
}

export interface SampleOrderItem {
  [key: string]: string | number | undefined
  id: number
  sample_no?: string
  customer_name?: string
  sample_summary?: string
  sample_date?: string
  service_company?: string
  logistics_no?: string
  receiver_name?: string
  country_name?: string
  receiver_phone?: string
  zip_code?: string
  receiver_address?: string
  customer_fee?: string | number
  exchange_rate?: string | number
  rmb_amount?: string | number
  sample_fee_amount?: string | number
  self_shipping_fee?: string | number
  remark?: string
  status_text?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface SampleOrderProductItem {
  [key: string]: string | number | undefined
  id?: number
  product_id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  unit_name?: string
  unit_code?: string
  spec_en?: string
  package_unit?: string
  inner_qty?: string | number
  volume_m3?: string | number
  gross_weight?: string | number
  net_weight?: string | number
  box_count?: string | number
  total_net_weight?: string | number
  total_gross_weight?: string | number
  total_volume_m3?: string | number
  inventory_qty?: string | number
  quantity?: string | number
  remark?: string
}

export interface SampleOrderDefaults {
  [key: string]: string | number | SampleOrderProductItem[] | undefined
  id?: number
  customer_id?: number
  quotation_id?: number
  customer_name?: string
  service_provider_id?: number
  service_provider_name?: string
  status?: string
  sample_date?: string
  logistics_no?: string
  receiver_name?: string
  receiver_country?: string
  receiver_phone?: string
  receiver_zip_code?: string
  receiver_address?: string
  customer_fee?: string | number
  exchange_rate?: string | number
  rmb_amount?: string | number
  sample_fee_amount?: string | number
  self_shipping_fee?: string | number
  remark?: string
  shuxing1?: string
  items?: SampleOrderProductItem[]
}

export interface SampleOrderDetailPayload {
  type: string
  title: string
  defaults: SampleOrderDefaults
  options: Record<string, SampleOrderDictOption[]>
}

export interface SampleOrderTemplateRow {
  [key: string]: string | number | undefined
  template_id: number
  type_label?: string
  template_name?: string
  export_name?: string
  created_by?: string
  action_label?: string
}

export interface SampleOrderTemplateSection {
  title: string
  headers: string[]
  rows: SampleOrderTemplateRow[]
}

export interface SampleOrderTemplatePayload {
  title: string
  show_summary: boolean
  sections: SampleOrderTemplateSection[]
}

export interface SampleOrderPayload {
  [key: string]: string | number | SampleOrderProductItem[] | undefined
  id?: number
  customer_id?: number
  quotation_id?: number
  service_provider_id?: number
  service_provider_name?: string
  status?: string
  sample_date?: string
  logistics_no?: string
  receiver_name?: string
  receiver_country?: string
  receiver_phone?: string
  receiver_zip_code?: string
  receiver_address?: string
  customer_fee?: string | number
  exchange_rate?: string | number
  rmb_amount?: string | number
  sample_fee_amount?: string | number
  self_shipping_fee?: string | number
  remark?: string
  shuxing1?: string
  items?: SampleOrderProductItem[]
}

export type SampleOrderPage = Api.Common.PaginatedResponse<SampleOrderItem>
export type SampleOrderProductPage = Api.Common.PaginatedResponse<SampleOrderProductItem>

export function fetchSampleOrderMeta() {
  return request.get<SampleOrderMeta>({
    url: '/api/sample-orders/meta'
  })
}

export function fetchSampleOrderList(params: SampleOrderPageParams) {
  return request.get<SampleOrderPage>({
    url: '/api/sample-orders',
    params
  })
}

export function fetchSampleOrderDetail(id = 0, customerId = 0) {
  return request.get<{ payload: SampleOrderDetailPayload }>({
    url: '/api/sample-orders/detail',
    params: { id, customer_id: customerId }
  })
}

export function fetchSampleOrderCustomers(keyword: string) {
  return request.get<{ items: SampleOrderOption[] }>({
    url: '/api/sample-orders/customers',
    params: { keyword }
  })
}

export function fetchSampleOrderServiceProviders(keyword: string) {
  return request.get<{ items: SampleOrderOption[] }>({
    url: '/api/sample-orders/service-providers',
    params: { keyword }
  })
}

export function fetchSampleOrderProducts(params: Record<string, string | number>) {
  return request.get<SampleOrderProductPage>({
    url: '/api/sample-orders/products',
    params
  })
}

export function fetchSaveSampleOrder(params: SampleOrderPayload) {
  return request.post<{ id: number; sample_no: string }>({
    url: '/api/sample-orders/save',
    params
  })
}

export function fetchDeleteSampleOrder(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/sample-orders/delete',
    params: { ids }
  })
}

export function fetchSampleOrderTemplates(id: number) {
  return request.get<SampleOrderTemplatePayload>({
    url: '/api/sample-orders/templates',
    params: { id }
  })
}

export async function fetchDownloadSampleOrderTemplate(id: number, templateId: number) {
  return request.download({
    url: '/api/sample-orders/templates/download',
    params: { id, template_id: templateId },
    fallbackFilename: `sample-order-${id}-${templateId}.xls`
  })
}
