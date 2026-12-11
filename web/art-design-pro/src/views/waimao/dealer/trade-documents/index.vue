<template>
  <div class="m-4">
    <ElCard>
      <template #header>
        <div class="flex items-center justify-between">
          <h1 class="text-lg font-semibold">国际商务单据</h1>
          <ElButton v-if="hasAuth('create')" type="primary" @click="start">新增单据</ElButton>
        </div>
      </template>
      <div class="mb-4 flex gap-2">
        <ElInput
          v-model="keyword"
          clearable
          class="!w-80"
          placeholder="单据编号、订单编号或经销商"
          @keyup.enter="search"
        />
        <ElButton type="primary" @click="search">查询</ElButton>
      </div>
      <ElTable v-loading="loading" :data="rows" row-key="id">
        <ElTableColumn prop="number" label="单据编号" min-width="190" />
        <ElTableColumn label="单据类型" min-width="120">
          <template #default="{ row }">{{ types[row.type as DocumentType] }}</template>
        </ElTableColumn>
        <ElTableColumn prop="order_no" label="来源订单" min-width="190" />
        <ElTableColumn prop="customer" label="经销商" min-width="130" />
        <ElTableColumn prop="currency" label="币种" width="85" />
        <ElTableColumn prop="created_at" label="制单日期" min-width="165" />
        <ElTableColumn label="操作" width="165" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="open(row.id)">详情</ElButton>
            <ElButton link type="primary" @click="download(row)">下载 PDF</ElButton>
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
      v-model="creating"
      title="生成商务单据"
      width="min(600px, 94vw)"
      top="5vh"
      destroy-on-close
    >
      <ElForm label-position="top" class="trade-document-form">
        <ElFormItem label="来源订单" required>
          <ElSelect
            v-model="form.order_id"
            filterable
            remote
            :loading="findingOrders"
            :remote-method="findOrders"
            class="w-full"
            placeholder="搜索订单编号或经销商"
            @change="selectOrder"
          >
            <ElOption
              v-for="order in orders"
              :key="order.id"
              :value="order.id"
              :label="order.sales_no + ' · ' + order.customer"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="单据类型" required>
          <ElSelect v-model="form.type" class="w-full">
            <ElOption v-for="(label, type) in types" :key="type" :label="label" :value="type" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="form.type !== 'PI'" label="发货批次" required>
          <ElSelect v-model="form.shipment_id" class="w-full" placeholder="选择已发货批次">
            <ElOption
              v-for="shipment in shipments"
              :key="shipment.id"
              :value="shipment.id"
              :label="'#' + shipment.id + ' · ' + shipment.created_at"
            />
          </ElSelect>
          <div v-if="!shipments.length" class="text-sm text-gray-500">该订单暂无实际发货批次</div>
        </ElFormItem>
        <ElFormItem label="客户 PO 编号"
          ><ElInput v-model="form.customer_po_no" maxlength="120"
        /></ElFormItem>
        <div class="grid grid-cols-2 gap-3">
          <ElFormItem label="单据语言">
            <ElSelect v-model="form.locale"
              ><ElOption label="简体中文" value="zh-CN" /><ElOption label="English" value="en-US"
            /></ElSelect>
          </ElFormItem>
          <ElFormItem label="币种">
            <ElSelect
              v-model="form.currency"
              @change="form.exchange_rate = form.currency === 'CNY' ? '1' : ''"
            >
              <ElOption
                v-for="currency in currencies"
                :key="currency"
                :label="currency"
                :value="currency"
              />
            </ElSelect>
          </ElFormItem>
        </div>
        <ElFormItem label="冻结汇率（1 外币 = CNY）" required>
          <ElInput
            v-model="form.exchange_rate"
            :disabled="form.currency === 'CNY'"
            inputmode="decimal"
          />
        </ElFormItem>
        <ElFormItem label="贸易条款"
          ><ElInput v-model="form.terms" maxlength="120" placeholder="如 FOB Shanghai"
        /></ElFormItem>
        <ElFormItem label="备注 / 包装说明"
          ><ElInput v-model="form.note" type="textarea" :rows="3" maxlength="3000"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="creating = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="
            !form.order_id || !form.exchange_rate || (form.type !== 'PI' && !form.shipment_id)
          "
          @click="issue"
          >签发单据</ElButton
        >
      </template>
    </ElDialog>
    <ElDialog
      v-model="showDetail"
      :title="detail ? types[detail.type] + ' · ' + detail.number : '单据详情'"
      width="min(960px, 92vw)"
    >
      <template v-if="detail">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem label="来源订单">{{ detail.order_no }}</ElDescriptionsItem>
          <ElDescriptionsItem label="客户 PO">{{
            detail.customer_po_no || '—'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="经销商">{{ detail.customer }}</ElDescriptionsItem>
          <ElDescriptionsItem label="收货地址">{{ detail.address || '—' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="贸易条款">{{ detail.terms || '—' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="币种 / 汇率"
            >{{ detail.currency }} / {{ detail.exchange_rate }}</ElDescriptionsItem
          >
          <ElDescriptionsItem label="发货批次">{{ detail.shipment_id || '—' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="备注">{{ detail.note || '—' }}</ElDescriptionsItem>
        </ElDescriptions>
        <ElTable :data="detail.items" class="mt-4">
          <ElTableColumn prop="sku" label="货号" min-width="100" />
          <ElTableColumn prop="name" label="商品" min-width="150" />
          <ElTableColumn label="数量" width="105">
            <template #default="{ row }"
              >{{ row.quantity
              }}<template v-if="row.gift_quantity"
                >（赠 {{ row.gift_quantity }}）</template
              ></template
            >
          </ElTableColumn>
          <ElTableColumn prop="unit" label="单位" width="75" />
          <ElTableColumn prop="hs_code" label="HS 编码" min-width="100" />
          <template v-if="detail.type === 'PL'">
            <ElTableColumn prop="net_weight" label="净重 kg" />
            <ElTableColumn prop="gross_weight" label="毛重 kg" />
          </template>
          <template v-else>
            <ElTableColumn prop="unit_price" label="单价" />
            <ElTableColumn prop="amount" label="金额" />
          </template>
        </ElTable>
        <div v-if="detail.type !== 'PL'" class="mt-4 text-right"
          >未税 {{ detail.net }} · 税额 {{ detail.tax }} · 含税 {{ detail.currency }}
          {{ detail.total }}</div
        >
        <p class="mt-4 text-sm text-gray-500"
          >商业文件仅用于交易沟通与履约凭证，不作为正式税务发票。</p
        >
      </template>
      <template #footer
        ><ElButton v-if="detail" type="primary" @click="download(detail)"
          >下载 PDF</ElButton
        ></template
      >
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import request from '@/utils/http'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  const { hasAuth } = useAuth()
  const types = { PI: '形式发票', INV: '商业发票', PL: '装箱单' }
  type DocumentType = keyof typeof types
  interface DocumentRow {
    id: number
    number: string
    type: DocumentType
    order_no: string
    customer: string
    currency: string
    created_at: string
  }
  interface DocumentDetail extends DocumentRow {
    customer_po_no: string
    address: string
    terms: string
    exchange_rate: string
    shipment_id: number
    note: string
    items: Record<string, string | number | null>[]
    net?: string
    tax?: string
    total?: string
  }
  const currencies = ['CNY', 'USD', 'EUR', 'GBP', 'JPY', 'HKD', 'AUD', 'CAD']
  const endpoint = '/api/dealer-trade-documents'
  const rows = ref<DocumentRow[]>([])
  const orders = ref<{ id: number; sales_no: string; customer: string }[]>([])
  const shipments = ref<{ id: number; created_at: string }[]>([])
  const form = reactive({
    order_id: undefined as number | undefined,
    type: 'PI' as DocumentType,
    shipment_id: undefined as number | undefined,
    locale: 'zh-CN',
    currency: 'CNY',
    exchange_rate: '1',
    customer_po_no: '',
    terms: '',
    note: ''
  })
  const keyword = ref('')
  const page = ref(1)
  const total = ref(0)
  const loading = ref(false)
  const findingOrders = ref(false)
  const saving = ref(false)
  const creating = ref(false)
  const showDetail = ref(false)
  const detail = ref<DocumentDetail>()
  let orderSearchVersion = 0

  async function load() {
    loading.value = true
    try {
      const result = await request.get<{ records: DocumentRow[]; total: number }>({
        url: endpoint,
        params: { keyword: keyword.value, page: page.value, limit: 20 }
      })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }
  function search() {
    page.value = 1
    void load()
  }
  async function findOrders(keyword = '') {
    const version = ++orderSearchVersion
    findingOrders.value = true
    try {
      const result = await request.get<{ orders: typeof orders.value }>({
        url: endpoint + '/sources',
        params: { keyword }
      })
      if (version === orderSearchVersion) orders.value = result.orders
    } finally {
      if (version === orderSearchVersion) findingOrders.value = false
    }
  }
  async function selectOrder(id: number) {
    form.shipment_id = undefined
    shipments.value = []
    const result = await request.get<{ shipments: typeof shipments.value; customer_po_no: string }>(
      { url: endpoint + '/sources', params: { order_id: id } }
    )
    if (form.order_id === id) {
      shipments.value = result.shipments
      form.customer_po_no = result.customer_po_no
    }
  }
  async function start() {
    Object.assign(form, {
      order_id: undefined,
      shipment_id: undefined,
      type: 'PI',
      locale: 'zh-CN',
      currency: 'CNY',
      exchange_rate: '1',
      customer_po_no: '',
      terms: '',
      note: ''
    })
    shipments.value = []
    creating.value = true
    await findOrders()
  }
  async function open(id: number) {
    detail.value = (
      await request.get<{ document: DocumentDetail }>({ url: endpoint + '/detail', params: { id } })
    ).document
    showDetail.value = true
  }
  async function issue() {
    saving.value = true
    try {
      const result = await request.post<{ id: number }>({
        url: endpoint + '/issue',
        data: { ...form, shipment_id: form.type === 'PI' ? undefined : form.shipment_id }
      })
      creating.value = false
      await load()
      await open(result.id)
    } finally {
      saving.value = false
    }
  }
  async function download(row: DocumentRow) {
    const file = await request.download({
      url: endpoint + '/detail',
      params: { id: row.id, format: 'pdf' },
      fallbackFilename: row.number + '.pdf'
    })
    saveBlobFile(file.blob, file.filename)
  }
  onMounted(load)
</script>

<style scoped>
  .trade-document-form {
    max-height: 67dvh;
    overflow-y: auto;
    padding: 0 6px 4px 2px;
  }
</style>
