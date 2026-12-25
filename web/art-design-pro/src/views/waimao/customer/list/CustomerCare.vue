<template>
  <ElDrawer :model-value="true" title="客户经营" size="min(1200px, 100%)" @close="emit('close')">
    <div class="filters">
      <ElInput
        v-model="filter.keyword"
        clearable
        placeholder="客户名称或编号"
        @keyup.enter="load(1)"
        @clear="load(1)"
      />
      <ElSelect v-model="filter.owner_id" placeholder="全部负责人" clearable @change="load(1)">
        <ElOption v-for="(label, id) in owners" :key="id" :label="label" :value="String(id)" />
      </ElSelect>
      <ElSelect v-model="filter.days" @change="load(1)">
        <ElOption
          v-for="day in [30, 90, 180, 365]"
          :key="day"
          :value="day"
          :label="'近 ' + day + ' 天'"
        />
      </ElSelect>
      <ElButton type="primary" @click="load(1)">查询</ElButton>
    </div>
    <ElAlert v-if="failed" type="error" title="读取失败，请重新查询" :closable="false" />
    <section v-if="data" v-loading="loading">
      <div class="metrics">
        <div v-for="metric in metrics" :key="metric.label">
          <span>{{ metric.label }}</span
          ><strong>{{ metric.value }}</strong
          ><small>{{ metric.note }}</small>
        </div>
      </div>
      <p class="muted"
        >{{ data.since }} 至 {{ data.today }} ·
        按负责人及搜索范围汇总。到期数按原计划日期统计，调整、取消和延期不计完成。历史记录无明确完成标记时不计完成。采购按获授权的厂家账套发货额统计，排除补发，未扣售后。分母为零时显示
        —。</p
      >
      <ElSegmented v-model="filter.focus" :options="focuses" @change="load(1)" />
      <ElTable :data="data.items" class="records" empty-text="当前范围没有客户" max-height="540">
        <ElTableColumn label="客户 / 负责人" min-width="160">
          <template #default="{ row }"
            ><strong>{{ row.name }}</strong
            ><div class="muted"
              >{{ row.owner || '未分配' }} · {{ row.plan?.tier || '待分级' }}</div
            ></template
          >
        </ElTableColumn>
        <ElTableColumn label="待办与风险" min-width="195">
          <template #default="{ row }">
            <div v-for="reason in row.signals" :key="reason" class="risk">{{ reason }}</div>
            {{ row.tasks.join(' · ') || '按计划维护' }}
          </template>
        </ElTableColumn>
        <ElTableColumn label="下次维护 / 最近跟进" min-width="165">
          <template #default="{ row }"
            >{{ row.plan?.next_date || '待安排' }} {{ row.plan?.next_action }}
            <div class="muted">{{ row.last_follow || '暂无跟进' }}</div></template
          >
        </ElTableColumn>
        <ElTableColumn v-if="data.metrics.repeat" label="采购额 / 预计复购" min-width="150">
          <template #default="{ row }"
            >¥{{ Number(row.amount).toFixed(2) }} · {{ pct(row.growth) }}
            <div class="muted">{{ row.forecast || '暂无发货' }}</div></template
          >
        </ElTableColumn>
        <ElTableColumn label="采购份额 / 预估 LTV" min-width="150">
          <template #default="{ row }"
            >{{ pct(row.plan?.share) }} · {{ row.ltv == null ? '未记录' : '¥' + row.ltv }}
            <div class="muted">{{ row.plan?.source }}</div></template
          >
        </ElTableColumn>
        <ElTableColumn label="维护投入" width="108"
          ><template #default="{ row }"
            >¥{{ row.cost }}<div class="muted">{{ row.minutes }} 分钟</div></template
          ></ElTableColumn
        >
        <ElTableColumn fixed="right" width="90" label="操作"
          ><template #default="{ row }"
            ><ElButton link type="primary" @click="open(row)">{{
              editable ? '维护客户' : '查看档案'
            }}</ElButton></template
          ></ElTableColumn
        >
      </ElTable>
      <ElPagination
        layout="total, prev, pager, next"
        :total="data.total"
        :page-size="20"
        :current-page="filter.page"
        @current-change="load"
      />
      <p class="muted"
        >每周检查待办及异常，每月分析采购，季度评估价值，半年复盘合作与竞品。预估 LTV
        为已登记累计贡献利润减去历次维护费用。风险信号需人工核实。</p
      >
    </section>
    <ElSkeleton v-else-if="loading" :rows="6" animated />
    <ElDrawer
      v-if="active && data && plan"
      :model-value="true"
      append-to-body
      size="min(690px, 100%)"
      :title="active.name + ' · 客户维护'"
      @close="active = undefined"
    >
      <ElAlert
        v-if="active.plan"
        :closable="false"
        type="info"
        :title="'上次结果 · ' + active.plan.result"
        :description="active.plan.next_date + ' ' + active.plan.next_action"
      />
      <ElForm label-position="top" :disabled="!editable || saving" class="care-form">
        <ElCheckbox v-if="editable" v-model="plan.quick">快速跟进，只必填结果与下次安排</ElCheckbox
        ><h3>客户档案</h3>
        <ElFormItem label="客户分级"
          ><ElSelect v-model="plan.tier" @change="setTier"
            ><ElOption v-for="(_, tier) in data.tiers" :key="tier" :value="tier" /></ElSelect
        ></ElFormItem>
        <ElFormItem label="维护间隔（天，0 为按需）"
          ><ElInputNumber v-model="plan.interval" @change="syncDate" :min="0" :max="730"
        /></ElFormItem>
        <ElFormItem label="采购周期（天）"
          ><ElInputNumber v-model="plan.cycle" :min="1" :max="730"
        /></ElFormItem>
        <ElFormItem label="提前联系（天）"
          ><ElInputNumber v-model="plan.lead" :min="0" :max="Math.min(365, plan.cycle - 1)"
        /></ElFormItem>
        <ElFormItem v-for="(label, key) in profile" v-show="!plan.quick" :key="key" :label="label"
          ><ElInput v-model="plan[key]" :maxlength="300"
        /></ElFormItem>
        <h3>本次跟进</h3>
        <ElFormItem label="维护节点" required
          ><ElSelect v-model="plan.purpose"
            ><ElOption v-for="purpose in data.purposes" :key="purpose" :value="purpose" /></ElSelect
        ></ElFormItem>
        <ElFormItem label="跟进方式" required
          ><ElSelect v-model="plan.method"
            ><ElOption
              v-for="method in methods"
              :key="method.value"
              :label="method.label"
              :value="String(method.value)" /></ElSelect
        ></ElFormItem>
        <ElFormItem
          v-for="(label, key) in fields"
          v-show="!plan.quick || !['situation', 'need', 'solution'].includes(key)"
          :key="key"
          :label="label"
          :required="
            key === 'result' ||
            (key === 'next_action'
              ? !optionalDate || !!plan.next_date
              : !plan.quick && !['risk', 'opportunity'].includes(key))
          "
          ><ElInput
            v-model="plan[key]"
            type="textarea"
            :aria-label="label"
            maxlength="300"
            @input="key === 'risk' && (plan.risk_state = '待核实')"
        /></ElFormItem>
        <ElFormItem v-if="plan.risk" label="风险处理状态"
          ><ElSelect v-model="plan.risk_state"
            ><ElOption
              v-for="option in ['待核实', '处理中', '已恢复', '已关闭']"
              :key="option"
              :value="option" /></ElSelect
        ></ElFormItem>
        <ElFormItem v-if="active.plan?.next_date" label="上次提醒"
          ><ElSelect v-model="plan.previous_action"
            ><ElOption
              v-for="option in ['调整', '完成', '延期', '取消']"
              :key="option"
              :value="option" /></ElSelect
        ></ElFormItem>
        <ElFormItem label="下次维护日期" :required="!optionalDate"
          ><ElDatePicker
            v-model="plan.next_date"
            value-format="YYYY-MM-DD"
            :disabled-date="disablePast"
        /></ElFormItem>
        <ElFormItem label="本次耗时（分钟）"
          ><ElInputNumber v-model="plan.minutes" :min="0" :max="1440"
        /></ElFormItem>
        <ElFormItem label="本次维护带来的贡献利润（元，勿重复登记）"
          ><ElInput v-model="plan.attributed_profit" inputmode="decimal"
        /></ElFormItem>
        <ElFormItem label="归因依据（订单或凭证编号）" :required="!!plan.attributed_profit"
          ><ElInput v-model="plan.attribution_source" maxlength="300"
        /></ElFormItem>
        <ElFormItem label="本次费用（元）"
          ><ElInput v-model="plan.cost" inputmode="decimal"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton v-if="editable" :disabled="saving" @click="draft('store')">存草稿</ElButton>
        <ElButton :disabled="saving" @click="active = undefined">关闭</ElButton>
        <ElButton v-if="editable" type="primary" :loading="saving" @click="save">{{
          plan.next_date ? '保存跟进并安排提醒' : '保存跟进'
        }}</ElButton>
      </template>
    </ElDrawer>
  </ElDrawer>
