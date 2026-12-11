import fs from 'node:fs'
import path from 'node:path'
import { parse } from '@vue/compiler-sfc'
import ts from 'typescript'

type TemplateProp = {
  type: number
  name: string
  value?: { content?: string }
  arg?: { content?: string }
  exp?: { content?: string }
}

type TemplateNode = {
  type: number
  tag?: string
  content?: string | { content?: string }
  props?: TemplateProp[]
  children?: TemplateNode[]
  loc?: { start?: { line?: number } }
}

type FunctionEffects = {
  calls: Set<string>
  opens: Set<string>
  messageBoxes: Set<string>
}

type SurfaceClickable = {
  expression: string
  label: string
  parentState: string
  selector: string
}

type SurfaceBinding = {
  componentFile: string
  sourceState: string
}

type StateTrigger = Omit<
  SurfaceTrigger,
  'declarationKey' | 'kind' | 'surfaceKey' | 'textFragments' | 'title'
> & {
  state: string
}

export type SurfaceKind = 'dialog' | 'drawer' | 'messagebox'

export type SurfaceDeclaration = {
  declarationKey: string
  file: string
  kind: SurfaceKind
  line: number
  state: string
  textFragments: string[]
  title: string
}

export type SurfaceTrigger = {
  declarationKey: string
  file: string
  handler: string
  hasArguments: boolean
  kind: SurfaceKind
  label: string
  parentSurfaceKey?: string
  selector: string
  surfaceKey: string
  textFragments: string[]
  title: string
}

export type VueSurfaceFile = {
  bindings: SurfaceBinding[]
  component: string
  declarations: SurfaceDeclaration[]
  dependencies: string[]
  dialogCount: number
  drawerCount: number
  messageBoxCount: number
  stateTriggers: StateTrigger[]
  triggers: SurfaceTrigger[]
}

export type VueSurfaceInventory = {
  files: Map<string, VueSurfaceFile>
  reachableFiles: Set<string>
  viewFiles: Set<string>
  totals: {
    dialogs: number
    drawers: number
    messageBoxes: number
    viewFiles: number
  }
}

function walkVueFiles(directory: string): string[] {
  const files: string[] = []
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const absolute = path.join(directory, entry.name)
    if (entry.isDirectory()) files.push(...walkVueFiles(absolute))
    else if (entry.isFile() && entry.name.endsWith('.vue')) files.push(absolute)
  }
  return files.sort()
}

function normalizeState(expression: string): string {
  return expression
    .replace(/\?\./g, '.')
    .replace(/\.value(?=\.|$)/g, '')
    .replace(/\s+/g, '')
}

function expressionText(node: ts.Expression): string {
  if (ts.isIdentifier(node)) return node.text
  if (ts.isPropertyAccessExpression(node)) {
    return `${expressionText(node.expression)}.${node.name.text}`
  }
  if (ts.isElementAccessExpression(node) && node.argumentExpression) {
    return `${expressionText(node.expression)}.${node.argumentExpression.getText()}`
  }
  return node.getText()
}

function staticStringFragments(node: ts.Expression | undefined): string[] {
  if (!node) return []
  if (ts.isStringLiteralLike(node)) return node.text.trim() ? [node.text.trim()] : []
  if (ts.isTemplateExpression(node)) {
    return [node.head.text, ...node.templateSpans.map((span) => span.literal.text)]
      .map((value) => value.trim())
      .filter(Boolean)
  }
  if (ts.isBinaryExpression(node) && node.operatorToken.kind === ts.SyntaxKind.PlusToken) {
    return [...staticStringFragments(node.left), ...staticStringFragments(node.right)]
  }
  return []
}

function isMessageBoxCall(node: ts.Node): node is ts.CallExpression {
  if (!ts.isCallExpression(node) || !ts.isPropertyAccessExpression(node.expression)) return false
  const owner = expressionText(node.expression.expression)
  return owner === 'ElMessageBox' || owner.startsWith('ElMessageBox.')
}

