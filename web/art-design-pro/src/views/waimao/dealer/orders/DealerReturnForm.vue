<template>
  <ElDialog
    v-model="visible"
    title="新增售后"
    width="min(700px, 96vw)"
    :close-on-click-modal="false"
  >
    <ElForm label-width="92px" :disabled="saving">
      <ElFormItem label="原订单" required>
        <ElSelect
          v-model="orderId"
          filterable
          remote
          :remote-method="searchOrders"
          :loading="loadingOrders"
          placeholder="搜索订单号或经销商"
          @change="selectOrder"
        >
          <ElOption
            v-for="order in orders"
            :key="order.id"
            :value="order.id"
            :label="`${order.sales_no} · ${order.customer}`"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="发货批次" required>
        <ElSelect
          v-model="shipmentId"
          :disabled="!orderId"
          :loading="loadingShipments"
          placeholder="选择发货批次"
          @change="selectShipment"
        >
          <ElOption
            v-for="shipment in shipments"
            :key="shipment.id"
            :value="shipment.id"
            :label="`批次 ${shipment.id} · ${shipment.received_at ? '已签收' : '待签收'} · ${shipment.created_at}`"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="售后类型" required>
        <ElSelect v-model="kind" :disabled="!shipmentId">
          <ElOption
            v-for="option in kinds"
            :key="option.value"
            :value="option.value"
            :label="option.label"
            :disabled="option.requiresReceipt && !selectedShipment?.received_at"
          />
        </ElSelect>
      </ElFormItem>
      <ElTable v-if="shipmentId" :data="lines" empty-text="本批次没有剩余可售后商品" row-key="id">
        <ElTableColumn prop="name_zh" label="商品" />
        <ElTableColumn prop="unit_code" label="单位" width="80" />
        <ElTableColumn prop="remaining" label="可申请" width="90" />
        <ElTableColumn label="申请数量" width="160">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.quantity"
              :min="0"
              :max="row.remaining"
              :precision="0"
              :disabled="saving"
              :aria-label="`${row.name_zh} 申请数量`"
            />
          </template>
        </ElTableColumn>
      </ElTable>
      <ElFormItem class="mt-4" label="申请原因" required>
        <ElInput
          v-model.trim="reason"
          type="textarea"
          :rows="3"
          maxlength="500"
          show-word-limit
          placeholder="填写代客申请原因"
        />
      </ElFormItem>
    </ElForm>
    <template #footer>
      <ElButton :disabled="saving" @click="visible = false">取消</ElButton>
      <ElButton
        type="primary"
        :disabled="!kind || !reason || !lines.some((line) => line.quantity > 0)"
        :loading="saving"
        @click="save"
        >提交售后</ElButton
      >
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import { ElMessage } from 'element-plus'
  import type { DealerQuoteItem } from '@/api/waimao/dealer-quotation'
  import request from '@/utils/http'

  type ShipmentItem = Pick<
    DealerQuoteItem,
    'id' | 'name_zh' | 'unit_code' | 'quantity' | 'gift_quantity'
  >
  interface Shipment {
    id: number
    created_at: string
    received_at: string | null
    items: ShipmentItem[]
  }
  interface OrderOption {
    id: number
    sales_no: string
    customer: string
  }
  const props = defineProps<{ order?: OrderOption }>()
  const visible = defineModel<boolean>({ required: true })
  const emit = defineEmits<{ saved: [] }>()
  const orderId = ref(props.order?.id)
  const shipmentId = ref<number>()
  const orders = ref<OrderOption[]>(props.order ? [props.order] : [])
  const shipments = ref<Shipment[]>([])
  const returns = ref<Array<{ shipment_id: number; status: string; items: ShipmentItem[] }>>([])
  const lines = ref<Array<ShipmentItem & { remaining: number }>>([])
  const kinds = [
    { value: 'RETURN', label: '常规退货', requiresReceipt: true },
    { value: 'QUALITY', label: '质量退货', requiresReceipt: true },
    { value: 'REFUND_ONLY', label: '仅退款', requiresReceipt: true },
    { value: 'EXCHANGE', label: '换货', requiresReceipt: true },
    { value: 'SHORT', label: '少发补货', requiresReceipt: false },
    { value: 'DAMAGED', label: '破损补发', requiresReceipt: false }
  ]
  const selectedShipment = computed(() =>
    shipments.value.find((shipment) => shipment.id === shipmentId.value)
  )
  const kind = ref('')
  const reason = ref('')
  const loadingOrders = ref(false)
  const loadingShipments = ref(false)
  const saving = ref(false)
  const requestId = crypto.randomUUID()
  let searchRevision = 0

  /** 搜索具备发货记录的订单，快速输入时只应用最新结果。 */
  async function searchOrders(keyword: string) {
    const revision = ++searchRevision
    loadingOrders.value = true
    try {
      const result = await request.get<Api.Common.PaginatedResponse<OrderOption>>({
        url: '/api/dealer-orders',
        params: { shipped: '1', keyword, limit: 30 }
      })
      if (revision === searchRevision) orders.value = result.records
    } finally {
      if (revision === searchRevision) loadingOrders.value = false
    }
  }

  /** 同时加载批次及该订单的售后占用，切换订单时丢弃旧响应。 */
  async function selectOrder(id: number) {
    shipmentId.value = undefined
    shipments.value = []
    lines.value = []
    kind.value = ''
    loadingShipments.value = true
    try {
      const [shipping, afterSales] = await Promise.all([
        request.get<{ items: Shipment[] }>({ url: '/api/dealer-orders/shipments', params: { id } }),
        request.get<{ items: typeof returns.value }>({
          url: '/api/dealer-orders/returns',
          params: { order_id: id }
        })
      ])
      if (orderId.value !== id) return
      shipments.value = shipping.items
      returns.value = afterSales.items
    } finally {
      if (orderId.value === id) loadingShipments.value = false
    }
  }

  /** 显示当前批次尚可申请的数量，服务端提交时重新核算。 */
  function selectShipment() {
    const shipment = selectedShipment.value!
    const occupied = new Map<number, number>()
    for (const item of returns.value) {
      if (item.shipment_id !== shipment.id || item.status === 'REJECTED') continue
      for (const line of item.items) {
        occupied.set(line.id, (occupied.get(line.id) ?? 0) + line.quantity)
      }
    }
    kind.value = shipment.received_at ? 'RETURN' : 'SHORT'
    lines.value = shipment.items
      .map((line) => ({
        ...line,
        remaining: line.quantity - (line.gift_quantity ?? 0) - (occupied.get(line.id) ?? 0),
        quantity: 0
      }))
      .filter((line) => line.remaining > 0)
  }

  /** 以当前登录员工提交，重复提交复用同一请求号。 */
  async function save() {
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-orders/returns',
        data: {
          order_id: orderId.value,
          shipment_id: shipmentId.value,
          kind: kind.value,
          reason: reason.value,
          request_id: requestId,
          items: lines.value
            .filter((line) => line.quantity > 0)
            .map((line) => ({ product_id: line.id, quantity: line.quantity }))
        }
      })
      ElMessage.success('售后申请已提交')
      visible.value = false
      emit('saved')
    } finally {
      saving.value = false
    }
  }

  onMounted(() => (props.order ? selectOrder(props.order.id) : searchOrders('')))
</script>
