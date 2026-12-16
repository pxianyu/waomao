import request from '@/utils/http'

export interface CustomerOption {
  value: string | number
  label: string
}

export interface CustomerField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number'
  required?: boolean
  options?: CustomerOption[]
  width?: number
}

export interface CustomerFieldConfig {
  id: number
  field_key: string
  field_type: string
  field_label_zh: string
  width: number
  enabled: number
  list_visible: number
  search_visible: number
  sort: number
}

export interface CustomerFieldConfigPayload {
  title: string
  note: string
  rows: CustomerFieldConfig[]
}

export interface CustomerMeta {
  title: string
  dealerActivity: { orders: boolean; balances: boolean }
  searchFields: CustomerField[]
  columns: CustomerField[]
  formFields: CustomerField[]
  formDefaults: Record<string, string | number | undefined>
  followMethodOptions: CustomerOption[]
  progressOptions: CustomerOption[]
}

export interface CustomerPageParams {
  page?: number
  limit?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
  public_pool?: string
  keyword?: string
  dealer_view?: string
  dealer_focus?: string
  follow_status_code?: string
  owner_user_id?: string
  type_id?: string
  name?: string
  email?: string
  tel?: string
  country?: string
  owner_name?: string
  customer_no?: string
  contact?: string
  phone?: string
  address?: string
  source_code?: string
  country_code?: string
  whatsapp?: string
  remark?: string
  created_start?: string
  created_end?: string
  newgenzongtime?: string
}

/** 下载与经销商列表筛选一致的工作簿。 */
export function downloadDealerCustomers(filters: CustomerPageParams) {
  return request.download({
    url: '/api/customers/export-all',
    method: 'POST',
    params: { ...filters, dealer_view: '1' },
    fallbackFilename: '经销商列表.xlsx'
  })
}

