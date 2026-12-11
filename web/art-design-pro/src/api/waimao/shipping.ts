import request from '@/utils/http'

export interface ShippingField {
  key: string
  label: string
  type?: 'text' | 'select' | 'date'
  options?: ShippingOption[]
}

export interface ShippingOption {
  value: string | number
  label: string
}

export interface ShippingPendingMeta {
  title: string
  searchFields: ShippingField[]
  columns: ShippingField[]
}

export interface ShippingPendingPageParams {
  page?: number
  limit?: number
  bianhao?: string
  djdate?: string
  custom_key?: string
  other_key?: string
  shipping_status?: string
  [key: string]: string | number | undefined
}

export interface ShippingPendingItem {
  [key: string]: string | number | null | undefined
  id: number
  sales_no?: string
  shipping_status_text?: string
  product_total_qty?: string | number
  shipped_total_qty?: string | number
  pending_total_qty?: string | number
  customer_name?: string
  sales_status_text?: string
  order_date?: string
  delivery_date?: string
  loading_port_code?: string
  destination_port_code?: string
  maitou?: string
  created_by_name?: string
}

export interface CreateShippingOrderResult {
  order?: {
    id?: number
    shipping_no?: string
  }
  item_count?: number
}

export type ShippingPendingPage = Api.Common.PaginatedResponse<ShippingPendingItem>

export interface ShippingOrderMeta {
  title: string
  searchFields: ShippingField[]
  statusTabs: ShippingOption[]
  statusOptions: ShippingOption[]
  columns: ShippingField[]
}

export interface ShippingOrderPageParams {
  page?: number
  limit?: number
  keyword?: string
  consignment_date?: string
  bill_key?: string
  ship_key?: string
  provider_key?: string
  consignee_key?: string
  remark_key?: string
  status_view?: string
  [key: string]: string | number | undefined
}

