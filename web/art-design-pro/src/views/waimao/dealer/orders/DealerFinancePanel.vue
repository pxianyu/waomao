<template>
  <div>
    <ElCard>
      <template #header
        ><h1 class="text-xl font-semibold">{{ pageTitle }}</h1></template
      >
      <section v-if="tab === 'report'">
        <div class="mb-4 flex flex-wrap gap-2">
          <ElDatePicker
            v-model="period"
            type="daterange"
            value-format="YYYY-MM-DD"
            start-placeholder="开始日期"
            end-placeholder="结束日期"
          />
          <ElSelect v-model="storeId" clearable placeholder="全部授权渠道" class="!w-40">
            <ElOption v-for="item in channels" :key="item.id" :label="item.name" :value="item.id" />
          </ElSelect>
          <ElSelect
            v-model="customerId"
            filterable
            remote
            clearable
            placeholder="经销商"
            aria-label="筛选经销商"
            :remote-method="searchCustomers"
            class="!w-40"
          >
            <ElOption
              v-for="item in customers"
              :key="item.id"
              :label="item.name"
              :value="item.id"
            />
          </ElSelect>
          <ElSelect
            v-model="employeeId"
            filterable
            remote
            clearable
            placeholder="销售员登录名"
            :remote-method="searchEmployees"
            class="!w-40"
          >
            <ElOption
              v-for="item in employees"
              :key="item.id"
              :label="item.name"
              :value="item.id"
            />
          </ElSelect>
          <ElSelect
            v-model="productId"
            filterable
            remote
            clearable
            placeholder="订货商品"
            aria-label="筛选订货商品"
            :remote-method="searchProducts"
            class="!w-40"
          >
            <ElOption v-for="item in products" :key="item.id" :label="item.name" :value="item.id" />
          </ElSelect>
          <ElCheckbox v-if="!metric" v-model="outstanding">仅显示未清应收</ElCheckbox>
          <ElButton @click="loadReport(1)">查询</ElButton>
        </div>
        <template v-if="report">
          <p class="mb-2 text-sm"
            >{{ report.from }} 至 {{ report.to }} · 更新于 {{ report.updated_at }}</p
          >
          <p v-if="appliedScope.product_id" class="mb-2 text-sm">
            订单和账款按包含所选商品的整单统计。商品明细仅显示所选商品。
          </p>
          <template v-if="route.meta.dmsSection === 'reports' && !metric">
            <ElTable :data="report.channels">
              <ElTableColumn label="渠道"
                ><template #default="{ row }">
                  <ElButton
                    link
                    type="primary"
                    @click="openScopedOrders({ store_id: row.dealer_store_id })"
                  >
                    {{ row.channel }}
                  </ElButton>
                </template></ElTableColumn
              >
              <ElTableColumn prop="submitted_orders" label="提交订单" /><ElTableColumn
                prop="confirmed_orders"
                label="确认订单"
              />
              <ElTableColumn prop="submitted_amount" label="提交金额" />
              <ElTableColumn prop="ordering_dealers" label="订货经销商" />
              <ElTableColumn prop="repeat_dealers" label="期间复购经销商" />
              <ElTableColumn prop="cancelled_orders" label="整单取消" />
              <ElTableColumn prop="confirmed_amount" label="确认金额" />
            </ElTable>
            <template v-if="report.dealer_activity.length">
              <h3 class="mb-2 mt-4 font-semibold">经销商拓展</h3>
              <ElTable :data="report.dealer_activity">
                <ElTableColumn prop="channel" label="渠道" />
                <ElTableColumn prop="new_dealers" label="期间新增在册" />
                <ElTableColumn prop="active_dealers" label="当前在册" />
              </ElTable>
            </template>
            <template v-if="report.dealer_levels.length">
              <h3 class="mb-2 mt-4 font-semibold">经销商等级与默认价格</h3>
              <ElTable :data="report.dealer_levels">
                <ElTableColumn prop="channel" label="渠道" />
                <ElTableColumn prop="level" label="经销商等级" />
                <ElTableColumn prop="dealers" label="经销商数" />
              </ElTable>
            </template>
            <template v-if="report.quote_activity.length">
              <h3 class="mb-2 mt-4 font-semibold">报价转化</h3>
              <ElTable :data="report.quote_activity">
                <ElTableColumn label="渠道">
                  <template #default="{ row }">
                    <ElButton link type="primary" @click="openQuotes(row.store_id)">{{
                      row.channel
                    }}</ElButton>
                  </template>
                </ElTableColumn>
                <ElTableColumn prop="published_quotes" label="已发布" />
                <ElTableColumn prop="accepted_quotes" label="曾接受" />
                <ElTableColumn prop="converted_quotes" label="已转单" />
                <ElTableColumn label="转单率">
                  <template #default="{ row }"
                    >{{
                      ((100 * row.converted_quotes) / row.published_quotes).toFixed(1)
                    }}%</template
                  >
                </ElTableColumn>
              </ElTable>
            </template>
            <h3 class="mb-2 mt-4 font-semibold">期间发货</h3>
            <ElTable :data="report.shipments">
              <ElTableColumn label="账套">
                <template #default="{ row }">{{
                  row.accounting_store_id === 0 ? '厂家账套' : `独立门店 ${row.accounting_store_id}`
                }}</template>
              </ElTableColumn>
              <ElTableColumn prop="shipments" label="发货批次" />
              <ElTableColumn prop="gross_shipped_amount" label="发货商品金额" />
            </ElTable>
            <h3 class="mb-2 mt-4 font-semibold">期间发货商品</h3>
            <ElTable :data="report.shipped_quantities">
              <ElTableColumn prop="name" label="商品" />
              <ElTableColumn prop="unit_code" label="单位" />
              <ElTableColumn prop="quantity" label="发货数量" />
              <ElTableColumn prop="replaced_quantity" label="补发数量" />
            </ElTable>
            <h3 class="mb-2 mt-4 font-semibold">期间售后</h3>
            <ElTable :data="report.after_sales">
              <ElTableColumn label="渠道">
                <template #default="{ row }">{{
                  row.dealer_store_id === 0 ? '厂家直营' : `门店 ${row.dealer_store_id}`
                }}</template>
              </ElTableColumn>
              <ElTableColumn prop="accepted_returns" label="已受理售后" />
              <ElTableColumn prop="credited_amount" label="验收金额" />
              <ElTableColumn prop="refunded_amount" label="实际退款" />
            </ElTable>
            <template v-if="report.affected_quantities.length">
              <h3 class="mb-2 mt-4 font-semibold">取消与退货商品</h3>
              <ElTable :data="report.affected_quantities">
                <ElTableColumn prop="name" label="商品" />
                <ElTableColumn prop="unit_code" label="单位" />
                <ElTableColumn prop="cancelled_quantity" label="本期订单取消数量" />
                <ElTableColumn prop="returned_quantity" label="期间实物退货数量" />
              </ElTable>
            </template>
            <h3 class="mb-2 mt-4 font-semibold">期间订货商品</h3>
            <ElTable :data="report.quantities">
              <ElTableColumn label="商品">
                <template #default="{ row }">
                  <ElButton
                    link
                    type="primary"
                    @click="openScopedOrders({ product_id: row.product_id })"
                  >
                    {{ row.name }}
                  </ElButton>
                </template>
              </ElTableColumn>
              <ElTableColumn prop="unit_code" label="单位" />
              <ElTableColumn prop="quantity" label="订货数量" />
              <ElTableColumn prop="subtotal" label="商品小计（元）" />
            </ElTable>
          </template>
          <template v-if="metric === 'shipments'">
            <ElTable :data="report.shipments">
              <ElTableColumn label="账套">
                <template #default="{ row }">{{ bookName(row.accounting_store_id) }}</template>
              </ElTableColumn>
              <ElTableColumn prop="shipments" label="发货批次" />
              <ElTableColumn prop="gross_shipped_amount" label="发货金额" />
            </ElTable>
          </template>
          <h3 v-if="!metric" class="mb-2 mt-4 font-semibold">期间净核销</h3>
          <ElTable v-if="metric !== 'shipments'" :data="report.allocations">
            <ElTableColumn label="账套">
              <template #default="{ row }">{{
                row.accounting_store_id === 0 ? '厂家账套' : `独立门店 ${row.accounting_store_id}`
              }}</template>
            </ElTableColumn>
            <ElTableColumn prop="allocated_amount" label="核销金额（含冲正）" />
          </ElTable>
          <template v-if="!metric">
            <h3 class="mb-2 mt-4 font-semibold">各账套余额</h3>
            <ElTable :data="report.balances">
              <ElTableColumn label="账套"
                ><template #default="{ row }">{{
                  row.accounting_store_id === 0 ? '厂家账套' : `独立门店 ${row.accounting_store_id}`
                }}</template></ElTableColumn
              >
              <ElTableColumn prop="receivable" label="应收" /><ElTableColumn
                prop="received"
                label="已核销"
              />
              <ElTableColumn prop="outstanding" label="未清" /><ElTableColumn
                prop="overdue"
                label="逾期"
              />
            </ElTable>
            <details v-if="report.balances.length" class="my-3">
              <summary class="cursor-pointer font-semibold">未结账龄</summary>
              <p class="my-2">截至 {{ report.updated_at.slice(0, 10) }}，按每笔应收的到期日计算</p>
              <ElTable :data="report.balances">
                <ElTableColumn label="账套">
                  <template #default="{ row }">{{ bookName(row.accounting_store_id) }}</template>
                </ElTableColumn>
                <ElTableColumn prop="not_due" label="未逾期" />
                <ElTableColumn prop="overdue_1_30" label="逾期 1–30 天" />
                <ElTableColumn prop="overdue_31_60" label="逾期 31–60 天" />
                <ElTableColumn prop="overdue_61_90" label="逾期 61–90 天" />
                <ElTableColumn prop="overdue_over_90" label="逾期 91 天以上" />
                <ElTableColumn prop="no_due_date" label="未设到期日" />
              </ElTable>
            </details>
            <template v-if="appliedScope.customer_id && report.balances.length">
              <div class="my-4 flex flex-wrap gap-2">
                <ElButton
                  v-for="book in report.balances"
                  :key="book.accounting_store_id"
                  :disabled="readingStatement"
                  @click="openStatement(book.accounting_store_id)"
                >
                  {{ bookName(book.accounting_store_id) }}对账单
                </ElButton>
              </div>
            </template>
            <h3 class="mb-2 mt-4 font-semibold">应收明细</h3>
            <ElTable :data="report.bills">
              <ElTableColumn label="订单号">
                <template #default="{ row }">
                  <ElButton
                    link
                    type="primary"
                    @click="router.push({ name: 'DmsOrders', query: { keyword: row.sales_no } })"
                    >{{ row.sales_no }}</ElButton
                  >
                </template>
              </ElTableColumn>
              <ElTableColumn prop="receivable_no" label="应收编号" /><ElTableColumn
                prop="due_date"
                label="到期日"
              />
              <ElTableColumn prop="total_amount" label="应收金额" /><ElTableColumn
                prop="received_amount"
                label="已核销"
              />
            </ElTable>
            <ElPagination
              v-if="report.bill_count > 20"
              class="mt-4"
              :current-page="billPage"
              :page-size="20"
              :total="report.bill_count"
              layout="total, prev, pager, next"
              @current-change="loadReport"
            />
          </template>
        </template>
      </section>
      <section v-else>
        <div class="mb-4 flex flex-wrap gap-2">
          <ElDatePicker
            v-model="period"
            type="daterange"
            value-format="YYYY-MM-DD"
            start-placeholder="付款起始日期"
            end-placeholder="付款截止日期"
          />
          <ElSelect
            v-if="channels.length"
            v-model="storeId"
            clearable
            aria-label="付款渠道"
            placeholder="全部授权渠道"
            class="!w-42"
          >
            <ElOption
              v-for="channel in channels"
              :key="channel.id"
              :label="channel.name"
              :value="channel.id"
            />
          </ElSelect>
          <ElSelect
            v-model="voucherStatus"
            clearable
            aria-label="付款状态"
            placeholder="全部付款状态"
            class="!w-40"
          >
            <ElOption v-for="(label, code) in states" :key="code" :label="label" :value="code" />
          </ElSelect>
          <ElButton @click="loadVouchers(1)">查询</ElButton>
        </div>
        <ElTable :data="vouchers" row-key="id">
          <ElTableColumn prop="reference" label="银行流水号" /><ElTableColumn
            prop="payment_date"
            label="付款日期"
          />
          <ElTableColumn prop="amount" label="登记金额" /><ElTableColumn
            prop="allocated"
            label="已核销"
          />
          <ElTableColumn prop="unallocated" label="可核销金额" />
          <ElTableColumn label="收款账户" min-width="160">
            <template #default="{ row }">
              <span v-if="row.receipt_account">
                {{ row.receipt_account.name }} · 尾号 {{ row.receipt_account.number.slice(-4) }}
              </span>
            </template>
          </ElTableColumn>
          <ElTableColumn label="状态"
            ><template #default="{ row }">{{ states[row.status] }}</template></ElTableColumn
          >
          <ElTableColumn label="操作" width="235">
            <template #default="{ row }">
              <ElButton
                v-if="row.has_attachment"
                link
                type="primary"
                @click="viewAttachment(row.id)"
                >凭证图片</ElButton
              >
              <template v-if="row.status === 'PENDING'">
                <ElButton link type="primary" @click="review(row.id, 'confirm')">确认到账</ElButton>
                <ElButton link type="danger" @click="review(row.id, 'reject')">拒绝</ElButton>
              </template>
              <ElButton
                v-else-if="row.status === 'CONFIRMED'"
                link
                type="primary"
                :disabled="saving"
                @click="openAllocation(row)"
                >{{ Number(row.unallocated) > 0 ? '核销' : '核销记录' }}</ElButton
              >
            </template>
          </ElTableColumn>
        </ElTable>
        <ElPagination
          :current-page="voucherPage"
          :page-size="20"
          :total="voucherTotal"
          layout="total, prev, pager, next"
          @current-change="loadVouchers"
        />
      </section>
    </ElCard>

    <ElDialog v-model="quotesVisible" title="期间发布报价" width="min(740px, 96vw)">
      <ElTable v-loading="readingQuotes" :data="quoteRows" row-key="id">
        <ElTableColumn prop="quotation_no" label="报价单号" min-width="135" />
        <ElTableColumn prop="customer" label="经销商" min-width="125" />
        <ElTableColumn prop="valid_until" label="有效期至" width="115" />
        <ElTableColumn prop="final_amount" label="合计（元）" width="110" />
        <ElTableColumn label="当前状态" width="100">
          <template #default="{ row }">{{ quoteStates[row.status] }}</template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="quotesPage"
        class="mt-4 justify-end"
        layout="total, prev, pager, next"
        :total="quotesTotal"
        :page-size="20"
        @current-change="loadQuotes"
      />
    </ElDialog>

    <ElDialog
      :model-value="!!attachment"
      title="付款凭证图片"
      width="min(620px, 96vw)"
      @close="attachment = ''"
    >
      <ElImage :src="attachment" fit="contain" alt="付款凭证" class="w-full" />
    </ElDialog>

    <ElDialog
      :model-value="!!voucher"
      title="收款核销"
      width="min(720px, 96vw)"
      :show-close="!saving"
      :close-on-click-modal="!saving"
      :close-on-press-escape="!saving"
      @close="voucher = undefined"
    >
      <p class="mb-3">流水 {{ voucher?.reference }} · 可核销 ¥{{ voucher?.unallocated }}</p>
      <ElTable v-if="entries.length" :data="entries" row-key="id" max-height="285" class="mb-4">
        <ElTableColumn prop="id" label="编号" width="75" />
        <ElTableColumn prop="receivable_no" label="应收单据" min-width="100" />
        <ElTableColumn prop="created_at" label="记账时间" min-width="160" />
        <ElTableColumn prop="amount" label="金额（元）" min-width="110" align="right" />
        <ElTableColumn label="核销状态" min-width="135">
          <template #default="{ row }">
            <span v-if="row.reverses_id">冲正 #{{ row.reverses_id }}</span>
            <span v-else-if="row.reversed_by">已冲正 #{{ row.reversed_by }}</span>
            <span v-else-if="row.has_refund">已涉及退款</span>
            <ElButton v-else link type="danger" :disabled="saving" @click="allocate(row)"
              >冲正</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <p v-if="Number(voucher?.unallocated) <= 0">本凭证已全部核销。</p>
      <ElForm v-else label-width="95px" :disabled="saving" @submit.prevent>
        <ElFormItem label="应收单号">
          <ElInput
            v-model="billSearch"
            clearable
            placeholder="输入单号查询，按到期日显示前 100 笔"
            @keydown.enter.prevent="openAllocation(voucher!, billSearch)"
            @clear="openAllocation(voucher!, '')"
          >
            <template #append>
              <ElButton @click="openAllocation(voucher!, billSearch)">查询</ElButton>
            </template>
          </ElInput>
        </ElFormItem>
        <p v-if="!bills.length">该账套下暂无匹配的未结应收。</p>
        <ElFormItem v-else label="应收单据">
          <ElSelect v-model="billId" placeholder="请选择应收单据" filterable @change="selectBill">
            <ElOption
              v-for="bill in bills"
              :key="bill.id"
              :label="`${bill.receivable_no} · 应收 ${bill.total_amount} · 已核销 ${bill.received_amount}`"
              :value="bill.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="bills.length" label="核销金额"
          ><ElInput v-model.trim="amount"
        /></ElFormItem>
      </ElForm>
      <template #footer
        ><ElButton
          v-if="Number(voucher?.unallocated) > 0 && bills.length"
          type="primary"
          :loading="saving"
          :disabled="!billId || !/^\d{1,14}(?:\.\d{1,4})?$/.test(amount) || Number(amount) <= 0"
          @click="allocate()"
          >确认核销</ElButton
        ></template
      >
    </ElDialog>
    <ElDialog
      v-model="statementVisible"
      title="经销商对账单"
      append-to-body
      width="min(920px, 96vw)"
    >
      <template v-if="statement">
        <p class="mb-2 font-semibold">{{ statementCustomer }} · {{ statementBook }}</p>
        <p class="mb-4 text-sm"
          >{{ statement.from }} 至 {{ statement.to }} · 生成于 {{ statement.updated_at }}</p
        >
        <ElDescriptions :column="3" border>
          <ElDescriptionsItem label="期初未结（元）">{{
            statement.opening_balance
          }}</ElDescriptionsItem>
          <ElDescriptionsItem v-for="(label, kind) in statementKinds" :key="kind" :label="label">{{
            statement.totals[kind]
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="期末未结（元）">{{
            statement.closing_balance
          }}</ElDescriptionsItem>
        </ElDescriptions>
        <ElTable
          class="mt-4"
          :data="statement.entries.slice((statementPage - 1) * 20, statementPage * 20)"
          empty-text="期间内没有往来记录"
        >
          <ElTableColumn prop="occurred_at" label="日期" min-width="150" />
          <ElTableColumn label="业务" min-width="100">
            <template #default="{ row }">{{ statementKinds[row.kind as StatementKind] }}</template>
          </ElTableColumn>
          <ElTableColumn prop="sales_no" label="订单编号" min-width="152" />
          <ElTableColumn prop="receivable_no" label="应收编号" min-width="96" />
          <ElTableColumn prop="shipment_id" label="发货批次" min-width="90" />
          <ElTableColumn prop="amount" label="发生金额" min-width="100" align="right" />
        </ElTable>
        <ElPagination
          v-if="statement.entries.length > 20"
          v-model:current-page="statementPage"
          :total="statement.entries.length"
          :page-size="20"
          layout="prev, pager, next"
        />
      </template>
      <template #footer
        ><ElButton v-if="statement" type="primary" @click="exportStatement"
          >导出对账单</ElButton
        ></template
      >
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'
  import request from '@/utils/http'

  const route = useRoute()
  const router = useRouter()
  const { hasAuth } = useAuth()
  interface Bill {
    id: number
    sales_no: string
    accounting_store_id: number
    receivable_no: string
    total_amount: string
    received_amount: string
  }
  interface Voucher {
    id: number
    reference: string
    unallocated: string | null
    customer_id: number
    accounting_store_id: number
    status: string
    has_attachment: number
  }
  interface AllocationEntry {
    id: number
    receivable_no: string
    amount: string
    created_at: string
    reverses_id: number | null
    reversed_by: number | null
    has_refund: boolean
  }
  type OpenBill = Pick<Bill, 'id' | 'receivable_no' | 'total_amount' | 'received_amount'> & {
    suggested_amount: string
  }
  interface QuoteRow {
    id: number
    quotation_no: string
    customer: string
    valid_until: string
    final_amount: string
    status: string
  }
  interface Report {
    from: string
    to: string
    updated_at: string
    affected_quantities: unknown[]
    channels: unknown[]
    dealer_activity: unknown[]
    dealer_levels: unknown[]
    quote_activity: unknown[]
    shipments: unknown[]
    shipped_quantities: unknown[]
    after_sales: unknown[]
    quantities: unknown[]
    allocations: unknown[]
    balances: Array<{ accounting_store_id: number }>
    bills: Bill[]
    bill_count: number
  }
  const tab = computed(() => (route.meta.dmsSection === 'payments' ? 'voucher' : 'report'))
  const metric = computed(() =>
    route.meta.dmsSection === 'reports' ? route.query.metric : undefined
  )
  const pageTitle = computed(() =>
    metric.value === 'shipments'
      ? '本期发货'
      : metric.value === 'allocations'
        ? '本期净核销'
        : route.meta.title
  )
  const outstanding = ref(route.query.outstanding === '1')
  const billPage = ref(1)
  const report = ref<Report>()
  const quotesVisible = ref(false)
  const readingQuotes = ref(false)
  const quotesPage = ref(1)
  const quotesTotal = ref(0)
  const quoteRows = ref<QuoteRow[]>([])
  const quoteStates: Record<string, string> = {
    PUBLISHED: '待处理',
    ACCEPTED: '已接受',
    DECLINED: '已拒绝',
    REVOKED: '已撤销',
    EXPIRED: '已过期'
  }
  let quoteFilter: {
    store_id: number
    from: string
    to: string
    customer_id?: number
    employee_id?: number
  }
  const fromQuery = typeof route.query.from === 'string' ? route.query.from : ''
  const toQuery = typeof route.query.to === 'string' ? route.query.to : ''
  const period = ref<[string, string] | undefined>(
    fromQuery && toQuery ? [fromQuery, toQuery] : undefined
  )
  type Option = { id: number; name: string }
  const channels = ref<Option[]>([])
  const customers = ref<Option[]>([])
  const employees = ref<Option[]>([])
  const products = ref<Option[]>([])
  const channelQuery = route.query.store_id
  const storeId = ref(
    typeof channelQuery === 'string' && /^\d+$/.test(channelQuery)
      ? Number(channelQuery)
      : undefined
  )
  const customerId = ref<number>()
  const employeeId = ref<number>()
  const productId = ref<number>()
  const appliedScope = ref<{
    store_id?: number
    customer_id?: number
    employee_id?: number
    product_id?: number
  }>({})
  const vouchers = ref<Voucher[]>([])
  const voucherPage = ref(1)
  const voucherTotal = ref(0)
  const voucherStatus = ref<keyof typeof states>()
  const states: Record<string, string> = {
    PENDING: '待核实',
    CONFIRMED: '已确认',
    REJECTED: '已拒绝'
  }
  const bills = ref<OpenBill[]>([])
  const entries = ref<AllocationEntry[]>([])
  const voucher = ref<Voucher>()
  const billId = ref<number>()
  const billSearch = ref('')
  const amount = ref('')
  const allocationKey = ref('')
  const saving = ref(false)
  const attachment = ref('')
  const statementKinds = {
    SHIPMENT: '发货应收',
    ALLOCATION: '付款核销',
    REVERSAL: '核销冲正',
    CREDIT: '售后冲减',
    REFUND: '实际退款'
  }
  type StatementKind = keyof typeof statementKinds
  interface Statement {
    from: string
    to: string
    updated_at: string
    opening_balance: string
    closing_balance: string
    totals: Record<StatementKind, string>
    entries: Array<{
      kind: StatementKind
      entry_id: number
      occurred_at: string
      receivable_no: string
      sales_no: string
      shipment_id: number
      amount: string
      balance_change: string
    }>
  }
  const statement = ref<Statement>()
  const statementBook = ref('')
  const statementCustomer = ref('')
  const statementVisible = ref(false)
  const statementPage = ref(1)
  const readingStatement = ref(false)

  async function fetchOptions(
    options: 'channel' | 'customer' | 'employee' | 'product',
    keyword = ''
  ) {
    return (
      await request.get<{ items: Option[] }>({
        url: '/api/dealer-orders/report',
        params: { options, keyword }
      })
    ).items
  }

  async function searchCustomers(keyword: string) {
    customers.value = await fetchOptions('customer', keyword)
  }

  async function searchEmployees(keyword: string) {
    employees.value = await fetchOptions('employee', keyword)
  }

  async function searchProducts(keyword: string) {
    products.value = await fetchOptions('product', keyword)
  }

  function openScopedOrders(filter: { store_id?: number; product_id?: number }) {
    if (!report.value) return
    void router.push({
      name: 'DmsOrders',
      query: {
        from: report.value.from,
        to: report.value.to,
        ...appliedScope.value,
        ...filter
      }
    })
  }

  async function loadReport(page = 1) {
    const [from, to] = period.value ?? []
    const scope = {
      store_id: storeId.value,
      customer_id: customerId.value,
      employee_id: employeeId.value,
      product_id: productId.value
    }
    report.value = await request.get<Report>({
      url: '/api/dealer-orders/report',
      params: {
        from,
        to,
        products: metric.value ? undefined : 1,
        page,
        limit: 20,
        outstanding: outstanding.value ? '1' : undefined,
        ...scope
      }
    })
    billPage.value = page
    appliedScope.value = scope
  }

  async function openQuotes(store_id: number) {
    if (!report.value || readingQuotes.value) return
    const { from, to } = report.value
    quoteFilter = { ...appliedScope.value, store_id, from, to }
    quoteRows.value = []
    quotesTotal.value = 0
    quotesPage.value = 1
    quotesVisible.value = true
    await loadQuotes()
  }

  async function loadQuotes() {
    readingQuotes.value = true
    try {
      const data = await request.get<Api.Common.PaginatedResponse<QuoteRow>>({
        url: '/api/dealer-quotes',
        params: { ...quoteFilter, page: quotesPage.value, limit: 20 }
      })
      quoteRows.value = data.records
      quotesTotal.value = data.total
    } finally {
      readingQuotes.value = false
    }
  }

  function bookName(id: number) {
    return id === 0
      ? '厂家账套'
      : (channels.value.find((item) => item.id === id)?.name ?? `独立门店 ${id}`)
  }

  async function openStatement(accounting_store_id: number) {
    const customer_id = appliedScope.value.customer_id
    if (!report.value || !customer_id || readingStatement.value) return
    const { from, to } = report.value
    const customer =
      customers.value.find((item) => item.id === customer_id)?.name ?? `经销商 ${customer_id}`
    readingStatement.value = true
    try {
      statement.value = await request.get<Statement>({
        url: '/api/dealer-orders/report',
        params: { statement: 1, customer_id, accounting_store_id, from, to }
      })
      statementBook.value = bookName(accounting_store_id)
      statementCustomer.value = customer
      statementPage.value = 1
      statementVisible.value = true
    } finally {
      readingStatement.value = false
    }
  }

  function exportStatement() {
    const data = statement.value
    if (!data) return
    const cells = [
      ['经销商', statementCustomer.value, '账套', statementBook.value],
      ['期间', data.from, data.to, '生成时间', data.updated_at],
      ['期初未结', data.opening_balance],
      ...Object.entries(data.totals).map(([kind, amount]) => [
        statementKinds[kind as StatementKind],
        amount
      ]),
      ['期末未结', data.closing_balance],
      ['日期', '业务', '订单编号', '应收编号', '发货批次', '流水', '发生金额', '未结变动'],
      ...data.entries.map((row) => [
        row.occurred_at,
        statementKinds[row.kind],
        row.sales_no,
        row.receivable_no,
        row.shipment_id,
        row.entry_id,
        row.amount,
        row.balance_change
      ])
    ]
    const csv = cells
      .map((row) =>
        row
          .map((field) => {
            const value = String(field)
            const escaped =
              /^\s*[=+\-@\t\r]/u.test(value) && !/^-\d+(?:\.\d+)?$/.test(value)
                ? `'${value}`
                : value
            return `"${escaped.replaceAll('"', '""')}"`
          })
          .join(',')
      )
      .join('\r\n')
    saveBlobFile(
      new Blob(['\uFEFF', csv], { type: 'text/csv;charset=UTF-8' }),
      `经销商对账单-${data.from}-${data.to}.csv`
    )
  }

  async function loadVouchers(page = voucherPage.value) {
    const [from, to] = period.value ?? []
    const result = await request.get<Api.Common.PaginatedResponse<Voucher>>({
      url: '/api/dealer-finance/vouchers',
      params: {
        page,
        limit: 20,
        from,
        to,
        store_id: storeId.value,
        status: voucherStatus.value || undefined
      }
    })
    vouchers.value = result.records
    voucherPage.value = result.current
    voucherTotal.value = result.total
  }

  async function viewAttachment(id: number) {
    const result = await request.get<{ attachment: string }>({
      url: '/api/dealer-finance/vouchers',
      params: { attachment_id: id }
    })
    attachment.value = result.attachment
  }

  async function review(id: number, action: 'confirm' | 'reject') {
    const title = action === 'confirm' ? '确认到账' : '拒绝付款登记'
    const result = await ElMessageBox.prompt('请填写财务核实说明', title, {
      inputValidator: (value) => (value?.trim() ? true : '请输入说明')
    }).catch(() => undefined)
    if (!result) return
    await request.post({
      url: '/api/dealer-finance/vouchers/review',
      data: { id, action, reason: result.value }
    })
    await loadVouchers()
  }

  async function openAllocation(row: Voucher, keyword = '') {
    if (saving.value) return
    saving.value = true
    try {
      const data = await request.get<{
        items: OpenBill[]
        allocations: AllocationEntry[]
        unallocated: string
      }>({
        url: '/api/dealer-finance/receivables',
        params: { voucher_id: row.id, keyword }
      })
      billSearch.value = keyword
      bills.value = data.items
      entries.value = data.allocations
      billId.value = undefined
      amount.value = ''
      allocationKey.value = crypto.randomUUID()
      voucher.value = { ...row, unallocated: data.unallocated }
    } finally {
      saving.value = false
    }
  }

  function selectBill(id: number) {
    amount.value = bills.value.find((bill) => bill.id === id)?.suggested_amount ?? ''
  }

  async function allocate(entry?: AllocationEntry) {
    if (!voucher.value || saving.value) return
    saving.value = true
    try {
      if (entry) {
        const confirmed = await ElMessageBox.confirm(
          `将应收单 ${entry.receivable_no} 的核销记录 #${entry.id}（¥${entry.amount}）冲正，金额退回凭证 ${voucher.value.reference} 的可核销余额。`,
          '确认冲正',
          { type: 'warning', confirmButtonText: '确认冲正', cancelButtonText: '取消' }
        ).catch(() => false)
        if (!confirmed) return
      }
      await request.post({
        url: '/api/dealer-finance/vouchers/allocate',
        data: entry
          ? {
              id: voucher.value.id,
              reverses_id: entry.id,
              request_id: allocationKey.value + '-' + entry.id
            }
          : {
              id: voucher.value.id,
              receivable_id: billId.value,
              amount: amount.value,
              request_id: allocationKey.value
            }
      })
      voucher.value = undefined
      await loadVouchers()
    } finally {
      saving.value = false
    }
  }

  watch(tab, (value) => (value === 'report' ? loadReport() : loadVouchers()), { immediate: true })
  onMounted(async () => {
    if (hasAuth('report')) {
      channels.value = await fetchOptions('channel')
    }
  })
</script>