</template>
<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue'
  import { ElMessage } from 'element-plus'
  import type { CustomerOption } from '@/api/waimao/customer'
  import {
    fetchCare,
    recordCare,
    type CareCustomer,
    type CarePlan,
    type CareReport
  } from '@/api/waimao/customer-care'

  const props = defineProps<{
    methods: CustomerOption[]
    editable: boolean
    initialFocus?: string
  }>()
  const emit = defineEmits<{ close: []; saved: [] }>()
  const data = ref<CareReport>()
  const owners = ref<Record<string, string>>({})
  const active = ref<CareCustomer>()
  const plan = ref<CarePlan>()
  const loading = ref(false)
  const failed = ref(false)
  const saving = ref(false)
  const filter = reactive({
    days: 30,
    page: 1,
    keyword: '',
    focus: props.initialFocus || 'all',
    owner_id: ''
  })
  const focuses = [
    { value: 'all', label: '全部客户' },
    { value: 'due', label: '待维护' },
    { value: 'risk', label: '风险待核实' },
    { value: 'new', label: '未建档' }
  ]
  const profile = {
    preferences: '产品偏好',
    sensitivity: '价格敏感度',
    decision_maker: '决策人',
    buyer: '采购人',
    competitors: '竞品供应情况',
    share: '采购份额（%）',
    profit: '累计贡献利润（元，未扣维护费）',
    source: '份额及利润来源'
  }
  const fields = {
    situation: '经营现状',
    need: '需求或问题',
    solution: '提供的方案',
    result: '跟进结果',
    risk: '风险及原因',
    opportunity: '潜在商机',
    next_action: '下次事项'
  }
  const pct = (value?: number | string | null) =>
    value == null || value === '' ? '—' : value + '%'
  const rate = ([n, d]: number[]) => (d ? ((100 * n) / d).toFixed(1) + '%' : '—')
  const metrics = computed(() => {
    const m = data.value!.metrics
    const result = [
      { label: '待维护', value: String(m.due), note: '风险待核实 ' + m.risk + ' 家' },
      {
        label: '维护覆盖率',
        value: rate(m.coverage),
        note: '本期有维护记录 ' + m.coverage.join('/')
      },
      {
        label: '到期完成率',
        value: rate(m.completion),
        note: '明确完成 / 本期到期 ' + m.completion.join('/')
      },
      {
        label: '按时完成率',
        value: rate(m.timely),
        note: '按时完成 / 本期到期 ' + m.timely.join('/')
      },
      { label: '维护费用', value: '¥' + m.cost, note: '投入 ' + m.minutes + ' 分钟' }
    ]
    result.push(
      {
        label: '风险处理率',
        value: rate(m.handling),
        note: '本期最新登记风险中已跟进 ' + m.handling.join('/')
      },
      {
        label: '人工确认恢复率',
        value: rate(m.recovery),
        note: '本期最新登记风险中已恢复 ' + m.recovery.join('/')
      }
    )
    if (m.churn)
      result.push({
        label: '客户流失率',
        value: rate(m.churn),
        note: '期初活跃中期末连续两周期未发货 ' + m.churn.join('/')
      })
    result.push({
      label: '维护投入产出比',
      value: m.maintenance_return ? Number(m.maintenance_return.ratio).toFixed(2) + ' 倍' : '—',
      note: m.maintenance_return
        ? '本期有依据的贡献利润 ¥' + m.maintenance_return.profit + ' / 费用 ¥' + m.cost
        : '需登记归因利润及维护费用'
    })
    if (m.conversion)
      result.push({
        label: '询价转单率',
        value: rate(m.conversion),
        note: '本期询价已关联订单 ' + m.conversion.join('/')
      })
    if (m.retention && m.repeat && m.activation)
      result.push(
        {
          label: '客户留存率',
          value: rate(m.retention),
          note: '上期采购且本期继续 ' + m.retention.join('/')
        },
        { label: '客户复购率', value: rate(m.repeat), note: '本期至少两单 ' + m.repeat.join('/') },
        { label: '采购增长率', value: pct(m.growth), note: '与此前等长期间比较' },
        {
          label: '沉睡激活率',
          value: rate(m.activation),
          note: '期初已停购两周期 ' + m.activation.join('/')
        }
      )
    return result
  })
  let requestId = 0
  async function load(page: number) {
    const id = ++requestId
    loading.value = true
    filter.page = page
    failed.value = false
    try {
      const result = await fetchCare({ ...filter })
      if (id !== requestId) return
      data.value = result
      if (!filter.owner_id && !filter.keyword) owners.value = result.owners
    } catch {
      if (id === requestId) {
        failed.value = true
        data.value = undefined
      }
    } finally {
      if (id === requestId) loading.value = false
    }
  }
  function disablePast(date: Date) {
    return date <= new Date(data.value!.today + 'T00:00:00')
  }
  function suggested(days: number) {
    if (!days) return ''
    const date = new Date(data.value!.today)
    date.setUTCDate(date.getUTCDate() + days)
    return date.toISOString().slice(0, 10)
  }
  const optionalDate = computed(() => plan.value?.tier === '按需维护' && plan.value.interval === 0)
  function syncDate() {
    if (plan.value) plan.value.next_date = suggested(plan.value.interval)
  }
  function setTier(tier: string) {
    const days = data.value!.tiers[tier]
    plan.value!.interval = days
    plan.value!.next_date = days ? suggested(days) : ''
  }
  function draftKey() {
    return 'care:' + data.value!.draft_scope + ':' + active.value!.id + ':' + active.value!.version
  }
  function draft(action: 'store' | 'restore' | 'clear') {
    if (!active.value || !plan.value || !data.value || !props.editable) return
    const notifyDraft = (message: string) => ElMessage.info(message)
    try {
      const key = draftKey()
      if (action === 'clear') {
        sessionStorage.removeItem(key)
        return
      }
      if (action === 'store') {
        sessionStorage.setItem(
          key,
          JSON.stringify({ expires: Date.now() + 86400000, plan: plan.value })
        )
        notifyDraft('草稿已保存在当前标签页，有效期一天')
        return
      }
      const saved = JSON.parse(sessionStorage.getItem(key) || 'null')
      if (!saved) return
      if (saved.expires > Date.now() && saved.plan) {
        plan.value = saved.plan
        notifyDraft('已恢复未提交的草稿')
      } else sessionStorage.removeItem(key)
    } catch {
      if (action !== 'clear') notifyDraft('当前浏览器无法使用草稿')
    }
  }
  function open(row: CareCustomer) {
    active.value = row
    const old = row.plan
    plan.value = {
      tier: '普通客户',
      interval: 30,
      cycle: 30,
      lead: 5,
      preferences: '',
      sensitivity: '',
      decision_maker: '',
      buyer: '',
      competitors: '',
      share: '',
      profit: '',
      source: '',
      risk: '',
      opportunity: '',
      situation: '',
      method: String(props.methods[0]?.value ?? ''),
      ...old,
      purpose: row.tasks.find((t) => data.value!.purposes.includes(t)) || '日常维护',
      need: '',
      solution: '',
      result: '',
      next_action: '',
      cost: '0',
      minutes: 0,
      attributed_profit: '',
      attribution_source: '',
      quick: false,
      previous_action: '调整',
      risk_state: old?.risk_state ?? '待核实',
      next_date: suggested(old?.interval ?? 30)
    }
    draft('restore')
    if (!props.editable && old) plan.value = { ...old }
  }
  async function save() {
    if (!active.value || !plan.value || saving.value) return
    const p = plan.value
    if (
      active.value.plan?.next_date &&
      !p.next_date &&
      !['完成', '取消'].includes(p.previous_action || '')
    )
      return ElMessage.warning('不再安排日期时，请先完成或取消上次提醒')
    if (
      (!optionalDate.value && !p.next_date) ||
      !p.result.trim() ||
      (p.next_date && !p.next_action.trim()) ||
      (!p.quick && ![p.situation, p.need, p.solution].every((v) => v.trim()))
    )
      return ElMessage.warning('请填写本次跟进和下次安排')
    saving.value = true
    try {
      await recordCare({
        ...p,
        next_date: p.next_date || '',
        customer_id: active.value.id,
        version: active.value.version
      })
      draft('clear')
      active.value = undefined
      ElMessage.success(p.next_date ? '跟进已记录，下次提醒已安排' : '跟进已记录')
      emit('saved')
      await load(filter.page)
      if (filter.page > 1 && data.value && !data.value.items.length) await load(filter.page - 1)
    } finally {
      saving.value = false
    }
  }
  onMounted(() => load(1))
</script>
<style scoped>
  .filters,
  .metrics {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
  }
  .filters .el-input {
    width: 210px;
  }
  .filters .el-select {
    width: 165px;
  }
  .metrics > div {
    flex: 1;
    min-width: 140px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 10px;
    padding: 14px;
    background: var(--el-fill-color-extra-light);
  }
  .metrics strong {
    display: block;
    font-size: 23px;
    line-height: 1.8;
    font-variant-numeric: tabular-nums;
  }
  .muted,
  small {
    color: var(--el-text-color-secondary);
    font-size: 12px;
    line-height: 1.7;
    overflow-wrap: anywhere;
  }
  p,
  .records {
    margin: 14px 0;
  }
  .risk {
    color: var(--el-color-danger);
    overflow-wrap: anywhere;
  }
  .care-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(245px, 100%), 1fr));
    gap: 0 16px;
  }
  h3 {
    grid-column: 1/-1;
    margin: 18px 0;
  }
</style>
