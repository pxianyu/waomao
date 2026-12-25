<template>
  <main v-loading="loading" class="dms-workbench">
    <header class="workbench-heading">
      <h1>经营工作台</h1>
      <ElButton v-if="showCreate" type="primary" @click="go('DmsOrders', { create: '1' })">
        <ArtSvgIcon icon="ri:add-line" /> 代客下单
      </ElButton>
    </header>

    <section v-if="setupSteps.length" class="workbench-panel">
      <details @toggle="checkSetup">
        <summary class="cursor-pointer">开店与首单指引</summary>
        <p class="my-2 text-sm"
          >按顺序检查已授权的配置。直营订货可跳过门店，已有订单沿用下单时的提成规则。</p
        >
        <p v-if="setupLoading">正在核对配置…</p>
        <p v-else-if="setupFailed">暂时无法核对，请收起后重试。</p>
        <p v-else-if="Object.keys(setup).length" class="mb-2 text-sm"
          >已满足 {{ requiredChecks.filter(Boolean).length }} /
          {{ requiredChecks.length }}
          项。按启用门店的情况显示门店状态，门店不计入进度。其余项目检查员工、角色、商品价格、经销商、薪资提成和首单。业务设置需手动复核。</p
        >
        <div class="flex flex-wrap gap-2">
          <ElButton
            v-for="(step, index) in setupSteps"
            :key="step.route"
            class="!ml-0"
            @click="go(step.route)"
            >{{ index + 1 }}. {{ step.label
            }}{{
              setup[step.route] === undefined
                ? ''
                : setup[step.route]
                  ? ' · 已满足'
                  : step.route === 'DmsStores'
                    ? ' · 可选'
                    : ' · 待检查'
            }}</ElButton
          >
        </div>
      </details>
      <div v-if="router.hasRoute('DmsDealers')" class="mt-3 flex flex-wrap gap-2">
        <ElButton
          v-for="task in careTasks"
          :key="task.focus"
          class="!ml-0"
          plain
          @click="go('DmsDealers', { care: task.focus })"
          >{{ task.label }}</ElButton
        >
      </div>
    </section>
    <section class="workbench-panel">
      <div class="workbench-heading">
        <h2>交易概览</h2>
        <div class="workbench-filters">
          <ElRadioGroup v-model="period" aria-label="统计周期">
            <ElRadioButton value="today">今日</ElRadioButton>
            <ElRadioButton value="month">本月</ElRadioButton>
            <ElRadioButton value="year">本年</ElRadioButton>
            <ElRadioButton value="all">全部</ElRadioButton>
            <ElRadioButton value="custom">自定义</ElRadioButton>
          </ElRadioGroup>
          <ElDatePicker
            v-if="period === 'custom'"
            v-model="dates"
            type="daterange"
            value-format="YYYY-MM-DD"
            :clearable="false"
            start-placeholder="开始日期"
            end-placeholder="结束日期"
          />
          <ElSelect v-model="store" aria-label="经营渠道" class="!w-42">
            <ElOption label="全部授权渠道" :value="-1" />
            <ElOption
              v-for="channel in channels"
              :key="channel.id"
              :label="channel.name"
              :value="channel.id"
            />
          </ElSelect>
        </div>
      </div>
      <div v-if="report" class="workbench-metrics">
        <button
          v-for="metric in metrics"
          :key="metric.label"
          type="button"
          class="workbench-metric"
          :disabled="!router.hasRoute(metric.route)"
          @click="go(metric.route, { ...appliedQuery, ...metric.query })"
        >
          <span>{{ metric.label }}</span>
          <strong>{{ money(metric.amount) }}</strong>
        </button>
      </div>
    </section>

    <div class="workbench-grid">
      <section class="workbench-panel">
        <div class="workbench-heading">
          <h2>订货走势</h2>
          <ElButton
            v-if="router.hasRoute('DmsOrders')"
            link
            type="primary"
            @click="go('DmsOrders', { ...appliedQuery, queue: 'confirmed' })"
            >订单明细</ElButton
          >
        </div>
        <div v-if="report?.trend.length" class="workbench-trend">
          <button
            v-for="point in report.trend"
            :key="point.day"
            type="button"
            class="trend-day"
            :title="point.day + ' · ' + money(point.amount)"
            :disabled="!router.hasRoute('DmsOrders')"
            @click="openTrendOrders(point.day)"
          >
            <span class="trend-track"
              ><i :style="{ height: Math.max(2, (Number(point.amount) / trendMax) * 100) + '%' }"
            /></span>
            <span>{{ monthlyTrend ? point.day.slice(0, 7) : point.day.slice(5) }}</span>
          </button>
        </div>
        <ElEmpty v-else-if="report" description="当前期间没有有效订单" :image-size="64" />
      </section>

      <section class="workbench-panel">
        <h2>履约与异常</h2>
        <div v-if="report" class="workbench-queues">
          <button
            v-for="task in tasks"
            :key="task.label"
            type="button"
            :disabled="!router.hasRoute(task.route)"
            @click="go(task.route, task.query)"
          >
            <ArtSvgIcon :icon="task.icon" />
            <span>{{ task.label }}</span>
            <strong>{{ task.count }}</strong>
            <ArtSvgIcon icon="ri:arrow-right-s-line" />
          </button>
        </div>
      </section>

      <section class="workbench-panel">
        <div class="workbench-heading">
          <h2>近期订单</h2>
          <ElButton
            v-if="router.hasRoute('DmsOrders')"
            link
            type="primary"
            @click="go('DmsOrders', appliedQuery)"
            >全部订单</ElButton
          >
        </div>
        <ElTable :data="orders" row-key="id" empty-text="当前期间没有订单">
          <ElTableColumn label="订单 / 日期" min-width="155">
            <template #default="{ row }">
              <ElButton
                v-if="router.hasRoute('DmsOrders')"
                link
                type="primary"
                @click="go('DmsOrders', { id: String(row.id) })"
                >{{ row.sales_no }}</ElButton
              >
              <span v-else>{{ row.sales_no }}</span>
              <ElTag v-if="row.is_temporary_transfer" type="warning" size="small" class="ml-1"
                >临时调货</ElTag
              >
              <div class="workbench-date">{{ row.order_date }}</div>
            </template>
          </ElTableColumn>
          <ElTableColumn prop="customer" label="经销商" min-width="120" show-overflow-tooltip />
          <ElTableColumn label="订货金额" min-width="100" align="right">
            <template #default="{ row }">{{ money(row.total) }}</template>
          </ElTableColumn>
          <ElTableColumn label="状态" width="100">
            <template #default="{ row }"
              ><ElTag effect="plain" size="small">{{
                orderStates[row.sales_status_code]
              }}</ElTag></template
            >
          </ElTableColumn>
        </ElTable>
      </section>

      <section class="workbench-panel">
        <h2>快捷业务</h2>
        <div class="workbench-shortcuts">
          <ElButton v-for="item in shortcuts" :key="item.route" @click="go(item.route)">
            <ArtSvgIcon :icon="item.icon" /> {{ item.label }}
          </ElButton>
        </div>
        <h2>渠道经营概况</h2>
        <ElTable :data="report?.channels ?? []" empty-text="当前期间没有渠道订单">
          <ElTableColumn label="接单渠道" min-width="110">
            <template #default="{ row }">
              <ElButton
                v-if="router.hasRoute('DmsOrders') && row.dealer_store_id !== undefined"
                link
                type="primary"
                @click="go('DmsOrders', { ...appliedQuery, store_id: String(row.dealer_store_id) })"
                >{{ row.channel }}</ElButton
              >
              <span v-else>{{ row.channel }}</span>
            </template>
          </ElTableColumn>
          <ElTableColumn prop="confirmed_orders" label="有效订单" width="92" align="right" />
          <ElTableColumn label="订货金额" min-width="105" align="right">
            <template #default="{ row }">{{ money(row.confirmed_amount) }}</template>
          </ElTableColumn>
        </ElTable>
      </section>
    </div>
  </main>