export interface CustomerItem {
  [key: string]: string | number | undefined
  id: number
  customer_no?: string
  follow_status_name?: string
  name_zh: string
  country_name?: string
  email?: string
  latest_follow_at?: string
  latest_follow_content?: string
  follow_alert_text?: string
  contact_name?: string
  source_name?: string
  category_name?: string
  dealer_price_level_name?: string
  dealer_last_order_date?: string
  dealer_month_amount?: string
  dealer_unpaid_amount?: string
  phone?: string
  whatsapp?: string
  owner_name?: string
  folder_path?: string
  website?: string
  current_time?: string
  remark?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface CustomerDetail {
  [key: string]: string | number | undefined
  id?: number
  customer_no?: string
  category_id?: number
  name_zh?: string
  name_en?: string
  contact_name?: string
  country_code?: string
  source_code?: string
  follow_status_code?: string
  phone?: string
  mobile?: string
  whatsapp?: string
  email?: string
  website?: string
  folder_path?: string
  address?: string
  remark?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface CustomerPayload extends CustomerDetail {
  id?: number
}

export interface CustomerDuplicateParams {
  name?: string
  contact?: string
  email?: string
  phone?: string
  whatsapp?: string
  fuzzy?: string
}

export interface CustomerDuplicateResult {
  items: CustomerItem[]
  duplicated: boolean
  message: string
}

export interface CustomerFollowLog {
  id: number
  follow_method_code?: string
  follow_method_name?: string
  follow_at?: string
  content?: string
  created_by_name?: string
  created_at?: string
}

export interface CustomerContactSummary {
  id: number
  customer_no?: string
  name_zh?: string
  contact_name?: string
  phone?: string
  email?: string
}

export interface CustomerContactItem {
  id: number
  name?: string
  position?: string
  email?: string
  phone?: string
  remark?: string
  created_by_name?: string
  created_at?: string
  updated_by_name?: string
  updated_at?: string
}

export interface CustomerContactPayload {
  id?: number
  customer_id: number
  name?: string
  position?: string
  email?: string
  phone?: string
  remark?: string
}

export interface CustomerTypeItem {
  [key: string]: string | number | undefined
  id: number
  parent_id?: number
  parent_name?: string
  name: string
  sort?: number
  updated_at?: string
}

export interface CustomerTypePayload {
  id?: number
  parent_id?: number
  name?: string
  sort?: number
}

export interface CustomerImportResult {
  inserted: number
  updated: number
}

export interface CustomerExportResult {
  file_name: string
  download_url: string
}

export interface CustomerQuotationSummary {
  id: number
  quotation_no: string
  trade_term_code?: string
  final_amount?: string
  updated_by_name?: string
  created_at?: string
}

export interface CustomerSalesOrderSummary {
  id: number
  sales_no: string
  sales_status_text?: string
  trade_term_code?: string
  final_amount?: string
  payment_status_text?: string
  updated_by_name?: string
  created_at?: string
}

export interface CustomerOverview {
  detail: CustomerDetail
  owner_transfers: {
    id: number
    previous_owner: string
    owner: string
    operator: string
    reason: string
    created_at: string
  }[]
  follows: CustomerFollowLog[]
  contacts: CustomerContactItem[]
  quotations: CustomerQuotationSummary[]
  sales_orders: CustomerSalesOrderSummary[]
}

export type CustomerPage = Api.Common.PaginatedResponse<CustomerItem>
export type CustomerTypePage = Api.Common.PaginatedResponse<CustomerTypeItem>

export function fetchCustomerMeta() {
  return request.get<CustomerMeta>({
    url: '/api/customers/meta'
  })
}

export function fetchCustomerList(params: CustomerPageParams) {
  return request.get<CustomerPage>({
    url: '/api/customers',
    params
  })
}

export function fetchCustomerDetail(id: number) {
  return request.get<{ detail: CustomerDetail }>({
    url: '/api/customers/detail',
    params: { id }
  })
}

export function fetchCustomerOverview(id: number) {
  return request.get<CustomerOverview>({
    url: '/api/customers/overview',
    params: { id }
  })
}

export function fetchCustomerFollowLogs(id: number) {
  return request.get<{ items: CustomerFollowLog[] }>({
    url: '/api/customers/follow-logs',
    params: { id }
  })
}

export function fetchCustomerContacts(customerId: number) {
  return request.get<{ customer: CustomerContactSummary; items: CustomerContactItem[] }>({
    url: '/api/customers/contacts',
    params: { customer_id: customerId }
  })
}

export function fetchCustomerContactDetail(customerId: number, id: number) {
  return request.get<{ detail: CustomerContactItem }>({
    url: '/api/customers/contacts/detail',
    params: { customer_id: customerId, id }
  })
}

export function fetchCustomerTypeMeta() {
  return request.get<Pick<CustomerMeta, 'title' | 'searchFields' | 'columns' | 'formFields'>>({
    url: '/api/customers/types/meta'
  })
}

export function fetchCustomerFieldConfigs() {
  return request.get<CustomerFieldConfigPayload>({
    url: '/api/customers/field-configs'
  })
}

export function fetchSaveCustomerFieldConfig(id: number, field: string, value: number) {
  return request.post<CustomerFieldConfigPayload>({
    url: '/api/customers/field-configs/save',
    params: { id, field, value }
  })
}

export function fetchMoveCustomerFieldConfig(id: number, direction: 'up' | 'down') {
  return request.post<CustomerFieldConfigPayload>({
    url: '/api/customers/field-configs/move',
    params: { id, direction }
  })
}

export function fetchCustomerTypes(params: Record<string, string | number>) {
  return request.get<CustomerTypePage>({
    url: '/api/customers/types',
    params
  })
}

export function fetchSaveCustomer(params: CustomerPayload) {
  return request.post<Record<string, never>>({
    url: '/api/customers/save',
    params
  })
}

export function fetchDeleteCustomer(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/customers/delete',
    params: { ids }
  })
}

