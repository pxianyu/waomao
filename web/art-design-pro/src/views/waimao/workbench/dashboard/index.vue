<template>
  <section v-if="isMerchantIdentity()" class="waimao-workbench">
    <div class="toolbar">
      <div>
        <h1>数据看板</h1>
        <p>{{ rangeText }}</p>
      </div>
      <div class="toolbar-actions">
        <ElSegmented v-model="selectedScope" :options="scopeOptions" aria-label="人员范围" />
        <ElSegmented
          v-model="selectedPeriod"
          :options="periodOptions"
          aria-label="日期快捷范围"
          @change="applyPeriodRange"
        />
        <ElDatePicker
          v-model="metricRange"
          type="daterange"
          value-format="YYYY-MM-DD"
          range-separator="~"
          start-placeholder="开始日期"
          end-placeholder="结束日期"
          :clearable="false"
        />
        <ElButton type="primary" :icon="Search" @click="loadDashboard">查询</ElButton>
      </div>
    </div>

    <div v-loading="dashboardLoading" class="metrics-grid">
      <button
        v-for="item in metricCards"
        :key="item.label"
        type="button"
        class="metric-card"
        @click="openMetricPage(item.route)"
      >
        <span>{{ item.label }}</span>
        <strong>{{ item.value }}</strong>
      </button>
    </div>

    <div v-loading="scheduleLoading" class="panel schedule-panel">
      <div class="calendar-head">
        <div class="calendar-actions">
          <ElButton :icon="ArrowLeft" circle title="上个月" @click="changeMonth(-1)" />
          <ElButton @click="goToday">今天</ElButton>
          <ElButton :icon="ArrowRight" circle title="下个月" @click="changeMonth(1)" />
        </div>
        <h2>{{ calendarTitle }}</h2>
        <p>到期日期：{{ dashboard?.expireDate || '-' }}</p>
      </div>
      <div class="calendar-grid">
        <div v-for="weekday in weekdays" :key="weekday" class="calendar-weekday">
          {{ weekday }}
        </div>
        <div
          v-for="cell in calendarCells"
          :key="cell.date"
          class="calendar-cell"
          :class="{ muted: !cell.currentMonth, today: cell.today }"
          role="button"
          tabindex="0"
          aria-label="添加日程"
          @click="openScheduleForDate(cell.date)"
          @keydown.enter="openScheduleForDate(cell.date)"
        >
          <span class="calendar-day">{{ cell.day }}</span>
          <button
            v-for="schedule in schedulesByDate[cell.date] || []"
            :key="schedule.id"
            type="button"
            class="schedule-event"
            aria-label="查看日程"
            :title="schedule.content || schedule.title"
            @click.stop="openSchedule(schedule)"
          >
            {{ schedule.title }}
          </button>
        </div>
      </div>
    </div>

    <ElDialog
      v-model="scheduleDialogVisible"
      :title="scheduleForm.id ? '查看日程' : '添加日程'"
      width="520px"
    >
      <ElForm label-width="72px" :model="scheduleForm">
        <ElFormItem label="日程标题">
          <ElInput v-model="scheduleForm.title" maxlength="180" />
        </ElFormItem>
        <ElFormItem label="日程内容">
          <ElInput v-model="scheduleForm.content" type="textarea" :rows="5" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <div class="dialog-actions">
          <ElButton
            v-if="scheduleForm.id"
            type="danger"
            :icon="Delete"
            @click="deleteSchedule(scheduleForm.id)"
            >删除</ElButton
          >
          <ElButton type="primary" :loading="savingSchedule" @click="saveSchedule">
            {{ scheduleForm.id ? '保存' : '点击保存' }}
          </ElButton>
        </div>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { ArrowLeft, ArrowRight, Delete, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useUserStore } from '@/store/modules/user'
  import { useRouter } from 'vue-router'
  import type { WorkbenchDashboard, WorkbenchSchedule } from '@/api/waimao/workbench'
  import {
    fetchDeleteWorkbenchSchedule,
    fetchSaveWorkbenchSchedule,
    fetchWorkbenchDashboard,
    fetchWorkbenchSchedules
  } from '@/api/waimao/workbench'

  defineOptions({ name: 'WaimaoWorkbenchDashboard' })

  type DashboardPeriod = 'today' | 'month' | 'year'
  type DashboardScope = 'self' | 'self_sub'

  const router = useRouter()
  const userStore = useUserStore()
  const isMerchantIdentity = () =>
    userStore.identityType === 'tenant_user' ||
    userStore.identityType === 'merchant_user' ||
    userStore.identityType === 'merchant_impersonation'

  const periodOptions = [
    { label: '今天', value: 'today' },
    { label: '本月', value: 'month' },
    { label: '本年', value: 'year' }
  ]

  const scopeOptions = [
    { label: '本人', value: 'self' },
    { label: '本人及下属', value: 'self_sub' }
  ]

  const selectedPeriod = ref<DashboardPeriod>('month')
  const selectedScope = ref<DashboardScope>('self')
  const metricRange = ref<[string, string]>(rangeForPeriod('month'))
  const calendarDate = ref(new Date())
  const weekdays = ['一', '二', '三', '四', '五', '六', '日']
  const dashboard = ref<WorkbenchDashboard | null>(null)
  const schedules = ref<WorkbenchSchedule[]>([])
  const dashboardLoading = ref(false)
  const scheduleLoading = ref(false)
  const scheduleDialogVisible = ref(false)
  const savingSchedule = ref(false)
  const scheduleForm = reactive({
    id: 0,
    date: '',
    title: '',
    content: ''
  })

  const rangeText = computed(() => {
    const metrics = dashboard.value?.metrics
    if (!metrics) return '加载中'
    return `${metrics.range_start} 至 ${metrics.range_end}`
  })

  const metricCards = computed(() => {
    const metrics = dashboard.value?.metrics
    return [
      {
        label: '新增客户数',
        value: metrics?.new_customer_count ?? 0,
        route: '/waimao/customer/list'
      },
      {
        label: '新增报价数',
        value: metrics?.new_quotation_count ?? 0,
        route: '/waimao/quotation/orders'
      },
      {
        label: '新增订单数',
        value: metrics?.new_order_count ?? 0,
        route: '/waimao/order/sales'
      },
      {
        label: '新增出运单数',
        value: metrics?.new_shipping_count ?? 0,
        route: '/waimao/shipping/orders'
      },
      {
        label: '订单金额(兑RMB)',
        value: formatMetricAmount(metrics?.order_amount_rmb),
        route: '/waimao/order/sales'
      },
      {
        label: '收款金额(兑RMB)',
        value: formatMetricAmount(metrics?.receipt_amount_rmb),
        route: '/waimao/finance/sales-receipts'
      }
    ]
  })

  const schedulesByDate = computed<Record<string, WorkbenchSchedule[]>>(() => {
    const result: Record<string, WorkbenchSchedule[]> = {}
    for (const schedule of schedules.value) {
      const date = String(schedule.date || schedule.riqi || '').slice(0, 10)
      if (!date) continue
      if (!result[date]) result[date] = []
      result[date].push(schedule)
    }
    return result
  })

  const calendarTitle = computed(
    () => `${calendarDate.value.getFullYear()}年${pad(calendarDate.value.getMonth() + 1)}月`
  )

  const calendarCells = computed(() => {
    const year = calendarDate.value.getFullYear()
    const month = calendarDate.value.getMonth()
    const firstDay = new Date(year, month, 1)
    const mondayOffset = (firstDay.getDay() + 6) % 7
    const firstCell = new Date(year, month, 1 - mondayOffset)
    const today = formatDate(new Date())

    return Array.from({ length: 42 }, (_, index) => {
      const date = new Date(firstCell)
      date.setDate(firstCell.getDate() + index)
      const value = formatDate(date)
      return {
        date: value,
        day: date.getDate(),
        currentMonth: date.getMonth() === month,
        today: value === today
      }
    })
  })

  function pad(value: number) {
    return String(value).padStart(2, '0')
  }

  function formatDate(date: Date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
  }

  function rangeForPeriod(period: DashboardPeriod): [string, string] {
    const today = new Date()
    if (period === 'today') {
      const value = formatDate(today)
      return [value, value]
    }
    if (period === 'year') {
      return [`${today.getFullYear()}-01-01`, `${today.getFullYear()}-12-31`]
    }
    return [`${today.getFullYear()}-${pad(today.getMonth() + 1)}-01`, formatDate(today)]
  }

  function monthRange(date: Date): [string, string] {
    const start = new Date(date.getFullYear(), date.getMonth(), 1)
    const end = new Date(date.getFullYear(), date.getMonth() + 1, 0)
    return [formatDate(start), formatDate(end)]
  }

  const formatMetricAmount = (value?: number | string) => String(Number(value || 0))

  const applyPeriodRange = (value: string | number | boolean | undefined) => {
    metricRange.value = rangeForPeriod((value || 'month') as DashboardPeriod)
  }

  const dashboardParams = () => ({
    scope: selectedScope.value,
    period: 'custom' as const,
    range: metricRange.value.join(' ~ ')
  })

  const loadDashboard = async () => {
    if (!isMerchantIdentity()) return
    dashboardLoading.value = true
    try {
      const result = await fetchWorkbenchDashboard(dashboardParams())
      if (!isMerchantIdentity()) return
      dashboard.value = result
    } finally {
      dashboardLoading.value = false
    }
  }

  const loadSchedules = async () => {
    if (!isMerchantIdentity()) return
    scheduleLoading.value = true
    try {
      const range = monthRange(calendarDate.value)
      const result = await fetchWorkbenchSchedules({
        scope: 'self',
        period: 'custom',
        range: range.join(' ~ '),
        page: 1,
        limit: 200
      })
      if (!isMerchantIdentity()) return
      schedules.value = result.records
    } finally {
      scheduleLoading.value = false
    }
  }

  const reloadAll = () => {
    if (!isMerchantIdentity()) return
    loadDashboard()
    loadSchedules()
  }

  const openMetricPage = (route: string) => router.push(route)

  const openScheduleForDate = (date: string) => {
    openSchedule(undefined, date)
  }

  const openSchedule = (row?: WorkbenchSchedule, selectedDate = '') => {
    scheduleForm.id = row?.id ?? 0
    scheduleForm.date = row?.date || selectedDate || formatDate(new Date())
    scheduleForm.title = row?.title ?? ''
    scheduleForm.content = row?.content ?? ''
    scheduleDialogVisible.value = true
  }

  const changeMonth = (offset: number) => {
    calendarDate.value = new Date(
      calendarDate.value.getFullYear(),
      calendarDate.value.getMonth() + offset,
      1
    )
    loadSchedules()
  }

  const goToday = () => {
    calendarDate.value = new Date()
    loadSchedules()
  }

  const saveSchedule = async () => {
    savingSchedule.value = true
    try {
      await fetchSaveWorkbenchSchedule(scheduleForm)
      ElMessage.success('日程已保存')
      scheduleDialogVisible.value = false
      reloadAll()
    } finally {
      savingSchedule.value = false
    }
  }

  const deleteSchedule = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这条日程？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteWorkbenchSchedule(id)
    ElMessage.success('日程已删除')
    scheduleDialogVisible.value = false
    loadSchedules()
  }

  onMounted(reloadAll)
