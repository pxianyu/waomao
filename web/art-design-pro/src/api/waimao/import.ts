export interface WaimaoImportFailure {
  line?: number
  field?: string
  message: string
}

export interface WaimaoImportResult {
  total_rows?: number
  success_rows?: number
  failed_rows?: number
  failures?: WaimaoImportFailure[]
  summary?: Record<string, string | number>
}

export function hasImportFailures(result: WaimaoImportResult) {
  return Number(result.failed_rows || 0) > 0 || (result.failures || []).length > 0
}

export function importResultMessage(result: WaimaoImportResult, fallback = '导入完成') {
  const successRows = Number(result.success_rows || 0)
  const failedRows = Number(result.failed_rows || 0)

  if (failedRows > 0 && successRows > 0) {
    return `${fallback}，成功 ${successRows} 行，失败 ${failedRows} 行`
  }

  if (failedRows > 0) {
    return `导入失败 ${failedRows} 行`
  }

  return successRows > 0 ? `${fallback}，成功 ${successRows} 行` : fallback
}
