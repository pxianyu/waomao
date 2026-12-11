<template>
  <section class="dealer-pricing-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ isLevelPage ? '客户等级' : '经销商价格' }}</h1>
        </div>
        <ElButton
          v-if="isLevelPage && channel?.manage_levels && hasAuth('create')"
          type="primary"
          @click="openLevelForm()"
          >新增等级</ElButton
        >
      </div>

      <ElSelect
        v-model="storeId"
        class="channel-select"
        aria-label="价盘渠道"
        placeholder="选择价盘渠道"
        :disabled="saving || savingLevel || levelDialogVisible"
        @change="changeChannel"
      >
        <ElOption v-for="item in channels" :key="item.id" :label="item.name" :value="item.id" />
      </ElSelect>
      <ElButton
        v-if="!isLevelPage && channel?.id"
        class="ml-2"
        @click="
          () => {
            approvalVisible = true
            loadApprovals(1)
          }
        "
        >低价申请</ElButton
      >
      <ElEmpty v-if="!channel" description="没有可用的销售渠道" />
      <ElTable v-else-if="isLevelPage" :data="levels" row-key="id">
        <ElTableColumn prop="name" label="等级名称" min-width="180" />
        <ElTableColumn prop="sort" label="排序" width="100" />
        <ElTableColumn label="状态" width="120">
          <template #default="{ row }">
            <ElTag :type="row.status === 1 ? 'success' : 'info'">
              {{ row.status === 1 ? '启用' : '停用' }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn
          v-if="channel.manage_levels && (hasAuth('update') || hasAuth('delete'))"
          label="操作"
          width="150"
        >
          <template #default="{ row }">
            <ElButton v-if="hasAuth('update')" link type="primary" @click="openLevelForm(row)">
              编辑
            </ElButton>
            <ElButton v-if="hasAuth('delete')" link type="danger" @click="removeLevel(row)">
              删除
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div v-else class="price-layout">
        <aside class="level-panel">
          <div class="panel-title">经销商等级</div>
          <button
            v-for="level in levels"
            :key="level.id"
            type="button"
            class="level-option"
            :class="{ active: target.levelId === level.id && !target.customerId }"
            :aria-pressed="target.levelId === level.id && !target.customerId"
            @click="selectLevel(level.id)"
          >
            <span>{{ level.name }}</span>
          </button>
          <ElEmpty v-if="levels.length === 0" description="还没有价格等级" :image-size="64" />
        </aside>

        <main class="price-panel">
          <div class="customer-select">
            <ElInput
              v-model="customerKeyword"
              clearable
              placeholder="搜索客户编号或名称"
              @keyup.enter="searchCustomers"
            />
            <ElButton @click="searchCustomers">搜索客户</ElButton>
            <ElSelect
              v-model="target.customerId"
              clearable
              filterable
              :value-on-clear="0"
              placeholder="选择经销商以设置专属价"
            >
              <ElOption
                v-for="customer in customers"
                :key="customer.id"
                :label="`${customer.customer_no} ${customer.name_zh}`"
                :value="customer.id"
              />
            </ElSelect>
          </div>

          <div class="table-toolbar">
            <ElDatePicker
              v-model="priceDay"
              type="date"
              value-format="YYYY-MM-DD"
              :clearable="false"
              placeholder="价盘查询日"
              aria-label="价盘查询日"
              @change="searchProducts"
            />
            <ElInput
              v-model="keyword"
              clearable
              placeholder="搜索商品编号、货号或名称"
              @keyup.enter="searchProducts"
            />
            <ElButton type="primary" plain @click="searchProducts">搜索商品</ElButton>
            <ElButton
              v-if="canEditPrices"
              type="primary"
              :loading="saving"
              :disabled="loading || changedPrices.length === 0"
              @click="savePrices"
            >
              保存当前页价格
            </ElButton>
          </div>

          <ElTable v-loading="loading" :data="rows" row-key="product_id" height="540">
            <ElTableColumn prop="product_no" label="产品编号" width="130" />
            <ElTableColumn prop="sku_no" label="货号" width="120" />
            <ElTableColumn prop="name_zh" label="产品名称" min-width="160" show-overflow-tooltip />
            <ElTableColumn prop="spec_zh" label="规格" min-width="130" show-overflow-tooltip />
            <ElTableColumn prop="unit_code" label="单位" width="80" />
            <ElTableColumn prop="dealer_standard_price" label="标准价" width="110" />
            <ElTableColumn prop="suggested_retail_price" label="建议零售价" width="120" />
            <ElTableColumn label="覆盖价" width="150">
              <template #default="{ row }">
                <ElInput
                  v-model="row.price"
                  type="number"
                  min="0.0001"
                  step="0.0001"
                  :disabled="!canEditPrices"
                  placeholder="留空使用上级价格"
                />
              </template>
            </ElTableColumn>
            <ElTableColumn label="生效日期" width="165">
              <template #default="{ row }">
                <ElDatePicker
                  v-model="row.starts_on"
                  type="date"
                  value-format="YYYY-MM-DD"
                  :disabled="!canEditPrices || !!row.version_id"
                  clearable
                />
              </template>
            </ElTableColumn>
            <ElTableColumn label="截止日期" width="165">
              <template #default="{ row }">
                <ElDatePicker
                  v-model="row.ends_on"
                  type="date"
                  value-format="YYYY-MM-DD"
                  :disabled="!canEditPrices"
                  placeholder="长期有效"
                />
              </template>
            </ElTableColumn>
            <ElTableColumn label="查询日适用价" width="150">
              <template #default="{ row }">
                <div>{{ row.price || row.fallback_price }}</div>
                <small>{{
                  row.price
                    ? target.customerId
                      ? '经销商专属价'
                      : '等级价'
                    : row.fallback_price_source
                }}</small>
              </template>
            </ElTableColumn>
          </ElTable>
          <ElPagination
            v-model:current-page="page.page"
            v-model:page-size="page.limit"
            :total="total"
            :page-sizes="[20, 50, 100]"
            layout="total, sizes, prev, pager, next"
            @change="loadPrices"
          />
        </main>
      </div>
    </div>
    <ElDialog v-model="approvalVisible" title="门店低价申请" width="min(930px, 96vw)">
      <ElTable :data="approvals" row-key="id">
        <ElTableColumn type="expand">
          <template #default="{ row }">
            <ElTable :data="row.items">
              <ElTableColumn label="商品"
                ><template #default="{ row: item }">{{
                  item.product || item.product_id
                }}</template></ElTableColumn
              >
              <ElTableColumn label="申请专属价"
                ><template #default="{ row: item }">{{
                  item.price || '移除覆盖价'
                }}</template></ElTableColumn
              >
              <ElTableColumn prop="starts_on" label="生效日期" />
              <ElTableColumn prop="ends_on" label="截止日期" />
            </ElTable>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="customer" label="经销商" />
        <ElTableColumn label="状态">
          <template #default="{ row }">{{
            approvalStates[row.status as DealerPriceApproval['status']]
          }}</template>
        </ElTableColumn>
        <ElTableColumn prop="created_at" label="申请时间" min-width="140" />
        <ElTableColumn prop="reason" label="审核说明" />
        <ElTableColumn v-if="channel?.review_prices && hasAuth('update')" label="操作" width="115">
          <template #default="{ row }">
            <template v-if="row.status === 'PENDING'">
              <ElButton link type="primary" @click="reviewPrice(row, 'approve')">同意</ElButton>
              <ElButton link type="danger" @click="reviewPrice(row, 'reject')">拒绝</ElButton>
            </template>
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        :current-page="approvalPage"
        :page-size="20"
        :total="approvalTotal"
        layout="total, prev, pager, next"
        @current-change="loadApprovals"
      />
    </ElDialog>

    <ElDialog
      v-model="levelDialogVisible"
      :title="levelForm.id ? '编辑价格等级' : '新增价格等级'"
      width="440px"
    >
      <ElForm label-width="100px">
        <ElFormItem label="等级名称" required>
          <ElInput v-model="levelForm.name" maxlength="80" />
        </ElFormItem>
        <ElFormItem label="排序">
          <ElInputNumber v-model="levelForm.sort" :min="0" :max="999999" />
        </ElFormItem>
        <ElFormItem label="状态">
          <ElSwitch v-model="levelForm.status" :active-value="1" :inactive-value="0" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="levelDialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="savingLevel" @click="saveLevel">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import {
    deleteDealerPriceLevel,
    fetchDealerPriceLevels,
    fetchDealerPriceApprovals,
    fetchDealerPrices,
    fetchDealerPricingChannels,
    saveDealerPriceLevel,
    saveDealerPrices,
    reviewDealerPrice,
    searchDealerPricingCustomers,
    type DealerPriceLevel,
    type DealerPriceApproval,
    type DealerPricingChannel,
    type DealerPriceRow
  } from '@/api/waimao/dealer-pricing'

  defineOptions({ name: 'WaimaoDealerPricing' })

  const { hasAuth } = useAuth()
  const route = useRoute()
  const isLevelPage = computed(() => route.meta.dmsSection === 'customer-levels')
  const channels = ref<DealerPricingChannel[]>([])
  const storeId = ref<number>()
  const channel = computed(() => channels.value.find((item) => item.id === storeId.value))
  const levels = ref<DealerPriceLevel[]>([])
  const customers = ref<Array<{ id: number; name_zh: string; customer_no: string }>>([])
  const rows = ref<Array<DealerPriceRow & { original: [string, string | null, string | null] }>>([])
  const changedPrices = computed(() =>
    rows.value.filter(
      (row) =>
        row.price !== row.original[0] ||
        row.starts_on !== row.original[1] ||
        row.ends_on !== row.original[2]
    )
  )
  const page = reactive({ page: 1, limit: 20 })
  const target = reactive({ levelId: 0, customerId: 0 })
  const levelForm = reactive<DealerPriceLevel>({ id: 0, name: '', sort: 0, status: 1 })
  const customerKeyword = ref('')
  const keyword = ref('')
  const priceDay = ref(new Intl.DateTimeFormat('sv-SE').format(new Date()))
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const savingLevel = ref(false)
  const approvalVisible = ref(false)
  const approvalPage = ref(1)
  const approvalTotal = ref(0)
  const approvals = ref<DealerPriceApproval[]>([])
  const approvalStates = { PENDING: '待审核', APPROVED: '已通过', REJECTED: '已拒绝' }
  const levelDialogVisible = ref(false)
  const canEditPrices = computed(
    () =>
      hasAuth('update') &&
      (target.customerId ? channel.value?.customer_pricing_enabled : channel.value?.manage_levels)
  )
  let priceRequest = 0

  const loadLevels = async () => {
    const id = storeId.value!
    const result = await fetchDealerPriceLevels(id)
    if (id !== storeId.value) return
    levels.value = result.items
    if (!isLevelPage.value && !target.levelId && levels.value.length > 0) {
      target.levelId = levels.value[0].id
    }
  }

  const searchCustomers = async () => {
    const id = storeId.value!
    const result = await searchDealerPricingCustomers({
      store_id: id,
      page: 1,
      limit: 50,
      keyword: customerKeyword.value.trim()
    })
    if (id === storeId.value) customers.value = result.records
  }

  const loadPrices = async () => {
    const requestId = ++priceRequest
    rows.value = []
    if (!target.customerId && !target.levelId) {
      loading.value = false
      total.value = 0
      return
    }
    loading.value = true
    try {
      const result = await fetchDealerPrices({
        ...page,
        store_id: storeId.value!,
        keyword: keyword.value.trim(),
        level_id: target.customerId ? 0 : target.levelId,
        customer_id: target.customerId,
        on: priceDay.value
      })
      if (requestId !== priceRequest) return
      rows.value = result.records.map((row) => ({
        ...row,
        starts_on: row.starts_on ?? priceDay.value,
        ends_on: row.ends_on === '9999-12-31' ? null : row.ends_on,
        original: [
          row.price,
          row.starts_on ?? priceDay.value,
          row.ends_on === '9999-12-31' ? null : row.ends_on
        ]
      }))
      total.value = result.total
    } finally {
      if (requestId === priceRequest) loading.value = false
    }
  }

  const selectLevel = (id: number) => {
    target.levelId = id
    target.customerId = 0
    page.page = 1
  }

  const searchProducts = () => {
    page.page = 1
    loadPrices()
  }

  const openLevelForm = (level?: DealerPriceLevel) => {
    Object.assign(levelForm, level || { id: 0, name: '', sort: 0, status: 1 })
    levelDialogVisible.value = true
  }

  const saveLevel = async () => {
    if (!levelForm.name.trim()) {
      ElMessage.warning('请输入等级名称')
      return
    }
    savingLevel.value = true
    try {
      await saveDealerPriceLevel({ ...levelForm, store_id: storeId.value! })
      levelDialogVisible.value = false
      await loadLevels()
      ElMessage.success('经销商等级已保存')
    } finally {
      savingLevel.value = false
    }
  }

  const removeLevel = async (level: DealerPriceLevel) => {
    const id = storeId.value!
    try {
      await ElMessageBox.confirm(`删除等级“${level.name}”？`, '确认删除', { type: 'warning' })
    } catch {
      return
    }
    await deleteDealerPriceLevel(level.id, id)
    if (id !== storeId.value) return
    await loadLevels()
    ElMessage.success('经销商等级已删除')
  }

  const savePrices = async () => {
    if (!canEditPrices.value || loading.value || changedPrices.value.length === 0) return
    saving.value = true
    try {
      const result = await saveDealerPrices({
        store_id: storeId.value!,
        level_id: target.customerId ? 0 : target.levelId,
        customer_id: target.customerId,
        items: changedPrices.value.map(({ product_id, price, version_id, starts_on, ends_on }) => ({
          product_id,
          price,
          version_id,
          starts_on,
          ends_on: ends_on ?? '9999-12-31'
        }))
      })
      ElMessage.success(
        result.approval_id
          ? `低价申请 ${result.approval_id} 已提交`
          : `已保存 ${result.saved_count} 条价格`
      )
      await loadPrices()
    } finally {
      saving.value = false
    }
  }

  async function loadApprovals(next: number) {
    const store = storeId.value!
    const result = await fetchDealerPriceApprovals(store, next)
    if (store === storeId.value) {
      approvals.value = result.records
      approvalPage.value = result.current
      approvalTotal.value = result.total
    }
  }

  async function reviewPrice(row: DealerPriceApproval, decision: 'approve' | 'reject') {
    const result = await ElMessageBox.prompt('填写审核说明', '审核门店低价申请', {
      inputValidator: (value) => !!value?.trim() || '请输入审核说明'
    }).catch(() => undefined)
    if (result) {
      await reviewDealerPrice(row.id, decision, result.value)
      await Promise.all([loadApprovals(approvalPage.value), loadPrices()])
      ElMessage.success('审核结果已保存')
    }
  }

  watch(
    () => [target.customerId, target.levelId],
    () => {
      if (isLevelPage.value) return
      if (target.customerId) target.levelId = 0
      page.page = 1
      loadPrices()
    }
  )

  const changeChannel = async () => {
    if (isLevelPage.value) {
      levels.value = []
      await loadLevels()
      return
    }
    target.customerId = 0
    target.levelId = 0
    customerKeyword.value = ''
    keyword.value = ''
    page.page = 1
    levels.value = []
    customers.value = []
    await loadPrices()
    await Promise.all([loadLevels(), searchCustomers()])
  }

  onMounted(async () => {
    channels.value = (await fetchDealerPricingChannels()).items
    if (channels.value.length > 0) {
      storeId.value = channels.value[0].id
      await changeChannel()
    }
  })