function analyzeScript(
  source: string,
  file: string,
  fileKey: string
): { declarations: SurfaceDeclaration[]; effects: Map<string, FunctionEffects> } {
  const sourceFile = ts.createSourceFile(
    file,
    source,
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TSX
  )
  const functionNodes = new Map<string, ts.Node>()
  for (const statement of sourceFile.statements) {
    if (ts.isFunctionDeclaration(statement) && statement.name) {
      functionNodes.set(statement.name.text, statement)
    }
    if (!ts.isVariableStatement(statement)) continue
    for (const declaration of statement.declarationList.declarations) {
      if (
        ts.isIdentifier(declaration.name) &&
        declaration.initializer &&
        (ts.isArrowFunction(declaration.initializer) ||
          ts.isFunctionExpression(declaration.initializer))
      ) {
        functionNodes.set(declaration.name.text, declaration.initializer)
      }
    }
  }

  const messageCalls: ts.CallExpression[] = []
  const collectMessageCalls = (node: ts.Node) => {
    if (isMessageBoxCall(node)) messageCalls.push(node)
    ts.forEachChild(node, collectMessageCalls)
  }
  collectMessageCalls(sourceFile)

  const ownerByStart = new Map<number, string>()
  for (const [name, node] of functionNodes) {
    const visit = (child: ts.Node) => {
      if (isMessageBoxCall(child)) ownerByStart.set(child.getStart(sourceFile), name)
      ts.forEachChild(child, visit)
    }
    ts.forEachChild(node, visit)
  }

  const ownerTotals = new Map<string, number>()
  for (const call of messageCalls) {
    const owner = ownerByStart.get(call.getStart(sourceFile)) || 'top-level'
    ownerTotals.set(owner, (ownerTotals.get(owner) || 0) + 1)
  }
  const ownerIndexes = new Map<string, number>()
  const declarationByStart = new Map<number, SurfaceDeclaration>()
  const declarations = messageCalls.map((call) => {
    const start = call.getStart(sourceFile)
    const owner = ownerByStart.get(start) || 'top-level'
    const index = (ownerIndexes.get(owner) || 0) + 1
    ownerIndexes.set(owner, index)
    const baseKey = `${fileKey}:messagebox:${owner}`
    const declaration: SurfaceDeclaration = {
      declarationKey: ownerTotals.get(owner) === 1 ? baseKey : `${baseKey}:${index}`,
      file,
      kind: 'messagebox',
      line: sourceFile.getLineAndCharacterOfPosition(start).line + 1,
      state: owner,
      textFragments: [
        ...staticStringFragments(call.arguments[0]),
        ...staticStringFragments(call.arguments[1])
      ],
      title: staticStringFragments(call.arguments[1]).join(' ')
    }
    declarationByStart.set(start, declaration)
    return declaration
  })

  const effects = new Map<string, FunctionEffects>()

  const inspect = (name: string, node: ts.Node) => {
    const effect: FunctionEffects = {
      calls: new Set(),
      opens: new Set(),
      messageBoxes: new Set()
    }
    const visit = (child: ts.Node) => {
      if (ts.isBinaryExpression(child) && child.operatorToken.kind === ts.SyntaxKind.EqualsToken) {
        if (child.right.kind === ts.SyntaxKind.TrueKeyword) {
          effect.opens.add(normalizeState(child.left.getText(sourceFile)))
        }
      }
      if (ts.isCallExpression(child)) {
        if (ts.isIdentifier(child.expression)) effect.calls.add(child.expression.text)
        const messageBox = declarationByStart.get(child.getStart(sourceFile))
        if (messageBox) effect.messageBoxes.add(messageBox.declarationKey)
        if (ts.isPropertyAccessExpression(child.expression)) {
          const owner = expressionText(child.expression.expression)
          const method = child.expression.name.text
          if (/^(open|show)$/.test(method)) effect.opens.add(normalizeState(owner))
        }
      }
      ts.forEachChild(child, visit)
    }
    ts.forEachChild(node, visit)
    effects.set(name, effect)
  }

  for (const [name, node] of functionNodes) inspect(name, node)

  let changed = true
  while (changed) {
    changed = false
    for (const effect of effects.values()) {
      for (const called of effect.calls) {
        const nested = effects.get(called)
        if (!nested) continue
        for (const messageBox of nested.messageBoxes) {
          if (!effect.messageBoxes.has(messageBox)) {
            effect.messageBoxes.add(messageBox)
            changed = true
          }
        }
        for (const opened of nested.opens) {
          if (!effect.opens.has(opened)) {
            effect.opens.add(opened)
            changed = true
          }
        }
      }
    }
  }

  return { declarations, effects }
}

function attribute(node: TemplateNode, name: string): string {
  for (const prop of node.props || []) {
    if (prop.type === 6 && prop.name === name) return prop.value?.content || ''
    if (prop.type === 7 && prop.name === 'bind' && prop.arg?.content === name) {
      return prop.exp?.content || ''
    }
  }
  return ''
}

