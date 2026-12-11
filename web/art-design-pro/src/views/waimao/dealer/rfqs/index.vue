<template>
  <div class="m-4">
    <ElCard>
      <template #header>
        <div class="flex items-center justify-between">
          <h1 class="text-lg font-semibold">询价中心</h1>
          <ElButton v-if="current" @click="current = undefined">返回列表</ElButton>
        </div>
      </template>

      <template v-if="!current">
        <div class="mb-4 flex flex-wrap gap-2">
          <ElInput
            v-model="keyword"
            clearable
            placeholder="询价编号、采购单号或需求说明"
            class="!w-72"
            @keyup.enter="search"
          />
          <ElSelect v-model="status" class="!w-36" aria-label="询价状态" @change="search">
            <ElOption label="全部状态" value="" />
            <ElOption
              v-for="(label, value) in statuses"
              :key="value"
              :label="label"
              :value="value"
            />
          </ElSelect>
          <ElSelect v-model="storeId" class="!w-44" aria-label="接单渠道" @change="search">
            <ElOption label="全部授权渠道" :value="-1" />
            <ElOption
              v-for="channel in channels"
              :key="channel.id"
              :label="channel.name"
              :value="channel.id"
            />
          </ElSelect>
          <ElButton type="primary" @click="search">查询</ElButton>
          <ElButton @click="reset">重置</ElButton>
        </div>
        <ElTable v-loading="loading" :data="rows" row-key="id">
          <ElTableColumn prop="id" label="询价编号" width="110" />
          <ElTableColumn prop="customer_id" label="经销商 ID" width="110" />
          <ElTableColumn label="接单渠道" width="130">
            <template #default="{ row }">{{ channelName(row.store_id) }}</template>
          </ElTableColumn>
          <ElTableColumn label="商品" min-width="230">
            <template #default="{ row }">
              <div v-for="item in row.items" :key="item.product_id"
                >{{ item.name_zh }} · {{ item.quantity }} {{ item.unit_code }}</div
              >
            </template>
          </ElTableColumn>
          <ElTableColumn prop="customer_po_no" label="采购单号" min-width="140" />
          <ElTableColumn prop="requested_date" label="期望交期" width="120" />
          <ElTableColumn label="状态" width="100">
            <template #default="{ row }"
              ><ElTag :type="statusTypes[statusCode(row.status)]">{{
                statuses[statusCode(row.status)]
              }}</ElTag></template
            >
          </ElTableColumn>
          <ElTableColumn label="更新时间" prop="updated_at" min-width="160" />
          <ElTableColumn label="操作" width="100" fixed="right">
            <template #default="{ row }"
              ><ElButton link type="primary" @click="open(row.id)">处理</ElButton></template
            >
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
      </template>

      <template v-else>
        <div v-loading="loading" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
          <div class="space-y-4">
            <ElDescriptions title="询价资料" :column="2" border>
              <ElDescriptionsItem label="询价编号">#{{ current.id }}</ElDescriptionsItem>
              <ElDescriptionsItem label="状态"
                ><ElTag :type="statusTypes[current.status]">{{
                  statuses[current.status]
                }}</ElTag></ElDescriptionsItem
              >
              <ElDescriptionsItem label="经销商">{{
                current.current_quote?.customer || `客户 #${current.customer_id}`
              }}</ElDescriptionsItem>
              <ElDescriptionsItem label="接单渠道">{{
                current.current_quote?.channel || channelName(current.store_id)
              }}</ElDescriptionsItem>
              <ElDescriptionsItem label="采购单号">{{
                current.customer_po_no || '—'
              }}</ElDescriptionsItem>
              <ElDescriptionsItem label="期望交期">{{
                current.requested_date || '—'
              }}</ElDescriptionsItem>
              <ElDescriptionsItem label="交付地点" :span="2">{{
                current.delivery_location || '—'
              }}</ElDescriptionsItem>
              <ElDescriptionsItem label="需求说明" :span="2">{{
                current.requirement || '—'
              }}</ElDescriptionsItem>
            </ElDescriptions>

            <ElCard shadow="never">
              <template #header>询价商品</template>
              <ElTable :data="current.items" row-key="product_id">
                <ElTableColumn prop="product_no" label="商品编号" width="130" />
                <ElTableColumn label="商品 / SKU" min-width="180">
                  <template #default="{ row }"
                    >{{ row.name_zh
                    }}<div class="text-xs text-gray-500"
                      >{{ row.sku_no }} {{ row.spec_zh }}</div
                    ></template
                  >
                </ElTableColumn>
                <ElTableColumn prop="quantity" label="询价数量" width="110" />
                <ElTableColumn prop="unit_code" label="单位" width="80" />
                <ElTableColumn label="当前供货价" width="140" align="right">
                  <template #default="{ row }">¥{{ row.unit_price || '—' }}</template>
                </ElTableColumn>
                <ElTableColumn v-if="canQuote" label="正式报价单价" width="160">
                  <template #default="{ row }"
                    ><ElInput v-model="prices[row.product_id]" inputmode="decimal"
                  /></template>
                </ElTableColumn>
              </ElTable>
            </ElCard>

            <ElCard shadow="never">
              <template #header>沟通与报价版本</template>
              <ElTimeline v-if="current.messages?.length">
                <ElTimelineItem
                  v-for="item in current.messages"
                  :key="item.id"
                  :timestamp="item.created_at"
                  placement="top"
                >
                  <strong>{{
                    item.kind === 'QUOTE'
                      ? `正式报价 v${item.version}`
                      : item.actor_type === 'DEALER'
                        ? '经销商留言'
                        : '厂家回复'
                  }}</strong>
                  <p v-if="item.message" class="my-1 whitespace-pre-wrap">{{ item.message }}</p>
                  <div v-if="item.snapshot" class="text-sm text-gray-500"
                    >报价单 #{{ item.quote_id }} · ¥{{ item.snapshot.total }}</div
                  >
                </ElTimelineItem>
              </ElTimeline>
              <ElEmpty v-else description="暂无沟通记录" />
              <ElInput
                v-if="canMessage"
                v-model="message"
                type="textarea"
                :rows="3"
                maxlength="2000"
                show-word-limit
                placeholder="回复经销商，说明价格或交期"
              />
              <ElButton
                v-if="canMessage"
                class="mt-3"
                :loading="saving"
                :disabled="!message.trim()"
                @click="sendMessage"
                >发送回复</ElButton
              >
            </ElCard>
          </div>

          <div class="space-y-4">
            <ElCard v-if="current.current_quote" shadow="never">
              <template #header>当前正式报价 · 第 {{ current.quote_version }} 版</template>
              <div class="mb-2 font-medium"
                >{{ current.current_quote.quotation_no }} ·
                {{ current.current_quote.valid_until }} 到期</div
              >
              <div
                v-for="item in current.current_quote.items"
                :key="item.id"
                class="flex justify-between border-b py-2 text-sm"
              >
                <span>{{ item.name_zh }} × {{ item.quantity }}</span
                ><span>¥{{ item.amount }}</span>
              </div>
              <div class="mt-3 flex justify-between font-semibold"
                ><span>含税合计</span><span>¥{{ current.current_quote.final_amount }}</span></div
              >
              <p class="mt-2 whitespace-pre-wrap text-sm text-gray-500">{{
                current.current_quote.remark
              }}</p>
            </ElCard>

            <ElCard v-if="canQuote" shadow="never">
              <template #header>{{
                current.quote_id ? '发送新报价版本' : '生成正式报价'
              }}</template>
              <ElForm label-position="top">
                <ElFormItem label="报价有效期" required
                  ><ElDatePicker v-model="validUntil" value-format="YYYY-MM-DD"
                /></ElFormItem>
                <ElFormItem label="报价说明"
                  ><ElInput v-model="terms" type="textarea" :rows="3" maxlength="3000"
                /></ElFormItem>
              </ElForm>
              <ElButton
                type="primary"
                :loading="saving"
                :disabled="!validUntil || current.items.some((item) => !prices[item.product_id])"
                @click="sendQuote"
                >保存并发布正式报价</ElButton
              >
            </ElCard>

            <ElCard v-if="current.order_id" shadow="never">
              <template #header>关联订货单</template>
              <div>订单 #{{ current.order_id }}</div>
            </ElCard>
            <ElButton
              v-if="canUpdate && !['CLOSED', 'CONVERTED'].includes(current.status)"
              type="danger"
              plain
              :loading="saving"
              @click="closeRfq"
              >关闭询价</ElButton
            >
          </div>
        </div>
      </template>
    </ElCard>
  </div>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useUserStore } from '@/store/modules/user'
  import {
    closeDealerRfq,
    fetchDealerRfq,
    fetchDealerRfqMeta,
    fetchDealerRfqs,
    saveDealerRfqQuote,
    sendDealerRfqMessage,
    type DealerRfq
  } from '@/api/waimao/dealer-rfqs'

  defineOptions({ name: 'WaimaoDealerRfqs' })
  const { hasAuth } = useAuth()
  const userStore = useUserStore()
  const rows = ref<DealerRfq[]>([])
  const current = ref<DealerRfq>()
  const channels = ref<Array<{ id: number; name: string }>>([])
  const page = ref(1)
  const total = ref(0)
  const keyword = ref('')
  const status = ref('')
  const storeId = ref(-1)
  const loading = ref(false)
  const saving = ref(false)
  const message = ref('')
  const validUntil = ref('')
  const terms = ref('')
  const prices = reactive<Record<number, string>>({})
  const statuses: Record<DealerRfq['status'], string> = {
    PENDING: '待报价',
    QUOTED: '已报价',
    NEGOTIATING: '协商中',
    CONVERTED: '已转单',
    EXPIRED: '已过期',
    CLOSED: '已关闭'
  }
  const statusTypes: Record<string, 'warning' | 'success' | 'info' | 'danger'> = {
    PENDING: 'warning',
    QUOTED: 'success',
    NEGOTIATING: 'warning',
    CONVERTED: 'info',
    EXPIRED: 'danger',
    CLOSED: 'info'
  }
  const canUpdate = computed(() => hasAuth('update'))
  const canMessage = computed(
    () =>
      canUpdate.value && !!current.value && !['CLOSED', 'CONVERTED'].includes(current.value.status)
  )
  const canPublishQuote = computed(() =>
    userStore.getUserInfo.permissions?.some(
      (permission) =>
        permission === '*' ||
        permission === 'waimao.page.dealer_quotes.publish' ||
        permission === 'waimao.page.dealer_quotes.approve'
    )
  )
  const canQuote = computed(
    () =>
      hasAuth('create') &&
      canPublishQuote.value &&
      current.value?.current_quote?.status !== 'ACCEPTED' &&
      ['PENDING', 'QUOTED', 'NEGOTIATING', 'EXPIRED'].includes(current.value?.status || '')
  )

  function statusCode(status: string): DealerRfq['status'] {
    return status as DealerRfq['status']
  }

  function channelName(id: number) {
    return id === 0
      ? '厂家直营'
      : channels.value.find((channel) => channel.id === id)?.name || `渠道 #${id}`
  }

  async function load() {
    loading.value = true
    try {
      const result = await fetchDealerRfqs({
        page: page.value,
        limit: 20,
        status: status.value,
        keyword: keyword.value.trim(),
        store_id: storeId.value
      })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  async function search() {
    page.value = 1
    await load()
  }

  async function reset() {
    keyword.value = ''
    status.value = ''
    storeId.value = -1
    await search()
  }

  async function open(id: number) {
    current.value = (await fetchDealerRfq(id)).rfq
    validUntil.value =
      (current.value.status !== 'EXPIRED' && current.value.current_quote?.valid_until) ||
      new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10)
    terms.value = current.value.current_quote?.remark || current.value.requirement || ''
    for (const item of current.value.items) prices[item.product_id] = item.unit_price || ''
  }

  async function sendMessage() {
    if (!current.value || !message.value.trim()) return
    saving.value = true
    try {
      await sendDealerRfqMessage(current.value.id, message.value.trim())
      message.value = ''
      await open(current.value.id)
      ElMessage.success('回复已发送')
    } finally {
      saving.value = false
    }
  }

  async function sendQuote() {
    if (!current.value) return
    saving.value = true
    try {
      await saveDealerRfqQuote({
        id: current.value.id,
        valid_until: validUntil.value,
        terms: terms.value,
        items: current.value.items.map((item) => ({
          product_id: item.product_id,
          unit_price: prices[item.product_id]
        }))
      })
      await open(current.value.id)
      await load()
      ElMessage.success('正式报价已发布，经销商可接受后转订货单')
    } finally {
      saving.value = false
    }
  }

  async function closeRfq() {
    if (!current.value) return
    await ElMessageBox.confirm(`关闭询价 #${current.value.id}？`, '确认关闭', { type: 'warning' })
    saving.value = true
    try {
      await closeDealerRfq(current.value.id)
      current.value = undefined
      await load()
      ElMessage.success('询价已关闭')
    } finally {
      saving.value = false
    }
  }

  onMounted(async () => {
    channels.value = (await fetchDealerRfqMeta({})).channels || []
    await load()
  })
</script>
