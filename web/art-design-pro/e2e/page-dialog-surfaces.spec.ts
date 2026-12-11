import fs from 'node:fs'
import path from 'node:path'
import { expect, type Locator, type Page, type TestInfo, test } from '@playwright/test'
import {
  buildVueSurfaceInventory,
  componentDeclarations,
  componentFile,
  componentTriggers,
  type SurfaceDeclaration,
  type SurfaceKind,
  type SurfaceTrigger
} from './support/vue-surface-inventory'
import { manuallyExercisedDeclarationKeys } from './support/manual-surface-coverage'

type MenuNode = {
  path?: string
  component?: string
  children?: MenuNode[]
}

type MenuLeaf = {
  component: string
  route: string
}

type SurfaceResult = {
  actualKind?: SurfaceKind
  actualTitle?: string
  component: string
  declarationKey: string
  expectedKind: SurfaceKind
  file: string
  handler: string
  label: string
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

const projectRoot = process.cwd()
const inventory = buildVueSurfaceInventory(projectRoot)

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) throw new Error(`Missing required environment variable: ${name}`)
  return value
}

async function resetAndLogin(page: Page): Promise<void> {
  await page.goto('/#/auth/login')
  await page.evaluate(() => {
    localStorage.clear()
    sessionStorage.clear()
  })
  await page.reload()
  await page
    .getByPlaceholder(/账号|用户名|username/i)
    .fill(requiredEnvironment('E2E_PLATFORM_USERNAME'))
  await page.locator('input[type="password"]').fill(requiredEnvironment('E2E_PLATFORM_PASSWORD'))
  await page.getByRole('button', { name: /登录|login/i, exact: true }).click()
  await expect(page).toHaveURL(/#\/platform\/selector/, { timeout: 60_000 })
  await waitForSurfaceReady(page)
}

function loadingMasksAreHidden(): boolean {
  return [...document.querySelectorAll<HTMLElement>('.el-loading-mask')].every((element) => {
    const style = getComputedStyle(element)
    const bounds = element.getBoundingClientRect()
    return (
      style.display === 'none' ||
      style.visibility === 'hidden' ||
      Number(style.opacity) === 0 ||
      bounds.width === 0 ||
      bounds.height === 0
    )
  })
}

async function waitForSurfaceReady(page: Page): Promise<void> {
  await expect(page.locator('#app-content')).toBeVisible({ timeout: 30_000 })
  await page.waitForTimeout(400)
  await page.waitForFunction(loadingMasksAreHidden, undefined, {
    timeout: 30_000
  })
  await page.waitForTimeout(150)
  await page.waitForFunction(loadingMasksAreHidden, undefined, {
    timeout: 30_000
  })
}

async function navigateHash(page: Page, route: string): Promise<void> {
  await page.evaluate((target) => {
    window.location.hash = `#${target}`
  }, route)
  await expect.poll(() => new URL(page.url()).hash).toBe(`#${route}`)
  await expect(page).not.toHaveURL(/#\/(?:403|500)(?:\?|$)/)
  await waitForSurfaceReady(page)
}

function unwrapMenus(payload: unknown): MenuNode[] {
  if (Array.isArray(payload)) return payload as MenuNode[]
  if (!payload || typeof payload !== 'object') return []
  const record = payload as Record<string, unknown>
  for (const key of ['data', 'menus', 'records']) {
    const value = record[key]
    if (Array.isArray(value)) return value as MenuNode[]
    if (value && typeof value === 'object') {
      const nested = unwrapMenus(value)
      if (nested.length > 0) return nested
    }
  }
  return []
}

function fullPath(route: string, parent: string): string {
  if (!route) return ''
  if (route.startsWith('/')) return route
  if (!parent) return `/${route}`
  return `${parent.replace(/\/$/, '')}/${route.replace(/^\//, '')}`
}

function menuLeaves(nodes: MenuNode[], parent = ''): MenuLeaf[] {
  const leaves: MenuLeaf[] = []
  for (const node of nodes) {
    const route = fullPath(node.path || '', parent)
    const children = Array.isArray(node.children) ? node.children : []
    if (children.length > 0) leaves.push(...menuLeaves(children, route))
    if (children.length === 0 && route && node.component && !/^https?:/i.test(route)) {
      leaves.push({ route, component: node.component })
    }
  }
  const unique = new Map(leaves.map((leaf) => [leaf.route, leaf]))
  return [...unique.values()]
}

function exactText(label: string): RegExp {
  const escaped = label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  return new RegExp(`^\\s*${escaped}\\s*$`)
}

async function visibleTrigger(
  page: Page,
  trigger: SurfaceTrigger,
  scope: Locator = page.locator('#app-content'),
  candidateIndex = 0
): Promise<Locator | null> {
  const content = scope
  if (trigger.label) {
    if (
      !/selected|selection|bulk/i.test(trigger.handler) &&
      (trigger.hasArguments || /row/i.test(trigger.handler) || /^openDetail/.test(trigger.handler))
    ) {
      const rowButton = content
        .locator('.el-table__row:visible')
        .getByRole('button', { name: trigger.label, exact: true })
      if ((await rowButton.count()) > candidateIndex) return rowButton.nth(candidateIndex)
      if (candidateIndex > 0) return null
    }

    const accessibleButton = content.getByRole('button', {
      name: trigger.label,
      exact: true
    })
    if ((await accessibleButton.count()) > 0) return accessibleButton.first()

    const interactive =
      'button:visible, a:visible, [role="button"]:visible, .el-dropdown-menu__item:visible'
    const buttons = content.locator(interactive).filter({ hasText: exactText(trigger.label) })
    if ((await buttons.count()) > 0) return buttons.first()

    const text = content.getByText(trigger.label, { exact: true }).locator(':visible')
    if ((await text.count()) > 0) return text.first()
  }
  if (trigger.selector && !trigger.label) {
    const hinted = content.locator(`${trigger.selector}:visible`)
    if ((await hinted.count()) > 0) return hinted.first()
  }
  return null
}

async function selectFirstTableRow(page: Page): Promise<boolean> {
  const checkboxLabel = page
    .locator('#app-content .el-table__row:visible')
    .locator('label.el-checkbox:not(.is-disabled)')
    .first()
  const checkbox = checkboxLabel.getByRole('checkbox')
  if ((await checkbox.count()) === 0) return false
  if (!(await checkbox.isChecked())) {
    await checkboxLabel.scrollIntoViewIfNeeded()
    await checkboxLabel.click()
  }
  await expect.poll(() => checkbox.isChecked(), { timeout: 2_000 }).toBe(true)
  await page.waitForTimeout(150)
  return true
}

async function revealTrigger(
  page: Page,
  expected: SurfaceTrigger,
  scope: Locator = page.locator('#app-content'),
  candidateIndex = 0
): Promise<Locator | null> {
  let locator = await visibleTrigger(page, expected, scope, candidateIndex)
  if (locator) return locator
  if (candidateIndex > 0) return null

  const dropdowns = scope
    .locator('button:visible, [role="button"]:visible')
    .filter({ hasText: /^(更多|操作)$/ })
  for (let index = 0; index < (await dropdowns.count()); index += 1) {
    await dropdowns.nth(index).click()
    locator = await visibleTrigger(page, expected, scope)
    if (!locator) locator = await visibleTrigger(page, expected, page.locator('body'))
    if (locator) return locator
    await page.keyboard.press('Escape')
  }

  const tabs = scope.locator('.el-tabs__item:visible')
  for (let index = 0; index < (await tabs.count()); index += 1) {
    await tabs.nth(index).click()
    await waitForSurfaceReady(page)
    locator = await visibleTrigger(page, expected, scope)
    if (locator) return locator
  }
  return null
}

const overlaySelector = [
  '.el-overlay:visible .el-overlay-message-box',
  '.el-overlay:visible .el-message-box',
  '.el-overlay:visible .el-dialog',
  '.el-overlay:visible .el-drawer'
].join(', ')

type OverlaySnapshot = {
  count: number
  signature: string | null
}

async function overlaySignature(overlay: Locator): Promise<string> {
  return overlay.evaluate((element) => {
    const title = element
      .querySelector('.el-message-box__title, .el-dialog__title, .el-drawer__title')
      ?.textContent?.trim()
    return [element.className, element.getAttribute('aria-label') || '', title || ''].join('|')
  })
}

async function snapshotOverlays(page: Page): Promise<OverlaySnapshot> {
  const overlays = page.locator(overlaySelector)
  const count = await overlays.count()
  return {
    count,
    signature: count > 0 ? await overlaySignature(overlays.last()) : null
  }
}

async function currentOverlay(page: Page): Promise<Locator | null> {
  const overlay = page.locator(overlaySelector)
  if ((await overlay.count()) === 0) return null
  return overlay.last()
}

async function waitForOverlay(page: Page, previous: OverlaySnapshot): Promise<Locator | null> {
  const overlays = page.locator(overlaySelector)
  try {
    await expect
      .poll(
        async () => {
          const count = await overlays.count()
          if (count === 0) return false
          if (count > previous.count) return true
          return (await overlaySignature(overlays.last())) !== previous.signature
        },
        { timeout: 30_000 }
      )
      .toBe(true)
  } catch {
    return null
  }
  return overlays.last()
}

async function describeOverlay(
  overlay: Locator
): Promise<{ kind: SurfaceKind; text: string; title: string }> {
  const classes = (await overlay.getAttribute('class')) || ''
  const kind: SurfaceKind =
    classes.includes('el-message-box') || classes.includes('el-overlay-message-box')
      ? 'messagebox'
      : classes.includes('el-drawer')
        ? 'drawer'
        : 'dialog'
  const title = (
    await overlay
      .locator('.el-message-box__title, .el-dialog__title, .el-drawer__title')
      .first()
      .textContent()
      .catch(() => '')
  )?.trim()
  return {
    kind,
    text: ((await overlay.innerText().catch(() => '')) || '').replace(/\s+/g, ' ').trim(),
    title: title || ''
  }
}

async function closeOverlay(page: Page, overlay: Locator): Promise<void> {
  let current: Locator | null = overlay
  for (let depth = 0; current && depth < 8; depth += 1) {
    const previousCount = await page.locator(overlaySelector).count()
    await page.keyboard.press('Escape')
    try {
      await expect
        .poll(() => page.locator(overlaySelector).count(), { timeout: 1_500 })
        .toBeLessThan(previousCount)
    } catch {
      current = await currentOverlay(page)
      if (!current) continue
      const cancel = current.getByRole('button', { name: /^(取消|关闭|返回|知道了)$/ }).last()
      if ((await cancel.count()) > 0) await cancel.click({ force: true })
      else {
        const headerClose = current.locator(
          '.el-message-box__headerbtn, .el-dialog__headerbtn, .el-drawer__close-btn'
        )
        if ((await headerClose.count()) > 0) await headerClose.last().click({ force: true })
        else throw new Error('Visible overlay has no close control')
      }
      await expect
        .poll(() => page.locator(overlaySelector).count(), { timeout: 8_000 })
        .toBeLessThan(previousCount)
    }
    current = await currentOverlay(page)
  }
  expect(await currentOverlay(page)).toBeNull()
}

async function openParentSurface(
  page: Page,
  trigger: SurfaceTrigger,
  triggers: SurfaceTrigger[],
  candidateIndex = 0
): Promise<Locator | null> {
  let scope = page.locator('#app-content')
  if (trigger.parentSurfaceKey) {
    const ancestor = triggers.find((candidate) => candidate.surfaceKey === trigger.parentSurfaceKey)
    if (!ancestor) return null
    const ancestorOverlay = await openParentSurface(page, ancestor, triggers)
    if (!ancestorOverlay) return null
    scope = ancestorOverlay
  }

  if (/select(?:ed|ion)|bulk/i.test(trigger.handler)) await selectFirstTableRow(page)
  let locator = await revealTrigger(page, trigger, scope, candidateIndex)
  if (!locator) return null
  if (!(await locator.isEnabled()) && (await selectFirstTableRow(page))) {
    locator = (await visibleTrigger(page, trigger, scope, candidateIndex)) || locator
  }
  if (!(await locator.isEnabled())) return null

  const previous = await snapshotOverlays(page)
  await locator.click({ timeout: 3_000 })
  const overlay = await waitForOverlay(page, previous)
  if (overlay) await waitForSurfaceReady(page)
  return overlay
}

async function exerciseTrigger(
  page: Page,
  leaf: MenuLeaf,
  trigger: SurfaceTrigger,
  triggers: SurfaceTrigger[]
): Promise<SurfaceResult> {
  const base: Omit<SurfaceResult, 'status'> = {
    component: leaf.component,
    declarationKey: trigger.declarationKey,
    expectedKind: trigger.kind,
    file: path.relative(projectRoot, trigger.file).replace(/\\/g, '/'),
    handler: trigger.handler,
    label: trigger.label,
    route: leaf.route,
    surfaceKey: trigger.surfaceKey
  }

  let parentOverlay: Locator | null = null
  try {
    const staleOverlay = await currentOverlay(page)
    if (staleOverlay) await closeOverlay(page, staleOverlay)

    let scope = page.locator('#app-content')
    let locator: Locator | null = null
    if (trigger.parentSurfaceKey) {
      const parent = triggers.find((candidate) => candidate.surfaceKey === trigger.parentSurfaceKey)
      if (!parent) {
        return {
          ...base,
          status: 'error',
          reason: `unknown-parent:${trigger.parentSurfaceKey}`
        }
      }
      const parentCandidates = parent.hasArguments
        ? await scope
            .locator('.el-table__row:visible')
            .getByRole('button', { name: parent.label, exact: true })
            .count()
        : 1
      let openedParent = false
      for (let index = 0; index < Math.max(1, Math.min(parentCandidates, 15)); index += 1) {
        parentOverlay = await openParentSurface(page, parent, triggers, index)
        if (!parentOverlay) break
        openedParent = true
        scope = parentOverlay
        locator = await revealTrigger(page, trigger, scope)
        if (locator) break
        await closeOverlay(page, parentOverlay)
        parentOverlay = null
        scope = page.locator('#app-content')
      }
      if (!openedParent) {
        return {
          ...base,
          status: 'error',
          reason: `parent-unavailable:${trigger.parentSurfaceKey}`
        }
      }
    }

    if (/select(?:ed|ion)|bulk/i.test(trigger.handler)) await selectFirstTableRow(page)
    if (!locator) locator = await revealTrigger(page, trigger, scope)
    if (!locator) {
      if (parentOverlay) await closeOverlay(page, parentOverlay)
      return { ...base, status: 'missing-trigger', reason: 'not-visible' }
    }
    if (!(await locator.isEnabled())) {
      if (await selectFirstTableRow(page)) {
        locator = (await visibleTrigger(page, trigger, scope)) || locator
      }
    }
    if (!(await locator.isEnabled())) {
      if (parentOverlay) await closeOverlay(page, parentOverlay)
      return {
        ...base,
        status: 'blocked-state',
        reason: 'disabled-after-first-row-selection'
      }
    }
    const previous = await snapshotOverlays(page)
    await locator.click({ timeout: 3_000 })
    const overlayCounts = [await page.locator(overlaySelector).count()]
    if (surfaceHandlerFilter) {
      await page.waitForTimeout(100)
      overlayCounts.push(await page.locator(overlaySelector).count())
    }
    const overlay = await waitForOverlay(page, previous)
    if (!overlay) {
      const diagnostic = {
        ariaLabel: await locator.getAttribute('aria-label').catch(() => null),
        messages: await page.locator('.el-message:visible').allTextContents(),
        overlayCounts,
        previousCount: previous.count,
        previousOverlaySignature: previous.signature,
        text: (await locator.textContent().catch(() => ''))?.trim() || ''
      }
      if (parentOverlay) await closeOverlay(page, parentOverlay)
      return { ...base, status: 'no-overlay', reason: JSON.stringify(diagnostic) }
    }
    const actual = await describeOverlay(overlay)
    await closeOverlay(page, overlay)
    const missingFragments = trigger.textFragments
      .filter((fragment) => fragment.length >= 2)
      .filter((fragment) => !actual.text.includes(fragment))
    if (actual.kind !== trigger.kind || missingFragments.length > 0) {
      return {
        ...base,
        actualKind: actual.kind,
        actualTitle: actual.title,
        status: 'mismatched-overlay',
        reason: JSON.stringify({
          expectedKind: trigger.kind,
          missingFragments,
          expectedTitle: trigger.title,
          actualTitle: actual.title
        })
      }
    }
    return {
      ...base,
      actualKind: actual.kind,
      actualTitle: actual.title,
      status: 'opened'
    }
  } catch (error) {
    const overlay = await currentOverlay(page)
    if (overlay) await closeOverlay(page, overlay)
    return {
      ...base,
      status: 'error',
      reason: error instanceof Error ? error.message : String(error)
    }
  }
}

async function attachReport(
  testInfo: TestInfo,
  results: SurfaceResult[],
  expectedDeclarations: Map<string, SurfaceDeclaration>,
  visited: Set<string>,
  browserErrors: string[]
): Promise<void> {
  const summary = results.reduce<Record<string, number>>((counts, result) => {
    counts[result.status] = (counts[result.status] || 0) + 1
    return counts
  }, {})
  const report = JSON.stringify(
    {
      browserErrors,
      inventory: inventory.totals,
      expectedDeclarations: [...expectedDeclarations.values()]
        .map((declaration) => ({
          declarationKey: declaration.declarationKey,
          file: path.relative(projectRoot, declaration.file).replace(/\\/g, '/'),
          kind: declaration.kind,
          line: declaration.line,
          state: declaration.state,
          title: declaration.title
        }))
        .sort((left, right) => left.declarationKey.localeCompare(right.declarationKey)),
      runId: surfaceRunId,
      shard: { index: surfaceShardIndex, total: surfaceShardTotal },
      summary,
      visited: [...visited].sort(),
      results
    },
    null,
    2
  )
  const evidenceDirectory = path.resolve(projectRoot, '../../.agentdocs/evidence')
  fs.mkdirSync(evidenceDirectory, { recursive: true })
  fs.writeFileSync(
    path.join(evidenceDirectory, `260823-page-dialog-surfaces-shard-${surfaceShardIndex}.json`),
    report
  )
  await testInfo.attach(`page-dialog-surfaces-shard-${surfaceShardIndex}.json`, {
    body: Buffer.from(report),
    contentType: 'application/json'
  })
}

const surfaceShardIndex = Number(process.env.E2E_SURFACE_SHARD_INDEX || 0)
const surfaceShardTotal = Number(process.env.E2E_SURFACE_SHARD_TOTAL || 1)
const surfaceRunId = process.env.E2E_SURFACE_RUN_ID?.trim() || 'single-shard'
const surfaceHandlerFilter = process.env.E2E_SURFACE_HANDLER?.trim() || ''
const publicViewComponents = [
  '/auth/login',
  '/auth/register',
  '/exception/403',
  '/exception/404',
  '/exception/500',
  '/index/index'
]

function reachableFilesFromComponents(components: string[]): Set<string> {
  const reachable = new Set<string>()
  const visit = (file: string) => {
    const normalized = path.normalize(file)
    if (reachable.has(normalized)) return
    reachable.add(normalized)
    const record = inventory.files.get(normalized)
    if (!record) return
    for (const dependency of record.dependencies) visit(dependency)
  }
  for (const component of components) {
    const entry = componentFile(inventory, projectRoot, component)
    if (entry) visit(entry)
  }
  return reachable
}

function assignedGroups(
  leaves: MenuLeaf[],
  applyShard = true
): Array<{ entry: string; leaves: MenuLeaf[] }> {
  const groups = new Map<string, MenuLeaf[]>()
  for (const leaf of leaves) {
    const entry = componentFile(inventory, projectRoot, leaf.component)
    if (!entry) continue
    const group = groups.get(entry) || []
    group.push(leaf)
    groups.set(entry, group)
  }
  return [...groups.entries()]
    .sort(([left], [right]) => left.localeCompare(right))
    .filter((_, index) => !applyShard || index % surfaceShardTotal === surfaceShardIndex)
    .map(([entry, groupedLeaves]) => ({ entry, leaves: groupedLeaves }))
}

async function exerciseGroups(
  page: Page,
  groups: Array<{ entry: string; leaves: MenuLeaf[] }>,
  results: SurfaceResult[],
  expectedDeclarations: Map<string, SurfaceDeclaration>,
  visited: Set<string>
): Promise<void> {
  for (const group of groups) {
    for (const declaration of componentDeclarations(inventory, group.entry)) {
      expectedDeclarations.set(declaration.declarationKey, declaration)
    }
    const available = componentTriggers(inventory, group.entry)
    const expected = surfaceHandlerFilter
      ? available.filter((trigger) => trigger.handler === surfaceHandlerFilter)
      : available
    const opened = new Set<string>()
    for (const leaf of group.leaves) {
      await navigateHash(page, leaf.route)
      visited.add(leaf.route)
      for (const trigger of expected) {
        if (opened.has(trigger.surfaceKey)) continue
        const result = await exerciseTrigger(page, leaf, trigger, available)
        results.push(result)
        if (result.status === 'opened') opened.add(trigger.surfaceKey)
        if (new URL(page.url()).hash !== `#${leaf.route}`) await navigateHash(page, leaf.route)
      }
    }
    for (const trigger of expected) {
      if (opened.has(trigger.surfaceKey)) continue
      if (results.some((result) => result.surfaceKey === trigger.surfaceKey)) continue
      const leaf = group.leaves[0]
      results.push({
        component: leaf.component,
        declarationKey: trigger.declarationKey,
        expectedKind: trigger.kind,
        file: path.relative(projectRoot, trigger.file).replace(/\\/g, '/'),
        handler: trigger.handler,
        label: trigger.label,
        reason: 'not-visible-in-component-routes',
        route: leaf.route,
        status: 'missing-trigger',
        surfaceKey: trigger.surfaceKey
      })
    }
  }
}

test.describe.configure({ mode: 'serial' })

test('@dialogs static Vue surface inventory is complete', async ({ page }, testInfo) => {
  void page
  const records = [...inventory.reachableFiles].map((file) => {
    const record = inventory.files.get(file)
    if (!record) throw new Error(`Missing reachable inventory record: ${file}`)
    return {
      file: path.relative(projectRoot, file).replace(/\\/g, '/'),
      ...record,
      dependencies: record.dependencies.map((dependency) =>
        path.relative(projectRoot, dependency).replace(/\\/g, '/')
      )
    }
  })
  await testInfo.attach('vue-surface-inventory.json', {
    body: Buffer.from(JSON.stringify({ totals: inventory.totals, files: records }, null, 2)),
    contentType: 'application/json'
  })
  const unlabeledTriggers = records.flatMap((record) =>
    record.declarations
      .filter((declaration) => {
        const candidates = record.triggers.filter(
          (trigger) => trigger.declarationKey === declaration.declarationKey
        )
        return candidates.length > 0 && candidates.every((trigger) => !trigger.label)
      })
      .map((declaration) => ({
        declarationKey: declaration.declarationKey,
        file: record.file,
        kind: declaration.kind
      }))
  )
  const mappedDeclarations = new Set(
    records.flatMap((record) => record.triggers.map((trigger) => trigger.declarationKey))
  )
  const unmappedDeclarations = records.flatMap((record) =>
    record.declarations
      .filter(
        (declaration) =>
          !mappedDeclarations.has(declaration.declarationKey) &&
          !manuallyExercisedDeclarationKeys.has(declaration.declarationKey)
      )
      .map((declaration) => ({
        declarationKey: declaration.declarationKey,
        file: record.file,
        kind: declaration.kind,
        line: declaration.line,
        state: declaration.state,
        title: declaration.title
      }))
  )
  const declaredKeys = new Set(
    records.flatMap((record) =>
      record.declarations.map((declaration) => declaration.declarationKey)
    )
  )
  const staleManualKeys = [...manuallyExercisedDeclarationKeys].filter(
    (declarationKey) => !declaredKeys.has(declarationKey)
  )
  expect(unlabeledTriggers, JSON.stringify(unlabeledTriggers, null, 2)).toEqual([])
  expect(unmappedDeclarations, JSON.stringify(unmappedDeclarations, null, 2)).toEqual([])
  expect(staleManualKeys, JSON.stringify(staleManualKeys, null, 2)).toEqual([])
  expect(inventory.totals).toEqual({
    dialogs: 93,
    drawers: 20,
    messageBoxes: 61,
    viewFiles: 77
  })

  const profitEntry = componentFile(inventory, projectRoot, '/waimao/finance/order-profits')
  expect(profitEntry).not.toBeNull()
  const profitTriggers = componentTriggers(inventory, profitEntry || '')
  const commissionDrawer = profitTriggers.find(
    (trigger) => trigger.handler === 'openCommissionDrawer' && trigger.kind === 'drawer'
  )
  const commissionDialog = profitTriggers.find(
    (trigger) => trigger.handler === 'openCommissionDialog' && trigger.kind === 'dialog'
  )
  expect(commissionDrawer).toBeDefined()
  expect(commissionDialog?.parentSurfaceKey).toBe(commissionDrawer?.surfaceKey)
})

test('@dialogs every reachable page surface opens in headed Chrome', async ({ page }, testInfo) => {
  const results: SurfaceResult[] = []
  const expectedDeclarations = new Map<string, SurfaceDeclaration>()
  const visited = new Set<string>()
  const browserErrors: string[] = []
  page.on('pageerror', (error) => browserErrors.push(error.message))
  page.on('response', (response) => {
    if (response.status() >= 500) {
      browserErrors.push(`${response.status()} ${response.request().method()} ${response.url()}`)
    }
  })
  await resetAndLogin(page)

  const platformLeaves: MenuLeaf[] = [
    { route: '/platform/selector', component: 'platform/selector/index' },
    { route: '/platform/dashboard', component: 'platform/dashboard/index' },
    { route: '/platform/tenants', component: 'platform/tenants/index' },
    { route: '/platform/packages', component: 'platform/packages/index' },
    { route: '/platform/settings', component: 'platform/settings/index' },
    { route: '/platform/maintenance', component: 'platform/maintenance/index' },
    {
      route: '/platform/operation-log',
      component: 'platform/operation-log/index'
    }
  ]
  if (surfaceShardIndex === 0) {
    await exerciseGroups(
      page,
      assignedGroups(platformLeaves, false),
      results,
      expectedDeclarations,
      visited
    )
  }

  await navigateHash(page, '/platform/selector')
  const tenantKeyword = requiredEnvironment('E2E_TENANT_KEYWORD')
  await page.getByPlaceholder('搜索商户名称/编码/联系人').fill(tenantKeyword)
  await page.getByRole('button', { name: '搜索', exact: true }).click()
  const menusResponse = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/system/menus' && response.status() === 200,
    { timeout: 60_000 }
  )
  await page
    .getByRole('row')
    .filter({ hasText: tenantKeyword })
    .getByRole('button', { name: '进入商户', exact: true })
    .click()
  await expect(page).toHaveURL(/#\/waimao\/workbench\/dashboard/, {
    timeout: 60_000
  })
  const leaves = menuLeaves(unwrapMenus(await (await menusResponse).json()))
  expect(leaves.length).toBeGreaterThanOrEqual(Number(process.env.E2E_MIN_MENU_PAGES || 80))

  const reachableViewFiles = reachableFilesFromComponents([
    ...publicViewComponents,
    ...platformLeaves.map((leaf) => leaf.component),
    ...leaves.map((leaf) => leaf.component)
  ])
  const unreachableViewFiles = [...inventory.viewFiles]
    .filter((file) => !reachableViewFiles.has(file))
    .map((file) => path.relative(projectRoot, file).replace(/\\/g, '/'))
    .sort()
  expect(unreachableViewFiles, JSON.stringify(unreachableViewFiles, null, 2)).toEqual([])

  await exerciseGroups(page, assignedGroups(leaves), results, expectedDeclarations, visited)

  await attachReport(testInfo, results, expectedDeclarations, visited, browserErrors)
  const openedKeys = new Set(
    results.filter((result) => result.status === 'opened').map((result) => result.surfaceKey)
  )
  const failures = [
    ...new Map(
      results
        .filter((result) => result.status !== 'opened' && !openedKeys.has(result.surfaceKey))
        .map((result) => [result.surfaceKey, result])
    ).values()
  ]
  expect(browserErrors).toEqual([])
  if (surfaceShardTotal === 1) {
    expect(failures, JSON.stringify(failures.slice(0, 20), null, 2)).toEqual([])
  }
  expect(visited.size).toBeGreaterThan(0)
})