export function fetchSaveCustomerContact(params: CustomerContactPayload) {
  return request.post<Record<string, never>>({
    url: '/api/customers/contacts/save',
    params
  })
}

export function fetchDeleteCustomerContacts(customerId: number, ids: string) {
  return request.post<{ deleted_count: number }>({
    url: '/api/customers/contacts/delete',
    params: { customer_id: customerId, ids }
  })
}

export function fetchSaveCustomerType(params: CustomerTypePayload) {
  return request.post<Record<string, never>>({
    url: '/api/customers/types/save',
    params
  })
}

export function fetchDeleteCustomerTypes(ids: string) {
  return request.post<{ deleted: boolean }>({
    url: '/api/customers/types/delete',
    params: { ids }
  })
}

export function fetchImportCustomers(file: File, mode: 'upsert' | 'update_only') {
  const data = new FormData()
  data.append('file', file)
  data.append('mode', mode)

  return request.post<CustomerImportResult>({
    url: '/api/customers/import',
    data
  })
}

export function fetchCustomerImportTemplate(mode: 'upsert' | 'update_only') {
  return request.download({
    url: '/api/customers/import-template',
    params: { mode },
    fallbackFilename:
      mode === 'update_only' ? 'customer-update-template.xls' : 'customer-template.xls'
  })
}

export function fetchExportCurrentCustomers(params: CustomerPageParams) {
  return request.post<CustomerExportResult>({
    url: '/api/customers/export-current',
    params
  })
}

export function fetchExportSelectedCustomers(ids: string) {
  return request.post<CustomerExportResult>({
    url: '/api/customers/export-selected',
    params: { ids }
  })
}

export function fetchExportAllCustomers(params: CustomerPageParams) {
  return request.post<CustomerExportResult>({
    url: '/api/customers/export-all',
    params
  })
}

export function fetchClaimCustomers(ids: string) {
  return request.post<{ claimed_count: number }>({
    url: '/api/customers/claim',
    params: { ids }
  })
}

export function fetchCustomerDuplicateCheck(params: CustomerDuplicateParams) {
  return request.get<CustomerDuplicateResult>({
    url: '/api/customers/duplicate-check',
    params
  })
}

export function fetchSaveCustomerFollow(params: {
  customer_id: number
  follow_method_code: string
  follow_at: string
  content: string
}) {
  return request.post<Record<string, never>>({
    url: '/api/customers/follow/save',
    params
  })
}

export function fetchSaveCustomerReminder(params: {
  customer_id: number
  remind_at: string
  content: string
}) {
  return request.post<Record<string, never>>({
    url: '/api/customers/reminder/save',
    params
  })
}

export function fetchBatchUpdateCustomerProgress(ids: string, follow_status_code: string) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/progress',
    params: { ids, follow_status_code }
  })
}

export function fetchBatchAddCustomerFollow(
  ids: string,
  params: { follow_method_code: string; follow_at: string; content: string }
) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/follow',
    params: { ids, ...params }
  })
}

export function fetchBatchUpdateCustomerType(ids: string, category_id: string) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/type',
    params: { ids, category_id }
  })
}

export function fetchBatchUpdateCustomerSource(ids: string, source_code: string) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/source',
    params: { ids, source_code }
  })
}

export function fetchBatchUpdateCustomerOwner(
  ids: string,
  owner_user_id: string,
  reason: string,
  previous_owner_id: number,
  follow_orders: boolean
) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/owner',
    params: { ids, owner_user_id, reason, previous_owner_id, follow_orders }
  })
}

export function fetchBatchUpdateCustomerContent(
  ids: string,
  field: 'name_zh' | 'remark' | 'whatsapp',
  mode: 'prepend' | 'append' | 'replace',
  content: string
) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/content',
    params: { ids, field, mode, content }
  })
}

export function fetchMoveCustomersToPublicPool(ids: string) {
  return request.post<{ updated_count: number }>({
    url: '/api/customers/batch/public-pool',
    params: { ids }
  })
}
