<script setup lang="ts">
import DealerSearchInput from '@/components/dealer-search-input.vue'
import type { DealerAddress, DealerBrand, DealerCartImport, DealerChannel, DealerOrderPreview, DealerProduct, DealerQuote } from '@/api/dealer'
import type { HttpError } from '@/http/types'
import { dealerCartKey, dealerMinimumOrder, dealerOrderStep, dealerQuantityAllowed, dealerQuantityPrice, dealerTaxLabel, formatDealerMoney } from '@/api/dealer'
import { previewStaffOrderImport, staffRequest, staffSession } from '@/api/staff'
import DealerAddressField from '@/components/dealer-address-field.vue'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '代客下单' } })

interface Customer { id: number, name_zh: string, customer_no: string, is_temporary_transfer?: boolean }
interface Employee { id: number, name: string }
type SelectedLine = DealerProduct & { quantity: number | string, order_unit?: string }
const quoteMode = ref(false)
const exchangeId = ref(0)
const editId = ref(0)
const quoteSaved = ref<number>()
const quotationForm = reactive({ valid_until: '', fees: '0', discount: '0', terms: '', template_id: 0 })
const quoteTemplates = ref<Array<{ id: number, name: string }>>([])
const options = computed(() => quoteMode.value ? '/api/dealer-quotes/meta' : '/api/dealer-orders/options')
const browserInput = 'input'
const browserTextarea = 'textarea'
const channels = ref<Pick<DealerChannel, 'id' | 'name'>[]>()
const storeId = ref(-1)
const quoteId = ref(0)
const quote = ref<DealerQuote>()
const customers = ref<Customer[]>([])
const customer = ref<Customer>()
const addresses = ref<DealerAddress[]>([])
const addressId = ref(0)
const products = ref<DealerProduct[]>([])
const employees = ref<Employee[]>([])
const employee = ref<Employee>()
const employeeSearch = ref('')
const choosingEmployee = ref(false)
const lines = ref<SelectedLine[]>([])
const customerSearch = ref('')
const sourceCustomerNo = ref('')
const productSearch = ref('')
const brandId = ref(0)
const brands = ref<DealerBrand[]>([])
let productPage = 1
let searchedProduct = ''
const productTotal = ref(0)
const form = reactive({ delivery: 'DELIVERY' as 'DELIVERY' | 'PICKUP', recipient: '', phone: '', address: '', requested_date: '', customer_po_no: '', remark: '' })
const channel = computed(() => channels.value?.find(item => item.id === storeId.value))
const validLines = computed(() => lines.value.length > 0 && lines.value.every((item) => {
  const quantity = Number(item.quantity)
  return Number.isInteger(quantity) && dealerQuantityAllowed(item, quantity * (orderUnit(item)?.factor ?? 1))
}))
const estimatedTotal = computed(() => {
  const sum = lines.value.reduce((acc, item) => {
    const qty = Number(item.quantity)
    if (!Number.isFinite(qty) || qty <= 0)
      return acc
    const unitPrice = Number(dealerQuantityPrice(orderUnit(item) ?? item, qty))
    return Number.isFinite(unitPrice) ? acc + unitPrice * qty : acc
  }, 0)
  return formatDealerMoney(sum.toFixed(2))
})
const busy = ref(false)
const error = ref('')
const preview = ref<DealerOrderPreview>()
const ready = computed(() => customer.value && (quote.value || validLines.value) && form.recipient.trim()
  && /^\+?[0-9() -]{5,24}$/.test(form.phone.trim()) && (form.delivery === 'PICKUP' || form.address.trim()))
const quoteReady = computed(() => customer.value && validLines.value && quotationForm.valid_until
  && [quotationForm.fees, quotationForm.discount].every(value => /^\d{1,10}(?:\.\d{1,4})?$/.test(value || '0')))
const readinessHint = computed(() => {
  if (preview.value || !customer.value)
    return ''
  if (!quote.value && !lines.value.length)
    return '请先添加商品'
  if (!quote.value && !validLines.value)
    return '请核对商品起订量与倍数'
  if (quoteMode.value)
    return !quotationForm.valid_until ? '请选择报价有效期' : ''
  if (!form.recipient.trim() || !/^\+?[0-9() -]{5,24}$/.test(form.phone.trim()))
    return '请填写联系人与有效电话'
  if (form.delivery === 'DELIVERY' && !form.address.trim())
    return '请选择或填写收货地址'
  return ''
})
const creditError = computed(() => {
  const credit = preview.value?.credit
  if (credit?.can_submit !== false)
    return ''
  return credit.block_overdue && Number(credit.overdue_amount) > 0
    ? '存在逾期应收，暂不能提交账期订单'
    : '订单金额超出当前可用授信额度'
})
const previous = ref<DealerOrderPreview>()
const showImport = ref(false)
const importMode = ref(false)
const importText = ref('')
const importFile = shallowRef<File>()
const recognition = ref('')
const reading = ref(false)
const importResult = ref<DealerCartImport>()
const outcome = ref<{ id: number, sales_no: string, status: string }>()
const heading = ref<HTMLElement>()
let requestId = ''
const oldPrices = computed(() => new Map(previous.value?.items.map(item => [item.id, item.price])))

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: quoteId.value || quoteMode.value ? '/pages/dealer/quotes?staff=1' : '/pages/staff/index' })
}

