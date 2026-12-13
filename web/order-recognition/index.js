const CODE_HEADERS = new Set([
  'sku',
  'code',
  'item',
  'itemcode',
  'barcode',
  '商品编码',
  '商品编号',
  '产品编号',
  '货号',
  '规格货号',
  '条码',
  '条形码',
  '物料编码',
  '编码'
])

const QTY_HEADERS = new Set([
  'qty',
  'quantity',
  '数量',
  '订货数量',
  '采购数量',
  '订购数量',
  '要货数量',
  '件数'
])

const UNIT_HEADERS = new Set(['unit', 'uom', '单位', '订货单位', '计量单位', '包装单位'])

const FOOTER_PREFIX =
  /^(?:合计|总计|小计|总数量|总金额|大写|制单|制单人|审核|审批|签字|备注|说明|收货人|收货地址|联系人|电话|日期|单号|订单号|采购单号|供应商|客户|total|subtotal|grand\s*total|remark|note|date|address)[:：\s]?/i

const DECORATIVE_RULE = /^[-=_—─━=~*·•.|,\s]+$/

function toHalfWidth(input) {
  let out = ''
  for (let i = 0; i < input.length; i++) {
    const code = input.charCodeAt(i)
    if (code === 0x3000) out += ' '
    else if (code >= 0xff01 && code <= 0xff5e) out += String.fromCharCode(code - 0xfee0)
    else out += input[i]
  }
  return out
}

function stripNumericCommas(line) {
  return line.replace(/(?<!\d)(\d{1,3}(?:,\d{3})+)(?!\d)/g, (match) => match.replaceAll(',', ''))
}

function splitCells(line) {
  const cleaned = stripNumericCommas(line)
  if (cleaned.includes('\t')) return cleaned.split('\t').map((c) => c.trim())
  if (cleaned.includes('|')) {
    return cleaned
      .split('|')
      .map((c) => c.trim())
      .filter(
        (_, idx, arr) =>
          !(idx === 0 && arr[0] === '') && !(idx === arr.length - 1 && arr[arr.length - 1] === '')
      )
  }
  if (cleaned.includes(',')) return cleaned.split(',').map((c) => c.trim())
  return cleaned.split(/\s+/).map((c) => c.trim()).filter(Boolean)
}

function headerKey(cell) {
  return cell.toLowerCase().replace(/[\s/()（）:：_-]+/g, '')
}

function detectTableHeader(cells) {
  if (cells.length < 2) return null
  let codeIdx = -1
  let qtyIdx = -1
  let unitIdx = -1
  for (let i = 0; i < cells.length; i++) {
    const key = headerKey(cells[i])
    if (codeIdx < 0 && CODE_HEADERS.has(key)) codeIdx = i
    else if (qtyIdx < 0 && QTY_HEADERS.has(key)) qtyIdx = i
    else if (unitIdx < 0 && UNIT_HEADERS.has(key)) unitIdx = i
  }
  if (codeIdx < 0 || qtyIdx < 0) return null
  return { codeIdx, qtyIdx, unitIdx, cols: cells.length }
}

function normalizeQtyAndUnit(qtyCell, unitCell) {
  let qty = String(qtyCell ?? '').trim().replace(/^[x×*]\s*/i, '')
  let unit = String(unitCell ?? '').trim()
  const glued = qty.match(/^(\d{1,6})\s*([\u4e00-\u9fa5a-zA-Z]{1,12})$/)
  if (glued) {
    qty = glued[1]
    if (!unit) unit = glued[2]
  }
  return { qty, unit }
}

/**
 * Normalize raw PDF text / OCR output into clean CSV rows (`SKU[,UNIT],QTY`).
 * Handles full-width characters, thousand-separator quantities, multi-column PO tables,
 * and glued `<qty><unit>` OCR tokens while preserving leading zeros and malformed rows.
 */
