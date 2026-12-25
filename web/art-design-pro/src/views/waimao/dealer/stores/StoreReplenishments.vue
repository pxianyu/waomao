<template>
  <ElDialog v-model="visible" :title="store.name + ' · 门店补货'" width="min(900px, 96vw)">
    <div v-if="!detail && !action">
      <ElButton v-if="store.enabled" type="primary" class="mb-3" @click="start('request')"
        >申请补货</ElButton
      >
      <ElButton v-if="hasAuth('replenish_settle')" class="mb-3" @click="loadStatement">
        补货对账
      </ElButton>
      <ElTable :data="rows" row-key="id">
        <ElTableColumn prop="id" label="补货单号" />
        <ElTableColumn label="状态"
          ><template #default="{ row }">{{ statuses[row.status] }}</template></ElTableColumn
        >
        <ElTableColumn prop="created_at" label="申请时间" />
        <ElTableColumn label="操作"
          ><template #default="{ row }"
            ><ElButton link type="primary" @click="open(row.id)">查看</ElButton></template
          ></ElTableColumn
        >
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        :page-size="20"
        :total="total"
        layout="total, prev, pager, next"
        @current-change="load"
      />
    </div>
    <template v-else>
      <ElButton class="mb-3" @click="back">返回</ElButton>
      <template v-if="detail && !action">
        <div class="mb-3 flex flex-wrap gap-4">
          <span>补货单 {{ detail.id }}</span>
          <span>{{ statuses[detail.status] }}</span>
          <span v-if="detail.sales_order_id">厂家供货单 IS{{ detail.id }}</span>
          <span v-if="detail.purchase_order_id">门店采购单 IP{{ detail.id }}</span>
        </div>
        <ElTable :data="detail.items" row-key="id">
          <ElTableColumn prop="name_zh" label="商品" />
          <ElTableColumn prop="quantity" label="申请数量" width="105" />
          <ElTableColumn prop="price" label="供货单价" width="105" />
          <ElTableColumn prop="amount" label="金额" width="110" />
        </ElTable>
        <ElButton
          v-if="canSupply && detail.status === 'PENDING'"
          type="primary"
          class="my-3"
          @click="start('confirm')"
          >确认供货</ElButton
        >
        <ElButton
          v-if="
            canSupply &&
            detail.status === 'CONFIRMED' &&
            remainingToShip.some((line) => line.remaining > 0)
          "
          type="primary"
          class="my-3"
          @click="start('ship')"
          >厂家出库</ElButton
        >
        <ElButton
          v-if="
            canSupply &&
            detail.status === 'CONFIRMED' &&
            remainingToShip.some((line) => line.remaining > 0)
          "
          type="danger"
          plain
          @click="start('cancel')"
          >取消未发商品</ElButton
        >
        <ElTable v-if="detail.events.length" :data="detail.events" row-key="id" class="mt-4">
          <ElTableColumn label="批次"
            ><template #default="{ row }"
              >{{ batchActions[row.action as Batch['action']] }} {{ row.id }}</template
            ></ElTableColumn
          >
          <ElTableColumn prop="created_at" label="发生时间" min-width="140" />
          <ElTableColumn prop="amount" label="金额" />
          <ElTableColumn prop="reason" label="差异说明" show-overflow-tooltip />
          <ElTableColumn v-if="detail.payables" label="已确认退款" min-width="135">
            <template #default="{ row }">
              <template v-if="row.refund">
                <div>¥{{ row.refund.amount }}</div>
                <span class="text-xs">{{ row.refund.date }} {{ row.refund.reference }}</span>
              </template>
            </template>
          </ElTableColumn>
          <ElTableColumn label="操作">
            <template #default="{ row }">
              <ElButton
                v-if="
                  detail.status === 'CONFIRMED' &&
                  row.action === 'SHIP' &&
                  remainingToReceive(row).some((line) => line.remaining > 0)
                "
                link
                type="primary"
                @click="start('receive', row)"
                >门店收货</ElButton
              >
              <ElButton
                v-if="
                  canSupply &&
                  detail.status === 'CONFIRMED' &&
                  row.action === 'SHIP' &&
                  remainingToReceive(row).some((line) => line.remaining > 0)
                "
                link
                type="warning"
                @click="start('short', row)"
                >登记短收</ElButton
              >
              <ElButton
                v-if="
                  canSupply &&
                  row.action === 'RECEIVE' &&
                  remainingToReturn(row).some((line) => line.remaining > 0)
                "
                link
                type="warning"
                @click="start('return', row)"
                >确认退回厂家</ElButton
              >
            </template>
          </ElTableColumn>
        </ElTable>
        <template v-if="detail.payables?.length">
          <h3 class="mb-2 mt-4 font-semibold">门店应付</h3>
          <ElTable :data="detail.payables" row-key="id">
            <ElTableColumn type="expand">
              <template #default="{ row }">
                <ElTable :data="row.payments" empty-text="尚无付款">
                  <ElTableColumn prop="payment_date" label="付款日期" />
                  <ElTableColumn prop="remark" label="银行流水号" />
                  <ElTableColumn prop="amount" label="核销金额" />
                </ElTable>
              </template>
            </ElTableColumn>
            <ElTableColumn prop="payable_no" label="应付单号" />
            <ElTableColumn prop="source_id" label="收货批次" />
            <ElTableColumn prop="total_amount" label="应付金额" />
            <ElTableColumn prop="paid_amount" label="已核销" />
            <ElTableColumn label="操作">
              <template #default="{ row }">
                <ElButton
                  v-if="row.status !== 'PAID'"
                  link
                  type="primary"
                  @click="startSettlement(row)"
                  >登记付款</ElButton
                >
              </template>
            </ElTableColumn>
          </ElTable>
        </template>
        <template v-if="detail.receivables?.length">
          <h3 class="mb-2 mt-4 font-semibold">厂家应收</h3>
          <ElTable :data="detail.receivables" row-key="id">
            <ElTableColumn prop="receivable_no" label="应收单号" />
            <ElTableColumn prop="source_id" label="出库批次" />
            <ElTableColumn prop="total_amount" label="应收金额" />
            <ElTableColumn prop="received_amount" label="已核销" />
            <ElTableColumn label="操作">
              <template #default="{ row }">
                <ElButton
                  v-if="row.status !== 'RECEIVED'"
                  link
                  type="primary"
                  @click="startSettlement(row, true)"
                >
                  登记厂家收款
                </ElButton>
              </template>
            </ElTableColumn>
          </ElTable>
        </template>
      </template>
      <template v-else-if="action">
        <ElForm label-width="110px" :disabled="saving">
          <ElFormItem v-if="action === 'request'" label="补货商品">
            <ElSelect
              :model-value="undefined"
              filterable
              remote
              :remote-method="(keyword) => search('product', keyword)"
              @change="add"
            >
              <ElOption
                v-for="item in choices.product"
                :key="item.id"
                :label="item.label"
                :value="item.id"
              />
            </ElSelect>
          </ElFormItem>
          <template v-if="action === 'confirm'">
            <ElFormItem label="出库仓库" required>
              <ElSelect v-model="warehouseId"
                ><ElOption
                  v-for="item in warehouses"
                  :key="item.value"
                  :label="item.label"
                  :value="item.value"
              /></ElSelect>
            </ElFormItem>
            <ElFormItem label="内部客户" required>
              <ElSelect
                v-model="customerId"
                filterable
                remote
                :remote-method="(keyword) => search('customer', keyword)"
              >
                <ElOption
                  v-for="item in choices.customer"
                  :key="item.id"
                  :label="item.label"
                  :value="item.id"
                />
              </ElSelect>
            </ElFormItem>
            <ElFormItem label="内部供应商" required>
              <div class="flex w-full flex-wrap gap-2">
                <ElSelect
                  v-model="supplierId"
                  class="!w-auto min-w-40 flex-1"
                  filterable
                  remote
                  :remote-method="(keyword) => search('supplier', keyword)"
                >
                  <ElOption
                    v-for="item in choices.supplier"
                    :key="item.id"
                    :label="item.label"
                    :value="item.id"
                  />
                </ElSelect>
                <ElButton v-if="supplierName === undefined" @click="supplierName = ''">
                  新增内部供应商
                </ElButton>
              </div>
            </ElFormItem>
            <ElFormItem v-if="supplierName !== undefined" label="供应商名称" required>
              <div class="flex w-full flex-wrap gap-2">
                <ElInput
                  v-model="supplierName"
                  class="!w-auto min-w-40 flex-1"
                  aria-label="供应商名称"
                  maxlength="180"
                  @keydown.enter.prevent="saveSupplier"
                />
                <ElButton type="primary" :disabled="!supplierName.trim()" @click="saveSupplier">
                  保存供应商
                </ElButton>
                <ElButton class="!ml-0" @click="supplierName = undefined">取消新增</ElButton>
              </div>
            </ElFormItem>
          </template>
          <ElFormItem
            v-if="action === 'short' || action === 'return' || action === 'cancel'"
            label="双方确认说明"
            required
          >
            <ElInput v-model.trim="shortReason" type="textarea" maxlength="255" />
          </ElFormItem>
          <template v-if="(action === 'return' || action === 'short') && detail?.receivables">
            <ElFormItem label="已确认退款">
              <ElCheckbox v-model="refundEnabled">登记厂家已退、门店已收到的款项</ElCheckbox>
              <div v-if="action === 'short'" class="text-xs"
                >仅登记短收后厂家多收的差额，门店应付按实际收货计算。</div
              >
            </ElFormItem>
            <template v-if="refundEnabled">
              <ElFormItem label="退款金额" required
                ><ElInput v-model="refund.amount" inputmode="decimal"
              /></ElFormItem>
              <ElFormItem label="退款日期" required>
                <ElDatePicker v-model="refund.date" type="date" value-format="YYYY-MM-DD" />
              </ElFormItem>
              <ElFormItem label="退款流水号" required
                ><ElInput v-model="refund.reference" maxlength="120"
              /></ElFormItem>
            </template>
          </template>
          <ElTable :data="lines" row-key="id">
            <ElTableColumn prop="name_zh" label="商品" />
            <ElTableColumn
              v-if="action === 'confirm'"
              prop="quantity"
              label="供货数量"
              width="100"
            />
            <ElTableColumn
              v-if="action === 'ship' || action === 'receive' || action === 'cancel'"
              prop="remaining"
              label="剩余数量"
              width="100"
            />
            <ElTableColumn
              :label="action === 'confirm' ? '供货单价（元）' : '本次数量'"
              width="170"
            >
              <template #default="{ row }">
                <ElInput v-if="action === 'confirm'" v-model="row.price" />
                <ElInputNumber
                  v-else
                  v-model="row.quantity"
                  :min="action === 'request' ? 1 : 0"
                  :max="row.remaining"
                  :precision="0"
                />
              </template>
            </ElTableColumn>
            <ElTableColumn v-if="action === 'request'" width="75">
              <template #default="{ $index }"
                ><ElButton type="danger" link @click="lines.splice($index, 1)"
                  >移除</ElButton
                ></template
              >
            </ElTableColumn>
          </ElTable>
        </ElForm>
        <ElButton class="mt-4" type="primary" :loading="saving" :disabled="!valid" @click="save">{{
          actions[action]
        }}</ElButton>
      </template>
    </template>
  </ElDialog>
  <ElDialog
    v-model="settlementVisible"
    :title="settlement.factory ? '核销厂家应收' : '核销门店应付'"
    width="min(460px, 96vw)"
  >
    <ElForm label-width="95px" :disabled="saving" @submit.prevent="settle">
      <ElFormItem label="账款单号">{{ settlement.billNumber }}</ElFormItem>
      <ElFormItem label="核销金额" required
        ><ElInput v-model.trim="settlement.amount"
      /></ElFormItem>
      <ElFormItem label="收付款日期" required
        ><ElDatePicker v-model="settlement.date" type="date" value-format="YYYY-MM-DD"
      /></ElFormItem>
      <ElFormItem label="银行流水号" required
        ><ElInput v-model.trim="settlement.reference" maxlength="120"
      /></ElFormItem>
      <ElButton
        type="primary"
        native-type="submit"
        :loading="saving"
        :disabled="!settlement.amount || !settlement.reference || !settlement.date"
        >{{ settlement.factory ? '登记已收款' : '登记已付款' }}</ElButton
      >
    </ElForm>
  </ElDialog>
  <ElDialog v-model="statementVisible" :title="store.name + ' · 补货对账'" width="min(920px, 96vw)">
    <div class="mb-4 flex flex-wrap gap-2">
      <ElDatePicker
        v-model="period"
        type="daterange"
        value-format="YYYY-MM-DD"
        start-placeholder="开始日期"
        end-placeholder="结束日期"
      />
      <ElButton type="primary" :loading="readingStatement" @click="loadStatement">查询</ElButton>
    </div>
    <template v-if="statement">
      <p class="mb-3">{{ statement.from }} 至 {{ statement.to }}</p>
      <ElTable
        :data="Object.entries(statement.books).map(([book, values]) => ({ book, ...values }))"
      >
        <ElTableColumn label="账套"
          ><template #default="{ row }">{{ bookLabels[row.book as Book] }}</template></ElTableColumn
        >
        <ElTableColumn prop="opening" label="期初未结" />
        <ElTableColumn prop="billed" label="本期入账" />
        <ElTableColumn prop="credited" label="短收及退回" />
        <ElTableColumn prop="paid" label="已核销收付款" />
        <ElTableColumn prop="refunded" label="已确认退款" />
        <ElTableColumn prop="closing" label="期末未结" />
      </ElTable>
      <ElTable
        :data="statement.entries"
        class="mt-4"
        empty-text="期间内没有补货流水"
        max-height="440"
      >
        <ElTableColumn prop="day" label="日期" width="115" />
        <ElTableColumn label="账套"
          ><template #default="{ row }">{{ bookLabels[row.book as Book] }}</template></ElTableColumn
        >
        <ElTableColumn label="业务"
          ><template #default="{ row }">{{
            statementKinds[row.kind as keyof typeof statementKinds]
          }}</template></ElTableColumn
        >
        <ElTableColumn prop="batch_id" label="关联批次" />
        <ElTableColumn prop="amount" label="金额（元）" />
        <ElTableColumn prop="movement" label="未结变动" />
        <ElTableColumn label="补货单">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              @click="
                async () => {
                  await open(row.replenishment_id)
                  statementVisible = false
                }
              "
            >
              {{ row.replenishment_id }}
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import { ElMessage } from 'element-plus'
  import request from '@/utils/http'
  import type { SalesStore, StoreOption } from '@/api/waimao/sales-store'
  import { useAuth } from '@/hooks/core/useAuth'

  type Action = 'request' | 'confirm' | 'ship' | 'receive' | 'short' | 'return' | 'cancel'
  interface Line {
    id: number
    name_zh: string
    quantity: number
    price?: string
    amount?: string
  }
  interface Supply {
    id: number
    status: string
    sales_order_id?: number
    purchase_order_id?: number
    created_at: string
  }
  interface Batch {
    id: number
    action: 'SHIP' | 'RECEIVE' | 'SHORT' | 'RETURN' | 'CANCEL'
    shipment_id?: number
    items: Line[]
    refund?: { amount: string; date: string; reference: string }
  }
  interface Payable {
    id: number
    payable_no: string
    status: string
  }
  interface Receivable {
    id: number
    receivable_no: string
    status: string
  }
  const props = defineProps<{ store: SalesStore; canSupply: boolean; showStatement: boolean }>()
  const { hasAuth } = useAuth()
  const visible = defineModel<boolean>({ required: true })
  const endpoint = '/api/stores/replenishments'
  const statuses: Record<string, string> = {
    PENDING: '待确认',
    CONFIRMED: '履约中',
    CANCELLED: '已取消',
    COMPLETED: '已完成'
  }
  const actions = {
    request: '提交补货申请',
    confirm: '确认供货',
    ship: '确认出库',
    cancel: '确认取消所填数量并释放预占',
    receive: '确认收货',
    short: '确认短收并冲减厂家应收',
    return: '确认退回并冲减双方账款'
  }
  const batchActions = {
    SHIP: '出库',
    RECEIVE: '收货',
    SHORT: '短收',
    RETURN: '退回',
    CANCEL: '取消'
  }
  const bookLabels = { STORE: '门店应付', FACTORY: '厂家应收' }
  type Book = keyof typeof bookLabels
  const statementKinds = { ...batchActions, PAYMENT: '收付款核销', REFUND: '实际退款' }
  const period = ref<[string, string]>()
  const statementVisible = ref(false)
  const readingStatement = ref(false)
  const statement = ref<{
    from: string
    to: string
    books: Partial<
      Record<
        Book,
        Record<'opening' | 'billed' | 'credited' | 'paid' | 'refunded' | 'closing', string>
      >
    >
    entries: Array<{
      replenishment_id: number
      batch_id: number
      day: string
      amount: string
      movement: string
    }>
  }>()
  const rows = ref<Supply[]>([])
  const detail = ref<
    Supply & { items: Line[]; events: Batch[]; payables?: Payable[]; receivables?: Receivable[] }
  >()
  const action = ref<Action>()
  const lines = ref<Array<Line & { remaining?: number }>>([])
  const page = ref(1)
  const total = ref(0)
  const saving = ref(false)
  const settlementVisible = ref(false)
  const settlement = reactive({
    billId: 0,
    billNumber: '',
    factory: false,
    amount: '',
    date: '',
    reference: ''
  })
  const warehouseId = ref<number>()
  const customerId = ref<number>()
  const supplierId = ref<number>()
  const supplierName = ref<string>()
  const shipmentId = ref<number>()
  const shortReason = ref('')
  const refundEnabled = ref(false)
  const refund = reactive({ amount: '', date: '', reference: '' })
  const choices = reactive<Record<'product' | 'customer' | 'supplier', StoreOption[]>>({
    product: [],
    customer: [],
    supplier: []
  })
  const warehouses = ref<Array<{ value: number; label: string }>>([])
  let requestId = ''
  const valid = computed(() =>
    action.value === 'confirm'
      ? warehouseId.value &&
        customerId.value &&
        supplierId.value &&
        supplierName.value === undefined &&
        lines.value.every((line) => Number(line.price) > 0)
      : lines.value.some((line) => line.quantity > 0) &&
        (!['short', 'return', 'cancel'].includes(action.value ?? '') || !!shortReason.value) &&
        (!refundEnabled.value || (!!refund.amount && !!refund.date && !!refund.reference.trim()))
  )

  function remainingToReceive(shipment: Batch) {
    const received =
      detail.value?.events
        .filter(
          (event) =>
            (event.action === 'RECEIVE' || event.action === 'SHORT') &&
            event.shipment_id === shipment.id
        )
        .flatMap((event) => event.items) ?? []
    return shipment.items.map((line) => ({
      ...line,
      quantity: 0,
      remaining:
        line.quantity -
        received.filter((item) => item.id === line.id).reduce((sum, item) => sum + item.quantity, 0)
    }))
  }

  function remainingToReturn(receipt: Batch) {
    const returned =
      detail.value?.events
        .filter((event) => event.action === 'RETURN' && event.shipment_id === receipt.id)
        .flatMap((event) => event.items) ?? []
    return receipt.items.map((line) => ({
      ...line,
      quantity: 0,
      remaining:
        line.quantity -
        returned.filter((item) => item.id === line.id).reduce((sum, item) => sum + item.quantity, 0)
    }))
  }

  const remainingToShip = computed(() => {
    if (!detail.value) return []
    const shipped = detail.value.events
      .filter((event) => event.action === 'SHIP' || event.action === 'CANCEL')
      .flatMap((event) => event.items)
    return detail.value.items.map((line) => ({
      ...line,
      quantity: 0,
      remaining:
        line.quantity -
        shipped.filter((item) => item.id === line.id).reduce((sum, item) => sum + item.quantity, 0)
    }))
  })

  async function load() {
    const result = await request.get<{ records: Supply[]; total: number }>({
      url: endpoint,
      params: { store_id: props.store.id, page: page.value }
    })
    rows.value = result.records
    total.value = result.total
  }

  async function open(id: number) {
    const result = await request.get<{ order: NonNullable<typeof detail.value> }>({
      url: endpoint,
      params: { store_id: props.store.id, id }
    })
    detail.value = result.order
  }

  async function loadStatement() {
    statementVisible.value = true
    readingStatement.value = true
    try {
      const [from, to] = period.value ?? []
      statement.value = await request.get<NonNullable<typeof statement.value>>({
        url: endpoint,
        params: { store_id: props.store.id, kind: 'statement', from, to }
      })
      period.value = [statement.value.from, statement.value.to]
    } finally {
      readingStatement.value = false
    }
  }

  function startSettlement(bill: Payable | Receivable, factory = false) {
    Object.assign(settlement, {
      billId: bill.id,
      billNumber: 'receivable_no' in bill ? bill.receivable_no : bill.payable_no,
      factory,
      amount: '',
      date: '',
      reference: ''
    })
    settlementVisible.value = true
  }

  async function settle() {
    const order = detail.value
    if (!order || !settlement.billId || saving.value) return
    saving.value = true
    try {
      await request.post({
        url: endpoint,
        data: {
          action: settlement.factory ? 'receive_payment' : 'settle',
          id: order.id,
          [settlement.factory ? 'receivable_id' : 'payable_id']: settlement.billId,
          amount: settlement.amount,
          reference: settlement.reference,
          payment_date: settlement.date
        }
      })
      settlementVisible.value = false
      await open(order.id)
      ElMessage.success(settlement.factory ? '厂家收款已核销' : '门店付款已核销')
    } finally {
      saving.value = false
    }
  }

  async function search(kind: keyof typeof choices, keyword = '') {
    const result = await request.get<{ items: StoreOption[] }>({
      url: endpoint,
      params: { store_id: props.store.id, kind, keyword }
    })
    choices[kind] = result.items
  }

  async function saveSupplier() {
    const name = supplierName.value?.trim()
    if (!name || saving.value) return
    saving.value = true
    try {
      const supplier = await request.post<StoreOption>({
        url: endpoint,
        data: { action: 'create_supplier', store_id: props.store.id, name }
      })
      choices.supplier.unshift(supplier)
      supplierId.value = supplier.id
      supplierName.value = undefined
      ElMessage.success('内部供应商已新增')
    } finally {
      saving.value = false
    }
  }

  function add(id: number) {
    const product = choices.product.find((item) => item.id === id)
    if (product && !lines.value.some((item) => item.id === id))
      lines.value.push({ id, name_zh: product.label, quantity: 1, remaining: 999999 })
  }

  function back() {
    if (action.value) action.value = undefined
    else detail.value = undefined
  }

  async function start(next: Action, shipment?: Batch) {
    action.value = next
    requestId = crypto.randomUUID()
    shipmentId.value = shipment?.id
    shortReason.value = ''
    refundEnabled.value = false
    Object.assign(refund, { amount: '', date: '', reference: '' })
    if (next === 'request') {
      lines.value = []
      await search('product')
    } else if (next === 'confirm' && detail.value) {
      lines.value = detail.value.items.map((line) => ({ ...line }))
      warehouseId.value = customerId.value = supplierId.value = undefined
      supplierName.value = undefined
      const [options] = await Promise.all([
        request.get<{ items: typeof warehouses.value }>({
          url: endpoint,
          params: { store_id: props.store.id, kind: 'warehouse' }
        }),
        search('customer'),
        search('supplier')
      ])
      warehouses.value = options.items
    } else {
      lines.value = (
        shipment
          ? next === 'return'
            ? remainingToReturn(shipment)
            : remainingToReceive(shipment)
          : remainingToShip.value
      ).filter((line) => line.remaining > 0)
    }
  }

  async function save() {
    if (!action.value || saving.value) return
    saving.value = true
    try {
      const kind = action.value
      const data =
        kind === 'confirm'
          ? {
              warehouse_id: warehouseId.value,
              customer_id: customerId.value,
              supplier_id: supplierId.value,
              prices: Object.fromEntries(lines.value.map((line) => [line.id, line.price]))
            }
          : {
              shipment_id: shipmentId.value,
              reason: shortReason.value,
              refund: refundEnabled.value ? refund : undefined,
              request_id: requestId,
              items: lines.value
                .filter((line) => line.quantity > 0)
                .map((line) => ({ product_id: line.id, quantity: line.quantity }))
            }
      const result = await request.post<{ id: number }>({
        url: endpoint,
        data: { ...data, id: detail.value?.id, store_id: props.store.id, action: kind }
      })
      action.value = undefined
      await open(kind === 'request' ? result.id : detail.value!.id)
      await load()
      ElMessage.success('补货操作已登记')
    } finally {
      saving.value = false
    }
  }

  onMounted(async () => {
    await load()
    if (props.showStatement) await loadStatement()
  })
</script>
