<template>
  <section class="price-schemes" aria-label="阶梯定价">
    <div class="scheme-heading">
      <h3>阶梯定价</h3>
      <ElSwitch v-model="enabled" aria-label="启用阶梯定价" />
    </div>
    <template v-if="enabled">
      <ElTabs
        v-model="active"
        type="card"
        :addable="schemes.length < 60 && !!units.length"
        @tab-add="addScheme"
        @tab-remove="removeScheme"
      >
        <ElTabPane v-for="(scheme, index) in schemes" :key="index" :name="index" closable lazy>
          <template #label>
            {{ scheme.unit_code }} · {{ labels[scheme.scope] }}
            <template v-if="scheme.target_id"> · {{ targetLabel(scheme) }} </template>
          </template>
        </ElTabPane>
      </ElTabs>
      <p v-if="units.length === 0" class="el-text--info">请选择商品单位</p>
      <ElButton v-else-if="!selected" type="primary" plain @click="addScheme"
        >新增价格方案</ElButton
      >
      <template v-if="selected">
        <div class="scheme-fields">
          <label>
            价格类型
            <ElSelect
              v-model="selected.scope"
              aria-label="价格类型"
              @change="selected.target_id = 0"
            >
              <ElOption
                v-for="(label, scope) in labels"
                :key="scope"
                :label="label"
                :value="scope"
              />
            </ElSelect>
          </label>
          <label v-if="selected.scope !== 'STANDARD'">
            {{ labels[selected.scope] }}
            <ElSelect
              v-model="selected.target_id"
              :aria-label="labels[selected.scope]"
              filterable
              :remote="selected.scope === 'CUSTOMER'"
              :remote-method="searchCustomers"
              @visible-change="
                (visible) => visible && selected?.scope === 'CUSTOMER' && searchCustomers('')
              "
            >
              <ElOption
                v-for="target in targets"
                :key="target.id"
                :label="target.name"
                :value="target.id"
              />
            </ElSelect>
          </label>
          <label>
            订货单位
            <ElSelect v-model="selected.unit_code" aria-label="订货单位">
              <ElOption v-for="unit in units" :key="unit" :label="unit" :value="unit" />
            </ElSelect>
          </label>
          <label>
            接单渠道
            <ElSelect v-model="selected.store_id" aria-label="接单渠道" @change="changeStore">
              <ElOption label="全部获授权渠道" :value="-1" />
              <ElOption label="厂家直营" :value="0" />
              <ElOption
                v-for="store in options.stores"
                :key="store.id"
                :label="store.name"
                :value="store.id"
              />
            </ElSelect>
          </label>
          <label>
            生效日期
            <ElDatePicker
              v-model="selected.starts_on"
              type="date"
              value-format="YYYY-MM-DD"
              :clearable="false"
              aria-label="生效日期"
            />
          </label>
          <label>
            截止日期
            <ElDatePicker
              v-model="selected.ends_on"
              type="date"
              value-format="YYYY-MM-DD"
              :clearable="false"
              aria-label="截止日期"
            />
          </label>
        </div>
        <ElTable :data="selected.tiers" class="scheme-tiers">
          <ElTableColumn label="起始数量" min-width="130">
            <template #default="{ row, $index }">
              <ElInputNumber
                v-if="$index === 0"
                v-model="row.min_quantity"
                aria-label="首档起始数量"
                :controls="false"
                :min="1"
                :max="999999"
                :precision="0"
              />
              <span v-else>{{
                selected.tiers[$index - 1].max_quantity === null
                  ? '—'
                  : Number(selected.tiers[$index - 1].max_quantity) + 1
              }}</span>
            </template>
          </ElTableColumn>
          <ElTableColumn label="截止数量" min-width="130">
            <template #default="{ row, $index }">
              <ElInputNumber
                :model-value="row.max_quantity"
                :aria-label="`第 ${$index + 1} 档截止数量`"
                :placeholder="$index === selected.tiers.length - 1 ? '不限' : '截止数量'"
                :controls="false"
                :min="1"
                :max="999999"
                :precision="0"
                @update:model-value="row.max_quantity = $event ?? null"
              />
            </template>
          </ElTableColumn>
          <ElTableColumn label="单价（元）" min-width="130">
            <template #default="{ row, $index }">
              <ElInput
                v-model.trim="row.price"
                :aria-label="`第 ${$index + 1} 档单价`"
                inputmode="decimal"
              />
            </template>
          </ElTableColumn>
          <ElTableColumn label="操作" width="70">
            <template #default="{ $index }">
              <ElButton
                link
                type="danger"
                :disabled="selected.tiers.length === 1"
                @click="selected.tiers.splice($index, 1)"
                >移除</ElButton
              >
            </template>
          </ElTableColumn>
        </ElTable>
        <div class="scheme-actions">
          <ElButton
            :disabled="selected.tiers.length >= 20 || selected.tiers.at(-1)?.max_quantity == null"
            @click="selected.tiers.push({ min_quantity: 1, max_quantity: null, price: '' })"
            >新增一档</ElButton
          >
          <ElSelect
            v-if="copyOptions.length"
            :model-value="undefined"
            aria-label="复制同单位阶梯"
            placeholder="复制同单位阶梯"
            @change="copyTiers"
          >
            <ElOption
              v-for="{ scheme, index } in copyOptions"
              :key="index"
              :label="`${index + 1}. ${labels[scheme.scope]} · ${targetLabel(scheme) || scheme.unit_code}`"
              :value="index"
            />
          </ElSelect>
        </div>
      </template>
    </template>
  </section>
