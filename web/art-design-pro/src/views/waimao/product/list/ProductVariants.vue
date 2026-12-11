<template>
  <div class="form-item-wide product-variants">
    <template v-if="canCreate">
      <div class="spec-toolbar">
        <ElButton type="primary" plain @click="addOption">添加规格</ElButton>
        <ElSelect
          v-if="canViewTemplates"
          placeholder="套用规格模板"
          aria-label="套用规格模板"
          filterable
          remote
          :remote-method="searchTemplates"
          :loading="loading"
          @visible-change="(visible) => visible && searchTemplates('')"
          @change="useTemplate"
        >
          <ElOption v-for="item in templates" :key="item.id" :label="item.name" :value="item.id" />
        </ElSelect>
      </div>

      <div v-for="option in options" :key="option.id" class="spec-option">
        <div class="spec-option-head">
          <ElInput
            v-model="option.name"
            aria-label="规格名称"
            placeholder="例如：颜色、容量"
            maxlength="40"
          />
          <ElButton type="danger" link @click="options.splice(options.indexOf(option), 1)"
            >删除规格</ElButton
          >
        </div>
        <div class="spec-values">
          <div v-for="value in option.values" :key="value.id" class="spec-value">
            <ElInput
              v-model="value.name"
              aria-label="规格值"
              placeholder="例如：红色"
              maxlength="40"
            />
            <ElButton
              :icon="Close"
              aria-label="删除规格值"
              link
              @click="option.values.splice(option.values.indexOf(value), 1)"
            />
          </div>
          <ElButton type="primary" link @click="option.values.push({ id: ++nextId, name: '' })"
            >添加规格值</ElButton
          >
        </div>
      </div>
    </template>

    <div v-if="rows.length" class="spec-table-head">
      <strong>规格组合（{{ rows.length }}）</strong>
      <span v-if="newRows.length">每行可单独订货，请填写货号和价格。</span>
    </div>
    <p v-if="combination.error" class="spec-error" role="status">{{ combination.error }}</p>
    <p v-else-if="!rows.length" class="spec-note">填写规格名称与规格值后，组合会自动出现在这里。</p>

    <div v-if="newRows.length > 1" class="spec-toolbar">
      <ElInputNumber
        v-model="batchStandardPrice"
        aria-label="批量订货价"
        placeholder="订货价"
        :min="0.0001"
        :controls="false"
      />
      <ElInputNumber
        v-model="batchRetailPrice"
        aria-label="批量建议零售价"
        placeholder="建议零售价"
        :min="0"
        :controls="false"
      />
      <ElButton
        :disabled="batchStandardPrice == null && batchRetailPrice == null"
        @click="applyPrices"
        >批量填入待保存组合</ElButton
      >
    </div>

    <ElTable v-if="rows.length" :data="rows" row-key="key" size="small" border>
      <ElTableColumn label="规格组合" min-width="145">
        <template #default="{ row }">
          <div>{{ row.spec_zh || '默认规格' }}</div>
          <small v-if="row.key === 'current'" class="spec-note">当前商品</small>
        </template>
      </ElTableColumn>
      <ElTableColumn label="规格货号" min-width="130">
        <template #default="{ row }">
          <ElInput
            v-if="!row.id"
            v-model="row.sku_no"
            aria-label="规格货号"
            placeholder="填写货号"
            maxlength="60"
          />
          <ElInput
            v-else-if="row.key === 'current'"
            v-model="current.sku_no"
            aria-label="规格货号"
            maxlength="60"
          />
          <span v-else>{{ row.sku_no || '—' }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn label="订货价（元）" width="116">
        <template #default="{ row }">
          <ElInputNumber
            v-if="!row.id"
            v-model="row.dealer_standard_price"
            aria-label="订货价"
            :min="0.0001"
            :controls="false"
          />
          <ElInputNumber
            v-else-if="row.key === 'current'"
            v-model="current.dealer_standard_price"
            aria-label="订货价"
            :min="0.0001"
            :controls="false"
          />
          <span v-else>{{ row.dealer_standard_price }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn label="建议零售价（元）" width="127">
        <template #default="{ row }">
          <ElInputNumber
            v-if="!row.id"
            v-model="row.suggested_retail_price"
            aria-label="建议零售价"
            :min="0"
            :controls="false"
          />
          <ElInputNumber
            v-else-if="row.key === 'current'"
            v-model="current.suggested_retail_price"
            aria-label="建议零售价"
            :min="0"
            :controls="false"
          />
          <span v-else>{{ row.suggested_retail_price }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn v-if="savedGroup" label="操作" width="78">
        <template #default="{ row }">
          <ElButton
            v-if="canEdit && row.id && row.key !== 'current'"
            type="primary"
            link
            @click="emit('edit', row.id)"
            >编辑</ElButton
          >
          <span v-else-if="!row.id" class="spec-note">待保存</span>
        </template>
      </ElTableColumn>
    </ElTable>
  </div>
</template>

<script setup lang="ts">
  import { Close } from '@element-plus/icons-vue'
  import {
    fetchProductSpecTemplates,
    type ProductSpecTemplate,
    type ProductVariant,
    type ProductVariantDraft
  } from '@/api/waimao/product'

  interface SpecValue {
    id: number
    name: string
  }

  interface SpecOption extends SpecValue {
    values: SpecValue[]
  }

  const props = defineProps<{
    existing: ProductVariant[]
    savedGroup: boolean
    canCreate: boolean
    canEdit: boolean
    canViewTemplates: boolean
  }>()
  const emit = defineEmits<{ edit: [id: number] }>()
  const current = defineModel<ProductVariantDraft>('current', { required: true })
  const options = ref<SpecOption[]>([])
  const templates = ref<ProductSpecTemplate[]>([])
  const batchStandardPrice = ref<number>()
  const batchRetailPrice = ref<number>()
  const loading = ref(false)
  let nextId = 0
  let latestSearch = 0

  const addOption = () =>
    options.value.push({ id: ++nextId, name: '', values: [{ id: ++nextId, name: '' }] })
  if (props.canCreate && !props.savedGroup) addOption()

  const combination = computed(() => {
    const names = new Set<string>()
    let rows = [{ key: '', spec_zh: '' }]
    if (!options.value.length) return { rows: [], error: '' }
    for (const option of options.value) {
      const name = option.name.trim()
      const values = option.values.filter((value) => value.name.trim())
      if (!name || !values.length) return { rows: [], error: '' }
      const nameKey = name.toLowerCase()
      if (
        names.has(nameKey) ||
        new Set(values.map(({ name }) => name.trim().toLowerCase())).size !== values.length
      ) {
        return { rows: [], error: '规格名称和同一规格下的规格值不能重复。' }
      }
      names.add(nameKey)
      if (rows.length * values.length > 100)
        return { rows: [], error: '一次最多录入 100 个规格组合。' }

      rows = rows.flatMap((row) =>
        values.map((value) => ({
          key: row.key + '/' + value.id,
          spec_zh: [row.spec_zh, name + '：' + value.name.trim()].filter(Boolean).join(' / ')
        }))
      )
    }
    if (rows.some((row) => row.spec_zh.length > 255)) {
      return { rows: [], error: '规格组合名称过长，请缩短规格名称或规格值。' }
    }
    if (new Set(rows.map((row) => row.spec_zh.toLowerCase())).size !== rows.length) {
      return { rows: [], error: '生成了同名的规格组合，请调整规格名称或规格值。' }
    }
    return { rows, error: '' }
  })

  // 录入中的规格以选项 ID 标识，改名时保留已填写的货号和价格。
  const drafts = reactive(new Map<string, ProductVariantDraft & { key: string }>())
  watch(
    combination,
    ({ rows }) => {
      for (const row of rows) {
        const draft = drafts.get(row.key)
        if (draft) draft.spec_zh = row.spec_zh
        else drafts.set(row.key, { ...row, sku_no: '', suggested_retail_price: 0 })
      }
    },
    { flush: 'sync' }
  )
  const newRows = computed(() => {
    const savedNames = new Set(props.existing.map((row) => row.spec_zh.trim().toLowerCase()))
    if (props.savedGroup) savedNames.add(current.value.spec_zh.trim().toLowerCase())
    return combination.value.rows
      .filter((row) => !savedNames.has(row.spec_zh.toLowerCase()))
      .map((row) => ({ key: row.key, draft: drafts.get(row.key)! }))
  })
  const rows = computed(() => [
    ...(props.savedGroup
      ? [
          { key: 'current', id: -1, ...current.value },
          ...props.existing.map((row) => ({ ...row, key: String(row.id) }))
        ]
      : []),
    ...newRows.value.map(({ draft }) => draft)
  ])

  async function searchTemplates(keyword: string) {
    const requestId = ++latestSearch
    loading.value = true
    try {
      const { records } = await fetchProductSpecTemplates(1, 20, keyword.trim())
      if (requestId === latestSearch) templates.value = records
    } finally {
      if (requestId === latestSearch) loading.value = false
    }
  }

  function useTemplate(id: number) {
    const template = templates.value.find((item) => item.id === id)
    if (!template) return
    options.value = template.axes.map((axis) => ({
      id: ++nextId,
      name: axis.name,
      values: axis.values.map((name) => ({ id: ++nextId, name }))
    }))
  }

  function applyPrices() {
    for (const { draft } of newRows.value) {
      if (batchStandardPrice.value != null) draft.dealer_standard_price = batchStandardPrice.value
      if (batchRetailPrice.value != null) draft.suggested_retail_price = batchRetailPrice.value
    }
  }

  /** 商品提交前核对待保存的组合，并剥离表格行标识。 */
  function prepareSave() {
    const error = combination.value.error
    if (error) return { error }
    if ((!props.savedGroup || options.value.length) && !combination.value.rows.length) {
      return { error: '请填写每个规格的名称和至少一个规格值。' }
    }
    if (!props.savedGroup && newRows.value.length < 2) {
      return { error: '多规格商品至少需要两个组合。只有一个组合时可选择单规格。' }
    }
    const variants = newRows.value.map(({ draft }) => ({
      spec_zh: draft.spec_zh,
      sku_no: draft.sku_no.trim(),
      dealer_standard_price: draft.dealer_standard_price,
      suggested_retail_price: draft.suggested_retail_price
    }))
    const skuNos = new Set(
      props.existing.map((row) => row.sku_no.trim().toLowerCase()).filter(Boolean)
    )
    if (props.savedGroup && current.value.sku_no.trim()) {
      skuNos.add(current.value.sku_no.trim().toLowerCase())
    }
    for (const row of variants) {
      if (!row.sku_no || skuNos.has(row.sku_no.toLowerCase())) {
        return { error: '请为各规格组合填写不同的规格货号。' }
      }
      skuNos.add(row.sku_no.toLowerCase())
      if (!(Number(row.dealer_standard_price) > 0)) return { error: '请填写每个规格组合的订货价。' }
    }
    return props.savedGroup ? { variants } : { first: variants.shift(), variants }
  }

  defineExpose({ prepareSave })
</script>

<style scoped>
  .product-variants {
    display: grid;
    min-width: 0;
    gap: 12px;
  }

  .spec-toolbar,
  .spec-option-head,
  .spec-values,
  .spec-table-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
  }

  .spec-toolbar .el-select {
    width: 180px;
  }

  .spec-toolbar .el-input-number {
    width: 130px;
  }

  .spec-option {
    display: grid;
    gap: 10px;
    padding: 12px;
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
    background: var(--el-fill-color-lighter);
  }

  .spec-option-head {
    justify-content: space-between;
  }

  .spec-option-head .el-input {
    width: min(100%, 200px);
  }

  .spec-value {
    display: flex;
    width: 145px;
    gap: 4px;
    align-items: center;
  }

  .spec-table-head span,
  .spec-note {
    margin: 0;
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }

  .spec-error {
    margin: 0;
    color: var(--el-color-danger);
    font-size: 13px;
  }

  :deep(.el-table .el-input-number) {
    width: 100%;
  }
</style>