function staticAttribute(node: TemplateNode, name: string): string {
  for (const prop of node.props || []) {
    if (prop.type === 6 && prop.name === name) return prop.value?.content || ''
  }
  return ''
}

function directive(node: TemplateNode, name: string, argument = ''): string {
  for (const prop of node.props || []) {
    if (prop.type !== 7 || prop.name !== name) continue
    if (argument && prop.arg?.content !== argument) continue
    return prop.exp?.content || ''
  }
  return ''
}

function staticText(node: TemplateNode): string {
  if (node.type === 2 && typeof node.content === 'string') return node.content
  return (node.children || []).map(staticText).join(' ').replace(/\s+/g, ' ').trim()
}

function handlerName(expression: string): string {
  const direct = expression.match(/^\s*([A-Za-z_$][\w$]*)/)
  if (direct) return direct[1]
  const nested = expression.match(/\b([A-Za-z_$][\w$]*)\s*\(/)
  return nested?.[1] || ''
}

function resolvedEffects(
  expression: string,
  effects: Map<string, FunctionEffects>
): FunctionEffects {
  const resolved: FunctionEffects = {
    calls: new Set(),
    opens: new Set(),
    messageBoxes: new Set()
  }
  const merge = (effect: FunctionEffects | undefined) => {
    if (!effect) return
    for (const call of effect.calls) resolved.calls.add(call)
    for (const opened of effect.opens) resolved.opens.add(opened)
    for (const messageBox of effect.messageBoxes) resolved.messageBoxes.add(messageBox)
  }

  merge(effects.get(handlerName(expression)))
  for (const match of expression.matchAll(/\b([A-Za-z_$][\w$]*)\s*\(/g)) {
    merge(effects.get(match[1]))
  }
  for (const match of expression.matchAll(
    /([A-Za-z_$][\w$]*(?:\??\.[A-Za-z_$][\w$]*)*)\s*=\s*true\b/g
  )) {
    resolved.opens.add(normalizeState(match[1]))
  }
  for (const match of expression.matchAll(
    /([A-Za-z_$][\w$]*(?:\??\.[A-Za-z_$][\w$]*)*)\??\.(?:open|show)\s*\(/g
  )) {
    resolved.opens.add(normalizeState(match[1]))
  }
  return resolved
}

function scriptButtonClickables(source: string, file: string): SurfaceClickable[] {
  const sourceFile = ts.createSourceFile(
    file,
    source,
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TSX
  )
  const clickables: SurfaceClickable[] = []
  const firstStaticString = (node: ts.Node | undefined): string => {
    if (!node) return ''
    if (ts.isStringLiteralLike(node)) return node.text.trim()
    let value = ''
    ts.forEachChild(node, (child) => {
      if (!value) value = firstStaticString(child)
    })
    return value
  }
  const visit = (node: ts.Node) => {
    if (
      ts.isCallExpression(node) &&
      ts.isIdentifier(node.expression) &&
      node.expression.text === 'h' &&
      node.arguments[0]?.getText(sourceFile) === 'ElButton' &&
      node.arguments[1] &&
      ts.isObjectLiteralExpression(node.arguments[1])
    ) {
      const onClick = node.arguments[1].properties.find(
        (property): property is ts.PropertyAssignment =>
          ts.isPropertyAssignment(property) && property.name.getText(sourceFile) === 'onClick'
      )
      if (onClick) {
        clickables.push({
          expression: onClick.initializer.getText(sourceFile),
          label: firstStaticString(node.arguments[2]),
          parentState: '',
          selector: 'button'
        })
      }
    }
    ts.forEachChild(node, visit)
  }
  visit(sourceFile)
  return clickables
}

function selectorHint(node: TemplateNode): string {
  const className = staticAttribute(node, 'class')
    .split(/\s+/)
    .filter(Boolean)
    .map((name) => `.${name.replace(/[^A-Za-z0-9_-]/g, '')}`)
    .join('')
  if (className) return className
  const role = staticAttribute(node, 'role')
  if (role) return `[role="${role}"]`
  const tag = (node.tag || '').toLowerCase()
  if (tag === 'elbutton') return 'button'
  if (tag === 'eltag') return '.el-tag'
  return /^[a-z][a-z0-9-]*$/.test(tag) ? tag : ''
}

function resolveVueImport(importer: string, specifier: string, sourceRoot: string): string | null {
  let candidate = ''
  if (specifier.startsWith('@/')) candidate = path.join(sourceRoot, specifier.slice(2))
  else if (specifier.startsWith('.')) candidate = path.resolve(path.dirname(importer), specifier)
  else return null

  for (const value of [candidate, `${candidate}.vue`, path.join(candidate, 'index.vue')]) {
    if (value.endsWith('.vue') && fs.existsSync(value) && fs.statSync(value).isFile()) {
      return path.normalize(value)
    }
  }
  return null
}

function vueDependencies(source: string, file: string, sourceRoot: string): string[] {
  const sourceFile = ts.createSourceFile(
    file,
    source,
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TSX
  )
  const dependencies: string[] = []
  for (const statement of sourceFile.statements) {
    if (!ts.isImportDeclaration(statement) || !ts.isStringLiteral(statement.moduleSpecifier))
      continue
    const resolved = resolveVueImport(file, statement.moduleSpecifier.text, sourceRoot)
    if (resolved) dependencies.push(resolved)
  }
  return [...new Set(dependencies)]
}

function vueImportBindings(source: string, file: string, sourceRoot: string): Map<string, string> {
  const sourceFile = ts.createSourceFile(
    file,
    source,
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TSX
  )
  const bindings = new Map<string, string>()
  for (const statement of sourceFile.statements) {
    if (!ts.isImportDeclaration(statement) || !ts.isStringLiteral(statement.moduleSpecifier)) {
      continue
    }
    const resolved = resolveVueImport(file, statement.moduleSpecifier.text, sourceRoot)
    if (!resolved || !statement.importClause) continue
    if (statement.importClause.name) bindings.set(statement.importClause.name.text, resolved)
    const namedBindings = statement.importClause.namedBindings
    if (namedBindings && ts.isNamedImports(namedBindings)) {
      for (const element of namedBindings.elements) bindings.set(element.name.text, resolved)
    }
  }
  return bindings
}

function analyzeFile(file: string, sourceRoot: string): VueSurfaceFile {
  const raw = fs.readFileSync(file, 'utf8')
  const descriptor = parse(raw, { filename: file }).descriptor
  const script = [descriptor.script?.content || '', descriptor.scriptSetup?.content || ''].join(
    '\n'
  )
  const sourceRelative = path.relative(sourceRoot, file).replace(/\\/g, '/')
  const relative = sourceRelative.startsWith('views/')
    ? sourceRelative.slice('views/'.length)
    : sourceRelative
  const fileKey = `src/${sourceRelative}`
  const scriptAnalysis = analyzeScript(script, file, fileKey)
  const effects = scriptAnalysis.effects
  const root = descriptor.template?.ast as unknown as TemplateNode | undefined
  const importBindings = vueImportBindings(script, file, sourceRoot)
  const normalizedImportBindings = new Map(
    [...importBindings].map(([name, dependency]) => [
      name.replace(/-/g, '').toLowerCase(),
      dependency
    ])
  )
  const bindings: SurfaceBinding[] = []
  const rawOverlays: Array<{
    kind: Exclude<SurfaceKind, 'messagebox'>
    line: number
    state: string
    title: string
  }> = []
  const clickables: SurfaceClickable[] = []

  const visit = (node: TemplateNode, parentState = '') => {
    let childParentState = parentState
    if (node.type === 1 && node.tag) {
      const tag = node.tag.toLowerCase().replace(/-/g, '')
      const kind = tag === 'eldialog' ? 'dialog' : tag === 'eldrawer' ? 'drawer' : null
      if (kind) {
        const state =
          directive(node, 'model') ||
          attribute(node, 'model-value') ||
          attribute(node, 'visible') ||
          (tag === 'eldialog' || tag === 'eldrawer' ? '' : attribute(node, 'ref'))
        childParentState = normalizeState(state)
        rawOverlays.push({
          kind,
          line: node.loc?.start?.line || 0,
          state: childParentState,
          title: staticAttribute(node, 'title')
        })
      }
      const dependency = normalizedImportBindings.get(tag)
      if (dependency) {
        const sourceState = normalizeState(
          directive(node, 'model') ||
            attribute(node, 'model-value') ||
            attribute(node, 'visible') ||
            staticAttribute(node, 'ref')
        )
        if (sourceState) {
          bindings.push({ componentFile: dependency, sourceState })
          childParentState = sourceState
        }
      }
      const click = directive(node, 'on', 'click')
      if (click) {
        clickables.push({
          expression: click,
          label:
            staticText(node) ||
            staticAttribute(node, 'aria-label') ||
            staticAttribute(node, 'title'),
          parentState,
          selector: selectorHint(node)
        })
      }
    }
    for (const child of node.children || []) visit(child, childParentState)
  }
  if (root) visit(root)
  clickables.push(...scriptButtonClickables(script, file))

  const overlayTotals = new Map<string, number>()
  for (const overlay of rawOverlays) {
    const baseKey = `${fileKey}:${overlay.kind}:${overlay.state || 'anonymous'}`
    overlayTotals.set(baseKey, (overlayTotals.get(baseKey) || 0) + 1)
  }
  const overlayIndexes = new Map<string, number>()
  const overlays: SurfaceDeclaration[] = rawOverlays.map((overlay) => {
    const baseKey = `${fileKey}:${overlay.kind}:${overlay.state || 'anonymous'}`
    const index = (overlayIndexes.get(baseKey) || 0) + 1
    overlayIndexes.set(baseKey, index)
    return {
      declarationKey: overlayTotals.get(baseKey) === 1 ? baseKey : `${baseKey}:${index}`,
      file,
      kind: overlay.kind,
      line: overlay.line,
      state: overlay.state,
      textFragments: overlay.title ? [overlay.title] : [],
      title: overlay.title
    }
  })
  const declarations = [...overlays, ...scriptAnalysis.declarations]
  const declarationByKey = new Map(
    declarations.map((declaration) => [declaration.declarationKey, declaration])
  )
  const parentSurfaceKey = (state: string): string | undefined => {
    if (!state) return undefined
    return overlays.find((surface) => surface.state === state)?.declarationKey || `state:${state}`
  }

  const triggers: SurfaceTrigger[] = []
  const stateTriggers: StateTrigger[] = []
  for (const clickable of clickables) {
    const handler = handlerName(clickable.expression)
    const effect = resolvedEffects(clickable.expression, effects)
    for (const declarationKey of effect.messageBoxes) {
      const declaration = declarationByKey.get(declarationKey)
      if (!declaration) continue
      triggers.push({
        declarationKey,
        file,
        handler,
        hasArguments: /\(\s*[^)]/.test(clickable.expression),
        kind: 'messagebox',
        label: clickable.label,
        parentSurfaceKey: parentSurfaceKey(clickable.parentState),
        selector: clickable.selector,
        surfaceKey: declarationKey,
        textFragments: declaration.textFragments,
        title: declaration.title
      })
    }
    for (const state of effect.opens) {
      stateTriggers.push({
        file,
        handler,
        hasArguments: /\(\s*[^)]/.test(clickable.expression),
        label: clickable.label,
        parentSurfaceKey: parentSurfaceKey(clickable.parentState),
        selector: clickable.selector,
        state
      })
    }
    for (const overlay of overlays) {
      if (!overlay.state || !effect.opens.has(overlay.state)) continue
      triggers.push({
        declarationKey: overlay.declarationKey,
        file,
        handler,
        hasArguments: /\(\s*[^)]/.test(clickable.expression),
        kind: overlay.kind,
        label: clickable.label,
        parentSurfaceKey: parentSurfaceKey(clickable.parentState),
        selector: clickable.selector,
        surfaceKey: overlay.declarationKey,
        textFragments: overlay.textFragments,
        title: overlay.title
      })
    }
  }

  return {
    bindings,
    component: relative.replace(/\.vue$/, ''),
    declarations,
    dependencies: vueDependencies(script, file, sourceRoot),
    dialogCount: overlays.filter((surface) => surface.kind === 'dialog').length,
    drawerCount: overlays.filter((surface) => surface.kind === 'drawer').length,
    messageBoxCount: scriptAnalysis.declarations.length,
    stateTriggers,
    triggers
  }
}

export function buildVueSurfaceInventory(projectRoot: string): VueSurfaceInventory {
  const sourceRoot = path.join(projectRoot, 'src')
  const viewRoot = path.join(sourceRoot, 'views')
  const files = new Map<string, VueSurfaceFile>()
  for (const file of walkVueFiles(sourceRoot)) {
    files.set(path.normalize(file), analyzeFile(path.normalize(file), sourceRoot))
  }
  for (const record of files.values()) {
    for (const binding of record.bindings) {
      const target = files.get(path.normalize(binding.componentFile))
      if (!target) continue
      const targetOverlays = target.declarations.filter(
        (declaration) => declaration.kind === 'dialog' || declaration.kind === 'drawer'
      )
      if (targetOverlays.length !== 1) continue
      const declaration = targetOverlays[0]
      for (const trigger of record.triggers) {
        if (trigger.parentSurfaceKey === `state:${binding.sourceState}`) {
          trigger.parentSurfaceKey = declaration.declarationKey
        }
      }
      for (const trigger of record.stateTriggers) {
        if (trigger.parentSurfaceKey === `state:${binding.sourceState}`) {
          trigger.parentSurfaceKey = declaration.declarationKey
        }
      }
      for (const candidate of record.stateTriggers.filter(
        (trigger) => trigger.state === binding.sourceState
      )) {
        record.triggers.push({
          declarationKey: declaration.declarationKey,
          file: declaration.file,
          handler: candidate.handler,
          hasArguments: candidate.hasArguments,
          kind: declaration.kind,
          label: candidate.label,
          parentSurfaceKey: candidate.parentSurfaceKey,
          selector: candidate.selector,
          surfaceKey: declaration.declarationKey,
          textFragments: declaration.textFragments,
          title: declaration.title
        })
      }
    }
  }
  const viewFiles = walkVueFiles(viewRoot).map(path.normalize)
  const reachableFiles = new Set<string>()
  const visit = (file: string) => {
    const normalized = path.normalize(file)
    if (reachableFiles.has(normalized)) return
    reachableFiles.add(normalized)
    const record = files.get(normalized)
    if (!record) return
    for (const dependency of record.dependencies) visit(dependency)
  }
  for (const file of viewFiles) visit(file)
  const records = [...reachableFiles]
    .map((file) => files.get(file))
    .filter((record): record is VueSurfaceFile => Boolean(record))
  return {
    files,
    reachableFiles,
    viewFiles: new Set(viewFiles),
    totals: {
      dialogs: records.reduce((sum, record) => sum + record.dialogCount, 0),
      drawers: records.reduce((sum, record) => sum + record.drawerCount, 0),
      messageBoxes: records.reduce((sum, record) => sum + record.messageBoxCount, 0),
      viewFiles: viewFiles.length
    }
  }
}

export function componentFile(
  inventory: VueSurfaceInventory,
  projectRoot: string,
  component: string
): string | null {
  const normalized = component
    .replace(/^\/+/, '')
    .replace(/^views\//, '')
    .replace(/\.vue$/, '')
  const candidates = [
    path.join(projectRoot, 'src/views', `${normalized}.vue`),
    path.join(projectRoot, 'src/views', normalized, 'index.vue')
  ]
  return candidates.map(path.normalize).find((candidate) => inventory.files.has(candidate)) || null
}

export function componentTriggers(
  inventory: VueSurfaceInventory,
  entryFile: string
): SurfaceTrigger[] {
  const found: SurfaceTrigger[] = []
  const visited = new Set<string>()
  const visit = (file: string) => {
    const normalized = path.normalize(file)
    if (visited.has(normalized)) return
    visited.add(normalized)
    const record = inventory.files.get(normalized)
    if (!record) return
    found.push(...record.triggers)
    for (const dependency of record.dependencies) visit(dependency)
  }
  visit(entryFile)
  const parentSurfaceKeys = new Set(
    found.map((trigger) => trigger.parentSurfaceKey).filter((key): key is string => Boolean(key))
  )
  const unique = new Map<string, SurfaceTrigger>()
  for (const trigger of found) {
    const current = unique.get(trigger.declarationKey)
    const prefersContext = parentSurfaceKeys.has(trigger.surfaceKey)
    const triggerScore =
      Number(Boolean(trigger.label)) * 4 +
      Number(Boolean(trigger.selector)) * 2 +
      Number(prefersContext ? trigger.hasArguments : !trigger.hasArguments)
    const currentScore = current
      ? Number(Boolean(current.label)) * 4 +
        Number(Boolean(current.selector)) * 2 +
        Number(prefersContext ? current.hasArguments : !current.hasArguments)
      : -1
    if (!current || triggerScore >= currentScore) unique.set(trigger.declarationKey, trigger)
  }
  return [...unique.values()]
}

export function componentDeclarations(
  inventory: VueSurfaceInventory,
  entryFile: string
): SurfaceDeclaration[] {
  const found = new Map<string, SurfaceDeclaration>()
  const visited = new Set<string>()
  const visit = (file: string) => {
    const normalized = path.normalize(file)
    if (visited.has(normalized)) return
    visited.add(normalized)
    const record = inventory.files.get(normalized)
    if (!record) return
    for (const declaration of record.declarations) {
      found.set(declaration.declarationKey, declaration)
    }
    for (const dependency of record.dependencies) visit(dependency)
  }
  visit(entryFile)
  return [...found.values()]
}
