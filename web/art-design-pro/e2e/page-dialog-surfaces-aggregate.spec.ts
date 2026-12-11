import fs from 'node:fs'
import path from 'node:path'
import { expect, type TestInfo, test } from '@playwright/test'

type InventoryTotals = {
  dialogs: number
  drawers: number
  messageBoxes: number
  viewFiles: number
}

type SurfaceResult = {
  declarationKey: string
  reason?: string
  route: string
  status:
    | 'opened'
    | 'missing-trigger'
    | 'blocked-state'
    | 'no-overlay'
    | 'mismatched-overlay'
    | 'error'
  surfaceKey: string
}

type SurfaceDeclaration = {
  declarationKey: string
  file: string
  kind: 'dialog' | 'drawer' | 'messagebox'
  line: number
  state: string
  title: string
}

type ShardReport = {
  browserErrors: string[]
  expectedDeclarations: SurfaceDeclaration[]
  inventory: InventoryTotals
  results: SurfaceResult[]
  runId: string
  shard: { index: number; total: number }
  visited: string[]
}

type DataSurfaceReport = {
  browserErrors: string[]
  cleanupErrors: string[]
  openedSurfaceKeys: string[]
  runId: string
  scenarios: string[]
}

const projectRoot = process.cwd()
const evidenceDirectory = path.resolve(projectRoot, '../../.agentdocs/evidence')
const shardTotal = Number(process.env.E2E_SURFACE_SHARD_TOTAL || 8)
const expectedRouteCount = Number(process.env.E2E_EXPECTED_RUNTIME_ROUTES || 90)
const expectedRunId = process.env.E2E_SURFACE_RUN_ID?.trim()
const expectedInventory: InventoryTotals = {
  dialogs: 93,
  drawers: 20,
  messageBoxes: 61,
  viewFiles: 77
}

async function attachSummary(testInfo: TestInfo, summary: object): Promise<void> {
  const report = JSON.stringify(summary, null, 2)
  fs.mkdirSync(evidenceDirectory, { recursive: true })
  fs.writeFileSync(path.join(evidenceDirectory, '260823-page-dialog-surfaces-summary.json'), report)
  await testInfo.attach('page-dialog-surfaces-summary.json', {
    body: Buffer.from(report),
    contentType: 'application/json'
  })
}