</script>

<style lang="scss" scoped>
  .waimao-workbench {
    padding: 18px;
  }

  .toolbar,
  .panel {
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
    background: var(--art-main-bg-color);
  }

  .toolbar {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    padding: 18px;
  }

  .toolbar h1,
  .panel h2 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .toolbar p,
  .panel p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    justify-content: flex-end;
  }

  .metrics-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 12px;
    margin: 14px 0;
  }

  .metric-card {
    width: 100%;
    min-height: 104px;
    padding: 16px;
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
    background: var(--art-main-bg-color);
    text-align: left;
    cursor: pointer;
    transition:
      border-color 0.2s ease,
      box-shadow 0.2s ease;
  }

  .metric-card:hover,
  .metric-card:focus-visible {
    border-color: var(--el-color-primary);
    box-shadow: 0 3px 12px rgb(0 0 0 / 8%);
    outline: none;
  }

  .metric-card span {
    display: block;
    font-size: 13px;
    color: var(--art-gray-500);
  }

  .metric-card strong {
    display: block;
    margin: 12px 0 4px;
    overflow-wrap: anywhere;
    font-size: 24px;
    font-weight: 700;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .panel {
    padding: 18px;
  }

  .calendar-head,
  .dialog-actions {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    width: 100%;
  }

  .calendar-actions {
    display: flex;
    gap: 8px;
  }

  .calendar-head h2,
  .calendar-head p {
    margin: 0;
  }

  .calendar-cell {
    min-width: 0;
    min-height: 108px;
    padding: 8px;
    border-right: 1px solid var(--art-border-color);
    border-bottom: 1px solid var(--art-border-color);
    background: var(--art-main-bg-color);
    cursor: pointer;
  }

  .calendar-cell:nth-child(7n) {
    border-right: 0;
  }

  .calendar-cell.muted {
    color: var(--art-gray-400);
    background: var(--art-bg-color);
  }

  .calendar-cell.today {
    background: var(--el-color-warning-light-9);
  }

  .calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    overflow: hidden;
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .calendar-weekday {
    padding: 8px;
    border-right: 1px solid var(--art-border-color);
    border-bottom: 1px solid var(--art-border-color);
    font-size: 13px;
    font-weight: 600;
    text-align: center;
  }

  .calendar-weekday:nth-child(7) {
    border-right: 0;
  }

  .calendar-day {
    display: block;
    margin-bottom: 6px;
    font-size: 13px;
  }

  .schedule-event {
    display: block;
    width: 100%;
    margin: 3px 0;
    padding: 3px 6px;
    overflow: hidden;
    border: 0;
    border-radius: 4px;
    background: var(--el-color-primary-light-8);
    color: var(--el-color-primary-dark-2);
    font-size: 12px;
    letter-spacing: 0;
    text-align: left;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
  }

  @media (max-width: 1200px) {
    .metrics-grid {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  @media (max-width: 768px) {
    .toolbar {
      align-items: flex-start;
      flex-direction: column;
    }

    .toolbar-actions {
      width: 100%;
      min-width: 0;
      justify-content: flex-start;
    }

    .toolbar-actions :deep(.el-date-editor--daterange) {
      width: 100%;
      max-width: 100%;
    }

    .calendar-head {
      align-items: flex-start;
      flex-direction: column;
    }

    .schedule-panel {
      overflow-x: auto;
    }

    .calendar-head,
    .calendar-grid {
      min-width: 720px;
    }

    .metrics-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
</style>
