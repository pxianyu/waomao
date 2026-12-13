import request from '@/utils/http'
import type { WaimaoImportResult } from './import'

export interface ProductOption {
  value: string | number
  label: string
}

export interface ProductField {
  key: string
  label: string
  type?: 'text' | 'textarea' | 'select' | 'number' | 'image' | 'richtext'
  required?: boolean
  options?: ProductOption[]
  width?: number
}

export interface ProductMeta {
  title: string
  searchFields: ProductField[]
  columns: ProductField[]
  formFields: ProductField[]
  attributes: ProductAttributeField[]
  formDefaults: Record<string, string | number | undefined>
  dealerPricing: {
    types: Array<{ id: number; name: string }>
    levels: Array<{ id: number; name: string; store_id: number }>
    stores: Array<{ id: number; name: string; mode: 'SHARED' | 'INDEPENDENT' }>
  }
  productSummary: {
    spu_count: number
    sku_count: number
    on_sale_count: number
    tier_price_count: number
  }
}

export interface ProductAttributeField {
  id: number
  name: string
  type: 'text' | 'number' | 'enum'
  options: string[]
  category_id: number
  required: boolean
}

export interface ProductAttribute extends ProductAttributeField {
  code: string
  dealer_visible: boolean
  enabled: boolean
  sort: number
}

export function fetchProductAttributes() {
  return request.get<{ items: ProductAttribute[]; categories: ProductOption[] }>({
    url: '/api/products/attributes'
  })
}

export function saveProductAttribute(params: ProductAttribute) {
  return request.post<{ id: number }>({
    url: '/api/products/attributes/save',
    data: params,
    headers: { 'Content-Type': 'application/json' }
  })
}

export interface DealerPriceScheme {
  unit_code: string
  scope: 'STANDARD' | 'TYPE' | 'LEVEL' | 'CUSTOMER'
  target_id: number
  store_id: number
  starts_on: string
  ends_on: string
  tiers: Array<{ min_quantity: number; max_quantity: number | null; price: string }>
}

export interface DealerSellScope {
  enabled: boolean
  customer_scope: 'ALL' | 'LEVEL' | 'CUSTOMER'
  target_ids: number[]
  regions: string[]
  store_ids: number[]
  public_catalog: boolean
}

export interface ProductDealerConfig {
  dealer_tiers_enabled: boolean
  dealer_price_schemes: DealerPriceScheme[]
  dealer_sell_scope: DealerSellScope | null
  dealer_order_units?: ProductOrderUnit[]
  dealer_barcodes?: string[]
}

export interface ProductOrderUnit {
  unit_code: string
  factor?: number
  price?: number | string
  suggested_retail_price?: number | string | null
  barcode?: string
}
export interface ProductPageParams {
  view?: 'spu' | 'sku'
  brand_id?: string | number
  page?: number
  limit?: number
  keyword?: string
  type_id?: string
  category_id?: string
  product_no?: string
  sku_no?: string
  name?: string
  name_zh?: string
  bh?: string
  name_en?: string
  spec_zh?: string
  spec_en?: string
  hs_code?: string
  attr1?: string
  attr2?: string
  attr3?: string
  attr4?: string
  attr5?: string
  attr6?: string
  attr7?: string
  attr8?: string
  attr9?: string
  attr10?: string
}

export interface ProductExportResult {
  blob: Blob
  filename: string
}

export interface ProductImportResult extends WaimaoImportResult {
  inserted: number
  updated: number
}

export interface ProductImageUploadResult {
  path: string
  url: string
}

export interface ProductTypeItem {
  id: number
  parent_id: number
  name: string
  parent_name?: string
  product_count: number
  children: ProductTypeItem[]
  sort: number
  remark?: string
  updated_at?: string
}

export interface ProductTypePayload {
  id?: number
  parent_id: number
  name: string
  sort: number
  remark?: string
}

export interface ProductQuickQuoteTemplate {
  template_id: number
  type_label: string
  template_name: string
  export_name: string
  created_by_name: string
}

export interface ProductItem {
  brand_name?: string
  [key: string]: string | number | undefined
  id: number
  product_no?: string
  sku_no?: string
  name_zh: string
  name_en?: string
  category_name?: string
  unit_name?: string
  pic?: string
  pic_url?: string
  purchase_price?: string | number
  sales_price?: string | number
  supplier_names?: string
  updated_by_name?: string
  updated_at?: string
  variant_count?: number
  variant_specs?: string
  min_dealer_standard_price?: string | number
  max_dealer_standard_price?: string | number
  variant_status?: number
}

