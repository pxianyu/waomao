<script setup lang="ts">
import { staffRequest } from '@/api/staff'

const props = defineProps<{ methods: { value: string, label: string }[], editable: boolean }>()
const emit = defineEmits<{ saved: [] }>()
const fields = {
  situation: '经营现状',
  need: '需求或问题',
  solution: '提供的方案',
  result: '跟进结果',
  risk: '风险及原因（选填）',
  opportunity: '潜在商机（选填）',
  next_action: '下次事项',
}
const numbers = { cycle: '采购周期（天）', lead: '提前联系（天）', interval: '维护间隔（天，0 为按需）', minutes: '本次耗时（分钟）', cost: '本次费用（元）' }
interface Plan {
  attributed_profit?: string
  attribution_source?: string
  quick?: boolean
  previous_action?: string
  risk_state?: string
  tier: string
  method: string
  purpose: string
  next_date: string
  situation: string
  need: string
  solution: string
  result: string
  risk: string
  opportunity: string
  next_action: string
  cycle: number
  lead: number
  interval: number
  minutes: number
  cost: string
}
interface Row {
  id: number
  version: number
  name: string
  forecast: string | null
  plan: Plan | null
  signals: string[]
  tasks: string[]
}
interface Report {
  draft_scope: string
  today: string
  items: Row[]
  total: number
  tiers: Record<string, number>
  purposes: string[]
  metrics: { due: number, risk: number, minutes: number, cost: string }
}
const endpoint = '/api/customers/care'
const report = ref<Report>()
const page = ref(1)
const busy = ref(false)
const error = ref('')
const current = ref<Row>()
const plan = ref<Plan>()
const focus = ref('due')
const filters = { due: '待维护', risk: '风险待核实', all: '全部客户' }
const keyword = ref('')
const browserInput = 'input'

async function load(next: number) {
  busy.value = true
  error.value = ''
  try {
    report.value = await staffRequest<Report>(endpoint, { query: { page: next, focus: focus.value, keyword: keyword.value.trim() } })
    page.value = next
  }
  catch (failure) {
    report.value = undefined
    error.value = failure instanceof Error ? failure.message : '读取维护计划失败'
  }
  finally {
    busy.value = false
  }
}

function suggested(days: number) {
  if (!days || !report.value || !Number.isInteger(+days) || +days > 730 || +days < 1)
    return ''
  const date = new Date(report.value.today)
  date.setUTCDate(date.getUTCDate() + Number(days))
  return date.toISOString().slice(0, 10)
}
function draftKey() {
  return `care:${report.value!.draft_scope}:${current.value!.id}:${current.value!.version}`
}
function draft(action: 'store' | 'restore' | 'clear') {
  if (!current.value || !plan.value || !report.value || !props.editable)
    return
  const notifyDraft = (message: string) => uni.showToast({ title: message, icon: 'none' })
  try {
    const key = draftKey()
    if (action === 'clear') {
      sessionStorage.removeItem(key)
      return
    }
    if (action === 'store') {
      sessionStorage.setItem(key, JSON.stringify({ expires: Date.now() + 86400000, plan: plan.value }))
      notifyDraft('草稿已保存在当前标签页，有效期一天')
      return
    }
    const saved = JSON.parse(sessionStorage.getItem(key) || 'null')
    if (!saved)
      return
    if (saved.expires > Date.now() && saved.plan) {
      plan.value = saved.plan
      notifyDraft('已恢复未提交的草稿')
    }
    else {
      sessionStorage.removeItem(key)
    }
  }
  catch {
    if (action !== 'clear')
      notifyDraft('当前浏览器无法使用草稿')
  }
}
function open(row: Row) {
  current.value = row
  error.value = ''
  plan.value = {
    tier: '普通客户',
    cycle: 30,
    lead: 5,
    interval: 30,
    method: props.methods[0]?.value ?? '',
    situation: '',
    risk: '',
    opportunity: '',
    ...row.plan,
    purpose: row.tasks.find(task => report.value?.purposes.includes(task)) ?? '日常维护',
    need: '',
    solution: '',
    result: '',
    next_action: '',
    attributed_profit: '',
    attribution_source: '',
    quick: false,
    previous_action: '调整',
    risk_state: row.plan?.risk_state ?? '待核实',
    next_date: suggested(row.plan?.interval ?? 30),
    minutes: 0,
    cost: '0',
  }
  draft('restore')
}
async function save() {
  if (!current.value || !plan.value || busy.value)
    return
  if (current.value.plan?.next_date && !plan.value.next_date && !['完成', '取消'].includes(plan.value.previous_action || '')) {
    error.value = '不再安排日期时，请先完成或取消上次提醒'
    return
  }
  busy.value = true
  error.value = ''
  try {
    await staffRequest(endpoint, { method: 'POST', data: { ...plan.value, customer_id: current.value.id, version: current.value.version } })
    draft('clear')
    current.value = undefined
    uni.showToast({ title: '跟进已保存', icon: 'success' })
    emit('saved')
    await load(page.value)
    if (page.value > 1 && report.value && !report.value.items.length)
      await load(page.value - 1)
  }
  catch (failure) {
    error.value = failure instanceof Error ? failure.message : '保存失败，请重试'
  }
  finally {
    busy.value = false
  }
}
onMounted(() => load(1))
</script>

