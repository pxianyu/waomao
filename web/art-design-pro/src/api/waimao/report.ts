import request from '@/utils/http'

export type WaimaoReportDetailSlug =
  | 'procurement-details'
  | 'quotation-details'
  | 'sales-details'
  | 'shipping-details'
  | 'employee-performance'

export interface WaimaoReportField {
  key: string
  label: string
  type?: 'text' | 'date' | 'daterange' | 'select'
  options?: string[]
}

export interface WaimaoReportMeta {
  title: string
  searchFields: WaimaoReportField[]
  columns: WaimaoReportField[]
}

export interface WaimaoReportParams {
  page?: number
  limit?: number
  [key: string]: string | number | undefined
}

export interface WaimaoReportRow {
  [key: string]: string | number | null | undefined
  id: number
}

export type WaimaoReportSummary = Record<string, string | number>

export type WaimaoReportDetailResponse = Api.Common.PaginatedResponse<WaimaoReportRow> & {
  summary?: WaimaoReportSummary
}

export interface WaimaoReportExportTask {
  [key: string]: string | number | null | string[] | Record<string, string> | undefined
  id: number
  dataset?: string
  status?: string
  file_name?: string
  row_count?: number
  error_message?: string
  created_at?: string
  finished_at?: string
  selected_ids?: string[]
  filter_params?: Record<string, string>
}

export interface WaimaoReportExportParams extends WaimaoReportParams {
  ids?: string
  status?: string
  task_id?: number
}

export function fetchReportDetailMeta(slug: WaimaoReportDetailSlug) {
  return request.get<WaimaoReportMeta>({
    url: `/api/reports/${slug}/meta`
  })
}

export function fetchReportDetailList(slug: WaimaoReportDetailSlug, params: WaimaoReportParams) {
  return request.get<WaimaoReportDetailResponse>({
    url: `/api/reports/${slug}`,
    params
  })
}

export function fetchReportExportAll(slug: WaimaoReportDetailSlug, params: WaimaoReportParams) {
  return request.post<WaimaoReportExportTask>({
    url: `/api/reports/${slug}/export-all`,
    params
  })
}

export function fetchReportExportSelected(slug: WaimaoReportDetailSlug, ids: string) {
  return request.post<WaimaoReportExportTask>({
    url: `/api/reports/${slug}/export-selected`,
    params: { ids }
  })
}

export function fetchReportExportTasks(
  slug: WaimaoReportDetailSlug,
  params: WaimaoReportExportParams
) {
  return request.get<Api.Common.PaginatedResponse<WaimaoReportExportTask>>({
    url: `/api/reports/${slug}/export-tasks`,
    params
  })
}

export function retryReportExportTask(slug: WaimaoReportDetailSlug, taskId: number) {
  return request.post<WaimaoReportExportTask>({
    url: `/api/reports/${slug}/export-tasks/retry`,
    params: { task_id: taskId }
  })
}

export function downloadReportExportTask(slug: WaimaoReportDetailSlug, taskId: number) {
  return request.download({
    url: `/api/reports/${slug}/export-tasks/download`,
    params: { task_id: taskId },
    fallbackFilename: `${slug}-${taskId}.csv`
  })
}