export interface ShippingOrderItem {
  [key: string]: string | number | null | undefined
  id: number
  sales_no?: string
  shipping_no?: string
  product_summary?: string
  status?: string
  status_text?: string
  service_provider?: string
  service_provider_name?: string
  export_company?: string
  consignee_company?: string
  ship_name?: string
  voyage_no?: string
  container_no?: string
  seal_no?: string
  customs_declaration_no?: string
  bill_of_lading_no?: string
  consignment_date?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export type ShippingOrderPage = Api.Common.PaginatedResponse<ShippingOrderItem>

export interface ShippingOrderExportTask {
  id: number
  dataset?: string
  status?: string
  row_count?: number
  file_name?: string
  error_message?: string
  created_at?: string
  finished_at?: string
}

export interface ShippingOrderProductItem {
  [key: string]: string | number | undefined
  sales_order_item_id: number
  product_id?: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  spec_zh?: string
  unit_code?: string
  package_unit?: string
  order_qty?: string | number
  shipped_qty?: string | number
  other_shipped_qty?: string | number
  pending_qty?: string | number
  quantity?: string | number
  case_qty?: string | number
  total_net_weight?: string | number
  total_gross_weight?: string | number
  total_volume_m3?: string | number
}

export interface ShippingOrderDefaults {
  [key: string]: string | number | ShippingOrderProductItem[] | undefined
  id?: number
  sales_order_id?: number
  sales_no?: string
  customer_name?: string
  sales_order_date?: string
  delivery_date?: string
  shipping_no?: string
  service_provider_id?: number
  service_provider_no?: string
  service_provider_name?: string
  export_company?: string
  export_company_contact?: string
  export_company_phone?: string
  export_company_email?: string
  export_company_address?: string
  consignee_company?: string
  consignee_contact?: string
  consignee_phone?: string
  consignee_email?: string
  consignee_address?: string
  order_date?: string
  ship_name?: string
  voyage_no?: string
  container_no?: string
  seal_no?: string
  customs_declaration_no?: string
  bill_of_lading_no?: string
  logistics_no?: string
  inspection_date?: string
  consignment_date?: string
  etd?: string
  eta?: string
  container_loaded_at?: string
  actual_departure_date?: string
  loading_port_code?: string
  destination_port_code?: string
  transport_mode_code?: string
  status?: string
  remark?: string
  items?: ShippingOrderProductItem[]
}

export interface ShippingOrderFormPayload {
  title: string
  mode: 'create' | 'edit'
  submit_label: string
  status_options: ShippingOption[]
  transport_modes: ShippingOption[]
  loading_ports: ShippingOption[]
  destination_ports: ShippingOption[]
  defaults: ShippingOrderDefaults
}

export interface ShippingServiceProviderItem {
  id: number
  provider_no?: string
  name?: string
  contact_name?: string
  phone?: string
  email?: string
  address?: string
}

export interface ShippingOrderPayload {
  [key: string]: string | number | ShippingOrderProductItem[] | undefined
  id?: number
  sales_order_id?: number
  service_provider_id?: number
  export_company?: string
  export_company_contact?: string
  export_company_phone?: string
  export_company_email?: string
  export_company_address?: string
  consignee_company?: string
  consignee_contact?: string
  consignee_phone?: string
  consignee_email?: string
  consignee_address?: string
  order_date?: string
  ship_name?: string
  voyage_no?: string
  container_no?: string
  seal_no?: string
  customs_declaration_no?: string
  bill_of_lading_no?: string
  logistics_no?: string
  inspection_date?: string
  consignment_date?: string
  etd?: string
  eta?: string
  container_loaded_at?: string
  actual_departure_date?: string
  loading_port_code?: string
  destination_port_code?: string
  transport_mode_code?: string
  status?: string
  remark?: string
  items?: ShippingOrderProductItem[]
}

export type ShippingServiceProviderPage = Api.Common.PaginatedResponse<ShippingServiceProviderItem>

export interface ShippingTemplateRow {
  [key: string]: string | number | undefined
  template_id: number
  type_label?: string
  template_name?: string
  export_name?: string
  created_by?: string
  action_label?: string
  action_mode?: string
  update_id?: number
}

export interface ShippingTemplateSection {
  title: string
  headers: string[]
  rows: ShippingTemplateRow[]
}

export interface ShippingTemplatePayload {
  title: string
  show_summary?: boolean
  sections: ShippingTemplateSection[]
}

export interface ShippingTemplatesResult {
  mode: 'single' | 'merge'
  id?: number
  ids?: number[]
  payload: ShippingTemplatePayload
}

export interface ShippingBoardItem {
  [key: string]: string | number | undefined
  sales_order_id: number
  sales_no?: string
  customer_name?: string
  product_no?: string
  sku_no?: string
  order_qty?: string | number
  shipped_qty?: string | number
  pending_qty?: string | number
  item_status_text?: string
  order_date?: string
  delivery_date?: string
  created_by_name?: string
  name_zh?: string
  name_en?: string
  package_unit?: string
  box_count?: string | number
  total_net_weight?: string | number
  total_gross_weight?: string | number
  total_volume_m3?: string | number
}

export interface ShippingBoardSummary {
  result_count: number
  sales_order_count: number
  product_total_qty: string | number
  shipped_total_qty: string | number
  pending_total_qty: string | number
}

export interface ShippingBoardPaging {
  requested_page: number
  page: number
  limit: number
  total_pages: number
  page_order_qty: string | number
  page_shipped_qty: string | number
  page_pending_qty: string | number
}

export interface ShippingBoardPayload {
  items: ShippingBoardItem[]
  summary: ShippingBoardSummary
  paging: ShippingBoardPaging
}

export interface ShippingBoardParams extends ShippingPendingPageParams {
  p_bianhao?: string
  create_user?: string
}

export function fetchShippingPendingMeta() {
  return request.get<ShippingPendingMeta>({
    url: '/api/shipping/pending/meta'
  })
}

export function fetchShippingPendingList(params: ShippingPendingPageParams) {
  return request.get<ShippingPendingPage>({
    url: '/api/shipping/pending',
    params
  })
}

export function fetchShippingOrderMeta() {
  return request.get<ShippingOrderMeta>({
    url: '/api/shipping/orders/meta'
  })
}

export function fetchShippingOrderList(params: ShippingOrderPageParams) {
  return request.get<ShippingOrderPage>({
    url: '/api/shipping/orders',
    params
  })
}

export function fetchShippingOrderDetail(id = 0, salesOrderId = 0) {
  return request.get<{ payload: ShippingOrderFormPayload }>({
    url: '/api/shipping/orders/detail',
    params: { id, sales_order_id: salesOrderId }
  })
}

export function fetchShippingServiceProviders(params: {
  keyword?: string
  page?: number
  limit?: number
}) {
  return request.get<ShippingServiceProviderPage>({
    url: '/api/shipping/orders/service-providers',
    params
  })
}

export function fetchSaveShippingOrder(params: ShippingOrderPayload) {
  return request.post<{ id: number; shipping_no: string }>({
    url: '/api/shipping/orders/save',
    params
  })
}

export function fetchDeleteShippingOrder(ids: string) {
  return request.post<{ deleted: number }>({
    url: '/api/shipping/orders/delete',
    params: { ids }
  })
}

export function fetchUpdateShippingOrderStatus(id: number, status: string) {
  return request.post<Record<string, never>>({
    url: '/api/shipping/orders/status',
    params: { id, status }
  })
}

export function fetchShippingOrderTemplates(params: { id?: number; ids?: string; mode?: string }) {
  return request.get<ShippingTemplatesResult>({
    url: '/api/shipping/orders/templates',
    params
  })
}

export function fetchDownloadShippingOrderTemplate(id: number, templateId: number) {
  return request.download({
    url: '/api/shipping/orders/templates/download',
    params: { id, template_id: templateId },
    fallbackFilename: `shipping-order-${id}-${templateId}.xls`
  })
}

export function fetchDownloadShippingOrderMergeTemplate(ids: number[], templateId: number) {
  return request.download({
    url: '/api/shipping/orders/templates/merge/download',
    params: { ids: ids.join(','), template_id: templateId },
    fallbackFilename: `shipping-orders-${templateId}.xls`
  })
}

export function fetchCreateShippingOrderExportRange(
  params: ShippingOrderPageParams & { num1: number; num2: number }
) {
  return request.post<ShippingOrderExportTask>({
    url: '/api/shipping/orders/export-range',
    params
  })
}

export function fetchShippingOrderExportTasks(params: {
  page?: number
  limit?: number
  status?: string
}) {
  return request.get<Api.Common.PaginatedResponse<ShippingOrderExportTask>>({
    url: '/api/shipping/orders/export-tasks',
    params
  })
}

export function retryShippingOrderExportTask(taskId: number) {
  return request.post<ShippingOrderExportTask>({
    url: '/api/shipping/orders/export-tasks/retry',
    params: { task_id: taskId }
  })
}

export function downloadShippingOrderExportTask(taskId: number) {
  return request.download({
    url: '/api/shipping/orders/export-tasks/download',
    params: { task_id: taskId },
    fallbackFilename: `shipping-order-${taskId}.csv`
  })
}

export function fetchShippingOrderBoard(params: ShippingBoardParams) {
  return request.get<ShippingBoardPayload>({
    url: '/api/shipping/orders/board',
    params
  })
}