<template>
  <section class="dealer-block care">
    <template v-if="current && plan && report">
      <h2 class="dealer-heading">
        {{ current.name }}
      </h2>
      <p v-if="current.plan" class="dealer-micro">
        上次结果 {{ current.plan.result }} · 下次事项 {{ current.plan.next_action }}
      </p>
      <button class="dealer-button" @click="plan.quick = !plan.quick">
        {{ plan.quick ? '切换详细跟进' : '切换快速跟进' }}
      </button><label class="dealer-field">分级
        <select v-model="plan.tier" class="dealer-input" @change="plan.interval = report.tiers[plan.tier]; plan.next_date = suggested(plan.interval)">
          <option v-for="(_, tier) in report.tiers" :key="tier" :value="tier">{{ tier }}</option>
        </select>
      </label>
      <label class="dealer-field">维护节点
        <select v-model="plan.purpose" class="dealer-input">
          <option v-for="purpose in report.purposes" :key="purpose" :value="purpose">{{ purpose }}</option>
        </select>
      </label>
      <label class="dealer-field">跟进方式
        <select v-model="plan.method" class="dealer-input">
          <option v-for="method in methods" :key="method.value" :value="method.value">{{ method.label }}</option>
        </select>
      </label>
      <label v-for="(label, key) in fields" v-show="!plan.quick || !['situation', 'need', 'solution'].includes(key)" :key="key" class="dealer-field">{{ label }}
        <input v-model="plan[key]" :aria-label="label" :maxlength="300" class="dealer-input" @input="key === 'risk' && (plan.risk_state = '待核实')">
      </label>
      <label v-if="plan.risk" class="dealer-field">风险处理状态<select v-model="plan.risk_state" aria-label="风险处理状态" class="dealer-input"><option v-for="option in ['待核实', '处理中', '已恢复', '已关闭']" :key="option" :value="option">{{ option }}</option></select></label>
      <label v-if="current.plan?.next_date" class="dealer-field">上次提醒<select v-model="plan.previous_action" class="dealer-input"><option v-for="option in ['调整', '完成', '延期', '取消']" :key="option" :value="option">{{ option }}</option></select></label>
      <label class="dealer-field">下次维护日期
        <component :is="browserInput" :value="plan.next_date" type="date" :min="suggested(1)" aria-label="下次维护日期" class="dealer-input" @input="plan.next_date = ($event.target as HTMLInputElement).value" />
      </label>
      <label v-if="!plan.quick" class="dealer-field">本次维护贡献利润（元，勿重复登记）<input v-model="plan.attributed_profit" class="dealer-input" inputmode="decimal"></label>
      <label v-if="!plan.quick || plan.attributed_profit" class="dealer-field">归因依据（订单或凭证编号）<input v-model="plan.attribution_source" :maxlength="300" class="dealer-input"></label>
      <label v-for="(label, key) in numbers" :key="key" class="dealer-field">{{ label }}
        <input v-model="plan[key]" :inputmode="key === 'cost' ? 'decimal' : 'numeric'" :aria-label="label" class="dealer-input" @change="key === 'interval' && (plan.next_date = suggested(plan.interval))">
      </label>
      <div class="care-actions">
        <button class="dealer-button" :disabled="busy" @click="draft('store')">
          存草稿
        </button>
        <button class="dealer-button" :disabled="busy" @click="current = undefined; error = ''">
          取消
        </button>
        <button class="dealer-button dealer-button--primary" :disabled="busy" @click="save">
          {{ plan.next_date ? '保存跟进并安排提醒' : '保存跟进' }}
        </button>
      </div>
    </template>
    <template v-else>
      <div class="care-actions">
        <input v-model="keyword" placeholder="客户名称或编号" class="dealer-input" @confirm="load(1)">
        <button class="dealer-button" :disabled="busy" @click="load(1)">
          查询
        </button>
      </div>
      <div class="care-actions">
        <button v-for="(label, key) in filters" :key="key" class="dealer-button" :class="{ 'dealer-button--primary': focus === key }" :disabled="busy" @click="focus = key; load(1)">
          {{ label }}
        </button>
      </div>
      <template v-if="report">
        <p class="dealer-micro">
          待维护 {{ report.metrics.due }} 家 · 风险 {{ report.metrics.risk }} 家 · 近 30 天 {{ report.metrics.minutes }} 分钟 / ¥{{ report.metrics.cost }}
        </p>
        <article v-for="row in report.items" :key="row.id" class="dealer-paper dealer-block">
          <strong>{{ row.name }}</strong> · {{ row.plan?.tier || '待分级' }}
          <p v-if="row.signals.length" class="dealer-error">
            {{ row.signals.join(' · ') }}
          </p>
          <p>{{ row.tasks.join(' · ') || '按计划维护' }}</p>
          <p v-if="row.forecast" class="dealer-micro">
            预计复购 {{ row.forecast }}
          </p>
          <p v-if="row.plan">
            {{ row.plan.next_date }} {{ row.plan.next_action }}
          </p>
          <button v-if="editable" class="dealer-button dealer-block" :disabled="busy" @click="open(row)">
            维护客户
          </button>
        </article>
        <p v-if="!report.total" class="dealer-empty">
          当前范围暂无客户
        </p>
        <div v-if="report.total > 20" class="care-actions">
          <button class="dealer-button" :disabled="busy || page === 1" @click="load(page - 1)">
            上一页
          </button>
          <button class="dealer-button" :disabled="busy || page * 20 >= report.total" @click="load(page + 1)">
            下一页
          </button>
        </div>
      </template>
    </template>
    <p v-if="busy" role="status">
      处理中…
    </p>
    <p v-if="error" role="alert" class="dealer-error">
      {{ error }}
    </p>
  </section>
</template>

<style scoped>
.care {
  overflow-wrap: anywhere;
}
.care-actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin: 14px 0;
}
.care-actions .dealer-input {
  flex: 1;
  min-width: 140px;
}
</style>
