import { reactive, ref, shallowRef } from 'vue'

export interface WaimaoPageState {
  page: number
  limit: number
}

export type WaimaoPageParams<TFilters extends object> = WaimaoPageState & TFilters

export interface UseWaimaoPageOptions<
  TRecord,
  TFilters extends object,
  TResponse extends Api.Common.PaginatedResponse<TRecord> = Api.Common.PaginatedResponse<TRecord>
> {
  filters: TFilters
  fetcher: (params: WaimaoPageParams<TFilters>) => Promise<TResponse>
  defaultLimit?: number
  beforeLoad?: () => boolean | Promise<boolean>
  afterLoad?: (result: TResponse) => void
  resetFilters?: () => void
}

export function useWaimaoPage<
  TRecord,
  TFilters extends object,
  TResponse extends Api.Common.PaginatedResponse<TRecord> = Api.Common.PaginatedResponse<TRecord>
>(options: UseWaimaoPageOptions<TRecord, TFilters, TResponse>) {
  const page = reactive<WaimaoPageState>({
    page: 1,
    limit: options.defaultLimit ?? 15
  })
  const rows = shallowRef<TRecord[]>([])
  const total = ref(0)
  const loading = ref(false)
  const errorMessage = ref('')

  const loadRows = async () => {
    if (options.beforeLoad && (await options.beforeLoad()) === false) {
      return
    }

    loading.value = true
    errorMessage.value = ''
    try {
      const result = await options.fetcher({ ...page, ...options.filters })
      rows.value = result.records
      total.value = result.total
      options.afterLoad?.(result)
    } catch (error) {
      errorMessage.value = error instanceof Error ? error.message : '列表加载失败'
      rows.value = []
      total.value = 0
    } finally {
      loading.value = false
    }
  }

  const reload = async () => {
    page.page = 1
    await loadRows()
  }

  const reset = async () => {
    options.resetFilters?.()
    await reload()
  }

  return {
    page,
    rows,
    total,
    loading,
    errorMessage,
    loadRows,
    reload,
    reset
  }
}
