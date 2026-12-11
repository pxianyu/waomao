import request from '@/utils/http'

export type ExportTaskStatus = 'PENDING' | 'RUNNING' | 'SUCCESS' | 'FAILED'

export interface ExportTaskItem {
  [key: string]: string | number | null | string[] | Record<string, string> | undefined
  id: number
  user_id?: number
  user_name?: string
  dataset?: string
  status?: ExportTaskStatus | string
  selected_ids?: string[]
  filter_params?: Record<string, string>
  file_name?: string
  row_count?: number
  error_message?: string
  created_at?: string
  finished_at?: string
}

export interface ExportTaskParams {
  page?: number
  limit?: number
  dataset?: string
  status?: string
}

export interface ExportTaskNotificationItem {
  id: number
  user_id?: number
  user_name?: string
  dataset?: string
  status?: ExportTaskStatus | string
  file_name?: string
  row_count?: number
  error_message?: string
  created_at?: string
  finished_at?: string
}

export interface ExportTaskNotificationSummary {
  items: ExportTaskNotificationItem[]
  total: number
  status_counts: Record<ExportTaskStatus, number>
  active_count: number
}

export function fetchExportTaskNotifications() {
  return request.get<ExportTaskNotificationSummary>({
    url: '/api/export-tasks/notifications'
  })
}

export function fetchExportTasks(params: ExportTaskParams) {
  return request.get<Api.Common.PaginatedResponse<ExportTaskItem>>({
    url: '/api/export-tasks',
    params
  })
}

export function retryExportTask(taskId: number) {
  return request.post<ExportTaskItem>({
    url: '/api/export-tasks/retry',
    params: { task_id: taskId }
  })
}

export function downloadExportTask(taskId: number) {
  return request.download({
    url: '/api/export-tasks/download',
    params: { task_id: taskId },
    fallbackFilename: `export-task-${taskId}.csv`
  })
}