async function load(kind: 'channels' | 'customers' | 'products' | 'employees', next = 1) {
  if (busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    if (kind === 'channels') {
      const metadata = await staffRequest<{
        channels: NonNullable<typeof channels.value>
        default_valid_until?: string
        default_template_id?: number
        templates?: typeof quoteTemplates.value
      }>(options.value)
      channels.value = metadata.channels
      if (quoteMode.value) {
        quotationForm.valid_until = metadata.default_valid_until ?? ''
        quotationForm.template_id = metadata.default_template_id ?? 0
        quoteTemplates.value = metadata.templates ?? []
      }
      if (quoteId.value || editId.value) {
        const result = await staffRequest<{ quote: DealerQuote & { customer_id: number, is_owner: boolean } }>('/api/dealer-quotes', { query: { id: quoteId.value || editId.value } })
        const saved = result.quote
        if (!channels.value.some(item => item.id === saved.dealer_store_id)
          || (quoteMode.value ? !saved.is_owner || !['DRAFT', 'PENDING'].includes(saved.status) : saved.status !== 'ACCEPTED')) {
          throw new Error(quoteMode.value ? '只能编辑本人尚未发布的报价' : '报价未被接受或当前账号无权在该渠道代客下单')
        }
        storeId.value = saved.dealer_store_id
        customer.value = { id: saved.customer_id, name_zh: saved.customer, customer_no: '' }
        if (quoteMode.value) {
          const ids = Array.from(new Set(saved.items.map(item => item.id)))
          const { records } = await staffRequest<{ records: DealerProduct[] }>(options.value, {
            query: { 'store_id': saved.dealer_store_id, 'customer_id': saved.customer_id, 'product_ids[]': ids, 'limit': ids.length },
          })
          lines.value = saved.items.map((item) => {
            const product = records.find(product => product.id === item.id)
            const baseUnit = item.base_unit ?? item.unit_code
            return {
              ...item,
              ...product,
              unit_code: product?.unit_code ?? baseUnit,
              order_unit: item.unit_code !== baseUnit ? item.unit_code : undefined,
            }
          })
          Object.assign(quotationForm, {
            valid_until: saved.valid_until,
            fees: saved.other_fee_amount,
            discount: saved.discount_amount,
            terms: saved.remark,
            template_id: saved.format.id,
          })
          if (!quoteTemplates.value.some(template => template.id === saved.format.id))
            quoteTemplates.value.push({ id: saved.format.id, name: `${saved.format.title}（原模板）` })
        }
        else {
          quote.value = saved
        }
      }
    }
    else if (kind === 'customers') {
      customers.value = (await staffRequest<{ customers: Customer[] }>(options.value, { query: { store_id: storeId.value, keyword: customerSearch.value.trim() } })).customers
    }
    else if (kind === 'employees') {
      employees.value = (await staffRequest<{ employees: Employee[] }>(options.value, {
        query: { store_id: storeId.value, kind: 'employee', keyword: employeeSearch.value.trim() },
      })).employees
    }
    else {
      const keyword = next === 1 ? productSearch.value.trim() : searchedProduct
      const result = await staffRequest<{ records: DealerProduct[], brands: DealerBrand[], total: number }>(options.value, { query: { store_id: storeId.value, customer_id: customer.value!.id, keyword, brand_id: brandId.value, page: next, limit: 20 } })
      products.value = next === 1 ? result.records : [...products.value, ...result.records]
      productTotal.value = result.total
      brands.value = result.brands
      searchedProduct = keyword
      productPage = next
    }
  }
  catch (failure) {
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

let previousStoreId = -1

async function confirmClearCustomer() {
  if (lines.value.length > 0) {
    const dialog = await uni.showModal({ title: '更换经销商', content: `已添加 ${lines.value.length} 行商品明细，更换经销商将清空当前明细，是否继续？` })
    if (!dialog.confirm)
      return
  }
  selectCustomer()
}

function selectCustomer(item?: Customer) {
  customer.value = item
  lines.value = []
  products.value = []
  productTotal.value = 0
  productSearch.value = ''
  brandId.value = 0
  brands.value = []
  previous.value = undefined
  clearImportFile()
  Object.assign(form, { recipient: '', phone: '', address: '', requested_date: '', customer_po_no: '', remark: '' })
  if (item)
    void load('products')
}

/** 预选客户必须出现在当前渠道的授权结果中。 */
async function chooseChannel(confirmIfDirty = false) {
  if (confirmIfDirty && lines.value.length > 0 && previousStoreId >= 0) {
    const dialog = await uni.showModal({ title: '切换接单渠道', content: `已添加 ${lines.value.length} 行商品明细，切换渠道将清空当前明细，是否继续？` })
    if (!dialog.confirm) {
      storeId.value = previousStoreId
      return
    }
  }
  previousStoreId = storeId.value
  selectCustomer()
  customerSearch.value = sourceCustomerNo.value
  employee.value = undefined
  choosingEmployee.value = false
  employeeSearch.value = ''
  await load('customers')
  if (sourceCustomerNo.value && !error.value) {
    const selected = customers.value.find(item => item.customer_no === sourceCustomerNo.value)
    if (selected)
      selectCustomer(selected)
  }
}

function startNewOrder() {
  outcome.value = undefined
  preview.value = undefined
  previous.value = undefined
  error.value = ''
  selectCustomer()
}

watch([storeId, customer], async ([store_id, dealer], _, onCleanup) => {
  addresses.value = []
  addressId.value = 0
  if (!dealer || store_id < 0 || quoteMode.value)
    return
  let current = true
  onCleanup(() => {
    current = false
  })
  try {
    const result = await staffRequest<{ addresses: DealerAddress[] }>('/api/dealer-orders/options', {
      query: { store_id, customer_id: dealer.id, kind: 'addresses' },
    })
    if (!current)
      return
    addresses.value = result.addresses
    if (addresses.value.length === 1 && form.delivery === 'DELIVERY' && !form.recipient && !form.phone && !form.address) {
      addressId.value = addresses.value[0].id
      selectAddress()
    }
  }
  catch (failure) {
    if (current)
      error.value = (failure as Error).message
  }
})

function clearAddressSelection() {
  addressId.value = 0
}

function selectAddress() {
  const selected = addresses.value.find(item => item.id === addressId.value)
  if (selected) {
    const { recipient, phone, address } = selected
    Object.assign(form, { recipient, phone, address })
  }
}

function clearImportFile() {
  recognition.value = ''
  importText.value = ''
  importFile.value = undefined
  importResult.value = undefined
}

// #ifdef H5
async function chooseImportFile(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file || busy.value)
    return
  error.value = ''
  if (file.size > 5 * 1024 * 1024) {
    error.value = '采购单文件不能超过 5 MB，请压缩或裁剪后重试。'
    uni.showToast({ title: error.value, icon: 'none' })
    return
  }
  if (/\.(?:pdf|jpe?g|png)$/i.test(file.name)) {
    reading.value = true
    busy.value = true
    try {
      const { readOrder } = await import('@waimao/order-recognition')
      const result = await readOrder(file)
      clearImportFile()
      importText.value = result.text
      recognition.value = `${result.usedOcr ? '图片识别' : 'PDF 识别'} · ${file.name}`
    }
    catch (failure) {
      error.value = (failure as Error).message
    }
    finally {
      reading.value = false
      busy.value = false
    }
    return
  }
  clearImportFile()
  importFile.value = file
  await checkImport()
}

function fillImportExample() {
  const [product] = products.value
  importFile.value = undefined
  importText.value = `SKU\t单位\t数量\n${product.sku_no || product.id}\t${product.unit_code}\t${dealerMinimumOrder(product)}`
  importResult.value = undefined
}

function downloadImportTemplate() {
  const url = URL.createObjectURL(new Blob(['\uFEFFSKU,单位,数量\r\n'], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a')
  link.href = url
  link.download = '采购单导入模板.csv'
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function checkImport() {
  if (!customer.value || busy.value)
    return
  busy.value = true
  importResult.value = undefined
  error.value = ''
  try {
    importResult.value = await previewStaffOrderImport(storeId.value, customer.value.id, importText.value, importFile.value)
  }
  catch (failure) {
    error.value = (failure as Error).message
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
  }
  finally {
    busy.value = false
  }
}

async function applyImport() {
  if (!importResult.value || importResult.value.errors.length)
    return
  if (lines.value.length > 0) {
    const dialog = await uni.showModal({ title: '替换现有明细', content: `当前已选 ${lines.value.length} 行商品，是否用本次识别的 ${importResult.value.items.length} 行替换？` })
    if (!dialog.confirm)
      return
  }
  const importedCount = importResult.value.items.length
  lines.value = importResult.value.items.map(item => ({
    id: item.product_id,
    sku_no: item.sku,
    product_no: item.sku,
    name_zh: item.name,
    unit_code: item.base_unit,
    order_unit: item.unit_code,
    order_units: item.unit_code ? [{ unit_code: item.unit_code, price: item.unit_price, suggested_retail_price: null, factor: item.unit_factor }] : undefined,
    price: item.unit_price,
    spec_zh: null,
    suggested_retail_price: null,
    quantity: item.quantity,
    dealer_min_quantity: item.dealer_min_quantity,
    dealer_order_multiple: item.dealer_order_multiple,
    dealer_max_quantity: item.dealer_max_quantity,
  }))
  clearImportFile()
  showImport.value = false
  uni.showToast({ title: `已导入 ${importedCount} 行商品`, icon: 'success' })
}
// #endif

function orderUnit(item: SelectedLine) {
  return item.order_units?.find(unit => unit.unit_code === item.order_unit)
}

function unitTaken(id: number, unit?: string, current?: SelectedLine) {
  return lines.value.some(item => item !== current && item.id === id && item.order_unit === unit)
}

function availableUnits(product: DealerProduct) {
  const units = [undefined, ...(product.order_units ?? []).map(unit => unit.unit_code)]
  return units.filter(unit => !unitTaken(product.id, unit))
}

function addProduct(product: DealerProduct) {
  const units = availableUnits(product)
  if (!units.length)
    return
  const item = { ...product, quantity: 1, order_unit: units[0] }
  selectOrderUnit(item)
  lines.value.push(item)
}

function selectOrderUnit(item: SelectedLine) {
  item.quantity = dealerMinimumOrder(item, orderUnit(item)?.factor ?? 1)
}

function stepLineQuantity(item: SelectedLine, direction: -1 | 1) {
  const factor = orderUnit(item)?.factor ?? 1
  const min = dealerMinimumOrder(item, factor)
  const step = dealerOrderStep(item, factor)
  const current = Number(item.quantity) || min
  const next = direction > 0 ? Math.max(min, current + step) : Math.max(min, current - step)
  const maxUnits = item.dealer_max_quantity ? Math.floor(item.dealer_max_quantity / factor) : 999999
  item.quantity = Math.min(Math.max(min, next), Math.max(min, maxUnits))
}

function lineInvalidReason(item: SelectedLine) {
  const factor = orderUnit(item)?.factor ?? 1
  const qty = Number(item.quantity)
  if (Number.isInteger(qty) && dealerQuantityAllowed(item, qty * factor))
    return ''
  const unitName = item.order_unit ?? item.unit_code
  const min = dealerMinimumOrder(item, factor)
  const step = dealerOrderStep(item, factor)
  return `${min} ${unitName}起订，按 ${step} 递增${item.dealer_max_quantity ? `，限购 ${item.dealer_max_quantity} ${item.unit_code}` : ''}`
}

function jumpToLines() {
  uni.pageScrollTo({ selector: '#assisted-lines', duration: 200 })
}

async function save(submit: boolean) {
  if (busy.value || !ready.value || !customer.value || (submit && creditError.value))
    return
  busy.value = true
  error.value = ''
  const data = {
    store_id: storeId.value,
    customer_id: customer.value.id,
    quote_id: quoteId.value,
    exchange_return_id: exchangeId.value || undefined,
    ...form,
    address: form.delivery === 'DELIVERY' ? form.address : '',
    items: quote.value ? [] : lines.value.map(item => ({ product_id: item.id, quantity: Number(item.quantity), unit_code: item.order_unit || undefined })),
    sales_shares: employee.value ? { [employee.value.id]: '100' } : undefined,
  }
  try {
    if (submit && preview.value) {
      outcome.value = await staffRequest<typeof outcome.value>('/api/sales-orders/assisted', {
        method: 'POST',
        data: { ...data, submit: true, preview_key: preview.value.preview_key, request_id: requestId },
      })
    }
    else {
      preview.value = await staffRequest<DealerOrderPreview>('/api/sales-orders/assisted', { method: 'POST', data })
      requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('')
    }
    await nextTick()
    heading.value?.focus()
  }
  catch (failure) {
    const conflict = failure as HttpError
    if (!staffSession())
      uni.reLaunch({ url: '/pages/login/index?staff=1' })
    if (submit && conflict.code === 409) {
      previous.value = preview.value
      preview.value = undefined
    }
    error.value = conflict.message
  }
  finally {
    busy.value = false
  }
}

async function saveQuote() {
  if (busy.value || !quoteReady.value || !customer.value)
    return
  busy.value = true
  error.value = ''
  try {
    const result = await staffRequest<{ id: number }>('/api/dealer-quotes/save', {
      method: 'POST',
      data: {
        id: editId.value,
        store_id: storeId.value,
        customer_id: customer.value.id,
        ...quotationForm,
        fees: quotationForm.fees || '0',
        discount: quotationForm.discount || '0',
        items: lines.value.map(item => ({ product_id: item.id, quantity: Number(item.quantity), unit_code: item.order_unit || undefined })),
      },
    })
    quoteSaved.value = result.id
    uni.redirectTo({ url: `/pages/dealer/quotes?staff=1&id=${result.id}` })
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    busy.value = false
  }
}

onLoad(async (query) => {
  sourceCustomerNo.value = String(query?.customer_no || '')
  exchangeId.value = Number(query?.exchange_id) || 0
  quoteId.value = Number(query?.quote_id) || 0
  quoteMode.value = query?.mode === 'quote'
  importMode.value = query?.mode === 'import'
  showImport.value = importMode.value
  uni.setNavigationBarTitle({ title: exchangeId.value ? '登记换出单' : quoteMode.value ? (editId.value ? '编辑报价' : '新建报价') : importMode.value ? '采购单识别' : '代客下单' })
  editId.value = quoteMode.value ? Number(query?.id) || 0 : 0
  await load('channels')
  if (exchangeId.value) {
    try {
      const exchange = await staffRequest<{
        store_id: number
        customer_id: number
        customer: string
        delivery: 'DELIVERY' | 'PICKUP'
        recipient: string
        phone: string
        address: string
      }>('/api/dealer-orders/returns', { query: { exchange_id: exchangeId.value } })
      storeId.value = exchange.store_id
      customer.value = { id: exchange.customer_id, name_zh: exchange.customer, customer_no: '' }
      form.delivery = exchange.delivery
      form.recipient = exchange.recipient
      form.phone = exchange.phone
      form.address = exchange.address
      await load('products')
    }
    catch (failure) {
      error.value = (failure as HttpError).message
    }
  }
  else if (customer.value && quoteMode.value) {
    await load('products')
  }
  else if (!quoteId.value && channels.value?.length) {
    const preferred = channels.value.find(item => item.id === 0) ?? channels.value[0]
    storeId.value = preferred.id
    await chooseChannel()
  }
})
</script>

<template>
  <view class="dealer-screen dealer-screen--dock">
    <main class="dealer-shell assisted-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />返回
        </button>
        <h1 class="dealer-title">
          {{ exchangeId ? '登记换出单' : quoteMode ? editId ? '编辑报价' : '新建报价' : importMode && !customer ? '采购单识别' : '代客下单' }}
        </h1>
      </header>
      <view v-if="importMode && !customer && !outcome" class="dealer-banner dealer-banner--accent dealer-block">
        第 1 步：请先选择接单渠道与经销商，选中后即可上传采购单 PDF / 图片 / 表格自动识别并核对。
      </view>
      <p v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        {{ error }}
      </p>
      <view v-else-if="busy && !channels?.length" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在加载">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <p v-else-if="busy" class="dealer-block dealer-micro" role="status">
        正在处理…
      </p>

      <section v-if="outcome" class="dealer-paper dealer-block">
        <h2 ref="heading" class="dealer-heading" tabindex="-1">
          已提交审核
        </h2>
        <p class="dealer-figure">
          订货单 {{ outcome.sales_no }}
        </p>
        <view class="assisted-outcome-actions dealer-block">
          <navigator :url="`/pages/staff/index?order=${outcome.sales_no}`" open-type="reLaunch" class="dealer-button dealer-button--primary">
            查看订货单
          </navigator>
          <button v-if="!quoteId && !exchangeId" class="dealer-button" @click="startNewOrder">
            继续代客下单
          </button>
        </view>
      </section>

      <section v-else-if="preview" class="dealer-paper dealer-block assisted-review">
        <h2 ref="heading" class="dealer-heading" tabindex="-1">
          {{ previous ? '核对重新试算结果' : '核对订货单' }}
        </h2>
        <dl class="assisted-facts">
          <div><dt>接单渠道</dt><dd>{{ channel?.name }}</dd></div>
          <div v-if="preview.is_temporary_transfer || customer?.is_temporary_transfer">
            <dt>订单性质</dt><dd><span class="dealer-pill dealer-pill--transfer">临时调货</span></dd>
          </div>
          <div><dt>经销商</dt><dd>{{ customer?.name_zh }}</dd></div>
          <div v-if="quote">
            <dt>报价单</dt><dd>{{ quote.quotation_no }}</dd>
          </div>
          <div v-if="employee">
            <dt>销售归属</dt><dd>{{ employee.name }} · 100%</dd>
          </div>
          <div><dt>交付方式</dt><dd>{{ form.delivery === 'PICKUP' ? '到店自提' : form.address }}</dd></div>
          <div><dt>联系人</dt><dd>{{ form.recipient }} · {{ form.phone }}</dd></div>
          <div v-if="form.requested_date">
            <dt>期望交货</dt><dd>{{ form.requested_date }}</dd>
          </div>
          <div v-if="form.remark">
            <dt>备注</dt><dd>{{ form.remark }}</dd>
          </div>
          <div v-if="form.customer_po_no">
            <dt>客户采购单号</dt><dd>{{ form.customer_po_no }}</dd>
          </div>
        </dl>
        <div v-for="item in preview.items" :key="item.id" class="dealer-summary-line dealer-rule-row">
          <div class="assisted-item">
            <strong>{{ item.name_zh }}</strong>
            <div class="dealer-micro dealer-figure">
              <view v-for="part in item.order_lines" :key="part.unit_code">
                {{ part.order_quantity }} {{ part.unit_code }} × ¥{{ formatDealerMoney(part.order_price) }}
              </view>
              <text v-if="!item.order_lines">{{ item.order_quantity ?? item.quantity - (item.gift_quantity ?? 0) }} {{ item.order_unit ?? item.unit_code }} × ¥{{ formatDealerMoney(item.order_price ?? item.price) }}</text>
              <template v-if="item.gift_quantity">
                · 赠 {{ item.gift_quantity }} {{ item.unit_code }}
              </template>
            </div>
            <div v-if="oldPrices.has(item.id) && oldPrices.get(item.id) !== item.price" class="dealer-error dealer-micro">
              原采购价 ¥{{ formatDealerMoney(oldPrices.get(item.id)!) }}
            </div>
          </div>
          <strong class="dealer-figure">¥{{ formatDealerMoney(item.amount) }}</strong>
        </div>
        <div class="dealer-summary-line dealer-rule-row">
          <span>商品小计</span><span class="dealer-figure">¥{{ formatDealerMoney(preview.subtotal) }}</span>
        </div>
        <div class="dealer-summary-line dealer-rule-row">
          <span>运费及杂费</span><span class="dealer-figure">¥{{ formatDealerMoney(preview.fees) }}</span>
        </div>
        <div v-if="Number(preview.discount)" class="dealer-summary-line dealer-rule-row">
          <span>{{ preview.promotion?.name || '折扣' }}</span><span class="dealer-figure">−¥{{ formatDealerMoney(preview.discount) }}</span>
        </div>
        <div v-if="preview.promotion?.gift" class="dealer-summary-line dealer-rule-row">
          <span>{{ preview.promotion.name }}</span><span>赠 {{ preview.promotion.gift.name }} × {{ preview.promotion.gift.quantity }} {{ preview.promotion.gift.unit }}</span>
        </div>
        <div v-if="preview.tax" class="dealer-summary-line dealer-rule-row">
          <span>{{ dealerTaxLabel(preview.tax) }}</span><span class="dealer-figure">¥{{ formatDealerMoney(preview.tax.amount) }}</span>
        </div>
        <div v-if="previous" class="dealer-summary-line dealer-rule-row">
          <span>原订单合计</span><span class="dealer-figure">¥{{ formatDealerMoney(previous.total) }}</span>
        </div>
        <div v-if="preview.exchange_difference !== undefined" class="dealer-summary-line dealer-rule-row">
          <span>原单冲减 ¥{{ formatDealerMoney(preview.exchange_credit ?? '0') }}</span>
          <strong class="dealer-figure">差额 ¥{{ formatDealerMoney(preview.exchange_difference) }}</strong>
        </div>
        <p v-if="exchangeId" class="dealer-micro dealer-rule-row">
          原单冲减和换出单应收分别记账。
        </p>
        <p v-if="creditError" class="dealer-error dealer-rule-row" role="alert">
          {{ creditError }}
        </p>
      </section>

      <template v-else-if="quote || !quoteId && channels?.length">
        <section v-if="quote" class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            报价单 {{ quote.quotation_no }}
          </h2>
          <p class="dealer-micro dealer-block">
            {{ quote.channel }} · {{ quote.customer }}
          </p>
          <div v-for="item in quote.items" :key="`${item.id}:${item.unit_code}`" class="dealer-summary-line dealer-rule-row">
            <span class="assisted-item">{{ item.name_zh }}</span><span class="dealer-micro dealer-figure">{{ item.quantity }} {{ item.unit_code }} × ¥{{ formatDealerMoney(item.price) }}</span>
          </div>
        </section>
        <section v-else class="dealer-paper dealer-block">
          <h2 class="dealer-heading">
            接单经销商
          </h2>
          <label class="dealer-field">
            接单渠道
            <select v-model.number="storeId" aria-label="接单渠道" :disabled="busy || !!editId || !!exchangeId" @change="chooseChannel(true)">
              <option :value="-1" disabled>选择厂家或门店</option>
              <option v-for="item in channels" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select>
          </label>
          <template v-if="customer">
            <div class="dealer-summary-line dealer-block">
              <div class="assisted-item">
                <strong>{{ customer.name_zh }}</strong>
                <span v-if="customer.is_temporary_transfer" class="dealer-pill dealer-pill--transfer ml-2">临时调货</span>
                <div class="dealer-micro">
                  {{ customer.customer_no }}
                </div>
              </div>
              <button v-if="!editId && !exchangeId" class="dealer-button" :disabled="busy" @click="confirmClearCustomer()">
                更换经销商
              </button>
            </div>
            <view v-if="customer.is_temporary_transfer" class="dealer-banner dealer-banner--warn dealer-block">
              临时调货：库存由当前接单门店出库，客户归属与订单业绩仍保留在其所属业务员名下。
            </view>
          </template>
          <template v-else-if="storeId >= 0">
            <div class="assisted-search">
              <label class="dealer-field">名称或编号<DealerSearchInput v-model="customerSearch" label="经销商名称或编号" class="dealer-input" :disabled="busy" @confirm="load('customers')" /></label>
              <button class="dealer-button" :disabled="busy" @click="load('customers')">
                搜索
              </button>
            </div>
            <button v-for="item in customers" :key="item.id" class="dealer-button assisted-choice" :disabled="busy" @click="selectCustomer(item)">
              <span class="assisted-item">{{ item.name_zh }}</span>
              <span v-if="item.is_temporary_transfer" class="dealer-pill dealer-pill--transfer">临时调货</span>
              <span class="dealer-micro">{{ item.customer_no }}</span>
            </button>
            <p v-if="!customers.length && !busy && !error" class="dealer-micro">
              当前渠道没有符合条件的经销商。
            </p>
          </template>
        </section>

        <template v-if="customer">
          <!-- #ifdef H5 -->
          <section v-if="!quote && !quoteMode && !exchangeId" class="dealer-paper dealer-block">
            <button class="dealer-button" :aria-expanded="showImport" :disabled="busy" @click="showImport = !showImport">
              采购单识别
            </button>
            <template v-if="showImport">
              <div class="assisted-import-actions dealer-block">
                <label class="dealer-button dealer-button--primary dealer-file-trigger" :aria-disabled="busy">
                  <text class="dealer-icon i-carbon-upload" aria-hidden="true" />
                  {{ reading ? '正在本地识别…' : busy && importFile ? '正在核对…' : importFile || recognition ? '更换采购单' : '上传采购单' }}
                  <component :is="browserInput" :aria-label="importFile || recognition ? '更换采购单' : '上传采购单'" type="file" class="dealer-file-input" accept=".xlsx,.csv,.txt,.tsv,.pdf,.jpg,.jpeg,.png" :disabled="busy" @change="chooseImportFile" />
                </label>
                <button v-if="importFile || recognition" class="dealer-button dealer-button--plain" :disabled="busy" @click="clearImportFile">
                  移除文件
                </button>
                <text v-if="importFile || recognition" class="dealer-micro assisted-source" role="status">{{ importFile?.name || recognition }}</text>
              </div>
              <p v-if="!recognition && !importFile" class="dealer-micro">
                支持 XLSX、CSV、TXT、TSV、PDF（最多 5 页）、JPG 和 PNG，文件不超过 5 MB。
              </p>
              <label v-if="!importFile" class="dealer-field">
                {{ recognition ? '核对识别结果' : '粘贴商品清单' }}
                <span v-if="recognition" class="dealer-micro assisted-hint">请对照原件核对行数，删除标题和合计行。每行按货号、单位、数量填写，用逗号分隔。</span>
                <component :is="browserTextarea" class="dealer-input" rows="4" aria-label="采购单内容" placeholder="SKU、单位、数量，或 SKU、数量" :value="importText" :disabled="busy" @input="importText = ($event.target as HTMLTextAreaElement).value; importResult = undefined" />
              </label>
              <div class="assisted-import-actions dealer-block">
                <button class="dealer-button" :disabled="busy" @click="downloadImportTemplate">
                  下载导入模板
                </button>
                <button v-if="!importFile && !importText && products.length" class="dealer-button" :disabled="busy" @click="fillImportExample">
                  填入示例
                </button>
                <button v-if="!importFile || (!busy && !importResult)" class="dealer-button dealer-button--primary" :disabled="busy || (!importFile && !importText.trim())" @click="checkImport">
                  {{ importFile ? '重新核对当前文件' : recognition ? '确认明细并校验' : '解析并校验' }}
                </button>
              </div>
              <template v-if="importResult">
                <div v-for="item in importResult.items" :key="dealerCartKey(item)" class="dealer-summary-line dealer-rule-row">
                  <span class="assisted-item">{{ item.name }} · {{ item.quantity }} {{ item.unit }} × ¥{{ formatDealerMoney(item.unit_price) }}</span>
                  <strong>¥{{ formatDealerMoney(item.amount) }}</strong>
                </div>
                <ul v-if="importResult.errors.length" class="dealer-error dealer-block" role="alert">
                  <li v-for="issue in importResult.errors" :key="issue.line + issue.message">
                    {{ issue.line ? `第 ${issue.line} 行 · ` : '' }}{{ issue.source }} {{ issue.message }}
                  </li>
                </ul>
                <button v-else class="dealer-button dealer-button--primary dealer-block" :disabled="busy" @click="applyImport">
                  导入到订货明细（{{ importResult.items.length }} 行）
                </button>
              </template>
            </template>
          </section>
          <!-- #endif -->
          <div v-if="!quote" class="assisted-grid">
            <section class="dealer-paper dealer-block">
              <h2 class="dealer-heading">
                选择商品
              </h2>
              <div class="assisted-search">
                <label class="dealer-field">商品搜索<DealerSearchInput v-model="productSearch" label="商品搜索" class="dealer-input" placeholder="名称、货号或条码" :disabled="busy" @confirm="load('products')" /></label>
                <button class="dealer-button" :disabled="busy" @click="load('products')">
                  搜索
                </button>
              </div>
              <select v-if="brands.length" v-model.number="brandId" class="dealer-control" aria-label="筛选商品品牌" :disabled="busy" @change="load('products')">
                <option :value="0">
                  全部品牌
                </option>
                <option v-for="brand in brands" :key="brand.id" :value="brand.id">
                  {{ brand.name }}
                </option>
              </select>
              <div v-for="item in products" :key="item.id" class="dealer-summary-line dealer-rule-row assisted-product">
                <img v-if="item.image_url" :src="item.image_url" alt="" loading="lazy">
                <div class="assisted-item">
                  <strong>{{ item.name_zh }}</strong>
                  <div class="dealer-micro">
                    {{ item.sku_no }} {{ item.spec_zh }}
                  </div>
                  <div class="dealer-figure">
                    ¥{{ formatDealerMoney(item.price) }} / {{ item.unit_code }}
                  </div>
                </div>
                <button class="dealer-button" :disabled="busy || !availableUnits(item).length" :aria-label="`${availableUnits(item).length ? '添加' : '已选'}${item.name_zh}`" @click="addProduct(item)">
                  {{ availableUnits(item).length ? '添加' : '已选' }}
                </button>
              </div>
              <button v-if="products.length < productTotal" class="dealer-button dealer-block" :disabled="busy" @click="load('products', productPage + 1)">
                加载更多商品
              </button>
              <p v-if="!products.length && !busy && !error" class="dealer-micro">
                当前搜索范围内无可订商品。
              </p>
            </section>
            <section id="assisted-lines" class="dealer-paper dealer-block">
              <view class="dealer-section-head">
                <h2 class="dealer-heading">
                  {{ quoteMode ? '报价明细' : '订货明细' }}
                </h2>
                <text v-if="lines.length" class="dealer-micro dealer-figure">{{ lines.length }} 行 · 预估 ¥{{ estimatedTotal }}</text>
              </view>
              <div v-for="(item, index) in lines" :key="`${item.id}:${item.order_unit ?? ''}`" class="dealer-rule-row assisted-product">
                <div class="dealer-summary-line">
                  <strong class="assisted-item">{{ item.name_zh }}</strong>
                  <button class="dealer-button dealer-button--plain" :disabled="busy" :aria-label="`移除${item.name_zh}`" @click="lines.splice(index, 1)">
                    移除
                  </button>
                </div>
                <div class="assisted-line-controls">
                  <!-- #ifdef H5 -->
                  <label v-if="!exchangeId && (item.order_units?.length || item.order_unit)" class="dealer-field assisted-unit-field">
                    订货单位
                    <select v-model="item.order_unit" class="dealer-input" :aria-label="`${item.name_zh}订货单位`" :disabled="busy" @change="selectOrderUnit(item)">
                      <option :value="undefined" :disabled="unitTaken(item.id, undefined, item)">{{ item.unit_code }}</option>
                      <option v-if="item.order_unit && !orderUnit(item)" :value="item.order_unit" disabled>{{ item.order_unit }}（已停用）</option>
                      <option v-for="unit in item.order_units" :key="unit.unit_code" :value="unit.unit_code" :disabled="unitTaken(item.id, unit.unit_code, item)">{{ unit.unit_code }}（{{ unit.factor }} {{ item.unit_code }}）</option>
                    </select>
                  </label>
                  <!-- #endif -->
                  <div class="dealer-field assisted-qty-field">
                    <text>数量（{{ item.order_unit ?? item.unit_code }}）</text>
                    <div class="assisted-stepper">
                      <button class="dealer-button dealer-button--icon" :aria-label="`减少${item.name_zh}数量`" :disabled="busy || Number(item.quantity) <= dealerMinimumOrder(item, orderUnit(item)?.factor ?? 1)" @click="stepLineQuantity(item, -1)">
                        −
                      </button>
                      <input v-model.number="item.quantity" class="dealer-input assisted-stepper-input dealer-figure" type="number" :min="dealerMinimumOrder(item, orderUnit(item)?.factor ?? 1)" :aria-label="`${item.name_zh}数量`" :disabled="busy">
                      <button class="dealer-button dealer-button--icon" :aria-label="`增加${item.name_zh}数量`" :disabled="busy" @click="stepLineQuantity(item, 1)">
                        +
                      </button>
                    </div>
                  </div>
                </div>
                <view v-if="lineInvalidReason(item)" class="dealer-micro dealer-error">
                  {{ lineInvalidReason(item) }}
                </view>
                <view v-if="item.order_unit || item.quantity_tiers?.length" class="dealer-micro dealer-figure">
                  当前数量参考单价 ¥{{ formatDealerMoney(dealerQuantityPrice(orderUnit(item) ?? item, Number(item.quantity))) }} / {{ item.order_unit ?? item.unit_code }}
                </view>
              </div>
              <p v-if="!lines.length" class="dealer-micro">
                从左侧选择商品或通过上方采购单识别导入明细。
              </p>
            </section>
          </div>

          <section v-if="quoteMode" class="dealer-paper dealer-block">
            <h2 class="dealer-heading">
              报价设置
            </h2>
            <label class="dealer-field">
              报价模板
              <select v-model.number="quotationForm.template_id" class="dealer-input" :disabled="busy">
                <option v-for="template in quoteTemplates" :key="template.id" :value="template.id">{{ template.name }}</option>
              </select>
            </label>
            <label class="dealer-field">
              有效期至（必填）
              <component :is="browserInput" type="date" class="dealer-input" :value="quotationForm.valid_until" :disabled="busy" required @input="quotationForm.valid_until = ($event.target as HTMLInputElement).value" />
              <span v-if="!quotationForm.valid_until" class="dealer-micro">选择日期后即可保存报价。</span>
            </label>
            <div class="assisted-grid">
              <label class="dealer-field">运费及杂费<input v-model.trim="quotationForm.fees" class="dealer-input" inputmode="decimal" :disabled="busy"></label>
              <label class="dealer-field">折扣金额<input v-model.trim="quotationForm.discount" class="dealer-input" inputmode="decimal" :disabled="busy"></label>
            </div>
            <label class="dealer-field">
              备注及报价条款
              <!-- #ifdef H5 -->
              <component :is="browserTextarea" class="dealer-input" :value="quotationForm.terms" :maxlength="3000" :disabled="busy" @input="quotationForm.terms = ($event.target as HTMLTextAreaElement).value" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <textarea v-model="quotationForm.terms" :maxlength="3000" :disabled="busy" />
              <!-- #endif -->
            </label>
            <p v-if="Number(quotationForm.discount) > 0" class="dealer-micro">
              含折扣的报价保存后由其他有审批权限的人员审核。
            </p>
          </section>

          <section v-if="!quoteMode" class="dealer-paper dealer-block">
            <h2 class="dealer-heading">
              交付信息
            </h2>
            <label class="dealer-field">交付方式
              <select v-model="form.delivery" :disabled="busy"><option value="DELIVERY">配送</option><option value="PICKUP">自提</option></select>
            </label>
            <label v-if="form.delivery === 'DELIVERY' && addresses.length && (!addressId || addresses.length > 1)" class="dealer-field">
              常用收货地址
              <select v-model.number="addressId" class="dealer-input" aria-label="常用收货地址" :disabled="busy" @change="selectAddress">
                <option :value="0" disabled>选择经销商的收货地址</option>
                <option v-for="item in addresses" :key="item.id" :value="item.id">{{ item.recipient }} · {{ item.phone }} · {{ item.address }}</option>
              </select>
            </label>
            <div v-if="form.delivery === 'DELIVERY' && addressId" class="dealer-summary-line dealer-rule-row assisted-address">
              <div class="assisted-item">
                <strong>{{ form.recipient }} · {{ form.phone }}</strong>
                <p class="dealer-micro">
                  {{ form.address }}
                </p>
              </div>
              <button class="dealer-button dealer-button--plain" :disabled="busy" @click="addressId = 0">
                修改本单地址
              </button>
            </div>
            <div v-else class="assisted-grid">
              <label class="dealer-field">联系人<input v-model="form.recipient" class="dealer-input" aria-label="联系人" :maxlength="80" :disabled="busy" required @input="clearAddressSelection"></label>
              <label class="dealer-field">联系电话<input v-model="form.phone" class="dealer-input" aria-label="联系电话" type="tel" :maxlength="24" :disabled="busy" required @input="clearAddressSelection"></label>
            </div>
            <DealerAddressField v-if="form.delivery === 'DELIVERY' && !addressId" v-model="form.address" :disabled="busy" />
          </section>
          <details v-if="!quoteMode" class="dealer-paper dealer-block assisted-options">
            <summary>更多订单选项</summary>
            <div class="dealer-section-head dealer-block">
              <strong>销售归属</strong>
              <button class="dealer-button" :disabled="busy" @click="choosingEmployee = !choosingEmployee; choosingEmployee && load('employees')">
                {{ choosingEmployee ? '收起' : employee ? '更换员工' : '指定员工' }}
              </button>
            </div>
            <div v-if="employee" class="dealer-summary-line dealer-block">
              <span>{{ employee.name }} · 100%</span>
              <button class="dealer-button dealer-button--plain" :disabled="busy" @click="employee = undefined">
                清除
              </button>
            </div>
            <p v-else class="dealer-micro dealer-block">
              {{ storeId === 0 ? '默认按经销商负责人归属。' : '默认按门店渠道归属。' }}
            </p>
            <template v-if="choosingEmployee">
              <div class="assisted-search">
                <label class="dealer-field">员工姓名<input v-model="employeeSearch" class="dealer-input" confirm-type="search" :disabled="busy" @confirm="load('employees')"></label>
                <button class="dealer-button" :disabled="busy" @click="load('employees')">
                  搜索
                </button>
              </div>
              <button v-for="item in employees" :key="item.id" class="dealer-button assisted-choice" :disabled="busy" @click="employee = item; choosingEmployee = false">
                {{ item.name }}
              </button>
              <p v-if="!employees.length && !busy && !error" class="dealer-micro">
                当前搜索范围内没有可选员工。
              </p>
            </template>
            <!-- #ifdef H5 -->
            <label class="dealer-field">期望交货日期（选填）<component :is="browserInput" type="date" :value="form.requested_date" :disabled="busy" @input="form.requested_date = ($event.target as HTMLInputElement).value" /></label>
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <picker class="dealer-block" mode="date" :value="form.requested_date" :disabled="busy" @change="form.requested_date = String($event.detail.value)">
              <view class="dealer-button">
                {{ form.requested_date || '选择期望交货日期' }}
              </view>
            </picker>
            <!-- #endif -->
            <label class="dealer-field">客户采购单号（选填）<component :is="browserInput" :value="form.customer_po_no" class="dealer-control" maxlength="120" :disabled="busy" @input="form.customer_po_no = ($event.target as HTMLInputElement).value" /></label>
            <label class="dealer-field">订单备注（选填）<textarea v-model="form.remark" :maxlength="1000" :disabled="busy" /></label>
          </details>
        </template>
      </template>
      <p v-else-if="!quoteId && channels && !busy" class="dealer-empty">
        {{ quoteMode ? '当前没有可报价的渠道。' : '当前没有可代客下单的渠道。' }}
      </p>
      <button v-else-if="error && !busy" class="dealer-button dealer-block" @click="load('channels')">
        {{ quoteId ? '重新读取报价' : '重新读取渠道' }}
      </button>
    </main>

    <footer v-if="customer && !outcome && !quoteSaved" class="dealer-dock assisted-dock">
      <div v-if="error" class="dealer-micro dealer-error">
        {{ error }}
      </div>
      <div v-else-if="readinessHint" class="dealer-micro assisted-dock-hint">
        {{ readinessHint }}
      </div>
      <div class="dealer-action-row assisted-dock-row">
        <button v-if="preview" class="dealer-button" :disabled="busy" @click="preview = undefined">
          修改
        </button>
        <button v-else-if="!quote" class="assisted-dock-summary" @click="jumpToLines">
          <span class="dealer-micro">明细 {{ lines.length }} 行</span>
          <strong v-if="lines.length" class="dealer-figure assisted-dock-price">¥{{ estimatedTotal }}</strong>
        </button>
        <span v-else class="dealer-micro">报价转单</span>
        <div v-if="preview" class="assisted-total">
          <span class="dealer-micro">订货合计</span>
          <strong class="dealer-figure">¥{{ formatDealerMoney(preview.total) }}</strong>
        </div>
        <button v-if="quoteMode" class="dealer-button dealer-button--primary" :disabled="busy || !quoteReady" @click="saveQuote">
          {{ Number(quotationForm.discount) > 0 ? '提交报价审批' : '保存报价草稿' }}
        </button>
        <button v-else class="dealer-button dealer-button--primary" :disabled="busy || !ready || !!creditError" @click="save(!!preview)">
          {{ preview ? '提交审核' : previous ? '重新试算' : '试算价格' }}
        </button>
      </div>
    </footer>
  </view>
</template>

<style scoped>
.assisted-shell,
.assisted-dock > div {
  --dealer-measure: var(--staff-measure);
}
.assisted-outcome-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
.assisted-line-controls {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 10px;
  margin-top: 8px;
}
.assisted-unit-field,
.assisted-qty-field {
  margin-top: 0;
}
.assisted-stepper {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 6px;
}
.assisted-stepper-input {
  flex: 1;
  min-width: 0;
  margin-top: 0;
  text-align: center;
}
.assisted-dock-hint {
  max-width: calc(var(--staff-measure) - 2 * var(--dealer-gap));
  margin: 0 auto var(--space-1);
  color: var(--dealer-warn);
}
.assisted-dock-summary {
  display: grid;
  justify-items: start;
  margin: 0;
  padding: 2px 4px;
  border: 0;
  background: transparent;
  text-align: left;
  cursor: pointer;
}
.assisted-dock-summary::after {
  border: 0;
}
.assisted-dock-price {
  color: var(--dealer-accent);
  font-size: 16px;
}
.assisted-search {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
.assisted-source {
  flex-basis: 100%;
  overflow-wrap: anywhere;
}
.assisted-hint {
  display: block;
  margin-block: var(--space-2);
  font-weight: 400;
}
.assisted-import-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.assisted-options > summary {
  cursor: pointer;
  font-weight: 650;
}
.assisted-address {
  flex-wrap: wrap;
  gap: var(--space-2);
}
.assisted-choice {
  justify-content: space-between;
  width: 100%;
  padding-block: var(--space-2);
  margin-bottom: var(--space-2);
  text-align: left;
  white-space: normal;
}
.assisted-item,
.assisted-facts dd {
  min-width: 0;
  overflow-wrap: anywhere;
}
.assisted-facts {
  display: grid;
  gap: var(--space-2);
  margin-block: var(--space-4);
  padding: var(--space-3);
  border-radius: var(--radius-md);
  background: var(--dealer-ground);
}
.assisted-facts div {
  display: grid;
  grid-template-columns: 4.5em minmax(0, 1fr);
  gap: var(--space-2);
}
.assisted-facts dt {
  color: var(--dealer-muted);
  font-size: 13px;
}
.assisted-facts dd {
  margin: 0;
}
.assisted-total {
  display: grid;
  flex: 1;
  min-width: 0;
  text-align: right;
  overflow-wrap: anywhere;
}
.assisted-item {
  flex: 1;
}
.assisted-product {
  margin-top: var(--space-2);
}
.assisted-product img {
  width: 44px;
  height: 44px;
  border-radius: var(--radius-sm);
  object-fit: contain;
  background: var(--dealer-ground);
}
.assisted-dock > .dealer-error {
  max-width: calc(var(--staff-measure) - 2 * var(--dealer-gap));
  margin: 0 auto var(--space-2);
}
.assisted-dock .dealer-button {
  padding-inline: var(--space-3);
}
@media (max-width: 360px) {
  .assisted-dock-row {
    gap: 6px;
  }
  .assisted-dock .dealer-button {
    padding-inline: 10px;
    font-size: 14px;
  }
}
@media (min-width: 700px) {
  .assisted-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: var(--dealer-gap);
  }
}
</style>