</template>

<script setup lang="ts">
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'

  interface WorkbenchReport {
    channels: Array<{
      dealer_store_id?: number
      channel: string
      confirmed_amount: string
      confirmed_orders: number
    }>
    shipments: Array<{ gross_shipped_amount: string }>
    allocations: Array<{ allocated_amount: string }>
    balances: Array<{ outstanding: string }>
    trend: Array<{ day: string; amount: string }>
    queue: { review: number; ship: number; overdue: number; receivables: number }
  }
  interface OrderRow {
    id: number
    sales_no: string
    order_date: string
    customer: string
    total: string
    sales_status_code: string
    is_temporary_transfer?: boolean
  }
  const router = useRouter()
  const { hasAuth } = useAuth()
  const setup = ref<Record<string, boolean>>({})
  const requiredChecks = computed(() =>
    setupSteps
      .filter((step) => step.route !== 'DmsStores' && step.route in setup.value)
      .map((step) => setup.value[step.route])
  )
  const setupLoading = ref(false)
  const setupFailed = ref(false)
  async function checkSetup(event: Event) {
    if (!(event.target as HTMLDetailsElement).open || setupLoading.value) return
    setupLoading.value = true
    setupFailed.value = false
    try {
      setup.value = (
        await request.get<{ progress: Record<string, boolean> }>({
          url: '/api/dealer-orders/report',
          params: { options: 'setup' }
        })
      ).progress
    } catch {
      setup.value = {}
      setupFailed.value = true
    } finally {
      setupLoading.value = false
    }
  }
  const setupSteps = [
    { route: 'DmsBusinessSettings', label: '业务设置' },
    { route: 'DmsStores', label: '设置门店' },
    { route: 'DmsRoles', label: '配置权限' },
    { route: 'DmsStaff', label: '添加员工' },
    { route: 'DmsProducts', label: '商品与价格' },
    { route: 'DmsDealers', label: '添加经销商' },
    { route: 'DmsCompensationProfiles', label: '薪资和提成' },
    { route: 'DmsOrders', label: '试算与首单' }
  ].filter((step) => router.hasRoute(step.route))
  const careTasks = [
    { focus: 'due', label: '待维护客户' },
    { focus: 'risk', label: '风险待核实' },
    { focus: 'new', label: '未建档客户' }
  ]
  const showCreate = computed(() => router.hasRoute('DmsOrders') && hasAuth('create'))
  const yearMonthDay = new Intl.DateTimeFormat('sv-SE').format(new Date())
  const period = ref<'today' | 'month' | 'year' | 'all' | 'custom'>('month')
  const monthlyTrend = ref(false)
  const dates = ref<[string, string]>([yearMonthDay.slice(0, 7) + '-01', yearMonthDay])
  const store = ref(-1)
  const channels = ref<Array<{ id: number; name: string }>>([])
  const report = ref<WorkbenchReport>()
  const orders = ref<OrderRow[]>([])
  const loading = ref(false)
  const appliedQuery = ref<Record<string, string>>({})
  const currency = new Intl.NumberFormat('zh-CN', { style: 'currency', currency: 'CNY' })
  const money = (amount: string | number) => currency.format(Number(amount))
  const orderStates: Record<string, string> = {
    DEALER_PENDING: '待审核',
    DEALER_REJECTED: '已拒绝',
    DEALER_CONFIRMED: '已确认',
    DEALER_COMPLETED: '已完成',
    DEALER_CANCELLED: '已取消',
    DEALER_PARTIAL_CANCELLED: '部分取消'
  }
  const trendMax = computed(() =>
    Math.max(1, ...(report.value?.trend.map((point) => Number(point.amount)) ?? []))
  )
  const metrics = computed(() => {
    const data = report.value!
    return [
      {
        label: '本期订货',
        amount: data.channels.reduce((sum, row) => sum + Number(row.confirmed_amount), 0),
        route: 'DmsOrders',
        query: { queue: 'confirmed' }
      },
      {
        label: '本期发货',
        amount: data.shipments.reduce((sum, row) => sum + Number(row.gross_shipped_amount), 0),
        route: 'DmsReports',
        query: { metric: 'shipments' }
      },
      {
        label: '本期净核销',
        amount: data.allocations.reduce((sum, row) => sum + Number(row.allocated_amount), 0),
        route: 'DmsReports',
        query: { metric: 'allocations' }
      },
      {
        label: '当前未清',
        amount: data.balances.reduce((sum, row) => sum + Number(row.outstanding), 0),
        route: 'DmsReceivables',
        query: { outstanding: '1' }
      }
    ]
  })
  const tasks = computed(() => {
    const { review, ship, overdue, receivables } = report.value!.queue
    const channel = store.value < 0 ? {} : { store_id: String(store.value) }
    return [
      {
        label: '超期未发货',
        icon: 'ri:alarm-warning-line',
        count: overdue,
        route: 'DmsShipments',
        query: { ...channel, overdue: '1' }
      },
      {
        label: '订单待审核',
        icon: 'ri:time-line',
        count: review,
        route: 'DmsOrders',
        query: { ...channel, queue: 'review' }
      },
      {
        label: '待出库 / 发货',
        icon: 'ri:truck-line',
        count: ship,
        route: 'DmsShipments',
        query: channel
      },
      {
        label: '未清应收单',
        icon: 'ri:wallet-3-line',
        count: receivables,
        route: 'DmsReceivables',
        query: { ...channel, outstanding: '1' }
      }
    ]
  })
  const shortcuts = [
    { label: '经销商管理', icon: 'ri:team-line', route: 'DmsDealers' },
    { label: '报价管理', icon: 'ri:file-list-3-line', route: 'DmsQuotes' },
    { label: '门店补货', icon: 'ri:truck-line', route: 'DmsReplenishments' },
    { label: '提成明细', icon: 'ri:bar-chart-box-line', route: 'DmsCommissions' }
  ].filter((item) => router.hasRoute(item.route))
  const go = (name: string, query: Record<string, string | undefined> = {}) =>
    router.push({ name, query })

  function openTrendOrders(day: string) {
    let to = day
    if (monthlyTrend.value) {
      const month = Number(day.slice(5, 7))
      const lastDay = new Date(Number(day.slice(0, 4)), month, 0).getDate()
      to = `${day.slice(0, 7)}-${lastDay}`
    }
    go('DmsOrders', {
      ...appliedQuery.value,
      queue: 'confirmed',
      from: day < appliedQuery.value.from ? appliedQuery.value.from : day,
      to: to > appliedQuery.value.to ? appliedQuery.value.to : to
    })
  }

  watch(
    [period, dates, store],
    async (_, __, onCleanup) => {
      const [from, to] =
        period.value === 'custom'
          ? dates.value
          : [
              period.value === 'today'
                ? yearMonthDay
                : period.value === 'all'
                  ? '1000-01-01'
                  : period.value === 'year'
                    ? yearMonthDay.slice(0, 4) + '-01-01'
                    : yearMonthDay.slice(0, 7) + '-01',
              yearMonthDay
            ]
      const query = { from, to, ...(store.value < 0 ? {} : { store_id: String(store.value) }) }
      const groupByMonth = (Date.parse(to) - Date.parse(from)) / 86400000 > 62
      let active = true
      onCleanup(() => {
        active = false
      })
      loading.value = true
      try {
        const [summary, recent] = await Promise.all([
          request.get<WorkbenchReport>({
            url: '/api/dealer-orders/report',
            params: { ...query, workbench: '1', trend_period: groupByMonth ? 'month' : 'day' }
          }),
          router.hasRoute('DmsOrders')
            ? request.get<{ records: OrderRow[] }>({
                url: '/api/dealer-orders',
                params: { ...query, limit: 6 }
              })
            : Promise.resolve({ records: [] })
        ])
        if (active) {
          report.value = summary
          orders.value = recent.records
          appliedQuery.value = query
          monthlyTrend.value = groupByMonth
        }
      } finally {
        if (active) loading.value = false
      }
    },
    { immediate: true }
  )

  onMounted(async () => {
    channels.value = (
      await request.get<{ items: typeof channels.value }>({
        url: '/api/dealer-orders/report',
        params: { options: 'channel' }
      })
    ).items
  })
