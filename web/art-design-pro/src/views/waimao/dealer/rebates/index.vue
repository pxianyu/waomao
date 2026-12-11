<template>
  <ElCard v-loading="loading" class="m-4">
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-lg font-semibold">经销商返利</h1>
          <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
            按已完成订单的核销净额测算，经销商及经营账套分别计算。
          </p>
        </div>
        <ElButton v-if="hasAuth('create')" type="primary" @click="edit()">配置返利</ElButton>
      </div>
    </template>

    <div class="mb-4 flex flex-wrap gap-2">
      <ElInput
        v-model="keyword"
        class="!w-64"
        clearable
        aria-label="返利政策名称"
        placeholder="搜索返利政策名称"
        @keyup.enter="search"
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
      <ElTableColumn label="操作" width="125" fixed="right">
        <template #default="{ row }">
          <ElButton link type="primary" @click="measure(row)">测算</ElButton>
          <ElButton v-if="hasAuth('update')" link type="primary" @click="edit(row)">编辑</ElButton>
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

  <ElDialog v-model="measuring" title="返利测算" width="min(800px, 96vw)">
    <template v-if="active">
      <div class="mb-4">
        <strong>{{ active.name }}</strong>
        <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
          {{ active.start_date }} 至 {{ active.end_date }} · 满 ¥{{ active.minimum_amount }} 返
          {{ Number(active.rate) }}% · 测算结果仅供核对
        </p>
      </div>
      <ElTable
        v-loading="calculating"
        :data="results"
        max-height="55vh"
        empty-text="该期间暂无符合条件的已完成订单"
      >
        <ElTableColumn prop="customer" label="经销商" min-width="150" />
        <ElTableColumn prop="book" label="经营账套" min-width="135" />
        <ElTableColumn label="核销净额" width="140" align="right">
          <template #default="{ row }">¥{{ row.net_amount }}</template>
        </ElTableColumn>
        <ElTableColumn label="预计返利" width="130" align="right">
          <template #default="{ row }"
            ><strong>¥{{ row.rebate_amount }}</strong></template
          >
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
</template>

<script setup lang="ts">
  import { saveAs } from 'file-saver'
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'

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
    customer: string
    book: string
    net_amount: string
    rebate_amount: string
  }

  const { hasAuth } = useAuth()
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
  const loading = ref(false)
  const editing = ref(false)
  const saving = ref(false)
  const measuring = ref(false)
  const calculating = ref(false)
  const exporting = ref(false)
  const active = ref<RebatePolicy>()
  const results = ref<RebateResult[]>([])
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
      const result = await request.get<{ records: RebateResult[] }>({
        url: '/api/dealer-rebates/calculate',
        params: { id: row.id }
      })
      if (active.value?.id === row.id) results.value = result.records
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

  onMounted(load)
</script>
