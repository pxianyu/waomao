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
    next_date: '',
    minutes: 0,
    cost: '0',
  }
}
async function save() {
  if (!current.value || !plan.value || busy.value)
    return
  busy.value = true
  error.value = ''
  try {
    await staffRequest(endpoint, { method: 'POST', data: { ...plan.value, customer_id: current.value.id, version: current.value.version } })
    current.value = undefined
    uni.showToast({ title: '跟进已保存', icon: 'success' })
    emit('saved')
    await load(1)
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
      <label class="dealer-field">分级
        <select v-model="plan.tier" class="dealer-input" @change="plan.interval = report.tiers[plan.tier]">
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
      <label v-for="(label, key) in fields" :key="key" class="dealer-field">{{ label }}
        <input v-model="plan[key]" :aria-label="label" :maxlength="300" class="dealer-input">
      </label>
      <label class="dealer-field">下次维护日期
        <component :is="browserInput" :value="plan.next_date" type="date" aria-label="下次维护日期" class="dealer-input" @input="plan.next_date = ($event.target as HTMLInputElement).value" />
      </label>
      <label v-for="(label, key) in numbers" :key="key" class="dealer-field">{{ label }}
        <input v-model="plan[key]" inputmode="decimal" :aria-label="label" class="dealer-input">
      </label>
      <div class="care-actions">
        <button class="dealer-button" :disabled="busy" @click="current = undefined; error = ''">
          取消
        </button>
        <button class="dealer-button dealer-button--primary" :disabled="busy" @click="save">
          保存跟进并安排提醒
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
