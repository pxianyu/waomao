<template>
  <div>
    <ElCard class="m-4">
      <template #header>
        <div class="flex items-center justify-between">
          <h1 class="text-lg font-semibold">报价管理</h1>
          <ElButton v-if="hasAuth('create')" type="primary" @click="edit()">新建报价</ElButton>
        </div>
      </template>
      <div class="mb-4 flex gap-2">
        <ElInput
          v-model="keyword"
          placeholder="搜索报价编号或经销商"
          clearable
          class="!w-64"
          @keyup.enter="search"
        />
        <ElSelect v-model="status" aria-label="报价状态" class="!w-36" @change="search">
          <ElOption label="全部状态" value="" />
          <ElOption v-for="(label, value) in states" :key="value" :label="label" :value="value" />
        </ElSelect>
        <ElButton @click="search">查询</ElButton>
        <ElButton @click="resetSearch">重置</ElButton>
        <ElButton v-if="hasAuth('export')" :loading="exporting" @click="exportQuotes">
          导出 Excel
        </ElButton>
      </div>
      <ElTable v-loading="loading" :data="quotes" row-key="id">
        <ElTableColumn prop="quotation_no" label="报价编号" min-width="125" />
        <ElTableColumn prop="customer" label="经销商" min-width="160" />
        <ElTableColumn prop="channel" label="渠道" min-width="125" />
        <ElTableColumn label="币种 / 税务" width="135">
          <template #default="{ row }">
            {{ row.currency_code }}
            <span v-if="row.tax">· {{ row.tax.mode === 'INCLUSIVE' ? '含税' : '未税' }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="quote_date" label="报价日期" width="120" />
        <ElTableColumn prop="valid_until" label="有效期至" width="120" />
        <ElTableColumn prop="final_amount" label="价税合计" width="130" align="right" />
        <ElTableColumn label="状态" width="100">
          <template #default="{ row }">{{ states[row.status] }}</template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="200" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="preview = row">查看</ElButton>
            <ElButton
              v-if="row.is_owner && hasAuth('update') && ['DRAFT', 'PENDING'].includes(row.status)"
              link
              @click="edit(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="
                (row.status === 'DRAFT' &&
                  (hasAuth('approve') || (row.is_owner && hasAuth('publish')))) ||
                (row.status === 'PENDING' && !row.is_owner && hasAuth('approve'))
              "
              link
              type="primary"
              @click="change(row, 'publish')"
            >
              {{ row.status === 'PENDING' ? '审批发布' : '发布' }}
            </ElButton>
            <ElButton
              v-if="
                (hasAuth('approve') || (row.is_owner && hasAuth('publish'))) &&
                ['DRAFT', 'PENDING', 'PUBLISHED', 'ACCEPTED'].includes(row.status)
              "
              link
              type="danger"
              @click="change(row, 'revoke')"
              >撤销</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        class="mt-4 justify-end"
        layout="total, prev, pager, next"
        :page-size="20"
        :total="total"
        @current-change="load"
      />
    </ElCard>

    <ElDialog
      v-model="editing"
      :title="form.id ? '编辑报价' : '新建报价'"
      width="min(820px, 96vw)"
      align-center
    >
      <ElForm label-width="100px" class="max-h-[70dvh] overflow-y-auto pr-2">
        <ElFormItem label="销售渠道" required>
          <ElSelect
            v-model="form.store_id"
            aria-label="销售渠道"
            placeholder="请选择销售渠道"
            :disabled="!!form.id"
            @change="changeStore"
          >
            <ElOption
              v-for="channel in channels"
              :key="channel.id"
              :label="channel.name"
              :value="channel.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="经销商" required>
          <ElSelect
            v-model="form.customer_id"
            aria-label="经销商"
            placeholder="搜索并选择经销商"
            :disabled="!!form.id || form.store_id === undefined"
            filterable
            remote
            :remote-method="searchCustomers"
            @change="changeCustomer"
          >
            <ElOption
              v-for="customer in customers"
              :key="customer.id"
              :label="customer.name_zh"
              :value="customer.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="报价模板">
          <ElSelect v-model="form.template_id" aria-label="报价模板">
            <ElOption
              v-for="template in templates"
              :key="template.id"
              :label="template.name"
              :value="template.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="商品" required>
          <ElSelect
            :model-value="undefined"
            :disabled="!form.customer_id"
            filterable
            remote
            :remote-method="searchProducts"
            placeholder="搜索并添加商品"
            @change="addProduct"
          >
            <ElOption
              v-for="product in products"
              :key="product.id"
              :label="product.name_zh"
              :value="product.id"
              :disabled="availableQuoteUnit(product) === undefined"
            />
          </ElSelect>
        </ElFormItem>
        <ElTable :data="form.items" class="mb-4" max-height="300">
          <ElTableColumn prop="name_zh" label="商品" />
          <ElTableColumn label="报价单位" min-width="132">
            <template #default="{ row }">
              <ElSelect
                v-if="
                  row.product &&
                  (row.product.order_units?.length || row.unit_code !== row.product.unit_code)
                "
                v-model="row.unit_code"
                aria-label="报价单位"
                @change="setQuoteUnit(row)"
              >
                <ElOption
                  v-if="row.unit_code !== row.product.unit_code && !quoteUnit(row)"
                  :label="row.unit_code + '（已停用）'"
                  :value="row.unit_code"
                  disabled
                />
                <ElOption
                  :label="row.product.unit_code"
                  :value="row.product.unit_code"
                  :disabled="quoteUnitTaken(row.id, row.product.unit_code, row)"
                />
                <ElOption
                  v-for="unit in row.product.order_units"
                  :key="unit.unit_code"
                  :label="unit.unit_code + '（' + unit.factor + ' ' + row.product.unit_code + '）'"
                  :value="unit.unit_code"
                  :disabled="quoteUnitTaken(row.id, unit.unit_code, row)"
                />
              </ElSelect>
              <span v-else>{{ row.unit_code }}</span>
            </template>
          </ElTableColumn>
          <ElTableColumn label="参考单价" width="125">
            <template #default="{ row }">
              {{
                (quoteUnit(row)?.quantity_tiers ?? row.product?.quantity_tiers)?.find(
                  (tier: DealerQuoteProduct['quantity_tiers'][number]) =>
                    row.quantity >= tier.min_quantity &&
                    (tier.max_quantity === null || row.quantity <= tier.max_quantity)
                )?.price ??
                quoteUnit(row)?.price ??
                row.price
              }}
            </template>
          </ElTableColumn>
          <ElTableColumn label="数量" width="170"
            ><template #default="{ row }"
              ><ElInputNumber
                v-model="row.quantity"
                class="!w-full"
                :min="row.minimum ?? 1"
                :step="row.step ?? 1"
                :max="
                  Math.floor(
                    (row.product?.dealer_max_quantity ?? 999999) / (quoteUnit(row)?.factor ?? 1)
                  )
                "
                step-strictly
                :precision="0" /></template
          ></ElTableColumn>
          <ElTableColumn label="操作" width="80"
            ><template #default="{ $index }"
              ><ElButton link type="danger" @click="form.items.splice($index, 1)"
                >移除</ElButton
              ></template
            ></ElTableColumn
          >
        </ElTable>
        <ElFormItem label="有效期至" required
          ><ElDatePicker
            v-model="form.valid_until"
            value-format="YYYY-MM-DD"
            placeholder="选择有效期"
        /></ElFormItem>
        <ElFormItem label="运费及杂费"><ElInput v-model="form.fees" /></ElFormItem>
        <ElFormItem label="折扣金额"><ElInput v-model="form.discount" /></ElFormItem>
        <ElFormItem label="交付及付款条款"
          ><ElInput v-model="form.terms" type="textarea" maxlength="3000"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="editing = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="
            form.store_id === undefined ||
            !form.customer_id ||
            !form.items.length ||
            !form.valid_until
          "
          @click="save"
          >保存草稿</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog
      :model-value="!!preview"
      title="报价预览"
      width="min(880px, 96vw)"
      @close="preview = undefined"
    >
      <div v-if="preview" id="dealer-quote-print" class="quote-sheet">
        <div class="quote-head">
          <div>{{ preview.format.company }} · {{ preview.channel }}</div>
          <h2>{{ preview.format.title }}</h2>
          <div v-if="preview.format.company !== preview.manufacturer">{{
            preview.manufacturer
          }}</div>
          <div>{{ preview.quotation_no }} · v{{ preview.version }}</div>
        </div>
        <div class="my-4 flex flex-wrap justify-between gap-3">
          <span>客户 {{ preview.customer }}</span
          ><span>报价日期 {{ preview.quote_date }}</span
          ><span>有效期至 {{ preview.valid_until }}</span>
        </div>
        <table>
          <thead
            ><tr
              ><th>商品 / 规格</th><th>单位</th><th>数量</th><th>人民币单价</th><th>建议零售价</th
              ><th>金额</th></tr
            ></thead
          >
          <tbody
            ><tr v-for="row in preview.items" :key="row.id + ':' + row.unit_code"
              ><td>{{ row.name_zh }} {{ row.spec_zh }}</td
              ><td
                >{{ row.unit_code
                }}<small v-if="row.unit_factor && row.unit_factor > 1" class="block"
                  >每单位 {{ row.unit_factor }} {{ row.base_unit }}</small
                ></td
              ><td>{{ row.quantity }}</td
              ><td>{{ row.price }}</td
              ><td>{{ row.suggested_retail_price ?? '—' }}</td
              ><td>{{ row.amount }}</td></tr
            ></tbody
          >
        </table>
        <div class="quote-total">
          <div>商品小计 ¥{{ preview.total_amount }}</div>
          <div>运费及杂费 ¥{{ preview.other_fee_amount }}</div>
          <div>折扣 ¥{{ preview.discount_amount }}</div>
          <div v-if="preview.tax"
            >{{ dealerOrderTaxLabel(preview.tax) }} ¥{{ preview.tax.amount }}</div
          >
          <strong>合计 ¥{{ preview.final_amount }}</strong>
        </div>
        <div v-if="preview.remark" class="mt-4 whitespace-pre-wrap">{{ preview.remark }}</div>
      </div>
      <template #footer>
        <ElButton
          v-if="preview?.status === 'ACCEPTED' && canAssist"
          @click="
            () => {
              assistedQuote = preview
              assistedVisible = true
              preview = undefined
            }
          "
        >
          按报价代客下单
        </ElButton>
        <ElButton v-if="canDownload" :loading="documentLoading" @click="openMail">
          报价邮件
        </ElButton>
        <ElButton
          v-if="hasAuth('export') && preview && !['DRAFT', 'PENDING'].includes(preview.status)"
          :loading="documentLoading"
          @click="openMailHistory(preview.id)"
          >邮件草稿记录</ElButton
        >
        <ElButton @click="printQuote">打印</ElButton>
        <ElButton v-if="canDownload" type="primary" :loading="documentLoading" @click="downloadPdf">
          下载 PDF
        </ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="mailVisible"
      title="报价邮件草稿"
      width="min(680px, 96vw)"
      align-center
      destroy-on-close
      @closed="mailPreview = false"
    >
      <ElForm
        v-if="mail"
        v-show="!mailPreview"
        :model="mail"
        label-position="top"
        class="max-h-[65dvh] overflow-y-auto pr-2"
        :disabled="documentLoading"
        @submit.prevent
      >
        <p class="mb-4 text-sm text-[var(--el-text-color-secondary)]">
          下载后在邮箱客户端打开，核对内容并发送。
        </p>
        <ElFormItem label="邮件模板">
          <ElSelect v-model="mailTemplateId" :empty-values="[]" @change="changeMailTemplate">
            <ElOption label="沿用报价模板" :value="-1" />
            <ElOption
              v-for="template in mailTemplates"
              :key="template.id"
              :label="template.name"
              :value="template.id"
            />
          </ElSelect>
        </ElFormItem>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <ElFormItem label="收件人邮箱" required>
            <ElInput v-model.trim="mail.to" type="email" />
          </ElFormItem>
          <ElFormItem label="抄送邮箱">
            <ElInput v-model.trim="mail.cc" type="email" />
          </ElFormItem>
        </div>
        <ElFormItem label="主题" required
          ><ElInput v-model="mail.subject" maxlength="400"
        /></ElFormItem>
        <ElFormItem label="正文" required>
          <ElInput v-model="mail.body" type="textarea" :rows="8" maxlength="40000" />
        </ElFormItem>
        <ElFormItem label="附件" required>
          <ElCheckbox v-model="mail.pdf">PDF 报价单</ElCheckbox>
          <ElCheckbox v-model="mail.xlsx">Excel 报价单</ElCheckbox>
        </ElFormItem>
      </ElForm>
      <div v-if="mail && mailPreview" class="mail-preview">
        <dl>
          <dt>收件人</dt><dd>{{ mail.to }}</dd>
          <template v-if="mail.cc"
            ><dt>抄送</dt><dd>{{ mail.cc }}</dd></template
          >
          <dt>主题</dt><dd>{{ mail.subject }}</dd> <dt>附件</dt
          ><dd>{{
            [mail.pdf ? 'PDF 报价单' : '', mail.xlsx ? 'Excel 报价单' : '']
              .filter(Boolean)
              .join('、')
          }}</dd>
        </dl>
        <p class="whitespace-pre-wrap">{{ mail.body }}</p>
      </div>
      <template #footer>
        <ElButton v-if="mailPreview" @click="mailPreview = false">返回编辑</ElButton>
        <ElButton v-else @click="mailVisible = false">返回报价</ElButton>
        <ElButton
          v-if="mail"
          type="primary"
          :loading="documentLoading"
          :disabled="
            !mail.to || !mail.subject.trim() || !mail.body.trim() || (!mail.pdf && !mail.xlsx)
          "
          @click="mailPreview ? downloadMail() : (mailPreview = true)"
        >
          {{ mailPreview ? '下载邮件草稿' : '预览邮件' }}
        </ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="mailHistoryVisible"
      title="邮件草稿记录"
      width="min(680px, 96vw)"
      align-center
    >
      <ElEmpty v-if="!mailHistory.length" description="暂无邮件草稿记录" />
      <div v-else class="max-h-[65dvh] overflow-y-auto">
        <details v-for="record in mailHistory" :key="record.id" class="mail-history-item">
          <summary>{{ record.subject }}</summary>
          <dl class="mail-preview">
            <dt>生成时间</dt><dd>{{ record.at }}</dd> <dt>报价版本</dt
            ><dd>第 {{ record.version }} 版</dd> <dt>模板</dt><dd>{{ record.template }}</dd>
            <dt>收件人</dt><dd>{{ record.to }}</dd>
            <template v-if="record.cc"
              ><dt>抄送</dt><dd>{{ record.cc }}</dd></template
            >
            <dt>附件</dt
            ><dd>{{
              [record.pdf ? 'PDF 报价单' : '', record.xlsx ? 'Excel 报价单' : '']
                .filter(Boolean)
                .join('、')
            }}</dd>
          </dl>
          <p class="whitespace-pre-wrap">{{ record.body }}</p>
        </details>
      </div>
    </ElDialog>

    <DealerAssistedOrder v-if="assistedVisible" v-model="assistedVisible" :quote="assistedQuote" />

    <ElDialog
      :model-value="!!share"
      title="报价分享链接"
      width="min(550px, 96vw)"
      @close="share = ''"
    >
      <ElInput :model-value="share" readonly />
      <template #footer><ElButton type="primary" @click="copyShare">复制链接</ElButton></template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { saveAs } from 'file-saver'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useUserStore } from '@/store/modules/user'
  import request from '@/utils/http'
  import DealerAssistedOrder from '../orders/DealerAssistedOrder.vue'
  import {
    changeDealerQuote,
    downloadDealerQuoteMail,
    downloadDealerQuotePdf,
    fetchDealerQuoteChannels,
    fetchDealerQuoteMail,
    fetchDealerQuoteMailHistory,
    fetchDealerQuotes,
    dealerOrderTaxLabel,
    fetchQuoteCustomers,
    fetchQuoteProducts,
    saveDealerQuote,
    type DealerQuote,
    type DealerQuoteMail,
    type DealerQuoteMailRecord,
    type DealerQuoteProduct
  } from '@/api/waimao/dealer-quotation'

  defineOptions({ name: 'WaimaoDealerQuotes' })
  const { hasAuth } = useAuth()
  const route = useRoute()
  let sourceCustomerNo = ''
  const userStore = useUserStore()
  const canAssist = computed(() =>
    userStore.getUserInfo.permissions?.some(
      (permission) => permission === '*' || permission === 'waimao.page.dealer_orders.create'
    )
  )
  const states: Record<string, string> = {
    DRAFT: '草稿',
    PENDING: '待审批',
    PUBLISHED: '已发布',
    ACCEPTED: '已接受',
    CONVERTED: '已转单',
    DECLINED: '已拒绝',
    REVOKED: '已撤销',
    EXPIRED: '已过期'
  }
  const quotes = ref<DealerQuote[]>([])
  const preview = ref<DealerQuote>()
  const mail = ref<DealerQuoteMail>()
  const mailVisible = ref(false)
  const mailQuoteId = ref(0)
  const mailTemplates = ref<Array<{ id: number; name: string }>>([])
  const mailTemplateId = ref(-1)
  const mailPreview = ref(false)
  const mailHistoryVisible = ref(false)
  const mailHistory = ref<DealerQuoteMailRecord[]>([])
  const documentLoading = ref(false)
  const canDownload = computed(
    () =>
      hasAuth('export') &&
      Boolean(
        preview.value && ['PUBLISHED', 'ACCEPTED', 'CONVERTED'].includes(preview.value.status)
      )
  )
  const assistedQuote = ref<DealerQuote>()
  const assistedVisible = ref(false)
  const keyword = ref('')
  const status = ref('')
  const filters = ref({ keyword: '', status: '' })
  const page = ref(1)
  const total = ref(0)
  const loading = ref(false)
  const exporting = ref(false)
  const saving = ref(false)
  const editing = ref(false)
  const share = ref('')
  const channels = ref<Array<{ id: number; name: string }>>([])
  const customers = ref<Array<{ id: number; name_zh: string; customer_no: string }>>([])
  const products = ref<DealerQuoteProduct[]>([])
  const templates = ref<Array<{ id: number; name: string }>>([])
  const form = reactive({
    id: 0,
    store_id: undefined as number | undefined,
    customer_id: undefined as number | undefined,
    template_id: 0,
    valid_until: '',
    fees: '0',
    discount: '0',
    terms: '',
    items: [] as Array<{
      id: number
      name_zh: string
      price: string
      unit_code: string
      base_unit?: string
      quantity: number
      minimum?: number
      step?: number
      product?: DealerQuoteProduct
    }>
  })

  async function load() {
    loading.value = true
    try {
      const result = await fetchDealerQuotes({ page: page.value, ...filters.value })
      quotes.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function search() {
    filters.value = { keyword: keyword.value.trim(), status: status.value }
    page.value = 1
    return load()
  }

  function resetSearch() {
    keyword.value = ''
    status.value = ''
    return search()
  }

  async function exportQuotes() {
    exporting.value = true
    try {
      const { blob, filename } = await request.download({
        url: '/api/dealer-quotes/export',
        params: filters.value,
        fallbackFilename: '经销商报价.xlsx'
      })
      saveAs(blob, filename)
    } finally {
      exporting.value = false
    }
  }

  async function edit(row?: DealerQuote, customerNo = '') {
    sourceCustomerNo = customerNo
    const options = await fetchDealerQuoteChannels()
    channels.value = options.channels
    templates.value = options.templates
    if (row && !templates.value.some((template) => template.id === row.format.id)) {
      templates.value.push({ id: row.format.id, name: row.format.title + '（原模板）' })
    }
    customers.value = row ? [{ id: row.customer_id, name_zh: row.customer, customer_no: '' }] : []
    products.value = []
    const savedProducts = row
      ? (
          await fetchQuoteProducts(row.dealer_store_id, row.customer_id, '', [
            ...new Set(row.items.map((item) => item.id))
          ])
        ).records
      : []
    Object.assign(form, {
      id: row?.id ?? 0,
      store_id:
        row?.dealer_store_id ??
        (options.channels.length === 1 ? options.channels[0].id : undefined),
      customer_id: row?.customer_id,
      template_id: row?.format.id ?? options.default_template_id,
      valid_until: row?.valid_until ?? options.default_valid_until,
      fees: row?.other_fee_amount ?? '0',
      discount: row?.discount_amount ?? '0',
      terms: row?.remark ?? '',
      items:
        row?.items.map((item) => ({
          ...item,
          product: savedProducts.find((product) => product.id === item.id)
        })) ?? []
    })
    for (const item of form.items) setQuoteUnit(item, false)
    editing.value = true
    if (!row && form.store_id !== undefined) await changeStore()
  }

  async function changeStore() {
    const store = form.store_id
    form.customer_id = undefined
    customers.value = []
    products.value = []
    form.items = []
    await searchCustomers(sourceCustomerNo)
    if (store !== form.store_id) return
    const customer = customers.value.find((item) => item.customer_no === sourceCustomerNo)
    if (customer) {
      form.customer_id = customer.id
      await changeCustomer()
    }
  }

  async function changeCustomer() {
    form.items = []
    await searchProducts('')
  }

  async function searchCustomers(keyword: string) {
    const store = form.store_id
    if (store === undefined) return
    const result = await fetchQuoteCustomers(store, keyword)
    if (store === form.store_id) customers.value = result.customers
  }

  async function searchProducts(keyword: string) {
    const { store_id, customer_id } = form
    if (store_id === undefined || !customer_id) return
    const result = await fetchQuoteProducts(store_id, customer_id, keyword)
    if (store_id === form.store_id && customer_id === form.customer_id)
      products.value = result.records
  }

  function addProduct(id: number) {
    const product = products.value.find((item) => item.id === id)
    if (!product) return
    const unit = availableQuoteUnit(product)
    if (unit !== undefined) {
      const row = {
        id,
        name_zh: product.name_zh,
        price: product.price,
        unit_code: unit,
        base_unit: product.unit_code,
        quantity: 1,
        product
      }
      setQuoteUnit(row)
      form.items.push(row)
    }
  }

  function quoteUnitTaken(id: number, unit: string, current?: (typeof form.items)[number]) {
    return form.items.some((item) => item !== current && item.id === id && item.unit_code === unit)
  }

  function availableQuoteUnit(product: DealerQuoteProduct) {
    const units = [product.unit_code, ...(product.order_units ?? []).map((unit) => unit.unit_code)]
    return units.find((unit) => !quoteUnitTaken(product.id, unit))
  }

  function quoteUnit(row: (typeof form.items)[number]) {
    return row.product?.order_units?.find((unit) => unit.unit_code === row.unit_code)
  }

  function setQuoteUnit(row: (typeof form.items)[number], reset = true) {
    if (!row.product) return
    const factor = quoteUnit(row)?.factor ?? 1
    const multiple = row.product.dealer_order_multiple
    let divisor = multiple
    let remainder = factor
    // 按包装单位订货，换算后仍需满足基础单位的订货倍数。
    while (remainder > 0) {
      const next = divisor % remainder
      divisor = remainder
      remainder = next
    }
    row.step = multiple / divisor
    row.minimum = Math.ceil(row.product.dealer_min_quantity / factor / row.step) * row.step
    if (reset) row.quantity = row.minimum
  }

  async function save() {
    const { store_id, customer_id } = form
    if (store_id === undefined || !customer_id) return
    saving.value = true
    try {
      await saveDealerQuote({
        ...form,
        store_id,
        customer_id,
        items: form.items.map((item) => ({
          product_id: item.id,
          quantity: item.quantity,
          unit_code:
            item.base_unit !== undefined && item.unit_code !== item.base_unit
              ? item.unit_code
              : undefined
        }))
      })
      editing.value = false
      ElMessage.success('报价草稿已保存')
      await load()
    } finally {
      saving.value = false
    }
  }

  async function change(row: DealerQuote, action: 'publish' | 'revoke') {
    const title = action === 'publish' ? '发布报价' : '撤销报价'
    const confirmed = await ElMessageBox.confirm(`确认${title} ${row.quotation_no}？`, title).then(
      () => true,
      () => false
    )
    if (!confirmed) return
    const result = await changeDealerQuote(row.id, action)
    if (result.share)
      share.value = new URL(`/dealer-quote.html#${result.share}`, location.origin).href
    await load()
  }

  function printQuote() {
    window.print()
  }

  /** 预填的是报价保存时的模板，邮件内容可在下载前修改。 */
  async function openMail() {
    if (!preview.value || documentLoading.value) return
    const id = preview.value.id
    documentLoading.value = true
    try {
      const { templates, ...fields } = await fetchDealerQuoteMail(id, null)
      mail.value = fields
      mailTemplates.value = templates
      mailTemplateId.value = -1
      mailQuoteId.value = id
      mailVisible.value = true
    } finally {
      documentLoading.value = false
    }
  }

  /** 切换模板时保留已输入的收件人及抄送地址。 */
  async function changeMailTemplate() {
    if (!mail.value) return
    const previous = mail.value
    documentLoading.value = true
    try {
      const { templates, ...fields } = await fetchDealerQuoteMail(
        mailQuoteId.value,
        mailTemplateId.value === -1 ? null : mailTemplateId.value
      )
      mail.value = { ...fields, to: previous.to, cc: previous.cc }
      mailTemplates.value = templates
    } finally {
      documentLoading.value = false
    }
  }

  /** 查看该报价最近五次成功生成的草稿。 */
  async function openMailHistory(id: number) {
    documentLoading.value = true
    try {
      mailHistory.value = (await fetchDealerQuoteMailHistory(id)).records
      mailHistoryVisible.value = true
    } finally {
      documentLoading.value = false
    }
  }

  /** 下载报价附件并保留当前预览。 */
  async function downloadPdf() {
    if (!preview.value || documentLoading.value) return
    documentLoading.value = true
    try {
      const { blob, filename } = await downloadDealerQuotePdf(preview.value.id)
      saveAs(blob, filename)
    } finally {
      documentLoading.value = false
    }
  }

  /** 生成可由本地邮件客户端打开的草稿。 */
  async function downloadMail() {
    if (!mail.value || documentLoading.value) return
    documentLoading.value = true
    try {
      const { blob, filename } = await downloadDealerQuoteMail(
        mailQuoteId.value,
        mail.value,
        mailTemplateId.value === -1 ? null : mailTemplateId.value
      )
      saveAs(blob, filename)
    } finally {
      documentLoading.value = false
    }
  }

  async function copyShare() {
    await navigator.clipboard.writeText(share.value)
    ElMessage.success('已复制分享链接')
  }

  onMounted(() => {
    void load()
    const customerNo = route.query.customer_no
    if (hasAuth('create') && typeof customerNo === 'string' && customerNo) {
      void edit(undefined, customerNo)
    }
  })
</script>

<style scoped>
  .mail-preview {
    max-height: 62dvh;
    overflow: auto;
    overflow-wrap: anywhere;
  }

  .mail-preview dl,
  dl.mail-preview {
    display: grid;
    grid-template-columns: max-content minmax(0, 1fr);
    gap: 8px 16px;
    margin-bottom: 16px;
  }

  .mail-preview dt {
    color: var(--el-text-color-secondary);
  }

  .mail-history-item {
    padding: 12px 4px;
    border-bottom: 1px solid var(--el-border-color-light);
    overflow-wrap: anywhere;
  }

  .mail-history-item summary {
    cursor: pointer;
    font-weight: 600;
    margin-bottom: 8px;
  }
  .quote-sheet {
    color: #172e39;
    padding: 24px;
    background: white;
  }
  .quote-head {
    border-bottom: 3px solid #1a5262;
    padding-bottom: 12px;
  }
  .quote-head h2 {
    font-size: 28px;
    font-weight: 700;
    margin: 8px 0 4px;
  }
  .quote-sheet table {
    width: 100%;
    border-collapse: collapse;
  }
  .quote-sheet th,
  .quote-sheet td {
    text-align: left;
    padding: 8px;
    border-bottom: 1px solid #ccd6dc;
  }
  .quote-sheet th {
    background: #eef5f7;
  }
  .quote-total {
    margin-top: 16px;
    text-align: right;
    line-height: 1.8;
  }
  .quote-total strong {
    font-size: 18px;
  }
  @media print {
    :global(body:has(#dealer-quote-print) *) {
      visibility: hidden;
    }
    :global(body:has(#dealer-quote-print) #dealer-quote-print),
    :global(body:has(#dealer-quote-print) #dealer-quote-print *) {
      visibility: visible;
    }
    :global(#dealer-quote-print) {
      position: absolute;
      inset: 0;
      overflow: visible;
      width: 100%;
    }
  }
</style>
