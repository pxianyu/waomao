<template>
  <ElCard class="m-4">
    <template #header>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-lg font-semibold">订货优惠</h1>
          <p class="mt-1 text-sm text-[var(--el-text-color-secondary)]">
            每笔订货采用满足条件且门槛最高的一项活动。
          </p>
        </div>
        <ElButton v-if="hasAuth('create')" type="primary" @click="edit()">新增活动</ElButton>
      </div>
    </template>

    <ElForm class="mb-4 flex flex-wrap gap-2" inline @submit.prevent="search">
      <ElInput
        v-model="keyword"
        class="!w-64"
        clearable
        aria-label="活动名称"
        placeholder="搜索活动名称"
        @clear="search"
      />
      <ElButton native-type="submit" type="primary">查询</ElButton>
    </ElForm>
    <ElTable v-loading="loading" :data="rows" row-key="id" empty-text="暂无订货优惠">
      <ElTableColumn prop="name" label="名称" min-width="170" show-overflow-tooltip />
      <ElTableColumn label="类型" width="80">
        <template #default="{ row }">{{ row.gift_product_id ? '满赠' : '满减' }}</template>
      </ElTableColumn>
      <ElTableColumn label="门槛" min-width="100" align="right">
        <template #default="{ row }">¥{{ Number(row.minimum_amount) }}</template>
      </ElTableColumn>
      <ElTableColumn label="优惠" min-width="145" show-overflow-tooltip>
        <template #default="{ row }">
          {{
            row.gift_product_id
              ? '赠 ' + row.gift_name + ' × ' + row.gift_quantity
              : '减 ¥' + Number(row.discount_amount)
          }}
        </template>
      </ElTableColumn>
      <ElTableColumn label="范围" min-width="190">
        <template #default="{ row }">
          {{ channelName(row.store_id) }} /
          {{
            row.level_id === null
              ? '全部等级'
              : (levels.find((level) => level.id === row.level_id)?.name ?? '等级已移除')
          }}
        </template>
      </ElTableColumn>
      <ElTableColumn label="有效期" min-width="205">
        <template #default="{ row }">{{ row.start_date }} 至 {{ row.end_date }}</template>
      </ElTableColumn>
      <ElTableColumn label="状态" width="90">
        <template #default="{ row }">
          <ElTag :type="row.enabled ? 'success' : 'info'" effect="light">{{
            row.enabled ? '启用' : '停用'
          }}</ElTag>
        </template>
      </ElTableColumn>
      <ElTableColumn v-if="hasAuth('update')" label="操作" width="78" fixed="right">
        <template #default="{ row }"
          ><ElButton link type="primary" @click="edit(row)">编辑</ElButton></template
        >
      </ElTableColumn>
    </ElTable>
    <ElPagination
      v-if="total > 20"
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
    :title="form.id ? '编辑活动' : '新增活动'"
    width="min(560px, 96vw)"
    :close-on-click-modal="false"
    align-center
  >
    <ElForm class="promotion-form" label-position="top" :disabled="saving" @submit.prevent="save">
      <ElFormItem label="活动名称" required
        ><ElInput v-model.trim="form.name" maxlength="120"
      /></ElFormItem>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <ElFormItem label="订货门槛（元）" required
          ><ElInput v-model="form.minimum_amount" inputmode="decimal"
        /></ElFormItem>
        <ElFormItem label="优惠类型" required>
          <ElRadioGroup v-model="kind">
            <ElRadioButton value="discount">满减</ElRadioButton>
            <ElRadioButton value="gift">满赠</ElRadioButton>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem v-if="kind === 'discount'" label="减免金额（元）" required
          ><ElInput v-model="form.discount_amount" inputmode="decimal"
        /></ElFormItem>
        <template v-else>
          <ElFormItem label="赠品" required>
            <ElSelect
              v-model="form.gift_product_id"
              filterable
              remote
              :remote-method="findGifts"
              placeholder="搜索商品名称或 SKU"
            >
              <ElOption v-for="gift in gifts" :key="gift.id" :label="gift.label" :value="gift.id" />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="赠送数量（基础单位）" required>
            <ElInputNumber v-model="form.gift_quantity" :min="1" :max="999999" :precision="0" />
          </ElFormItem>
        </template>
        <ElFormItem label="供货渠道">
          <ElSelect
            v-model="form.store_id"
            :empty-values="[]"
            class="w-full"
            @change="form.level_id = 'all'"
          >
            <ElOption label="全部渠道" value="all" />
            <ElOption label="厂家直营" :value="0" />
            <ElOption
              v-for="store in stores"
              :key="store.id"
              :label="store.name"
              :value="store.id"
              :disabled="!store.enabled"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="适用等级">
          <ElSelect v-model="form.level_id" :empty-values="[]" class="w-full">
            <ElOption label="全部等级" value="all" />
            <ElOption
              v-for="level in eligibleLevels"
              :key="level.id"
              :label="
                level.store_id ? level.name + ' · ' + channelName(level.store_id) : level.name
              "
              :value="level.id"
              :disabled="level.status !== 1"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="开始日期" required>
          <ElDatePicker v-model="form.start_date" value-format="YYYY-MM-DD" class="!w-full" />
        </ElFormItem>
        <ElFormItem label="结束日期" required>
          <ElDatePicker v-model="form.end_date" value-format="YYYY-MM-DD" class="!w-full" />
        </ElFormItem>
      </div>
      <p v-if="error" role="alert" class="mb-3 text-sm text-[var(--el-color-danger)]">{{
        error
      }}</p>
      <ElFormItem label="状态"
        ><ElSwitch v-model="form.enabled" active-text="启用" inactive-text="停用"
      /></ElFormItem>
    </ElForm>
    <template #footer>
      <ElButton :disabled="saving" @click="editing = false">取消</ElButton>
      <ElButton type="primary" :loading="saving" :disabled="!canSave" @click="save"
        >保存活动</ElButton
      >
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import { useAuth } from '@/hooks/core/useAuth'
  import request from '@/utils/http'

  interface Promotion {
    id: number | null
    name: string
    store_id: number | null
    level_id: number | null
    minimum_amount: string
    discount_amount: string
    gift_product_id: number | null
    gift_quantity: number
    gift_name?: string
    start_date: string
    end_date: string
    enabled: boolean | number
  }
  interface Store {
    id: number
    name: string
    mode: string
    enabled: number
  }
  interface Level {
    id: number
    store_id: number
    name: string
    status: number
  }

  const { hasAuth } = useAuth()
  const rows = ref<Promotion[]>([])
  const stores = ref<Store[]>([])
  const levels = ref<Level[]>([])
  const page = ref(1)
  const total = ref(0)
  const keyword = ref('')
  const loading = ref(false)
  const editing = ref(false)
  const saving = ref(false)
  const kind = ref<'discount' | 'gift'>('discount')
  const gifts = ref<{ id: number; label: string }[]>([])
  const blank: Promotion = {
    id: null,
    name: '',
    store_id: null,
    level_id: null,
    minimum_amount: '',
    discount_amount: '',
    gift_product_id: null,
    gift_quantity: 1,
    start_date: '',
    end_date: '',
    enabled: true
  }
  const form = reactive({
    ...blank,
    enabled: true,
    store_id: 'all' as number | 'all',
    level_id: 'all' as number | 'all'
  })
  const eligibleLevels = computed(() => {
    if (form.store_id === 'all') return levels.value
    const store = stores.value.find((item) => item.id === form.store_id)
    return levels.value.filter(
      (level) => level.store_id === (store?.mode === 'INDEPENDENT' ? store.id : 0)
    )
  })
  const error = computed(() => {
    const decimal = /^\d{1,14}(?:\.\d{1,4})?$/
    if (
      [form.minimum_amount, kind.value === 'discount' ? form.discount_amount : ''].some(
        (value) => value && (!decimal.test(value) || Number(value) <= 0)
      )
    )
      return '请输入大于零的金额，最多保留四位小数'
    if (
      kind.value === 'discount' &&
      form.discount_amount &&
      form.minimum_amount &&
      Number(form.discount_amount) >= Number(form.minimum_amount)
    )
      return '减免金额必须小于订货门槛'
    if (form.end_date && form.end_date < form.start_date) return '结束日期须在开始日期当天或之后'
    return ''
  })
  const canSave = computed(
    () =>
      !error.value &&
      form.name &&
      form.minimum_amount &&
      form.start_date &&
      form.end_date &&
      (kind.value === 'gift' ? form.gift_product_id && form.gift_quantity : form.discount_amount)
  )

  async function findGifts(keyword: string) {
    const { products } = await request.get<{
      products: { id: number; name_zh: string; sku_no: string; unit_code: string }[]
    }>({
      url: '/api/dealer-promotions',
      params: { gift_keyword: keyword }
    })
    const selected = gifts.value.find((item) => item.id === form.gift_product_id)
    gifts.value = products.map((item) => ({
      id: item.id,
      label: [item.name_zh, item.sku_no, item.unit_code].filter(Boolean).join(' · ')
    }))
    if (selected && !gifts.value.some((item) => item.id === selected.id))
      gifts.value.unshift(selected)
  }

  function channelName(id: number | null) {
    if (id === null) return '全部渠道'
    return id === 0
      ? '厂家直营'
      : (stores.value.find((store) => store.id === id)?.name ?? '渠道已移除')
  }

  async function load() {
    loading.value = true
    try {
      const result = await request.get<{
        records: Promotion[]
        total: number
        stores: Store[]
        levels: Level[]
      }>({
        url: '/api/dealer-promotions',
        params: { page: page.value, limit: 20, keyword: keyword.value.trim() }
      })
      rows.value = result.records
      total.value = result.total
      stores.value = result.stores
      levels.value = result.levels
    } finally {
      loading.value = false
    }
  }

  function search() {
    page.value = 1
    void load()
  }

  function edit(row = blank) {
    kind.value = row.gift_product_id ? 'gift' : 'discount'
    gifts.value = row.gift_product_id
      ? [{ id: row.gift_product_id, label: row.gift_name || '已选赠品' }]
      : []
    Object.assign(form, row, {
      enabled: Boolean(row.enabled),
      gift_quantity: row.gift_quantity || 1,
      store_id: row.store_id ?? 'all',
      level_id: row.level_id ?? 'all'
    })
    editing.value = true
  }

  async function save() {
    if (saving.value || !canSave.value) return
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-promotions/save',
        data: {
          ...form,
          discount_amount: kind.value === 'discount' ? form.discount_amount : null,
          gift_product_id: kind.value === 'gift' ? form.gift_product_id : null,
          gift_quantity: kind.value === 'gift' ? form.gift_quantity : null,
          enabled: Number(form.enabled),
          store_id: form.store_id === 'all' ? null : form.store_id,
          level_id: form.level_id === 'all' ? null : form.level_id
        },
        showSuccessMessage: true
      })
      editing.value = false
      search()
    } finally {
      saving.value = false
    }
  }

  onMounted(load)
</script>

<style scoped>
  .promotion-form {
    max-height: calc(100dvh - 200px);
    overflow-y: auto;
    padding-inline: 2px;
  }
</style>
