import request from '@/utils/http'

export interface ProductCatalogOption {
  value: string | number
  label: string
}

export interface ProductCatalogField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'date'
  required?: boolean
  options?: ProductCatalogOption[]
}

export interface ProductCatalogMeta {
  title: string
  channels: { id: number; name: string }[]
  categories: { value: number; label: string }[]
  brands: { value: number; label: string }[]
  searchFields: ProductCatalogField[]
  columns: ProductCatalogField[]
  formFields: ProductCatalogField[]
  formDefaults: Record<string, string | number | undefined>
}

export interface ProductCatalogItem {
  [key: string]: string | number | null | undefined
  id: number
  catalog_no?: string
  name: string
  status: 'ACTIVE' | 'EXPIRED' | 'REVOKED' | 'ACCESS_CHANGED'
  product_count?: number
  show_company_info?: number
  show_company_info_text?: string
  remark?: string
  updated_by_name?: string
  updated_at?: string
}

export interface ProductCatalogDetail {
  [key: string]: string | number | number[] | null | undefined
  id?: number
  name?: string
  show_company_info?: number
  remark?: string
  product_ids?: number[]
  unavailable_count: number
  template_id?: number
  template_name?: string
  customer_id?: number | null
  store_id?: number
}

export interface ProductCatalogPayload {
  [key: string]: string | number | undefined
  id?: number
  name?: string
  show_company_info?: string | number
  remark?: string
  product_ids?: string
}

export interface CatalogProductItem {
  [key: string]: string | number | undefined
  id: number
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  unit_name?: string
  spec_en?: string
  hs_code?: string
  attr1?: string
}

export interface ProductCatalogPreviewProduct {
  product_no?: string
  sku_no?: string
  name_zh?: string
  name_en?: string
  pic_url?: string
  model?: string
  spec_en?: string
  hs_code?: string
  category_name?: string
  dealer_standard_price: string | null
  quantity_tiers: Array<{ min_quantity: number; max_quantity: number | null; price: string }>
  currency_code?: string
  unit_name?: string
}

export interface ProductCatalogPreview {
  [key: string]:
    | string
    | number
    | Record<string, string>
    | { name: string; layout: 'CARD' | 'LIST' | 'ALBUM'; company: string; show_image: boolean }
    | null
    | ProductCatalogPreviewProduct[]
    | undefined
  id?: number
  catalog_no?: string
  name?: string
  show_company_info?: number
  show_price: number
  status?: ProductCatalogItem['status']
  page_title?: string
  company_profile?: Record<string, string>
  products?: ProductCatalogPreviewProduct[]
  template_snapshot?: {
    name: string
    layout: 'CARD' | 'LIST' | 'ALBUM'
    company: string
    show_image: boolean
  } | null
}

export interface ProductCatalogPdfResult {
  filename: string
  catalog_id: number
  catalog_name: string
  product_count: number
}

export type ProductCatalogPage = Api.Common.PaginatedResponse<ProductCatalogItem> & {
  status_counts: Record<'ALL' | ProductCatalogItem['status'], number>
}

export function fetchProductCatalogMeta() {
  return request.get<ProductCatalogMeta>({
    url: '/api/product/catalogs/meta'
  })
}

export function fetchProductCatalogList(params: Record<string, string | number>) {
  return request.get<ProductCatalogPage>({
    url: '/api/product/catalogs',
    params
  })
}

export function fetchProductCatalogDetail(id: number) {
  return request.get<{ detail: ProductCatalogDetail }>({
    url: '/api/product/catalogs/detail',
    params: { id }
  })
}

export function fetchProductCatalogProducts(params: Record<string, string | number>) {
  return request.get<Api.Common.PaginatedResponse<CatalogProductItem>>({
    url: '/api/product/catalogs/products',
    params
  })
}

/** 只搜索当前员工在所选渠道可维护的经销商。 */
export function fetchProductCatalogCustomers(storeId: number, keyword = '', id = 0) {
  return request.get<{ customers: { id: number; name_zh: string }[] }>({
    url: '/api/product/catalogs/customers',
    params: { store_id: storeId, keyword, id }
  })
}

export function fetchProductCatalogPreview(id: number) {
  return request.get<{ preview: ProductCatalogPreview }>({
    url: '/api/product/catalogs/preview',
    params: { id }
  })
}

/** 读取当前表单的预览，保存时由服务端重新校验。 */
export function fetchProductCatalogDraft(data: ProductCatalogPayload) {
  return request.post<{ preview: ProductCatalogPreview }>({
    url: '/api/product/catalogs/preview',
    data
  })
}

export function fetchSaveProductCatalogPdf(id: number) {
  return request.post<{ pdf: ProductCatalogPdfResult }>({
    url: '/api/product/catalogs/save-pdf',
    params: { id }
  })
}

export async function fetchDownloadProductCatalogPdf(id: number) {
  return request.download({
    url: '/api/product/catalogs/download-pdf',
    params: { id },
    fallbackFilename: `catalog-${id}.pdf`
  })
}

/** 下载带商品目录 PDF 的邮件草稿。 */
export function fetchDownloadProductCatalogMail(id: number, to: string) {
  return request.download({
    url: '/api/product/catalogs/download-mail',
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    data: { id, to },
    fallbackFilename: `catalog-${id}.eml`
  })
}

/** 下载商品目录及可见价格的工作表。 */
export function fetchDownloadProductCatalogExcel(id: number) {
  return request.download({
    url: '/api/product/catalogs/download-excel',
    params: { id },
    fallbackFilename: `catalog-${id}.xlsx`
  })
}

export function fetchSaveProductCatalog(params: ProductCatalogPayload) {
  return request.post<Record<string, never>>({
    url: '/api/product/catalogs/save',
    params
  })
}

export function fetchDeleteProductCatalog(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/product/catalogs/delete',
    params: { ids }
  })
}

/** 撤销目录并停止其外部导出。 */
export function fetchRevokeProductCatalog(id: number) {
  return request.post({ url: '/api/product/catalogs/revoke', data: { id } })
}

/** 生成普通目录的可撤销公开链接。 */
export function fetchShareProductCatalog(id: number) {
  return request.post<{ share: string }>({ url: '/api/product/catalogs/share', data: { id } })
}
