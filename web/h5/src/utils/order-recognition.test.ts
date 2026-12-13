import { describe, expect, it } from 'vitest'
import { normalizeOrderText } from '@waimao/order-recognition'

describe('normalizeOrderText', () => {
  it('keeps standard 3-column rows and preserves leading zeros', () => {
    expect(normalizeOrderText('00123    BOX    1\nBAD999    PCS    3')).toBe(
      '00123,BOX,1\nBAD999,PCS,3',
    )
  })

  it('extracts SKU, unit, and thousand-separated quantities from multi-column Chinese PO tables', () => {
    const sample = [
      '华北优品贸易有限公司 采购订单',
      '单号：PO-20261213-008   日期：2026-12-13',
      '----------------------------------------',
      '序号\t货号\t商品名称\t单位\t订货数量\t单价\t金额',
      '1\t00881\t高山茉莉花茶 500g\t箱\t1,200\t88.00\t105,600.00',
      '2\tTEA-02\t明前龙井礼盒\t盒\t35\t168.00\t5,880.00',
      '3\tERR-SKU\t未知规格\t件\tBADQTY\t10.00\t0.00',
      '合计：¥111,480.00',
      '备注：请于周五前送达城北仓',
    ].join('\n')

    expect(normalizeOrderText(sample)).toBe([
      '华北优品贸易有限公司,采购订单',
      '单号:PO-20261213-008,日期:2026-12-13',
      '00881,箱,1200',
      'TEA-02,盒,35',
      'ERR-SKU,件,BADQTY',
      '备注:请于周五前送达城北仓',
    ].join('\n'))
  })

  it('normalizes full-width OCR characters, multiplication symbols, and glued unit tokens', () => {
    const ocr = [
      'ＡＢＣ－１２３　１０箱',
      '6901234560002 × 25BOX',
      '00456，50盒',
    ].join('\n')

    expect(normalizeOrderText(ocr)).toBe([
      'ABC-123,箱,10',
      '6901234560002,BOX,25',
      '00456,盒,50',
    ].join('\n'))
  })

  it('extracts pipe-delimited multi-column English PO tables cleanly', () => {
    const sample = [
      '| Line | Barcode | Product | Unit | Qty | Total |',
      '| --- | --- | --- | --- | --- | --- |',
      '| 1 | 6901234560001 | Jasmine Tea | CTN | 12 | 1,056.00 |',
      '| 2 | 00777 | Gift Set | PCS | 4 | 672.00 |',
      'Total: 1,728.00',
    ].join('\n')

    expect(normalizeOrderText(sample)).toBe([
      '6901234560001,CTN,12',
      '00777,PCS,4',
    ].join('\n'))
  })
})
