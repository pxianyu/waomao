<template>
  <ElCard v-loading="loading" class="m-4">
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-lg font-semibold">经销商返利</h1>
          <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
            按已完成订单的核销净额测算，支持冲减应收账款或登记线下兑付结算。
          </p>
        </div>
        <ElButton v-if="hasAuth('create')" type="primary" @click="edit()">配置返利</ElButton>
      </div>
    </template>

    <ElTabs v-model="activeTab" class="mb-2" @tab-change="onTabChange">
      <ElTabPane label="返利政策" name="policies" />
      <ElTabPane label="结算记录" name="settlements" />
    </ElTabs>

    <template v-if="activeTab === 'policies'">
      <div class="mb-4 flex flex-wrap gap-2">
        <ElInput
          v-model="keyword"
          class="!w-64"
          clearable
          aria-label="返利政策名称"
          placeholder="搜索返利政策名称"
          @keyup.enter="search"
          @clear="search"
        />
        <ElButton type="primary" @click="search">查询</ElButton>
        <ElButton @click="resetSearch">重置</ElButton>
      </div>
      <ElTable :data="rows" row-key="id" empty-text="暂无返利政策">
        <ElTableColumn prop="name" label="政策名称" min-width="180" />
        <ElTableColumn label="等级" min-width="160">
          <template #default="{ row }">
            {{ row.level_id == null ? '全部等级' : (levelNames.get(row.level_id) ?? '等级已删除') }}
          </template>
        </ElTableColumn>
        <ElTableColumn label="订单期间" min-width="210">
          <template #default="{ row }">{{ row.start_date }} 至 {{ row.end_date }}</template>
        </ElTableColumn>
        <ElTableColumn label="核销门槛" width="130" align="right">
          <template #default="{ row }">¥{{ row.minimum_amount }}</template>
        </ElTableColumn>
        <ElTableColumn label="返利比例" width="105" align="right">
          <template #default="{ row }">{{ Number(row.rate) }}%</template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="135" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="measure(row)">测算/结算</ElButton>
            <ElButton v-if="hasAuth('update')" link type="primary" @click="edit(row)"
              >编辑</ElButton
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
    </template>

    <template v-else>
      <div class="mb-4 flex flex-wrap gap-2">
        <ElInput
          v-model="settlementKeyword"
          class="!w-64"
          clearable
          aria-label="搜索结算记录"
          placeholder="政策名称、经销商或流水号"
          @keyup.enter="searchSettlements"
          @clear="searchSettlements"
        />
        <ElButton type="primary" @click="searchSettlements">查询</ElButton>
        <ElButton
          @click="
            () => {
              settlementKeyword = ''
              searchSettlements()
            }
          "
          >重置</ElButton
        >
      </div>
      <ElTable :data="settlementRows" row-key="id" empty-text="暂无返利结算记录">
        <ElTableColumn prop="settled_at" label="结算时间" width="165" />
        <ElTableColumn prop="policy_name" label="返利政策" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="customer" label="经销商" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="book" label="经营账套" min-width="125" show-overflow-tooltip />
        <ElTableColumn label="结算方式" width="110">
          <template #default="{ row }">
            <ElTag :type="row.mode === 'CREDIT_OFFSET' ? 'success' : 'warning'" size="small">
              {{ row.mode === 'CREDIT_OFFSET' ? '冲减应收' : '线下兑付' }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn label="结算金额" width="115" align="right">
          <template #default="{ row }"
            ><strong>¥{{ row.settled_amount }}</strong></template
          >
        </ElTableColumn>
        <ElTableColumn label="已冲应收" width="110" align="right">
          <template #default="{ row }">
            {{ row.mode === 'CREDIT_OFFSET' ? `¥${row.allocated_amount}` : '-' }}
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="payout_reference"
          label="凭证 / 流水号"
          min-width="160"
          show-overflow-tooltip
        />
        <ElTableColumn prop="operator" label="操作人" width="95" />
        <ElTableColumn prop="remark" label="备注" min-width="120" show-overflow-tooltip />
      </ElTable>
      <ElPagination
        v-model:current-page="settlementPage"
        class="mt-4 justify-end"
        layout="total, prev, pager, next"
        :page-size="20"
        :total="settlementTotal"
        @current-change="loadSettlements"
      />
    </template>
  </ElCard>

  <ElDialog
    v-model="editing"
    :title="form.id ? '编辑返利政策' : '配置返利'"
    width="min(590px, 96vw)"
  >
    <ElForm label-position="top" :disabled="saving" @submit.prevent="save">
      <ElFormItem label="政策名称" required>
        <ElInput v-model="form.name" maxlength="120" />
      </ElFormItem>
      <ElFormItem label="适用等级">
        <ElSelect v-model="form.level_id" :empty-values="[]" class="w-full">
          <ElOption label="全部等级" :value="0" />
          <ElOption v-for="[id, label] in levelNames" :key="id" :label="label" :value="id" />
        </ElSelect>
      </ElFormItem>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <ElFormItem label="订单起始日" required>
          <ElDatePicker v-model="form.start_date" value-format="YYYY-MM-DD" class="!w-full" />
        </ElFormItem>
        <ElFormItem label="订单结束日" required>
          <ElDatePicker v-model="form.end_date" value-format="YYYY-MM-DD" class="!w-full" />
        </ElFormItem>
        <ElFormItem label="核销金额门槛（元）" required>
          <ElInput v-model="form.minimum_amount" inputmode="decimal" />
        </ElFormItem>
        <ElFormItem label="返利比例（%）" required>
          <ElInput v-model="form.rate" inputmode="decimal" />
        </ElFormItem>
      </div>
      <p
        v-if="form.start_date && form.end_date && form.start_date > form.end_date"
        role="alert"
        class="text-sm text-[var(--el-color-danger)]"
        >订单结束日须在起始日当天或之后</p
      >
    </ElForm>
    <template #footer>
      <ElButton :disabled="saving" @click="editing = false">取消</ElButton>
      <ElButton type="primary" :loading="saving" :disabled="!valid" @click="save"
        >保存政策</ElButton
      >
    </template>
  </ElDialog>

  <ElDialog v-model="measuring" title="返利测算与结算" width="min(960px, 96vw)">
    <template v-if="active">
      <div class="mb-4">
        <strong>{{ active.name }}</strong>
        <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
          {{ active.start_date }} 至 {{ active.end_date }} · 满 ¥{{ active.minimum_amount }} 返
          {{ Number(active.rate) }}% · 同一政策、经销商与账套仅允许结算一次
        </p>
      </div>
      <ElTable
        v-loading="calculating"
        :data="results"
        max-height="55vh"
        empty-text="该期间暂无符合条件的已完成订单"
      >
        <ElTableColumn prop="customer" label="经销商" min-width="140" />
        <ElTableColumn prop="book" label="经营账套" min-width="125" />
        <ElTableColumn label="核销净额" width="125" align="right">
          <template #default="{ row }">¥{{ row.net_amount }}</template>
        </ElTableColumn>
        <ElTableColumn label="返利金额" width="125" align="right">
          <template #default="{ row }"
            ><strong
              >{{ row.settled_amount === null ? '预计' : '实结' }} ¥{{
                row.settled_amount ?? row.rebate_amount
              }}</strong
            ></template
          >
        </ElTableColumn>
        <ElTableColumn label="结算状态" width="135">
          <template #default="{ row }">
            <ElTag v-if="row.settlement_status === 'SETTLED'" type="success" size="small">
              {{ row.settlement_mode === 'CREDIT_OFFSET' ? '已冲减应收' : '已登记兑付' }}
            </ElTag>
            <ElTag v-else-if="row.settlement_status === 'PENDING'" type="warning" size="small">
              待结算
            </ElTag>
            <ElTag v-else type="info" size="small">未达门槛</ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn label="凭证 / 冲减明细" min-width="155" show-overflow-tooltip>
          <template #default="{ row }">
            <template v-if="row.settlement_status === 'SETTLED'">
              <span>{{ row.payout_reference || '-' }}</span>
              <div
                v-if="row.settlement_mode === 'CREDIT_OFFSET'"
                class="text-xs text-[var(--el-text-color-secondary)]"
              >
                已自动核销 ¥{{ row.allocated_amount ?? '0.00' }}
              </div>
            </template>
            <span v-else class="text-[var(--el-text-color-placeholder)]">-</span>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="hasAuth('update')" label="操作" width="95" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.settlement_status === 'PENDING'"
              link
              type="primary"
              @click="openSettle(row)"
              >确认结算</ElButton
            >
            <span v-else class="text-xs text-[var(--el-text-color-placeholder)]">—</span>
          </template>
        </ElTableColumn>
      </ElTable>
    </template>
    <template #footer>
      <ElButton @click="measuring = false">关闭</ElButton>
      <ElButton
        v-if="hasAuth('export')"
        type="primary"
        :disabled="calculating || !results.length"
        :loading="exporting"
        @click="exportResults"
        >导出测算</ElButton
      >
    </template>
  </ElDialog>

  <ElDialog v-model="settling" title="确认返利结算" width="min(520px, 95vw)">
    <template v-if="active && settleTarget">
      <ElForm label-position="top" :disabled="submittingSettle" @submit.prevent="submitSettle">
        <ElFormItem label="结算对象">
          <div class="text-sm">
            <strong>{{ settleTarget.customer }}</strong> · {{ settleTarget.book }} · 应结返利
            <strong class="text-[var(--el-color-primary)]"
              >¥{{ settleTarget.rebate_amount }}</strong
            >
          </div>
        </ElFormItem>
        <ElFormItem label="结算方式" required>
          <ElRadioGroup v-model="settleForm.mode">
            <ElRadio value="CREDIT_OFFSET">冲减应收账款（自动核销未清账单，余款留作预收）</ElRadio>
            <ElRadio value="CASH_PAYOUT">线下现金 / 银行兑付</ElRadio>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem v-if="settleForm.mode === 'CASH_PAYOUT'" label="打款流水号 / 凭证号" required>
          <ElInput
            v-model.trim="settleForm.payout_reference"
            maxlength="120"
            placeholder="填写银行转账流水号或现金付款单号"
          />
        </ElFormItem>
        <ElFormItem label="结算说明（选填）">
          <ElInput
            v-model="settleForm.remark"
            type="textarea"
            :rows="2"
            maxlength="500"
            placeholder="补充审批或财务备注"
          />
        </ElFormItem>
      </ElForm>
    </template>
    <template #footer>
      <ElButton :disabled="submittingSettle" @click="settling = false">取消</ElButton>
      <ElButton
        type="primary"
        :loading="submittingSettle"
        :disabled="settleForm.mode === 'CASH_PAYOUT' && !settleForm.payout_reference.trim()"
        @click="submitSettle"
      >
        确认执行结算
      </ElButton>
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import { saveAs } from 'file-saver'
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'
  import { HttpError } from '@/utils/http/error'

  defineOptions({ name: 'WaimaoDealerRebates' })

  interface RebatePolicy {
    id: number
    name: string
    level_id: number | null
    start_date: string
    end_date: string
    minimum_amount: string
    rate: string
  }

  interface RebateLevel {
    id: number
    name: string
    store_id: number
    channel_name: string | null
  }

  interface RebateResult {
    customer_id: number
    customer: string
    accounting_store_id: number
    book: string
    net_amount: string
    rebate_amount: string
    settlement_status: 'SETTLED' | 'PENDING' | 'INELIGIBLE'
    settlement_id: number | null
    settlement_mode: 'CREDIT_OFFSET' | 'CASH_PAYOUT' | null
    settled_amount: string | null
    allocated_amount: string | null
    voucher_id: number | null
    payout_reference: string
    settled_at: string | null
  }

  interface RebateSettlementRow {
    id: number
    policy_id: number
    policy_name: string
    customer_id: number
    customer: string
    accounting_store_id: number
    book: string
    net_amount: string
    rebate_amount: string
    settled_amount: string
    allocated_amount: string
    mode: 'CREDIT_OFFSET' | 'CASH_PAYOUT'
    voucher_id: number | null
    payout_reference: string
    remark: string
    operator: string
    settled_at: string
  }

  const { hasAuth } = useAuth()
  const activeTab = ref<'policies' | 'settlements'>('policies')
  const rows = ref<RebatePolicy[]>([])
  const levels = ref<RebateLevel[]>([])
  const levelNames = computed(
    () =>
      new Map(
        levels.value.map((item) => [item.id, `${item.name} · ${item.channel_name ?? '厂家直营'}`])
      )
  )
  const keyword = ref('')
  const page = ref(1)
  const total = ref(0)
  const settlementRows = ref<RebateSettlementRow[]>([])
  const settlementKeyword = ref('')
  const settlementPage = ref(1)
  const settlementTotal = ref(0)
  const loading = ref(false)
  const editing = ref(false)
  const saving = ref(false)
  const measuring = ref(false)
  const calculating = ref(false)
  const exporting = ref(false)
  const settling = ref(false)
  const submittingSettle = ref(false)
  const active = ref<RebatePolicy>()
  const results = ref<RebateResult[]>([])
  const settleTarget = ref<RebateResult>()
  const settleForm = reactive<{
    mode: 'CREDIT_OFFSET' | 'CASH_PAYOUT'
    payout_reference: string
    remark: string
  }>({
    mode: 'CREDIT_OFFSET',
    payout_reference: '',
    remark: ''
  })
  const form = reactive<RebatePolicy>({
    id: 0,
    name: '',
    level_id: 0,
    start_date: '',
    end_date: '',
    minimum_amount: '',
    rate: ''
  })
  const valid = computed(
    () =>
      form.name.trim() &&
      form.start_date &&
      form.end_date &&
      form.start_date <= form.end_date &&
      /^\d{1,14}(\.\d{1,4})?$/.test(form.minimum_amount) &&
      /^\d{1,3}(\.\d{1,4})?$/.test(form.rate) &&
      Number(form.rate) > 0 &&
      Number(form.rate) <= 100
  )

  /** 查询当前商户的返利政策。 */
  async function load() {
    loading.value = true
    try {
      const result = await request.get<{
        records: RebatePolicy[]
        levels: RebateLevel[]
        total: number
      }>({
        url: '/api/dealer-rebates',
        params: { page: page.value, limit: 20, keyword: keyword.value.trim() }
      })
      rows.value = result.records
      levels.value = result.levels
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  /** 查询条件变化后从第一页读取。 */
  function search() {
    page.value = 1
    void load()
  }

  /** 清空政策名称筛选。 */
  function resetSearch() {
    keyword.value = ''
    search()
  }

  /** 新建时默认测算本月截至今天的订单。 */
  function edit(row?: RebatePolicy) {
    if (row) {
      Object.assign(form, row, { level_id: row.level_id ?? 0 })
    } else {
      const today = new Date().toLocaleDateString('sv-SE')
      Object.assign(form, {
        id: 0,
        name: '',
        level_id: 0,
        start_date: `${today.slice(0, 7)}-01`,
        end_date: today,
        minimum_amount: '10000',
        rate: '1'
      })
    }
    editing.value = true
  }

  /** 保存后回读政策列表。 */
  async function save() {
    if (!valid.value || saving.value) return
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-rebates/save',
        data: { ...form, level_id: form.level_id || null }
      })
      editing.value = false
      ElMessage.success('返利政策已保存')
      await load()
    } finally {
      saving.value = false
    }
  }

  /** 读取所选政策的实时测算结果。 */
  async function measure(row: RebatePolicy) {
    active.value = row
    results.value = []
    measuring.value = true
    calculating.value = true
    try {
      const result = await request.get<{ records: RebateResult[]; policy: RebatePolicy }>({
        url: '/api/dealer-rebates/calculate',
        params: { id: row.id }
      })
      if (active.value?.id !== row.id) return
      active.value = result.policy
      results.value = result.records
      const listed = rows.value.find((item) => item.id === row.id)
      if (listed) Object.assign(listed, result.policy)
    } finally {
      calculating.value = false
    }
  }

  /** 生成所选政策的 Excel 测算表。 */
  async function exportResults() {
    if (!active.value) return
    exporting.value = true
    try {
      const { blob, filename } = await request.download({
        url: '/api/dealer-rebates/export',
        params: { id: active.value.id },
        fallbackFilename: '经销商返利测算.xlsx'
      })
      saveAs(blob, filename)
    } finally {
      exporting.value = false
    }
  }

  async function loadSettlements() {
    loading.value = true
    try {
      const result = await request.get<{ records: RebateSettlementRow[]; total: number }>({
        url: '/api/dealer-rebates/settlements',
        params: { page: settlementPage.value, limit: 20, keyword: settlementKeyword.value.trim() }
      })
      settlementRows.value = result.records
      settlementTotal.value = result.total
    } finally {
      loading.value = false
    }
  }

  function searchSettlements() {
    settlementPage.value = 1
    void loadSettlements()
  }

  function onTabChange(tab: string | number) {
    if (tab === 'settlements') void loadSettlements()
    else void load()
  }

  function openSettle(row: RebateResult) {
    settleTarget.value = row
    settleForm.mode = 'CREDIT_OFFSET'
    settleForm.payout_reference = ''
    settleForm.remark = ''
    settling.value = true
  }

  async function submitSettle() {
    if (!active.value || !settleTarget.value || submittingSettle.value) return
    const policy = active.value
    submittingSettle.value = true
    try {
      const res = await request.post<{
        settled_amount: string
        allocated_amount: string
        remaining_credit: string
        mode: 'CREDIT_OFFSET' | 'CASH_PAYOUT'
      }>({
        url: '/api/dealer-rebates/settle',
        data: {
          policy_id: policy.id,
          customer_id: settleTarget.value.customer_id,
          accounting_store_id: settleTarget.value.accounting_store_id,
          expected_rebate_amount: settleTarget.value.rebate_amount,
          mode: settleForm.mode,
          payout_reference: settleForm.payout_reference.trim(),
          remark: settleForm.remark.trim()
        }
      })
      settling.value = false
      if (res.mode === 'CREDIT_OFFSET') {
        ElMessage.success(
          `返利 ¥${res.settled_amount} 已冲账：自动核销应收 ¥${res.allocated_amount}，剩余预收 ¥${res.remaining_credit}`
        )
      } else {
        ElMessage.success(`已登记返利兑付 ¥${res.settled_amount}`)
      }
    } catch (failure) {
      if (!(failure instanceof HttpError)) throw failure
      if (![404, 409].includes(failure.code)) return
      settling.value = false
    } finally {
      submittingSettle.value = false
    }
    if (measuring.value && active.value?.id === policy.id) await measure(policy)
  }

  onMounted(load)
</script>