</script>

<style scoped lang="scss">
  .dealer-pricing-page {
    padding: 16px;
  }

  .page-panel {
    padding: 20px;
    background: var(--el-bg-color);
    border-radius: 10px;
  }

  .page-head,
  .customer-select,
  .table-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .page-head {
    justify-content: space-between;
    margin-bottom: 20px;
  }

  .channel-select {
    width: 240px;
    margin-bottom: 16px;
  }

  h1 {
    margin: 0 0 6px;
    font-size: 20px;
  }

  .price-panel small {
    color: var(--el-text-color-secondary);
  }

  .price-layout {
    display: grid;
    grid-template-columns: 250px minmax(0, 1fr);
    gap: 20px;
  }

  .level-panel {
    padding-right: 14px;
    border-right: 1px solid var(--el-border-color-lighter);
  }

  .panel-title {
    margin-bottom: 10px;
    font-weight: 600;
  }

  .level-option {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    padding: 10px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--el-text-color-primary);
    text-align: left;
    cursor: pointer;
  }

  .level-option.active {
    background: var(--el-color-primary-light-9);
    color: var(--el-color-primary);
  }

  .customer-select {
    margin-bottom: 12px;
  }

  .customer-select .el-input {
    max-width: 220px;
  }

  .customer-select .el-select {
    min-width: 300px;
  }

  .table-toolbar {
    margin-bottom: 12px;
  }

  .table-toolbar .el-input {
    max-width: 280px;
    margin-right: auto;
  }

  .el-pagination {
    justify-content: flex-end;
    margin-top: 16px;
  }

  @media (max-width: 900px) {
    .price-layout {
      grid-template-columns: 1fr;
    }

    .level-panel {
      padding-right: 0;
      border-right: 0;
    }

    .customer-select,
    .table-toolbar {
      flex-wrap: wrap;
    }
  }
</style>
