import { expect, test, type Page } from '@playwright/test'

// Run against the PC Vite server. No login, backend or customer files required.
async function recognize(page: Page, name: string, bytes: Buffer) {
  return page.evaluate(
    async ({ name, data }) => {
      const path = '/node_modules/@waimao/order-recognition/index.js'
      const { readOrder } = await import(path)
      return readOrder(new File([Uint8Array.from(atob(data), (char) => char.charCodeAt(0))], name))
    },
    { name, data: bytes.toString('base64') }
  )
}

test.beforeEach(async ({ page }) => {
  await page.route('**/order-reader-test', (route) =>
    route.fulfill({ contentType: 'text/html', body: '<main></main>' })
  )
  await page.goto('/order-reader-test')
})

test('extracts a text PDF, keeps unknown rows and leading zeros, rejects oversized page counts', async ({
  page
}) => {
  await page.setContent('<pre style="font:24px Arial">00123    BOX    1\nBAD999    PCS    3</pre>')
  const pdf = await page.pdf()
  expect(await recognize(page, 'purchase.pdf', pdf)).toEqual({
    text: '00123,BOX,1\nBAD999,PCS,3',
    usedOcr: false
  })
  await page.setContent('<div style="break-after:page">SKU</div>'.repeat(6))
  await expect(recognize(page, 'long.pdf', await page.pdf())).rejects.toThrow('最多识别 5 页')
  await expect(recognize(page, 'broken.pdf', Buffer.from('broken'))).rejects.toThrow(
    '无法读取采购单'
  )
  await expect(recognize(page, 'empty.png', Buffer.alloc(0))).rejects.toThrow('5 MB')
})

test('uses local OCR for images and scanned PDFs without submitting rows', async ({ page }) => {
  const unexpected: string[] = []
  page.on('request', (request) => {
    if (request.method() !== 'GET' || new URL(request.url()).origin !== new URL(page.url()).origin)
      unexpected.push(request.url())
  })
  await page.setContent(
    '<div style="width:900px;height:250px;font:bold 52px/2 Arial;white-space:pre">ABC123     BOX     1\nBAD999     PCS     3</div>'
  )
  const image = await page.locator('div').screenshot()
  const expected = { text: 'ABC123,BOX,1\nBAD999,PCS,3', usedOcr: true }
  expect(await recognize(page, 'purchase.png', image)).toEqual(expected)
  await page.setContent(
    '<img style="width:700px" src="data:image/png;base64,' + image.toString('base64') + '">'
  )
  expect(await recognize(page, 'scan.pdf', await page.pdf())).toEqual(expected)
  expect(unexpected).toEqual([])
})

test('extracts realistic multi-column B2B purchase order tables and full-width OCR rows', async ({
  page
}) => {
  await page.setContent(
    `<pre style="font:20px Arial">序号 | 货号 | 品名 | 单位 | 订货数量 | 金额
1 | 00881 | 茉莉花茶 | BOX | 1,200 | 105,600.00
2 | 6901234560002 | 龙井礼盒 | PCS | 25 | 4,200.00
合计：109,800.00</pre>`
  )
  const complexPdf = await page.pdf()
  expect(await recognize(page, 'complex-po.pdf', complexPdf)).toEqual({
    text: '00881,BOX,1200\n6901234560002,PCS,25',
    usedOcr: false
  })

  await page.setContent(
    '<div style="width:920px;height:260px;font:bold 46px/2 Arial;white-space:pre">00456     10BOX\n6901234560002     25PCS</div>'
  )
  const gluedImage = await page.locator('div').screenshot()
  expect(await recognize(page, 'glued-po.png', gluedImage)).toEqual({
    text: '00456,BOX,10\n6901234560002,PCS,25',
    usedOcr: true
  })
})
