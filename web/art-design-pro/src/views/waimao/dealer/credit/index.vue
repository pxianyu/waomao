<template>
  <section class="page-panel">
    <div class="page-head">
      <div>
        <h2>客户授信</h2>
        <p>按经销商和实际收款账套管理账期额度、占用及逾期拦截。</p>
      </div>
    </div>

    <ElForm inline class="mb-4" @submit.prevent="search">
      <ElFormItem label="经营渠道">
        <ElSelect v-model="storeId" class="!w-56" @change="search">
          <ElOption
            v-for="channel in channels"
            :key="channel.id"
            :label="channel.name"
            :value="channel.id"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="经销商">
        <ElInput
          v-model="keyword"
          clearable
          placeholder="名称或编号"
          @keyup.enter="search"
          @clear="search"
        />
      </ElFormItem>
      <ElFormItem>
        <ElButton type="primary" @click="search">查询</ElButton>
      </ElFormItem>
    </ElForm>

    <ElTable v-loading="loading" :data="rows" row-key="customer_id" border>
      <ElTableColumn prop="customer_no" label="经销商编号" min-width="140" />
      <ElTableColumn prop="customer_name" label="经销商" min-width="180" />
      <ElTableColumn label="经营账套" min-width="130">
        <template #default="{ row }">{{
          row.accounting_store_id
            ? channels.find((item) => item.id === row.accounting_store_id)?.name || '独立门店'
            : '厂家账套'
        }}</template>
      </ElTableColumn>
      <ElTableColumn label="授信状态" width="110">
        <template #default="{ row }"
          ><ElTag :type="row.enabled ? 'success' : 'info'">{{
            row.enabled ? '已启用' : '未启用'
          }}</ElTag></template
        >
      </ElTableColumn>
      <ElTableColumn label="账期" width="100">
        <template #default="{ row }">{{
          row.enabled ? `Net ${row.payment_terms_days}` : '—'
        }}</template>
      </ElTableColumn>
      <ElTableColumn label="授信额度" min-width="130">
        <template #default="{ row }">¥{{ money(row.credit_limit) }}</template>
      </ElTableColumn>
      <ElTableColumn label="待履约" min-width="130">
        <template #default="{ row }">¥{{ money(row.pending_amount) }}</template>
      </ElTableColumn>
      <ElTableColumn label="未清应收" min-width="130">
        <template #default="{ row }">¥{{ money(row.receivable_amount) }}</template>
      </ElTableColumn>
      <ElTableColumn label="可用额度" min-width="130">
        <template #default="{ row }"
          ><span :class="Number(row.available_amount) < 0 ? 'text-danger' : 'font-semibold'"
            >¥{{ money(row.available_amount) }}</span
          ></template
        >
      </ElTableColumn>
      <ElTableColumn label="逾期" width="110">
        <template #default="{ row }"
          ><ElTag :type="Number(row.overdue_amount) > 0 ? 'danger' : 'success'">{{
            Number(row.overdue_amount) > 0 ? `¥${money(row.overdue_amount)}` : '无'
          }}</ElTag></template
        >
      </ElTableColumn>
      <ElTableColumn label="逾期阻断" width="110">
        <template #default="{ row }">{{
          row.enabled ? (row.block_overdue ? '开启' : '关闭') : '—'
        }}</template>
      </ElTableColumn>
      <ElTableColumn v-if="canUpdate" label="操作" width="100" fixed="right">
        <template #default="{ row }"
          ><ElButton link type="primary" @click="edit(row)">设置</ElButton></template
        >
      </ElTableColumn>
    </ElTable>

    <div class="mt-4 flex justify-end">
      <ElPagination
        v-model:current-page="page"
        v-model:page-size="limit"
        :total="total"
        :page-sizes="[10, 20, 50]"
        layout="total, sizes, prev, pager, next"
        @change="load"
      />
    </div>

    <ElDialog v-model="dialogVisible" title="授信政策" width="min(520px, 94vw)">
      <div class="mb-4 text-sm text-muted"
        >{{ activeCustomer?.customer_name }} ·
        {{ channels.find((item) => item.id === storeId)?.name }}</div
      >
      <ElForm label-width="115px">
        <ElFormItem label="启用账期">
          <ElSwitch v-model="form.enabled" />
        </ElFormItem>
        <ElFormItem label="授信额度">
          <ElInput v-model="form.credit_limit" inputmode="decimal"
            ><template #append>元</template></ElInput
          >
        </ElFormItem>
        <ElFormItem label="账期天数">
          <ElInputNumber v-model="form.payment_terms_days" :min="1" :max="65535" :precision="0" />
          <span class="ml-2 text-sm text-muted">发货后到期</span>
        </ElFormItem>
        <ElFormItem label="逾期阻断">
          <ElSwitch v-model="form.block_overdue" />
          <span class="ml-2 text-sm text-muted">有未清逾期应收时禁止新订单和确认订单</span>
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="save">保存政策</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import type { DealerCreditChannel, DealerCreditRow } from '@/api/waimao/dealer-credit'
  import {
    fetchDealerCredit,
    fetchDealerCreditChannels,
    saveDealerCredit
  } from '@/api/waimao/dealer-credit'
  import { useAuth } from '@/hooks/core/useAuth'

  defineOptions({ name: 'WaimaoDealerCredit' })

  const { hasAuth } = useAuth()
  const canUpdate = computed(() => hasAuth('update'))
  const channels = ref<DealerCreditChannel[]>([])
  const rows = ref<DealerCreditRow[]>([])
  const storeId = ref<number>(-1)
  const keyword = ref('')
  const page = ref(1)
  const limit = ref(20)
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const dialogVisible = ref(false)
  const activeCustomer = ref<DealerCreditRow>()
  const form = reactive({
    enabled: false,
    credit_limit: '0.0000',
    payment_terms_days: 30,
    block_overdue: false
  })

  const money = (value: string) =>
    Number(value).toLocaleString('zh-CN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

  async function load() {
    if (storeId.value < 0) return
    loading.value = true
    try {
      const result = await fetchDealerCredit({
        store_id: storeId.value,
        page: page.value,
        limit: limit.value,
        keyword: keyword.value.trim()
      })
      rows.value = result.items
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function search() {
    page.value = 1
    load()
  }

  function edit(row: DealerCreditRow) {
    activeCustomer.value = row
    Object.assign(form, {
      enabled: !!row.enabled,
      credit_limit: row.credit_limit,
      payment_terms_days: row.payment_terms_days,
      block_overdue: !!row.block_overdue
    })
    dialogVisible.value = true
  }

  async function save() {
    if (!activeCustomer.value) return
    saving.value = true
    try {
      await saveDealerCredit({
        store_id: storeId.value,
        customer_id: activeCustomer.value.customer_id,
        enabled: Number(form.enabled),
        credit_limit: form.credit_limit,
        payment_terms_days: form.payment_terms_days,
        block_overdue: Number(form.block_overdue)
      })
      dialogVisible.value = false
      await load()
    } finally {
      saving.value = false
    }
  }

  onMounted(async () => {
    channels.value = (await fetchDealerCreditChannels()).items
    if (channels.value.length > 0) {
      storeId.value = channels.value[0].id
      await load()
    }
  })
</script>

<style scoped>
  .text-danger {
    color: var(--el-color-danger);
  }

  .text-muted {
    color: var(--el-text-color-secondary);
  }
</style>
