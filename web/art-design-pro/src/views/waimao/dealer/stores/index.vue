<template>
  <div>
    <ElCard>
      <template #header>
        <div class="heading">
          <h1>{{ route.meta.title }}</h1>
          <ElButton
            v-if="section === 'stores' && hasAuth('create') && hasAuth('manage_all')"
            type="primary"
            @click="editStore()"
            >新增门店</ElButton
          >
        </div>
      </template>
      <ElTable v-loading="loading" :data="stores" row-key="id">
        <ElTableColumn prop="name" label="门店" min-width="140" />
        <ElTableColumn label="账套" min-width="140">
          <template #default="{ row }">{{
            row.mode === 'SHARED' ? '共享厂家账套' : '独立经营账套'
          }}</template>
        </ElTableColumn>
        <ElTableColumn prop="contact" label="联系人" min-width="100" />
        <ElTableColumn prop="address" label="地址" min-width="180" />
        <ElTableColumn label="状态" width="90">
          <template #default="{ row }">{{ row.enabled ? '启用' : '停用' }}</template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="235">
          <template #default="{ row }">
            <ElButton v-if="section === 'stores'" link type="primary" @click="openCustomers(row)"
              >下游经销商</ElButton
            >
            <ElButton
              v-if="row.mode === 'INDEPENDENT' && hasAuth('replenish')"
              link
              type="primary"
              @click="openReplenishments(row)"
              >{{ section === 'payables' ? '查看应付与对账' : '补货' }}</ElButton
            >
            <ElButton
              v-if="section === 'stores' && hasAuth('update') && hasAuth('manage_all')"
              link
              type="primary"
              @click="editStore(row.id)"
              >编辑</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        :page-size="20"
        :total="total"
        layout="total, prev, pager, next"
        @current-change="loadStores"
      />
    </ElCard>

    <StoreReplenishments
      v-if="replenishmentVisible && replenishmentStore"
      v-model="replenishmentVisible"
      :store="replenishmentStore"
      :can-supply="hasAuth('manage_all')"
      :show-statement="section === 'payables'"
    />

    <ElDialog
      v-model="storeVisible"
      :title="form.id ? '编辑门店' : '新增门店'"
      width="min(640px, 95vw)"
    >
      <ElForm label-width="130px" @submit.prevent="submitStore">
        <ElFormItem label="门店名称" required
          ><ElInput v-model="form.name" maxlength="120"
        /></ElFormItem>
        <ElFormItem label="经营模式">
          <ElRadioGroup v-model="form.mode">
            <ElRadio value="SHARED">共享厂家账套</ElRadio>
            <ElRadio value="INDEPENDENT">独立经营账套</ElRadio>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem label="负责人" required>
          <ElSelect
            v-model="form.manager_id"
            filterable
            remote
            :remote-method="searchEmployees"
            placeholder="搜索员工"
          >
            <ElOption
              v-for="employee in employees"
              :key="employee.id"
              :label="employee.label"
              :value="employee.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="门店成员">
          <ElSelect
            v-model="form.member_ids"
            multiple
            filterable
            remote
            :remote-method="searchEmployees"
            placeholder="搜索员工，可多选"
          >
            <ElOption
              v-for="employee in employees"
              :key="employee.id"
              :label="employee.label"
              :value="employee.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="授权商品">
          <ElSelect
            v-model="form.product_ids"
            multiple
            filterable
            remote
            :remote-method="searchProducts"
            placeholder="搜索商品，可多选"
          >
            <ElOption
              v-for="product in products"
              :key="product.id"
              :label="product.label"
              :value="product.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="联系人"><ElInput v-model="form.contact" maxlength="120" /></ElFormItem>
        <ElFormItem label="地址"><ElInput v-model="form.address" maxlength="255" /></ElFormItem>
        <template v-if="form.mode === 'INDEPENDENT'">
          <ElFormItem label="本店收款账户">
            <ElSwitch
              :model-value="!!form.receipt_account"
              @change="form.receipt_account = $event ? { name: '', bank: '', number: '' } : null"
            />
          </ElFormItem>
          <template v-if="form.receipt_account">
            <ElFormItem label="收款户名" required>
              <ElInput v-model.trim="form.receipt_account.name" maxlength="180" />
            </ElFormItem>
            <ElFormItem label="开户银行" required>
              <ElInput v-model.trim="form.receipt_account.bank" maxlength="180" />
            </ElFormItem>
            <ElFormItem label="收款账号" required>
              <ElInput v-model.trim="form.receipt_account.number" maxlength="80" />
            </ElFormItem>
          </template>
        </template>
        <ElFormItem label="门店启用"
          ><ElSwitch v-model="form.enabled" :active-value="1" :inactive-value="0"
        /></ElFormItem>
        <ElFormItem label="可维护专属价"
          ><ElSwitch v-model="form.customer_pricing_enabled" :active-value="1" :inactive-value="0"
        /></ElFormItem>
        <ElFormItem label="门店下游佣金"
          ><ElSwitch v-model="form.commission_enabled" :active-value="1" :inactive-value="0"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="storeVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="submitStore">保存</ElButton>
      </template>
    </ElDialog>

    <ElDrawer
      v-model="customersVisible"
      :title="`${activeStore?.name || ''} · 下游经销商`"
      size="min(720px, 95vw)"
    >
      <div class="heading">
        <ElInput
          v-model="customerKeyword"
          clearable
          placeholder="搜索经销商名称"
          @keyup.enter="searchStoreCustomers"
        />
        <ElButton v-if="canAssign" type="primary" @click="editCustomer()">添加经销商</ElButton>
      </div>
      <ElTable :data="customers" row-key="id">
        <ElTableColumn prop="customer_no" label="客户编号" min-width="100" />
        <ElTableColumn prop="name_zh" label="经销商" min-width="130" />
        <ElTableColumn label="参与门店佣金" min-width="120">
          <template #default="{ row }">{{
            activeStore?.commission_enabled && row.commission_enabled ? '是' : '否'
          }}</template>
        </ElTableColumn>
        <ElTableColumn v-if="canAssign" label="操作" width="138">
          <template #default="{ row }">
            <ElButton link type="primary" @click="editCustomer(row)">编辑</ElButton>
            <ElButton link type="danger" @click="editCustomer(row, true)">解除关联</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="customerPage"
        :page-size="20"
        :total="customerTotal"
        layout="total, prev, pager, next"
        @current-change="loadCustomers"
      />
    </ElDrawer>

    <ElDialog
      v-model="customerVisible"
      :title="customerForm.remove ? '解除经销商关联' : '门店经销商'"
      width="min(480px, 95vw)"
    >
      <ElForm label-width="108px" @submit.prevent="submitCustomer">
        <ElFormItem label="经销商" required>
          <ElSelect
            v-model="customerForm.customer_id"
            filterable
            remote
            :remote-method="searchCustomers"
            :disabled="editingCustomer"
            placeholder="搜索已启用的经销商"
          >
            <ElOption
              v-for="customer in customerOptions"
              :key="customer.id"
              :label="customer.label"
              :value="customer.id"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem
          v-if="!customerForm.remove && activeStore?.mode === 'INDEPENDENT'"
          label="价格等级"
        >
          <ElSelect v-model="customerForm.level_id" clearable>
            <ElOption
              v-for="level in levels"
              :key="level.value"
              :label="level.label"
              :value="Number(level.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="!customerForm.remove && hasAuth('manage_all')" label="参与门店佣金">
          <ElSwitch
            v-model="customerForm.commission_enabled"
            :active-value="1"
            :inactive-value="0"
          />
        </ElFormItem>
        <ElFormItem label="变更原因" required>
          <ElInput v-model="customerForm.reason" maxlength="255" type="textarea" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="customerVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="submitCustomer">保存</ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { ElMessage } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import StoreReplenishments from './StoreReplenishments.vue'
  import {
    fetchSalesStores,
    fetchStore,
    fetchStoreCustomers,
    fetchStoreCustomerLevels,
    fetchStoreOptions,
    saveStore,
    saveStoreCustomer,
    type SalesStore,
    type StoreCustomer,
    type StoreOption
  } from '@/api/waimao/sales-store'

  defineOptions({ name: 'WaimaoSalesStores' })
  const route = useRoute()
  const section = computed(() => route.meta.dmsSection)

  const { hasAuth } = useAuth()
  const canAssign = computed(
    () => Boolean(activeStore.value?.enabled) && (hasAuth('update') || hasAuth('assign'))
  )
  const stores = ref<SalesStore[]>([])
  const page = ref(1)
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const storeVisible = ref(false)
  const replenishmentVisible = ref(false)
  const replenishmentStore = ref<SalesStore>()
  const emptyStore = {
    id: 0,
    name: '',
    mode: 'SHARED' as const,
    enabled: 1,
    address: '',
    contact: '',
    manager_id: 0,
    commission_enabled: 0,
    customer_pricing_enabled: 0,
    receipt_account: null,
    member_ids: [] as number[],
    product_ids: [] as number[]
  }
  const form = reactive<SalesStore & { member_ids: number[]; product_ids: number[] }>({
    ...emptyStore
  })
  const employees = ref<StoreOption[]>([])
  const products = ref<StoreOption[]>([])
  const activeStore = ref<SalesStore>()
  const customersVisible = ref(false)
  const customerVisible = ref(false)
  const customers = ref<StoreCustomer[]>([])
  const customerPage = ref(1)
  const customerTotal = ref(0)
  const customerKeyword = ref('')
  const customerOptions = ref<StoreOption[]>([])
  const levels = ref<Array<{ value: string; label: string }>>([])
  const editingCustomer = ref(false)
  const customerForm = reactive({
    customer_id: 0,
    level_id: null as number | null,
    commission_enabled: 1,
    reason: '',
    remove: false
  })

  async function loadStores() {
    loading.value = true
    try {
      const result = await fetchSalesStores(page.value)
      stores.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function searchStoreCustomers() {
    customerPage.value = 1
    return loadCustomers()
  }

  async function editStore(id?: number) {
    Object.assign(form, emptyStore)
    if (id) {
      const detail = await fetchStore(id)
      Object.assign(form, detail.store, {
        member_ids: detail.member_ids,
        product_ids: detail.product_ids
      })
    }
    await Promise.all([searchEmployees(''), searchProducts('')])
    storeVisible.value = true
  }

  async function searchEmployees(keyword: string) {
    const ids = [...new Set([...form.member_ids, form.manager_id].filter(Boolean))]
    const [selected, matches] = await Promise.all([
      ids.length ? fetchStoreOptions('employee', '', ids) : { items: [] },
      fetchStoreOptions('employee', keyword)
    ])
    employees.value = [
      ...new Map([...selected.items, ...matches.items].map((item) => [item.id, item])).values()
    ]
  }

  async function searchProducts(keyword: string) {
    const [selected, matches] = await Promise.all([
      form.product_ids.length ? fetchStoreOptions('product', '', form.product_ids) : { items: [] },
      fetchStoreOptions('product', keyword)
    ])
    products.value = [
      ...new Map([...selected.items, ...matches.items].map((item) => [item.id, item])).values()
    ]
  }

  async function submitStore() {
    if (!form.name.trim() || !form.manager_id) {
      ElMessage.warning('请填写门店名称并选择负责人')
      return
    }
    saving.value = true
    try {
      await saveStore(form)
      storeVisible.value = false
      await loadStores()
    } finally {
      saving.value = false
    }
  }

  function openReplenishments(store: SalesStore) {
    replenishmentStore.value = store
    replenishmentVisible.value = true
  }

  async function openCustomers(store: SalesStore) {
    activeStore.value = store
    customerPage.value = 1
    customerKeyword.value = ''
    await loadCustomers()
    customersVisible.value = true
  }

  async function loadCustomers() {
    if (!activeStore.value) return
    const result = await fetchStoreCustomers(
      activeStore.value.id,
      customerPage.value,
      customerKeyword.value.trim()
    )
    customers.value = result.records
    customerTotal.value = result.total
  }

  async function searchCustomers(keyword: string) {
    customerOptions.value = (await fetchStoreOptions('customer', keyword)).items
  }

  async function editCustomer(customer?: StoreCustomer, remove = false) {
    if (!activeStore.value) return
    Object.assign(customerForm, {
      customer_id: customer?.id || 0,
      level_id: customer?.level_id ?? null,
      commission_enabled: customer?.commission_enabled ?? 1,
      reason: '',
      remove
    })
    editingCustomer.value = Boolean(customer)
    if (customer) customerOptions.value = [{ id: customer.id, label: customer.name_zh }]
    else await searchCustomers('')
    if (!remove && activeStore.value.mode === 'INDEPENDENT') {
      levels.value = (await fetchStoreCustomerLevels(activeStore.value.id)).items
    }
    customerVisible.value = true
  }

  async function submitCustomer() {
    if (!activeStore.value || !customerForm.customer_id || !customerForm.reason.trim()) {
      ElMessage.warning('请选择经销商并填写变更原因')
      return
    }
    saving.value = true
    try {
      await saveStoreCustomer({ store_id: activeStore.value.id, ...customerForm })
      customerVisible.value = false
      await loadCustomers()
    } finally {
      saving.value = false
    }
  }

  onMounted(loadStores)
</script>

<style scoped>
  .heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }
  h1 {
    margin: 0;
    font-size: 18px;
  }
  .el-pagination {
    margin-top: 16px;
  }
  .el-select {
    width: 100%;
  }
</style>