</template>

<script setup lang="ts">
  import { ElMessageBox } from 'element-plus'
  import {
    searchProductPricingCustomers,
    type DealerPriceScheme,
    type ProductMeta
  } from '@/api/waimao/product'

  const props = defineProps<{ units: string[]; options: ProductMeta['dealerPricing'] }>()
  const schemes = defineModel<DealerPriceScheme[]>({ required: true })
  const enabled = defineModel<boolean>('enabled', { required: true })
  const active = ref(0)
  const selected = computed(() => schemes.value[active.value])
  const labels = { STANDARD: '标准', TYPE: '客户类型', LEVEL: '客户等级', CUSTOMER: '指定经销商' }
  const customers = ref<Array<{ id: number; name: string }>>([])
  const customerNames = reactive<Record<number, string>>({})
  const targets = computed(() => {
    if (selected.value?.scope === 'TYPE') return props.options.types
    if (selected.value?.scope === 'LEVEL') {
      const storeId = selected.value.store_id
      return props.options.levels.filter(
        (level) =>
          storeId < 0 ||
          level.store_id ===
            (props.options.stores.find((store) => store.id === storeId)?.mode === 'INDEPENDENT'
              ? storeId
              : 0)
      )
    }
    return customers.value
  })
  const copyOptions = computed(() =>
    schemes.value
      .map((scheme, index) => ({ scheme, index }))
      .filter(
        ({ scheme, index }) =>
          index !== active.value && scheme.unit_code === selected.value?.unit_code
      )
  )

  watch(
    selected,
    async (scheme) => {
      if (scheme?.scope !== 'CUSTOMER' || !scheme.target_id || customerNames[scheme.target_id])
        return
      const result = await searchProductPricingCustomers({
        id: scheme.target_id,
        store_id: Math.max(0, scheme.store_id)
      })
      for (const customer of result.items) {
        customerNames[customer.id] = customer.name
        if (!customers.value.some((item) => item.id === customer.id)) customers.value.push(customer)
      }
    },
    { immediate: true }
  )

  function targetLabel(scheme: DealerPriceScheme) {
    if (scheme.scope === 'TYPE')
      return (
        props.options.types.find((item) => item.id === scheme.target_id)?.name ?? scheme.target_id
      )
    if (scheme.scope === 'LEVEL')
      return (
        props.options.levels.find((item) => item.id === scheme.target_id)?.name ?? scheme.target_id
      )
    if (scheme.scope === 'CUSTOMER') return customerNames[scheme.target_id] ?? scheme.target_id
    return ''
  }

  async function searchCustomers(keyword: string) {
    const scheme = selected.value
    if (!scheme) return
    const storeId = scheme.store_id
    const result = await searchProductPricingCustomers({ keyword, store_id: Math.max(0, storeId) })
    if (selected.value !== scheme || scheme.store_id !== storeId) return
    customers.value = result.items
    for (const customer of result.items) customerNames[customer.id] = customer.name
  }

  function changeStore() {
    customers.value = []
    if (selected.value && selected.value.scope !== 'TYPE') selected.value.target_id = 0
  }

  function addScheme() {
    schemes.value.push({
      unit_code: props.units[0],
      scope: 'STANDARD',
      target_id: 0,
      store_id: -1,
      starts_on: new Intl.DateTimeFormat('sv-SE').format(new Date()),
      ends_on: '9999-12-31',
      tiers: [{ min_quantity: 1, max_quantity: null, price: '' }]
    })
    active.value = schemes.value.length - 1
  }

  async function removeScheme(name: string | number) {
    try {
      await ElMessageBox.confirm('移除这套阶梯价方案？', '移除价格方案', { type: 'warning' })
    } catch {
      return
    }
    schemes.value.splice(Number(name), 1)
    active.value = Math.max(0, Math.min(Number(name), schemes.value.length - 1))
  }

  async function copyTiers(index: number) {
    const scheme = selected.value
    if (!scheme) return
    try {
      await ElMessageBox.confirm('用选定方案的数量区间和单价覆盖当前方案？', '复制阶梯', {
        type: 'warning'
      })
    } catch {
      return
    }
    scheme.tiers = schemes.value[index].tiers.map((row) => ({ ...row }))
  }
</script>

<style scoped lang="scss">
  .price-schemes {
    margin: 20px 0 0;
    padding: 18px 0 0;
    border-top: 1px solid var(--el-border-color-light);
  }

  .scheme-heading,
  .scheme-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-block: 0 12px;
  }

  .scheme-heading h3 {
    font-weight: 650;
  }

  .scheme-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    margin-block: 12px;
  }

  .scheme-fields label {
    display: grid;
    gap: 4px;
  }

  .scheme-fields :deep(.el-date-editor),
  .scheme-tiers :deep(.el-input-number) {
    width: 100%;
  }

  .scheme-actions {
    margin-top: 12px;
  }

  .scheme-actions .el-select {
    width: 240px;
  }
</style>