export function normalizeOrderText(rawText) {
  const rawLines = String(rawText ?? '').split(/\r\n?|\n/)
  const out = []
  let tableHeader = null

  for (const rawLine of rawLines) {
    const normalized = toHalfWidth(rawLine)
      .replaceAll('，', ',')
      .replaceAll('；', ',')
      .replaceAll('｜', '|')
      .trim()
    if (!normalized || DECORATIVE_RULE.test(normalized)) continue

    const cells = splitCells(normalized)
    if (!cells.length) continue

    const detected = detectTableHeader(cells)
    if (detected) {
      tableHeader = detected
      continue
    }

    if (tableHeader) {
      if (FOOTER_PREFIX.test(normalized)) {
        tableHeader = null
        continue
      }
      const needed = Math.max(tableHeader.codeIdx, tableHeader.qtyIdx) + 1
      if (cells.length >= needed) {
        const code = cells[tableHeader.codeIdx]
        const rawUnit =
          tableHeader.unitIdx >= 0 && tableHeader.unitIdx < cells.length
            ? cells[tableHeader.unitIdx]
            : ''
        const { qty, unit } = normalizeQtyAndUnit(cells[tableHeader.qtyIdx], rawUnit)
        if (code && qty) {
          out.push(unit ? `${code},${unit},${qty}` : `${code},${qty}`)
          continue
        }
      }
      out.push(cells.join(','))
      continue
    }

    if (cells.length === 2) {
      const { qty, unit } = normalizeQtyAndUnit(cells[1], '')
      if (unit && /^\d{1,6}$/.test(qty)) {
        out.push(`${cells[0]},${unit},${qty}`)
        continue
      }
      out.push(`${cells[0]},${qty}`)
      continue
    }

    if (cells.length === 3 && /^[x×*]$/i.test(cells[1])) {
      const { qty, unit } = normalizeQtyAndUnit(cells[2], '')
      out.push(unit ? `${cells[0]},${unit},${qty}` : `${cells[0]},${qty}`)
      continue
    }

    out.push(cells.join(','))
  }

  return out.join('\n')
}

// Only editable text leaves the browser, after the operator requests validation.
export async function readOrder(file) {
  if (!file.size || file.size > 5 * 1024 * 1024)
    throw new Error('请选择非空且不超过 5 MB 的采购单')

  let worker
  let pdf
  const lines = []
  const scan = async (canvas) => {
    worker ??= await (await import('./ocr.js')).createReader()
    let timer
    try {
      const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new RangeError('识别超时，请缩小图片或改用表格模板')), 60000)
      })
      const { data } = await Promise.race([worker.recognize(canvas), timeout])
      return data.text
    } finally {
      clearTimeout(timer)
    }
  }
  try {
    if (/\.pdf$/i.test(file.name)) {
      const { PDFiumWorkerClient } = await import('@hyzyla/pdfium/worker')
      const { default: url } = await import('@hyzyla/pdfium/pdfium.wasm?url')
      pdf = await PDFiumWorkerClient.spawn({ wasmUrl: new URL(url, location.href).href })
      const doc = await pdf.loadDocument(new Uint8Array(await file.arrayBuffer()))
      const count = await doc.getPageCount()
      if (count > 5)
        throw new RangeError('每次最多识别 5 页，请拆分 PDF 后重试')
      for (let i = 0; i < count; i++) {
        const page = await doc.getPage(i)
        try {
          let text = await page.getText()
          if (!text.trim()) {
            const { originalWidth, originalHeight } = await page.getOriginalSize()
            const longest = Math.max(originalWidth, originalHeight)
            if (!Number.isFinite(longest) || Math.min(originalWidth, originalHeight) <= 0)
              throw new RangeError(`第 ${i + 1} 页尺寸异常，请重新导出 PDF`)
            const scale = Math.min(3, 2400 / longest)
            const image = await page.render({ scale, colorSpace: 'RGBA' })
            const canvas = document.createElement('canvas')
            canvas.width = image.width
            canvas.height = image.height
            canvas.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(image.data), image.width, image.height), 0, 0)
            text = await scan(canvas)
          }
          if (!text.trim())
            throw new RangeError(`第 ${i + 1} 页未识别到文字，请检查原件或改用模板`)
          lines.push(text)
        } finally {
          await page.close()
        }
      }
    } else {
      const image = await createImageBitmap(file)
      try {
        const scale = Math.min(1, 2400 / Math.max(image.width, image.height))
        const canvas = document.createElement('canvas')
        canvas.width = Math.round(image.width * scale)
        canvas.height = Math.round(image.height * scale)
        const ctx = canvas.getContext('2d')
        ctx.fillStyle = 'white'
        ctx.fillRect(0, 0, canvas.width, canvas.height)
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height)
        lines.push(await scan(canvas))
      } finally {
        image.close()
      }
    }
  } catch (error) {
    if (error instanceof RangeError || error.cause) throw error
    throw new Error('无法读取采购单，请检查文件是否损坏、加密，或改用表格模板', { cause: error })
  } finally {
    await worker?.terminate()
    await pdf?.destroy()
  }
  // Retain titles, notes and malformed rows for correction. Never guess missing values.
  const text = normalizeOrderText(lines.join('\n'))
  if (!text) throw new Error('未识别到文字，请更换清晰图片或使用表格模板')
  return { text, usedOcr: !!worker }
}