export interface ProductDetail {
  [key: string]: string | number | undefined
  id?: number
  product_no?: string
  sku_no?: string
  category_id?: number
  name_zh?: string
  name_en?: string
  model?: string
  unit_code?: string
  purchase_price?: string | number
  sales_price?: string | number
  currency_code?: string
  spec_zh?: string
  spec_en?: string
  hs_code?: string
  pic?: string
  pic_url?: string
  package_unit?: string
  inner_qty?: string | number
  length_cm?: string | number
  width_cm?: string | number
  height_cm?: string | number
  volume_m3?: string | number
  net_weight?: string | number
  gross_weight?: string | number
  folder_path?: string
  remark?: string
  detail_html?: string
}

export interface ProductPayload extends ProductDetail {
  id?: number
}

export interface ProductBulkContentPayload {
  ids: string
  field_key?: string
  mode?: 'prepend' | 'append' | 'replace'
  content?: string
  category_id?: string | number
  unit_code?: string
  spec_en?: string
  hs_code?: string
  purchase_price?: string | number
  sales_price?: string | number
  attr1?: string
  package_unit?: string
  inner_qty?: string | number
  volume_m3?: string | number
  gross_weight?: string | number
  net_weight?: string | number
  folder_path?: string
}

export type ProductPage = Api.Common.PaginatedResponse<ProductItem>

export interface ProductBrand {
  id: number
  name: string
  product_count: number
  sku_count: number
}

export interface ProductSpecTemplate {
  id: number
  name: string
  axes: { name: string; values: string[] }[]
}

export interface ProductVariantDraft {
  sku_no: string
  spec_zh: string
  dealer_standard_price?: string | number
  suggested_retail_price?: string | number
  dealer_barcode?: string
  dealer_barcodes?: string[]
  dealer_order_units?: ProductOrderUnit[]
}

export interface ProductVariant extends ProductVariantDraft {
  id: number
  status: number
}

export interface ProductVariantUpdate {
  id: number
  sku_no?: string
  dealer_standard_price?: string | number
  suggested_retail_price?: string | number
  dealer_barcode?: string
  dealer_barcodes?: string[]
  dealer_order_units?: ProductOrderUnit[]
  status?: number
}

export function fetchProductSpecTemplates(page: number, limit: number, keyword = '') {
  return request.get<Api.Common.PaginatedResponse<ProductSpecTemplate>>({
    url: '/api/products/spec-templates',
    params: { page, limit, keyword }
  })
}

export function saveProductSpecTemplate(name: string, axes: string, id?: number) {
  return request.post<{ id: number }>({
    url: '/api/products/spec-templates/save',
    params: { id, name, axes }
  })
}

export function fetchProductBrands(page: number, limit: number, keyword: string) {
  return request.get<Api.Common.PaginatedResponse<ProductBrand>>({
    url: '/api/products/brands',
    params: { page, limit, keyword }
  })
}

export function saveProductBrand(name: string, id?: number) {
  return request.post<{ id: number }>({ url: '/api/products/brands/save', params: { id, name } })
}

export function deleteProductBrand(id: number) {
  return request.post({ url: '/api/products/brands/delete', params: { id } })
}

export function fetchProductMeta() {
  return request.get<ProductMeta>({
    url: '/api/products/meta'
  })
}

export function fetchProductList(params: ProductPageParams) {
  return request.get<ProductPage>({
    url: '/api/products',
    params
  })
}

export function fetchProductDetail(id: number) {
  return request.get<{
    detail: ProductDetail &
      ProductDealerConfig & {
        custom_attributes: Record<number, string> | null
        variants: ProductVariant[]
      }
  }>({
    url: '/api/products/detail',
    params: { id }
  })
}

export function fetchProductTypeMeta() {
  return request.get<ProductMeta>({
    url: '/api/products/types/meta'
  })
}

export function fetchProductTypes(params: { page?: number; limit?: number; name?: string }) {
  return request.get<Api.Common.PaginatedResponse<ProductTypeItem>>({
    url: '/api/products/types',
    params
  })
}

export function fetchSaveProductType(params: ProductTypePayload) {
  return request.post<Record<string, never>>({
    url: '/api/products/types/save',
    params
  })
}

