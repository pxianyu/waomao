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
  const text = lines.join('\n').split(/\r\n?|\n/).map(line => {
    const row = line.trim().replaceAll('，', ',')
    if (/[,|\t]/.test(row)) return row
    return row.replace(/\s+/g, ',')
  }).filter(Boolean).join('\n')
  if (!text) throw new Error('未识别到文字，请更换清晰图片或使用表格模板')
  return { text, usedOcr: !!worker }
}