test('@dialogs aggregate headed shard evidence is complete', async ({ browserName }, testInfo) => {
  void browserName
  const reports: ShardReport[] = []
  const validationErrors: string[] = []
  let dataSurfaceReport: DataSurfaceReport | null = null

  if (!expectedRunId) validationErrors.push('E2E_SURFACE_RUN_ID is required')
  for (let index = 0; index < shardTotal; index += 1) {
    const file = path.join(evidenceDirectory, `260823-page-dialog-surfaces-shard-${index}.json`)
    if (!fs.existsSync(file)) {
      validationErrors.push(`missing shard report: ${index}`)
      continue
    }
    try {
      const report = JSON.parse(fs.readFileSync(file, 'utf8')) as ShardReport
      reports.push(report)
      if (report.shard.index !== index || report.shard.total !== shardTotal) {
        validationErrors.push(
          `shard ${index} metadata mismatch: ${report.shard.index}/${report.shard.total}`
        )
      }
      if (expectedRunId && report.runId !== expectedRunId) {
        validationErrors.push(`shard ${index} belongs to run ${report.runId}`)
      }
      if (JSON.stringify(report.inventory) !== JSON.stringify(expectedInventory)) {
        validationErrors.push(`shard ${index} inventory mismatch`)
      }
      if (!Array.isArray(report.expectedDeclarations)) {
        validationErrors.push(`shard ${index} has no declaration ledger`)
      }
    } catch (error) {
      validationErrors.push(
        `invalid shard report ${index}: ${error instanceof Error ? error.message : String(error)}`
      )
    }
  }

  const dataSurfaceFile = path.join(evidenceDirectory, '260823-page-dialog-data-surfaces.json')
  if (!fs.existsSync(dataSurfaceFile)) {
    validationErrors.push('missing data surface report')
  } else {
    try {
      dataSurfaceReport = JSON.parse(fs.readFileSync(dataSurfaceFile, 'utf8')) as DataSurfaceReport
      if (expectedRunId && dataSurfaceReport.runId !== expectedRunId) {
        validationErrors.push(`data surfaces belong to run ${dataSurfaceReport.runId}`)
      }
      if ((dataSurfaceReport.cleanupErrors || []).length > 0) {
        validationErrors.push(
          `data surface cleanup failed: ${dataSurfaceReport.cleanupErrors.join('; ')}`
        )
      }
    } catch (error) {
      validationErrors.push(
        `invalid data surface report: ${error instanceof Error ? error.message : String(error)}`
      )
    }
  }

  const openedKeys = new Set([
    ...reports.flatMap((report) =>
      report.results
        .filter((result) => result.status === 'opened')
        .map((result) => result.declarationKey)
    ),
    ...(dataSurfaceReport?.openedSurfaceKeys || [])
  ])
  const expectedDeclarations = new Map<string, SurfaceDeclaration>()
  for (const declaration of reports.flatMap((report) => report.expectedDeclarations || [])) {
    const current = expectedDeclarations.get(declaration.declarationKey)
    if (current && JSON.stringify(current) !== JSON.stringify(declaration)) {
      validationErrors.push(`declaration metadata mismatch: ${declaration.declarationKey}`)
    }
    expectedDeclarations.set(declaration.declarationKey, declaration)
  }
  const attemptedKeys = new Set([
    ...reports.flatMap((report) => report.results.map((result) => result.declarationKey)),
    ...(dataSurfaceReport?.openedSurfaceKeys || [])
  ])
  const unresolved = [
    ...new Map(
      reports
        .flatMap((report) => report.results)
        .filter((result) => result.status !== 'opened' && !openedKeys.has(result.declarationKey))
        .map((result) => [result.declarationKey, result])
    ).values()
  ]
  const unmappedDeclarations = [...expectedDeclarations.values()].filter(
    (declaration) => !attemptedKeys.has(declaration.declarationKey)
  )
  const unopenedDeclarations = [...expectedDeclarations.values()].filter(
    (declaration) => !openedKeys.has(declaration.declarationKey)
  )
  const browserErrors = [
    ...new Set([
      ...reports.flatMap((report) => report.browserErrors || []),
      ...(dataSurfaceReport?.browserErrors || [])
    ])
  ]
  const visited = [...new Set(reports.flatMap((report) => report.visited))].sort()
  const summary = {
    browserErrors,
    dataSurfaceScenarios: dataSurfaceReport?.scenarios || [],
    declaredSurfaceCount: expectedDeclarations.size,
    inventory: expectedInventory,
    openedDeclarationCount: [...expectedDeclarations.keys()].filter((key) => openedKeys.has(key))
      .length,
    runId: expectedRunId || null,
    shardTotal,
    unresolved,
    unmappedDeclarations,
    unopenedDeclarations,
    validationErrors,
    visited,
    visitedRouteCount: visited.length
  }

  await attachSummary(testInfo, summary)
  expect(validationErrors, JSON.stringify(validationErrors, null, 2)).toEqual([])
  expect(browserErrors, JSON.stringify(browserErrors, null, 2)).toEqual([])
  expect(unmappedDeclarations, JSON.stringify(unmappedDeclarations.slice(0, 30), null, 2)).toEqual(
    []
  )
  expect(unresolved, JSON.stringify(unresolved.slice(0, 30), null, 2)).toEqual([])
  expect(unopenedDeclarations, JSON.stringify(unopenedDeclarations.slice(0, 30), null, 2)).toEqual(
    []
  )
  expect(visited.length).toBeGreaterThanOrEqual(expectedRouteCount)
})