export function fetchDeleteProductTypes(ids: string) {
  return request.post<{ deleted: boolean }>({
    url: '/api/products/types/delete',
    params: { ids }
  })
}

export function searchProductPricingCustomers(params: {
  keyword?: string
  store_id: number
  id?: number
  ids?: string
}) {
  return request.get<{ items: Array<{ id: number; name: string }> }>({
    url: '/api/products/pricing-customers',
    params
  })
}

export function fetchSaveProduct(
  params: Record<string, unknown> &
    ProductDealerConfig & {
      variants?: ProductVariantDraft[]
      variant_updates?: ProductVariantUpdate[]
      sync_common_to_variants?: boolean
    }
) {
  return request.post<{ product_id: number }>({
    url: '/api/products/save',
    data: params,
    headers: { 'Content-Type': 'application/json' }
  })
}

export function fetchCopyProduct(id: number) {
  return request.post<{ product: ProductItem }>({
    url: '/api/products/copy',
    params: { id }
  })
}

/** 更新所选商品的销售状态。 */
export function updateProductSaleStatus(ids: number[], status: 0 | 1) {
  return request.post<{ updated: number }>({
    url: '/api/products/bulk-status',
    data: { ids, status },
    headers: { 'Content-Type': 'application/json' }
  })
}

export function fetchBulkUpdateProductCategory(ids: string, categoryId: string | number) {
  return request.post<{ updated: number }>({
    url: '/api/products/bulk-category',
    params: { ids, category_id: categoryId }
  })
}

export function fetchBulkUpdateProductContent(params: ProductBulkContentPayload) {
  return request.post<{ updated: number }>({
    url: '/api/products/bulk-content',
    params
  })
}

export function fetchProductQuickQuoteTemplates() {
  return request.get<{ items: ProductQuickQuoteTemplate[] }>({
    url: '/api/products/quick-quote/templates'
  })
}

export function fetchProductQuickQuoteDownload(ids: string, templateId: number) {
  const body = new URLSearchParams()
  body.set('ids', ids)
  body.set('template_id', String(templateId))

  return request.download({
    url: '/api/products/quick-quote/download',
    method: 'POST',
    data: body,
    fallbackFilename: 'quick_quote.xls'
  })
}

export function fetchExportProducts(params: ProductPageParams, withImage = false) {
  return request.download({
    url: '/api/products/export',
    params: {
      ...params,
      with_image: withImage ? 1 : undefined
    },
    fallbackFilename: 'products.csv'
  })
}

export function fetchExportCurrentProducts(params: ProductPageParams, withImage = false) {
  return request.download({
    url: '/api/products/export-current',
    params: {
      ...params,
      with_image: withImage ? 1 : undefined
    },
    fallbackFilename: 'products_current.csv'
  })
}

export function fetchExportSelectedProducts(ids: string, withImage = false) {
  const body = new URLSearchParams()
  body.set('ids', ids)
  if (withImage) {
    body.set('with_image', '1')
  }

  return request.download({
    url: '/api/products/export-selected',
    method: 'POST',
    data: body,
    fallbackFilename: 'products.csv'
  })
}

export function fetchImportProducts(
  file: File,
  mode: 'upsert' | 'update_only',
  imageMap: Record<string, string> = {}
) {
  const data = new FormData()
  data.append('file', file)
  data.append('mode', mode)
  if (Object.keys(imageMap).length > 0) data.append('image_map', JSON.stringify(imageMap))

  return request.post<ProductImportResult>({
    url: '/api/products/import',
    data
  })
}

export function fetchPreviewImportProducts(
  file: File,
  mode: 'upsert' | 'update_only',
  imageMap: Record<string, string> = {}
) {
  const data = new FormData()
  data.append('file', file)
  data.append('mode', mode)
  if (Object.keys(imageMap).length > 0) data.append('image_map', JSON.stringify(imageMap))

  return request.post<ProductImportResult>({
    url: '/api/products/import-preview',
    data
  })
}

export function fetchProductImportTemplate() {
  return request.download({
    url: '/api/products/import-template',
    fallbackFilename: 'product_import_template.csv'
  })
}

export function fetchUploadProductImage(file: File) {
  const data = new FormData()
  data.append('file', file)

  return request.post<ProductImageUploadResult>({
    url: '/api/products/upload-image',
    data
  })
}

export function fetchDeleteProduct(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/products/delete',
    params: { ids }
  })
}