</script>

<style scoped lang="scss">
  .dms-workbench {
    display: grid;
    gap: 16px;
  }
  .workbench-heading,
  .workbench-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
  }
  .workbench-heading {
    justify-content: space-between;
  }
  h1 {
    font-size: 24px;
    font-weight: 650;
  }
  h2 {
    font-size: 16px;
    font-weight: 650;
  }
  .workbench-panel {
    min-width: 0;
    padding: 18px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 8px;
    background: var(--el-bg-color);
  }
  .workbench-grid {
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(280px, 2fr);
    gap: 16px;
  }
  .workbench-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    margin-top: 16px;
    border-top: 1px solid var(--el-border-color-lighter);
  }
  .workbench-metric {
    display: grid;
    gap: 6px;
    padding: 14px;
    text-align: left;
    border: 0;
    border-right: 1px solid var(--el-border-color-lighter);
    background: none;
  }
  .workbench-metric:last-child {
    border-right: 0;
  }
  .workbench-metric span,
  .workbench-date {
    color: var(--el-text-color-secondary);
    font-size: 13px;
  }
  .workbench-metric strong {
    font-size: 20px;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
  }
  .workbench-metric:first-child strong {
    color: var(--el-color-primary);
  }
  .workbench-queues {
    display: grid;
    margin-top: 10px;
  }
  .workbench-queues button {
    display: grid;
    grid-template-columns: 20px 1fr auto 16px;
    align-items: center;
    gap: 10px;
    padding: 12px 0;
    border: 0;
    border-bottom: 1px solid var(--el-border-color-lighter);
    background: none;
    text-align: left;
  }
  .workbench-queues button:last-child {
    border-bottom: 0;
  }
  .workbench-metric:not(:disabled),
  .workbench-queues button:not(:disabled),
  .trend-day:not(:disabled) {
    cursor: pointer;
  }
  .workbench-metric:hover:not(:disabled),
  .workbench-queues button:hover:not(:disabled),
  .trend-day:hover:not(:disabled) {
    color: var(--el-color-primary);
  }
  .workbench-shortcuts {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 12px 0 18px;
  }
  .workbench-shortcuts :deep(.el-button) {
    margin: 0;
  }
  .workbench-trend {
    display: flex;
    gap: 8px;
    margin-top: 12px;
    overflow-x: auto;
  }
  .trend-day {
    display: grid;
    flex: 1 0 42px;
    gap: 6px;
    min-width: 42px;
    max-width: 92px;
    border: 0;
    background: none;
    font-size: 12px;
  }
  .trend-track {
    display: flex;
    height: 128px;
    justify-content: center;
    align-items: flex-end;
    border-bottom: 1px solid var(--el-border-color);
  }
  .trend-track i {
    width: min(60%, 26px);
    background: var(--el-color-primary);
    border-radius: 3px 3px 0 0;
  }
  @media (max-width: 1120px) {
    .workbench-grid {
      grid-template-columns: minmax(0, 1fr);
    }
  }
  @media (max-width: 680px) {
    .workbench-metrics {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
</style>
