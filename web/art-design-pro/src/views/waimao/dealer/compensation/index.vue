<template>
  <div>
    <ElCard class="m-4">
      <template #header
        ><h1 class="text-lg font-semibold">{{ route.meta.title }}</h1></template
      >
      <ElTabs v-model="kind" @tab-change="search">
        <ElTabPane v-if="section === 'payroll'" label="月度业绩" name="performance" />
        <ElTabPane v-if="section === 'commissions'" label="计提明细" name="events" />
        <ElTabPane v-if="section === 'payroll'" label="工资单" name="slips" />
        <ElTabPane v-if="section === 'payroll' && manager" label="工资补差" name="adjustments" />
        <ElTabPane
          v-if="section === 'commissions' && (manager || hasAuth('store_view'))"
          label="门店佣金结算"
          name="store_settlements"
        />
        <ElTabPane v-if="section === 'compensation-profiles'" label="薪资档案" name="profiles" />
        <ElTabPane v-if="section === 'compensation-profiles'" label="提成规则" name="rules" />
      </ElTabs>
      <section v-if="kind === 'performance'" v-loading="loading" aria-label="月度业绩">
        <div class="mb-4 flex flex-wrap items-center gap-2">
          <ElDatePicker
            v-model="performanceMonth"
            type="month"
            value-format="YYYY-MM"
            placeholder="当前月份"
            aria-label="统计月份"
            @change="search"
          />
          <ElSelect
            v-if="manager"
            v-model="performanceUser"
            class="!w-44"
            aria-label="选择员工"
            placeholder="本人"
            clearable
            filterable
            remote
            :remote-method="searchPerformanceEmployees"
            @visible-change="(visible) => visible && searchPerformanceEmployees('')"
            @change="search"
          >
            <ElOption
              v-for="employee in performanceEmployees"
              :key="employee.id"
              :label="employee.label"
              :value="employee.id"
            />
          </ElSelect>
          <ElSelect v-model="performanceBook" class="!w-44" aria-label="选择账套" @change="search">
            <ElOption
              v-for="book in performanceBooks"
              :key="book.id"
              :label="book.label"
              :value="book.id"
            />
          </ElSelect>
          <ElButton
            v-if="manager"
            type="primary"
            :disabled="!performance?.employee_active || loading"
            @click="editTargets"
            >设置目标</ElButton
          >
        </div>
        <template v-if="performance">
          <ElTable :data="performanceRows">
            <ElTableColumn prop="label" label="指标" min-width="122" />
            <ElTableColumn label="实际金额" min-width="115">
              <template #default="{ row }">¥{{ row.actual }}</template>
            </ElTableColumn>
            <ElTableColumn label="目标金额" min-width="115">
              <template #default="{ row }">{{
                row.target === null ? '未设置' : '¥' + row.target
              }}</template>
            </ElTableColumn>
            <ElTableColumn label="完成率" min-width="95">
              <template #default="{ row }">
                {{
                  Number(row.target) > 0
                    ? ((Number(row.actual) * 100) / Number(row.target)).toFixed(1) + '%'
                    : '—'
                }}
              </template>
            </ElTableColumn>
          </ElTable>
          <p class="mt-3 text-sm"
            >销售按确认月份统计，回款按核销与冲正月份统计。更新于 {{ performance.updated_at }}</p
          >
        </template>
      </section>
      <template v-else>
        <div class="mb-4 flex flex-wrap items-center gap-2">
          <template v-if="['events', 'slips', 'adjustments', 'store_settlements'].includes(kind)">
            <ElDatePicker
              v-model="month"
              type="month"
              value-format="YYYY-MM"
              placeholder="全部月份"
              @change="search"
            />
          </template>
          <template v-if="kind === 'events'">
            <ElInput
              v-model="commissionKeyword"
              class="!w-64"
              placeholder="订单、客户、商品、发货批次或规则"
              clearable
              @keyup.enter="search"
              @clear="search"
            />
            <ElSelect v-model="commissionType" class="!w-32" aria-label="流水类型" @change="search">
              <ElOption label="全部流水" value="" />
              <ElOption label="发货计提" value="EARNED" />
              <ElOption label="售后冲减" value="REVERSED" />
            </ElSelect>
            <ElButton @click="search">查询</ElButton>
            <ElButton @click="resetCommissionFilters">重置</ElButton>
          </template>
          <ElButton
            v-if="manager && kind === 'store_settlements'"
            type="primary"
            @click="openStoreSettlement"
            >登记门店结算</ElButton
          >
          <ElButton v-if="settledEventId && kind === 'events'" @click="clearSettlementFilter"
            >显示所有计提</ElButton
          >
          <ElButton v-if="manager && kind === 'rules'" type="primary" @click="open('rule')"
            >发布规则</ElButton
          >
          <ElButton v-if="manager && kind === 'profiles'" type="primary" @click="open('salary')"
            >设置薪资</ElButton
          >
          <ElButton v-if="manager && kind === 'slips'" type="primary" @click="open('payroll')"
            >生成工资草案</ElButton
          >
          <ElButton
            v-if="
              (kind === 'slips' && hasAuth('export')) ||
              (kind === 'events' && hasAuth('export_commissions'))
            "
            :loading="exporting"
            @click="exportCompensation"
            >导出 Excel</ElButton
          >
        </div>
        <ElTable v-loading="loading" :key="kind" :data="rows" row-key="id">
          <ElTableColumn
            v-for="column in columns[kind]"
            :key="column.key"
            :label="
              kind === 'store_settlements' && column.key === 'period_month'
                ? '结算月份'
                : column.label
            "
            :prop="column.key"
            :min-width="columnWidths[column.key] ?? 100"
            :align="moneyColumns.has(column.key) ? 'right' : 'left'"
            show-overflow-tooltip
          >
            <template #default="{ row }">{{ cell(column.key, row) }}</template>
          </ElTableColumn>
          <ElTableColumn v-if="kind === 'store_settlements'" label="操作" fixed="right" width="125">
            <template #default="{ row }">
              <ElButton link type="primary" @click="viewStoreSettlement(row)"
                >查看计提明细</ElButton
              >
            </template>
          </ElTableColumn>
          <ElTableColumn
            v-if="manager && ['profiles', 'slips'].includes(kind)"
            label="操作"
            fixed="right"
            width="105"
          >
            <template #default="{ row }">
              <ElButton v-if="kind === 'profiles'" link @click="open('salary', row)">编辑</ElButton>
              <template v-else-if="row.status === 'DRAFT'">
                <ElButton v-if="!row.reviewed_at" link @click="payroll(row, 'review')"
                  >复核</ElButton
                >
                <ElButton
                  v-else-if="Number(row.period_closed) === 1"
                  link
                  type="primary"
                  @click="payroll(row, 'lock')"
                  >确认锁定</ElButton
                >
              </template>
              <ElButton
                v-else-if="row.status === 'CONFIRMED'"
                link
                type="primary"
                @click="openAdjustment(row)"
                >登记补差</ElButton
              >
            </template>
          </ElTableColumn>
        </ElTable>
        <ElPagination
          v-model:current-page="page"
          v-model:page-size="pageSize"
          class="mt-4 justify-end"
          layout="total, sizes, prev, pager, next"
          :page-sizes="[10, 20, 50]"
          :total="total"
          @current-change="load"
          @size-change="search"
        />
      </template>
    </ElCard>

    <ElDialog v-model="targetVisible" title="设置月度目标" width="min(470px, 96vw)">
      <ElForm label-position="top">
        <p class="mb-3"
          >{{ performance?.month }} ·
          {{ performanceBooks.find((book) => book.id === performanceBook)?.label }}</p
        >
        <ElFormItem label="销售额目标（元）">
          <ElInput
            v-model="targets.sales_target"
            inputmode="decimal"
            clearable
            placeholder="留空取消目标"
          />
        </ElFormItem>
        <ElFormItem label="已核销回款目标（元）">
          <ElInput
            v-model="targets.collection_target"
            inputmode="decimal"
            clearable
            placeholder="留空取消目标"
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton type="primary" :loading="saving" @click="saveTargets">保存目标</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      :model-value="!!action"
      :title="
        action === 'salary' ? '薪资档案' : action === 'rule' ? '发布提成规则' : '生成工资草案'
      "
      width="min(600px, 96vw)"
      @close="action = undefined"
    >
      <ElForm label-width="125px">
        <ElFormItem v-if="action === 'rule'" label="受益类型">
          <ElSelect v-model="form.recipient_type" @change="recipientChanged"
            ><ElOption label="员工" value="EMPLOYEE" /><ElOption label="门店" value="STORE"
          /></ElSelect>
        </ElFormItem>
        <ElFormItem
          :label="action === 'rule' && form.recipient_type === 'STORE' ? '受益门店' : '员工'"
          required
        >
          <ElSelect
            v-model="form.userId"
            filterable
            remote
            :remote-method="searchRecipients"
            placeholder="按名称搜索"
          >
            <ElOption
              v-for="option in recipients"
              :key="option.id"
              :label="option.label"
              :value="option.id"
            />
          </ElSelect>
        </ElFormItem>
        <template v-if="action === 'salary'">
          <ElFormItem label="雇佣主体">
            <ElSelect
              v-model="form.accounting_store_id"
              filterable
              remote
              :remote-method="searchStores"
            >
              <ElOption label="厂家账套" :value="0" />
              <ElOption
                v-for="option in stores"
                :key="option.id"
                :label="option.label"
                :value="option.id"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="底薪（元）" required
            ><ElInput v-model="form.basic_salary"
          /></ElFormItem>
          <ElFormItem label="结算日"
            ><ElInputNumber v-model="form.payroll_day" :min="1" :max="31"
          /></ElFormItem>
          <ElFormItem label="参与销售提成"
            ><ElSwitch
              v-model="form.dealer_commission_enabled"
              :active-value="1"
              :inactive-value="0"
          /></ElFormItem>
          <ElFormItem label="启用薪资档案"
            ><ElSwitch v-model="form.status" :active-value="1" :inactive-value="0"
          /></ElFormItem>
        </template>
        <template v-else-if="action === 'rule'">
          <ElAlert
            type="info"
            :closable="false"
            :title="
              form.recipient_type === 'EMPLOYEE'
                ? '请在薪资档案和商品中开启「参与销售提成」。订单按下单时的规则在发货时计提。'
                : '请同时开启门店佣金和对应经销商的佣金，并确认商品参与销售提成。'
            "
          />
          <ElFormItem label="经销商范围">
            <ElSelect v-model="form.customer_id" filterable remote :remote-method="searchCustomers">
              <ElOption label="全部经销商" :value="0" /><ElOption
                v-for="option in customers"
                :key="option.id"
                :label="option.label"
                :value="option.id"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="商品范围">
            <ElSelect v-model="form.product_id" filterable remote :remote-method="searchProducts">
              <ElOption label="全部商品" :value="0" /><ElOption
                v-for="option in products"
                :key="option.id"
                :label="option.label"
                :value="option.id"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="发货计提方式">
            <ElSelect v-model="form.calculation"
              ><ElOption
                v-for="(label, value) in calculations"
                :key="value"
                :label="label"
                :value="value"
            /></ElSelect>
          </ElFormItem>
          <ElFormItem
            :label="form.calculation === 'RATE' ? '提成比例（%）' : '固定金额（元）'"
            required
            ><ElInput v-model="form.value"
          /></ElFormItem>
          <ElFormItem label="生效区间" required>
            <ElDatePicker
              v-model="form.dates"
              type="daterange"
              value-format="YYYY-MM-DD"
              start-placeholder="生效日期"
              end-placeholder="截止日期"
            />
            <span class="text-sm">生效日期可选今天或以后，截止日期当天仍有效。</span>
          </ElFormItem>
        </template>
        <ElFormItem v-else label="工资月份" required
          ><ElDatePicker v-model="form.month" type="month" value-format="YYYY-MM"
        /></ElFormItem>
      </ElForm>
      <template #footer
        ><ElButton type="primary" :loading="saving" :disabled="!form.userId" @click="save"
          >保存</ElButton
        ></template
      >
    </ElDialog>
    <ElDialog v-model="adjustmentVisible" title="登记工资补差" width="min(520px, 96vw)">
      <ElForm label-width="110px" :disabled="saving" @submit.prevent="saveAdjustment">
        <ElFormItem label="来源工资"
          >{{ adjustment.sourceMonth }} · 员工 {{ adjustment.user }}</ElFormItem
        >
        <ElFormItem label="计入月份" required
          ><ElDatePicker v-model="adjustment.month" type="month" value-format="YYYY-MM"
        /></ElFormItem>
        <ElFormItem label="补差金额" required
          ><ElInput v-model.trim="adjustment.amount" placeholder="补发填正数，扣回填负数"
        /></ElFormItem>
        <ElFormItem label="补差说明" required
          ><ElInput v-model.trim="adjustment.reason" type="textarea" maxlength="255"
        /></ElFormItem>
        <ElButton
          type="primary"
          native-type="submit"
          :loading="saving"
          :disabled="!adjustment.month || !adjustment.amount || !adjustment.reason"
          >提交补差</ElButton
        >
      </ElForm>
    </ElDialog>
    <ElDialog
      v-model="storeSettlementVisible"
      title="登记已完成的门店佣金结算"
      width="min(520px, 96vw)"
    >
      <ElForm label-width="110px" :disabled="saving" @submit.prevent="saveStoreSettlement">
        <ElFormItem label="受益门店" required>
          <ElSelect
            v-model="storeSettlement.store_id"
            placeholder="请选择受益门店"
            filterable
            remote
            :remote-method="searchSettlementStores"
          >
            <ElOption
              v-for="store in settlementStores"
              :key="store.id"
              :label="store.label"
              :value="store.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="事件归属账套" required>
          <ElSelect v-model="storeSettlement.mode" placeholder="选择结算账套"
            ><ElOption label="厂家账套" value="shared" /><ElOption
              label="独立门店账套"
              value="independent"
          /></ElSelect>
        </ElFormItem>
        <ElFormItem label="结算月份" required>
          <ElDatePicker
            v-model="storeSettlement.month"
            type="month"
            value-format="YYYY-MM"
            placeholder="请选择已结束的月份"
            :disabled-date="isUnfinishedMonth"
          />
        </ElFormItem>
        <ElFormItem label="结算凭据" required
          ><ElInput v-model.trim="storeSettlement.reference" maxlength="120"
        /></ElFormItem>
        <ElButton
          type="primary"
          native-type="submit"
          :loading="saving"
          :disabled="
            !storeSettlement.store_id ||
            !storeSettlement.mode ||
            !storeSettlement.month ||
            !storeSettlement.reference
          "
          >登记结算</ElButton
        >
      </ElForm>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { saveAs } from 'file-saver'
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'

  defineOptions({ name: 'WaimaoDealerCompensation' })
  const route = useRoute()
  const section = computed(() => route.meta.dmsSection)
  type Kind =
    | 'events'
    | 'slips'
    | 'profiles'
    | 'rules'
    | 'adjustments'
    | 'store_settlements'
    | 'performance'
  type Action = 'salary' | 'rule' | 'payroll'
  type Row = Record<string, string | number | null>
  interface Option {
    id: number
    label: string
  }
  interface Performance {
    employee_active: boolean
    month: string
    user_id: number
    books: Option[]
    sales: string
    collections: string
    sales_target: string | null
    collection_target: string | null
    updated_at: string
  }
  const { hasAuth } = useAuth()
  const manager = computed(() => hasAuth('manage'))
  const kind = ref<Kind>(
    section.value === 'payroll'
      ? 'slips'
      : section.value === 'compensation-profiles'
        ? 'profiles'
        : 'events'
  )
  const rows = ref<Row[]>([])
  const action = ref<Action>()
  const month = ref('')
  const page = ref(1)
  const pageSize = ref(20)
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const exporting = ref(false)
  const commissionKeyword = ref('')
  const commissionType = ref('')
  const appliedCommissionKeyword = ref('')
  const performance = ref<Performance>()
  const performanceBook = ref(0)
  const performanceUser = ref<number>()
  const performanceMonth = ref<string>()
  const performanceEmployees = ref<Option[]>([])
  const performanceStores = ref<Option[]>([])
  const performanceBooks = computed(() =>
    manager.value
      ? [{ id: 0, label: '厂家账套' }, ...performanceStores.value]
      : (performance.value?.books ?? [{ id: 0, label: '厂家账套' }])
  )
  const performanceRows = computed(() =>
    performance.value
      ? [
          {
            label: '确认销售额',
            actual: performance.value.sales,
            target: performance.value.sales_target
          },
          {
            label: '已核销回款',
            actual: performance.value.collections,
            target: performance.value.collection_target
          }
        ]
      : []
  )
  const targetVisible = ref(false)
  const targets = reactive({ sales_target: '', collection_target: '' })
  const adjustmentVisible = ref(false)
  const storeSettlementVisible = ref(false)
  const settledEventId = ref<number>()
  const commissionFilters = computed(() => ({
    keyword: appliedCommissionKeyword.value,
    event_type: commissionType.value,
    store_settlement_id: settledEventId.value
  }))
  const settlementStores = ref<Option[]>([])
  const storeSettlement = reactive({
    store_id: undefined as number | undefined,
    mode: '',
    month: '',
    reference: ''
  })
  const adjustment = reactive({
    id: 0,
    user: 0,
    sourceMonth: '',
    month: '',
    amount: '',
    reason: '',
    request_id: ''
  })
  const recipients = ref<Option[]>([])
  const stores = ref<Option[]>([])
  const products = ref<Option[]>([])
  const customers = ref<Option[]>([])
  const form = reactive({
    userId: undefined as number | undefined,
    recipient_type: 'EMPLOYEE',
    accounting_store_id: 0,
    customer_id: 0,
    product_id: 0,
    basic_salary: '',
    payroll_day: 25,
    dealer_commission_enabled: 0,
    status: 1,
    calculation: 'RATE',
    value: '',
    dates: undefined as [string, string] | undefined,
    month: ''
  })
  const labels: Record<string, string> = {
    order_id: '订单 ID',
    sales_no: '订单编号',
    shipment_id: '发货批次',
    product_id: '商品',
    product_name: '商品',
    customer_name: '经销商',
    customer_id: '经销商',
    recipient_type: '受益类型',
    recipient_id: '受益方 ID',
    recipient_name: '受益方',
    reverses_id: '原计提流水',
    event_type: '流水类型',
    user_id: '员工 ID',
    employee_name: '员工',
    accounting_store_name: '雇佣主体',
    accounting_store_id: '账套',
    rule_id: '规则版本',
    calculation: '计提方式',
    calculation_base: '计提基数',
    value: '规则数值',
    amount: '计提金额',
    created_at: '计提时间',
    starts_on: '生效日期',
    ends_on: '截止日期',
    basic_salary: '底薪',
    payroll_day: '结算日',
    dealer_commission_enabled: '参与提成',
    period_month: '工资月份',
    commission_amount: '员工提成',
    total_earning: '应发',
    total_deduction: '扣款',
    net_salary: '实发',
    source_slip_id: '原工资单 ID',
    target_month: '计入月份',
    reason: '补差说明',
    store_id: '受益门店 ID',
    reference: '结算凭据',
    id: '结算 ID',
    store_settlement_id: '门店结算 ID',
    status: '状态'
  }
  const moneyColumns = new Set([
    'basic_salary',
    'commission_amount',
    'total_earning',
    'total_deduction',
    'net_salary',
    'amount'
  ])
  const columnWidths: Record<string, number> = {
    sales_no: 210,
    created_at: 175,
    calculation_base: 140,
    store_settlement_id: 125,
    reference: 190,
    status: 135
  }
  const columns = Object.fromEntries(
    Object.entries({
      events: [
        'sales_no',
        'recipient_type',
        'recipient_name',
        'event_type',
        'amount',
        'calculation_base',
        'customer_name',
        'product_name',
        'accounting_store_id',
        'shipment_id',
        'rule_id',
        'reverses_id',
        'store_settlement_id',
        'created_at'
      ],
      slips: [
        'period_month',
        'employee_name',
        'accounting_store_name',
        'basic_salary',
        'commission_amount',
        'total_earning',
        'total_deduction',
        'net_salary',
        'status'
      ],
      profiles: [
        'employee_name',
        'accounting_store_id',
        'basic_salary',
        'payroll_day',
        'dealer_commission_enabled',
        'status'
      ],
      adjustments: [
        'source_slip_id',
        'employee_name',
        'accounting_store_id',
        'target_month',
        'amount',
        'reason',
        'created_at'
      ],
      store_settlements: [
        'id',
        'store_id',
        'accounting_store_id',
        'period_month',
        'amount',
        'reference',
        'created_at'
      ],
      rules: [
        'recipient_type',
        'recipient_name',
        'customer_id',
        'product_id',
        'calculation',
        'value',
        'starts_on',
        'ends_on'
      ]
    }).map(([key, fields]) => [key, fields.map((field) => ({ key: field, label: labels[field] }))])
  )
  const calculations: Record<string, string> = {
    RATE: '按发货额比例',
    FIXED_PER_UNIT: '每件固定金额',
    FIXED_PER_ORDER: '每单固定金额'
  }

  function openAdjustment(row: Row) {
    Object.assign(adjustment, {
      id: Number(row.id),
      user: Number(row.user_id),
      sourceMonth: String(row.period_month),
      month: '',
      amount: '',
      reason: '',
      request_id: crypto.randomUUID()
    })
    adjustmentVisible.value = true
  }

  async function saveAdjustment() {
    if (saving.value) return
    const { id, month: targetMonth, amount, reason, request_id } = adjustment
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-compensation/payroll',
        data: { id, month: targetMonth, amount, reason, request_id, action: 'adjust' }
      })
      adjustmentVisible.value = false
      kind.value = 'adjustments'
      month.value = targetMonth
      await search()
      ElMessage.success('补差已登记，重新生成该月工资草案后计入')
    } finally {
      saving.value = false
    }
  }

  function cell(key: string, row: Row) {
    const value = row[key]
    if (moneyColumns.has(key) && value != null) {
      return String(value).replace(/(\.\d{2}\d*?)0+$/, '$1')
    }
    if (key === 'sales_no') return value ?? row.order_id
    if (key === 'recipient_name')
      return (
        (row.recipient_type === 'STORE' ? row.store_name : row.employee_name) ?? row.recipient_id
      )
    if (key === 'event_type') return row.reverses_id ? '售后冲减' : '发货计提'
    if (key === 'employee_name') return value ?? row.user_id
    if (key === 'accounting_store_name')
      return Number(row.accounting_store_id) === 0 ? '厂家账套' : (value ?? row.accounting_store_id)
    if (key === 'accounting_store_id')
      return Number(value) === 0 ? '厂家账套' : (row.accounting_store_name ?? `独立门店 ${value}`)
    if (key === 'recipient_type') return value === 'STORE' ? '门店' : '员工'
    if (key === 'calculation') return calculations[String(value)]
    if (key === 'calculation_base' && value !== null && value !== undefined) {
      const unit = { RATE: '元', FIXED_PER_UNIT: '件', FIXED_PER_ORDER: '单' }
      return `${value} ${unit[row.calculation as keyof typeof unit]}`
    }
    if (key === 'dealer_commission_enabled') return Number(value) === 1 ? '参与' : '不参与'
    if (key === 'status' && value === 'DRAFT' && row.reviewed_at)
      return Number(row.period_closed) === 1 ? '待锁定' : '已复核 · 待月结'
    if (key === 'status')
      return { DRAFT: '草案', CONFIRMED: '已锁定', 0: '停用', 1: '启用' }[String(value) as 'DRAFT']
    if (key === 'product_id') return Number(value) === 0 ? '全部商品' : (row.product_name ?? value)
    if (key === 'customer_id')
      return Number(value) === 0 ? '全部经销商' : (row.customer_name ?? value)
    if (key === 'value') return Number(value) + (row.calculation === 'RATE' ? '%' : ' 元')
    return value
  }

  watch(kind, () => {
    rows.value = []
    total.value = 0
  })

  let latestRequest = 0
  async function load() {
    const requestId = ++latestRequest
    loading.value = true
    try {
      if (kind.value === 'performance') {
        const [result, books] = await Promise.all([
          request.get<Performance>({
            url: '/api/dealer-compensation/performance',
            params: {
              user_id: performanceUser.value,
              accounting_store_id: performanceBook.value,
              month: performanceMonth.value || undefined
            }
          }),
          manager.value ? fetchOptions('independent', '') : []
        ])
        if (requestId !== latestRequest) return
        performance.value = result
        performanceMonth.value = result.month
        performanceStores.value = books
        return
      }
      const result = await request.get<Api.Common.PaginatedResponse<Row>>({
        url: '/api/dealer-compensation',
        params: {
          kind: kind.value,
          month: month.value,
          page: page.value,
          limit: pageSize.value,
          ...(kind.value === 'events' ? commissionFilters.value : {})
        }
      })
      if (requestId !== latestRequest) return
      rows.value = result.records
      total.value = result.total
    } finally {
      if (requestId === latestRequest) loading.value = false
    }
  }

  async function searchPerformanceEmployees(keyword: string) {
    performanceEmployees.value = await fetchOptions('performance_employee', keyword)
  }

  async function exportCompensation() {
    exporting.value = true
    try {
      const { blob, filename } = await request.download({
        url: '/api/dealer-compensation',
        params: {
          kind: kind.value,
          month: month.value,
          format: 'xlsx',
          ...(kind.value === 'events' ? commissionFilters.value : {})
        },
        fallbackFilename: kind.value === 'events' ? '提成明细.xlsx' : '月度薪酬统计.xlsx'
      })
      saveAs(blob, filename)
    } finally {
      exporting.value = false
    }
  }

  function editTargets() {
    if (!performance.value) return
    targets.sales_target = performance.value.sales_target ?? ''
    targets.collection_target = performance.value.collection_target ?? ''
    targetVisible.value = true
  }

  async function saveTargets() {
    if (!performance.value || saving.value) return
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-compensation/performance',
        data: {
          user_id: performance.value.user_id,
          month: performance.value.month,
          accounting_store_id: performanceBook.value,
          ...targets
        }
      })
      targetVisible.value = false
      await load()
      ElMessage.success('月度业绩目标已保存')
    } finally {
      saving.value = false
    }
  }

  function search() {
    if (kind.value === 'events') appliedCommissionKeyword.value = commissionKeyword.value.trim()
    page.value = 1
    return load()
  }

  /** 恢复流水的全部月份、类型与搜索结果。 */
  function resetCommissionFilters() {
    month.value = ''
    commissionKeyword.value = ''
    commissionType.value = ''
    settledEventId.value = undefined
    return search()
  }

  function viewStoreSettlement(row: Row) {
    settledEventId.value = Number(row.id)
    kind.value = 'events'
    month.value = ''
    return search()
  }

  function clearSettlementFilter() {
    settledEventId.value = undefined
    return search()
  }

  async function searchSettlementStores(keyword: string) {
    settlementStores.value = await fetchOptions('store', keyword)
  }

  function isUnfinishedMonth(date: Date) {
    const today = new Date()
    return date >= new Date(today.getFullYear(), today.getMonth(), 1)
  }

  async function openStoreSettlement() {
    Object.assign(storeSettlement, {
      store_id: undefined,
      mode: '',
      month:
        month.value && !isUnfinishedMonth(new Date(month.value + '-01T00:00:00'))
          ? month.value
          : '',
      reference: ''
    })
    storeSettlementVisible.value = true
    await searchSettlementStores('')
  }

  async function saveStoreSettlement() {
    if (saving.value) return
    const { store_id, mode, month: settlementMonth, reference } = storeSettlement
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-compensation/payroll',
        data: {
          action: 'settle_store',
          store_id,
          accounting_store_id: mode === 'shared' ? 0 : store_id,
          month: settlementMonth,
          reference
        }
      })
      storeSettlementVisible.value = false
      month.value = settlementMonth
      await search()
      ElMessage.success('门店佣金已结算')
    } finally {
      saving.value = false
    }
  }

  async function fetchOptions(optionKind: string, keyword: string) {
    return (
      await request.get<{ items: Option[] }>({
        url: '/api/dealer-compensation/options',
        params: { kind: optionKind, keyword }
      })
    ).items
  }

  async function searchRecipients(keyword: string) {
    recipients.value = await fetchOptions(
      action.value === 'rule' && form.recipient_type === 'STORE' ? 'store' : 'employee',
      keyword
    )
  }

  async function searchStores(keyword: string) {
    stores.value = await fetchOptions('independent', keyword)
  }
  async function searchCustomers(keyword: string) {
    customers.value = await fetchOptions('customer', keyword)
  }
  async function searchProducts(keyword: string) {
    products.value = await fetchOptions('product', keyword)
  }
  async function recipientChanged() {
    form.userId = undefined
    await searchRecipients('')
  }

  async function open(next: Action, row?: Row) {
    Object.assign(form, {
      userId: row ? Number(row.user_id) : undefined,
      recipient_type: 'EMPLOYEE',
      accounting_store_id: Number(row?.accounting_store_id ?? 0),
      customer_id: 0,
      product_id: 0,
      basic_salary: String(row?.basic_salary ?? ''),
      payroll_day: Number(row?.payroll_day ?? 25),
      dealer_commission_enabled: Number(row?.dealer_commission_enabled ?? 0),
      status: Number(row?.status ?? 1),
      calculation: 'RATE',
      value: '',
      dates: undefined,
      month: month.value
    })
    action.value = next
    await Promise.all([
      searchRecipients(''),
      next === 'salary' ? searchStores('') : Promise.resolve()
    ])
  }

  async function save() {
    const next = action.value
    if (!next || !form.userId || saving.value) return
    const {
      userId,
      recipient_type,
      accounting_store_id,
      customer_id,
      product_id,
      basic_salary,
      payroll_day,
      dealer_commission_enabled,
      status,
      calculation,
      value,
      dates
    } = form
    const data =
      next === 'salary'
        ? {
            user_id: userId,
            accounting_store_id,
            basic_salary,
            payroll_day,
            dealer_commission_enabled,
            status
          }
        : next === 'rule'
          ? {
              recipient_id: userId,
              recipient_type,
              customer_id,
              product_id,
              calculation,
              value,
              starts_on: dates?.[0],
              ends_on: dates?.[1]
            }
          : { user_id: userId, month: form.month, action: 'draft' }
    saving.value = true
    try {
      await request.post({ url: `/api/dealer-compensation/${next}`, data })
      action.value = undefined
      ElMessage.success('已保存')
      await load()
    } finally {
      saving.value = false
    }
  }

  async function payroll(row: Row, next: 'review' | 'lock') {
    const title = next === 'review' ? '复核工资' : '确认并锁定工资'
    const confirmed = await ElMessageBox.confirm(
      `对 ${row.period_month} 的工资单执行${title}？`,
      title
    ).then(
      () => true,
      () => false
    )
    if (!confirmed) return
    await request.post({
      url: '/api/dealer-compensation/payroll',
      data: { user_id: row.user_id, month: row.period_month, action: next }
    })
    await load()
  }
  onMounted(load)
</script>
