import request from '@/utils/http'

export interface WorkbenchPageParams {
  page?: number
  limit?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface WorkbenchDashboardParams {
  scope?: 'self' | 'self_sub'
  period?: 'today' | 'month' | 'year' | 'custom'
  range?: string
}

export interface WorkbenchMetrics {
  scope: string
  period: string
  range_start: string
  range_end: string
  new_customer_count: number
  new_quotation_count: number
  new_order_count: number
  new_shipping_count: number
  order_amount_rmb: string
  receipt_amount_rmb: string
}

export interface WorkbenchDashboard {
  expireDate: string
  metrics: WorkbenchMetrics
}

export interface WorkbenchSchedule {
  id: number
  title: string
  content: string
  date: string
  start_time: string
  end_time: string
  riqi: string
}

export interface WorkbenchTask {
  id: number
  create_time: string
  update_time: string
  create_user: string
  update_user: string
  riqi: string
  rwnr: string
  sfwc: string
  sfwc_text: string
  assign_user_id: number
  user_id: string
}

export interface WorkbenchTaskUserOption {
  id: number
  name: string
  assignment_label: string
}

export interface WorkbenchTaskMeta {
  users: WorkbenchTaskUserOption[]
}

export interface WorkbenchNote {
  id: number
  create_time: string
  update_time: string
  create_user: string
  update_user: string
  title: string
  is_public: string
  content: string
  can_delete: boolean
}

export type WorkbenchPage<T> = Api.Common.PaginatedResponse<T>

export function fetchWorkbenchDashboard(params: WorkbenchDashboardParams) {
  return request.get<WorkbenchDashboard>({
    url: '/api/workbench/dashboard',
    params
  })
}

export function fetchWorkbenchSchedules(params: WorkbenchDashboardParams & WorkbenchPageParams) {
  return request.get<WorkbenchPage<WorkbenchSchedule>>({
    url: '/api/workbench/schedules',
    params
  })
}

export function fetchSaveWorkbenchSchedule(params: Partial<WorkbenchSchedule>) {
  return request.post<WorkbenchSchedule>({
    url: '/api/workbench/schedules/save',
    params
  })
}

export function fetchDeleteWorkbenchSchedule(id: number) {
  return request.post<Record<string, never>>({
    url: '/api/workbench/schedules/delete',
    params: { id }
  })
}

export function fetchWorkbenchTasks(params: WorkbenchPageParams & Record<string, string | number>) {
  return request.get<WorkbenchPage<WorkbenchTask>>({
    url: '/api/workbench/tasks',
    params
  })
}

export function fetchWorkbenchTaskMeta() {
  return request.get<WorkbenchTaskMeta>({
    url: '/api/workbench/tasks/meta'
  })
}

export function fetchSaveWorkbenchTask(params: Record<string, string | number>) {
  return request.post<Record<string, never>>({
    url: '/api/workbench/tasks/save',
    params
  })
}

export function fetchDeleteWorkbenchTask(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/workbench/tasks/delete',
    params: { ids }
  })
}

export function fetchAssignWorkbenchTask(taskId: number, assignUserId: number) {
  return request.post<Record<string, never>>({
    url: '/api/workbench/tasks/assign',
    params: { task_id: taskId, assign_user_id: assignUserId }
  })
}

export function fetchWorkbenchNotes(params: WorkbenchPageParams & Record<string, string | number>) {
  return request.get<WorkbenchPage<WorkbenchNote>>({
    url: '/api/workbench/notes',
    params
  })
}

export function fetchSaveWorkbenchNote(params: Record<string, string | number>) {
  return request.post<WorkbenchNote>({
    url: '/api/workbench/notes/save',
    params
  })
}

export function fetchDeleteWorkbenchNote(ids: string) {
  return request.post<Record<string, never>>({
    url: '/api/workbench/notes/delete',
    params: { ids }
  })
}
