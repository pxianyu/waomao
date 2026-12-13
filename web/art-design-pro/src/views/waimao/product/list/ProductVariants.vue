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
      <strong>规格 × 单位定价矩阵（{{ rows.length }}）</strong>
      <span>支持行内批量维护各规格货号、条码、基本价及辅助单位价。</span>
    </div>
    <p v-if="combination.error" class="spec-error" role="status">{{ combination.error }}</p>
    <p v-else-if="!rows.length" class="spec-note">填写规格名称与规格值后，组合会自动出现在这里。</p>

    <div v-if="rows.length > 1" class="spec-toolbar">
      <ElInputNumber
        v-model="batchStandardPrice"
        aria-label="批量订货价"
        placeholder="批量订货价"
        :min="0.0001"
        :controls="false"
      />
      <ElInputNumber
        v-model="batchRetailPrice"
        aria-label="批量建议零售价"
        placeholder="批量建议零售价"
        :min="0"
        :controls="false"
      />
      <ElButton
        :disabled="batchStandardPrice == null && batchRetailPrice == null"
        @click="applyPrices"
        >批量填入全部规格</ElButton
      >
      <ElButton v-if="activeAuxUnits.length" plain type="primary" @click="fillAuxUnitPrices">
        按基本价×换算倍数填充单位价
      </ElButton>
    </div>

    <ElTable v-if="rows.length" :data="rows" row-key="key" size="small" border>
      <ElTableColumn label="规格组合" min-width="140" fixed="left">
        <template #default="{ row }">
          <div>{{ row.spec_zh || '默认规格' }}</div>
          <small v-if="row.key === 'current'" class="spec-note">当前商品</small>
        </template>
      </ElTableColumn>
      <ElTableColumn label="规格货号" min-width="125">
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
          <ElInput v-else-if="canEdit" v-model="row.sku_no" aria-label="规格货号" maxlength="60" />
          <span v-else>{{ row.sku_no || '—' }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn label="主条码" min-width="130">
        <template #default="{ row }">
          <ElInput
            v-if="!row.id"
            v-model="row.dealer_barcode"
            aria-label="规格主条码"
            placeholder="选填"
            maxlength="64"
          />
          <ElInput
            v-else-if="row.key === 'current'"
            v-model="current.dealer_barcode"
            aria-label="规格主条码"
            placeholder="选填"
            maxlength="64"
          />
          <ElInput
            v-else-if="canEdit"
            v-model="row.dealer_barcode"
            aria-label="规格主条码"
            placeholder="选填"
            maxlength="64"
          />
          <span v-else>{{ row.dealer_barcode || '—' }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn label="订货价（元）" width="112">
        <template #default="{ row }">
          <ElInputNumber
            v-if="!row.id || canEdit"
            v-model="priceTarget(row).dealer_standard_price"
            aria-label="订货价"
            :min="0.0001"
            :controls="false"
          />
          <span v-else>{{ row.dealer_standard_price }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn label="建议零售价（元）" width="122">
        <template #default="{ row }">
          <ElInputNumber
            v-if="!row.id || canEdit"
            v-model="priceTarget(row).suggested_retail_price"
            aria-label="建议零售价"
            :min="0"
            :controls="false"
          />
          <span v-else>{{ row.suggested_retail_price }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn
        v-for="unit in activeAuxUnits"
        :key="unit.unit_code"
        :label="`${unit.unit_code}价（×${unit.factor}）`"
        width="120"
      >
        <template #default="{ row }">
          <span v-if="row.key === 'current'" class="spec-note"> ¥{{ unit.price ?? '—' }} </span>
          <ElInputNumber
            v-else-if="!row.id || canEdit"
            :model-value="readRowUnitPrice(row, unit.unit_code)"
            :aria-label="`${row.spec_zh || '规格'}${unit.unit_code}订货价`"
            placeholder="沿用主档"
            :min="0.0001"
            :controls="false"
            @update:model-value="(val) => setRowUnitPrice(row, unit, val)"
          />
          <span v-else>{{ readRowUnitPrice(row, unit.unit_code) ?? '—' }}</span>
        </template>
      </ElTableColumn>
      <ElTableColumn v-if="savedGroup" label="操作" width="76" fixed="right">
        <template #default="{ row }">
          <ElButton
            v-if="canEdit && row.id && row.key !== 'current'"
            type="primary"
            link
            @click="emit('edit', row.id)"
            >详情</ElButton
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
    type ProductOrderUnit,
    type ProductSpecTemplate,
    type ProductVariant,
    type ProductVariantDraft,
    type ProductVariantUpdate
  } from '@/api/waimao/product'

  interface SpecValue {
    id: number
    name: string
  }

  interface SpecOption extends SpecValue {
    values: SpecValue[]
  }

  interface EditableVariantRow extends ProductVariantDraft {
    key: string
    id?: number
    status?: number
    unitPrices: Record<string, number | undefined>
  }

  const props = defineProps<{
    existing: ProductVariant[]
    auxiliaryUnits?: ProductOrderUnit[]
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

  const activeAuxUnits = computed(() =>
    (props.auxiliaryUnits ?? []).filter((item) => item.unit_code && Number(item.factor) >= 2)
  )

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

  // 已保存同组规格支持行内集中调价与编辑条码。
  const existingDrafts = reactive(new Map<number, EditableVariantRow>())
  watch(
    () => props.existing,
    (list) => {
      existingDrafts.clear()
      for (const item of list) {
        const unitPrices: Record<string, number | undefined> = {}
        for (const u of item.dealer_order_units ?? []) {
          unitPrices[u.unit_code] = u.price != null ? Number(u.price) : undefined
        }
        existingDrafts.set(item.id, {
          key: String(item.id),
          id: item.id,
          status: item.status,
          spec_zh: item.spec_zh,
          sku_no: item.sku_no,
          dealer_standard_price: Number(item.dealer_standard_price),
          suggested_retail_price: Number(item.suggested_retail_price ?? 0),
          dealer_barcode: item.dealer_barcode ?? '',
          dealer_barcodes: [...(item.dealer_barcodes ?? [])],
          dealer_order_units: [...(item.dealer_order_units ?? [])],
          unitPrices
        })
      }
    },
    { immediate: true }
  )

  // 录入中的规格以选项 ID 标识，改名时保留已填写的货号和价格。
  const drafts = reactive(new Map<string, EditableVariantRow>())
  watch(
    combination,
    ({ rows }) => {
      for (const row of rows) {
        const draft = drafts.get(row.key)
        if (draft) draft.spec_zh = row.spec_zh
        else {
          drafts.set(row.key, {
            ...row,
            sku_no: '',
            dealer_barcode: '',
            suggested_retail_price: 0,
            unitPrices: {}
          })
        }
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

  const rows = computed<EditableVariantRow[]>(() => [
    ...(props.savedGroup
      ? [
          {
            key: 'current',
            id: -1,
            ...current.value,
            unitPrices: {}
          },
          ...props.existing.map((row) => existingDrafts.get(row.id)!)
        ]
      : []),
    ...newRows.value.map(({ draft }) => draft)
  ])

  function priceTarget(row: EditableVariantRow): ProductVariantDraft {
    return row.key === 'current' ? current.value : row
  }

  function readRowUnitPrice(row: EditableVariantRow, unitCode: string): number | undefined {
    return row.unitPrices[unitCode]
  }

  function setRowUnitPrice(
    row: EditableVariantRow,
    unit: ProductOrderUnit,
    value: number | null | undefined
  ) {
    row.unitPrices[unit.unit_code] = value == null ? undefined : Number(value)
  }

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
    if (props.savedGroup && props.canEdit) {
      if (batchStandardPrice.value != null)
        current.value.dealer_standard_price = batchStandardPrice.value
      if (batchRetailPrice.value != null)
        current.value.suggested_retail_price = batchRetailPrice.value
      for (const draft of existingDrafts.values()) {
        if (batchStandardPrice.value != null) draft.dealer_standard_price = batchStandardPrice.value
        if (batchRetailPrice.value != null) draft.suggested_retail_price = batchRetailPrice.value
      }
    }
    for (const { draft } of newRows.value) {
      if (batchStandardPrice.value != null) draft.dealer_standard_price = batchStandardPrice.value
      if (batchRetailPrice.value != null) draft.suggested_retail_price = batchRetailPrice.value
    }
  }

  function fillAuxUnitPrices() {
    for (const row of rows.value) {
      if (row.key === 'current') continue
      const base = Number(row.dealer_standard_price)
      if (!(base > 0)) continue
      for (const unit of activeAuxUnits.value) {
        const factor = Number(unit.factor)
        if (factor >= 2) {
          row.unitPrices[unit.unit_code] = Number((base * factor).toFixed(4))
        }
      }
    }
  }

  function buildOrderUnitsForRow(row: EditableVariantRow): ProductOrderUnit[] | undefined {
    const existingByCode = new Map(
      (row.dealer_order_units ?? []).map((item) => [item.unit_code, item])
    )
    const built: ProductOrderUnit[] = []
    for (const unit of activeAuxUnits.value) {
      const customPrice = row.unitPrices[unit.unit_code]
      const prev = existingByCode.get(unit.unit_code)
      const resolvedPrice = customPrice ?? (prev?.price != null ? Number(prev.price) : undefined)
      if (resolvedPrice != null && resolvedPrice > 0) {
        built.push({
          unit_code: unit.unit_code,
          factor: Number(unit.factor),
          price: String(resolvedPrice),
          suggested_retail_price:
            prev?.suggested_retail_price == null ? null : String(prev.suggested_retail_price),
          ...(prev?.barcode ? { barcode: prev.barcode } : {})
        })
      }
    }
    if (built.length > 0) return built
    return row.dealer_order_units?.length ? row.dealer_order_units : undefined
  }

  /** 商品提交前核对待保存的组合及同组既有规格修改。 */
  function prepareSave() {
    const error = combination.value.error
    if (error) return { error }
    if ((!props.savedGroup || options.value.length) && !combination.value.rows.length) {
      return { error: '请填写每个规格的名称和至少一个规格值。' }
    }
    if (!props.savedGroup && newRows.value.length < 2) {
      return { error: '多规格商品至少需要两个组合。只有一个组合时可选择单规格。' }
    }

    const skuNos = new Set<string>()
    if (props.savedGroup && current.value.sku_no.trim()) {
      skuNos.add(current.value.sku_no.trim().toLowerCase())
    }

    const variantUpdates: ProductVariantUpdate[] = []
    if (props.savedGroup && props.canEdit) {
      for (const draft of existingDrafts.values()) {
        const skuNo = draft.sku_no.trim()
        if (!skuNo || skuNos.has(skuNo.toLowerCase())) {
          return { error: '同组规格货号不能为空且不能重复。' }
        }
        skuNos.add(skuNo.toLowerCase())
        if (!(Number(draft.dealer_standard_price) > 0)) {
          return { error: `请为规格「${draft.spec_zh}」填写有效的订货价。` }
        }
        const units = buildOrderUnitsForRow(draft)
        variantUpdates.push({
          id: draft.id!,
          sku_no: skuNo,
          dealer_standard_price: String(draft.dealer_standard_price),
          suggested_retail_price: String(draft.suggested_retail_price ?? 0),
          dealer_barcode: (draft.dealer_barcode ?? '').trim(),
          ...(units ? { dealer_order_units: units } : {})
        })
      }
    } else {
      for (const row of props.existing) {
        if (row.sku_no.trim()) skuNos.add(row.sku_no.trim().toLowerCase())
      }
    }

    const variants: ProductVariantDraft[] = newRows.value.map(({ draft }) => {
      const units = buildOrderUnitsForRow(draft)
      return {
        spec_zh: draft.spec_zh,
        sku_no: draft.sku_no.trim(),
        dealer_standard_price: draft.dealer_standard_price,
        suggested_retail_price: draft.suggested_retail_price,
        dealer_barcode: (draft.dealer_barcode ?? '').trim(),
        ...(units ? { dealer_order_units: units } : {})
      }
    })

    for (const row of variants) {
      if (!row.sku_no || skuNos.has(row.sku_no.toLowerCase())) {
        return { error: '请为各规格组合填写不同的规格货号。' }
      }
      skuNos.add(row.sku_no.toLowerCase())
      if (!(Number(row.dealer_standard_price) > 0)) return { error: '请填写每个规格组合的订货价。' }
    }
    return props.savedGroup
      ? { variants, variantUpdates }
      : { first: variants.shift(), variants, variantUpdates: [] }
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
