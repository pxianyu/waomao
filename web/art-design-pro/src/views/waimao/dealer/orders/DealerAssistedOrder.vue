<template>
  <component
    :is="importPage ? ElCard : ElDialog"
    v-model="visible"
    :title="
      exchange
        ? `登记换出订单 · 售后 #${exchange.returnId}`
        : quote
          ? `按报价代客下单 · ${quote.quotation_no}`
          : '代客下单'
    "
    width="min(800px, 96vw)"
    :class="{ 'm-4': importPage }"
    @closed="preview = undefined"
  >
    <template v-if="importPage" #header>
      <h1 class="text-xl font-semibold">采购单识别</h1>
    </template>
    <ElForm v-show="!preview" label-width="95px" :disabled="busy" @submit.prevent>
      <ElFormItem label="接单渠道" required>
        <ElSelect
          v-model="form.store_id"
          placeholder="选择接单渠道"
          :empty-values="[-1]"
          :disabled="channels.length === 1 || !!quote || !!reorder || !!exchange"
          @change="changeChannel"
        >
          <ElOption
            v-for="channel in channels"
            :key="channel.id"
            :value="channel.id"
            :label="channel.name"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="经销商" required>
        <ElSelect
          v-model="form.customer_id"
          placeholder="搜索经销商"
          :empty-values="[0]"
          :disabled="form.store_id < 0 || !!assignedCustomer"
          filterable
          remote
          :remote-method="searchCustomers"
          @change="changeCustomer"
        >
          <ElOption
            v-for="customer in customers"
            :key="customer.id"
            :value="customer.id"
            :label="
              customer.name_zh +
              ' · ' +
              customer.customer_no +
              (customer.is_temporary_transfer ? '（临时调货）' : '')
            "
          />
        </ElSelect>
        <ElTag
          v-if="selectedCustomer?.is_temporary_transfer"
          type="warning"
          size="small"
          class="mt-2"
        >
          非本店直属经销商，本次代客下单将标记为「临时调货」
        </ElTag>
      </ElFormItem>
      <ElFormItem v-if="importPage && form.customer_id && !importApplied" label="采购单明细">
        <div class="w-full">
          <div class="mb-2 flex flex-wrap items-center gap-2">
            <input
              ref="orderPicker"
              type="file"
              hidden
              accept=".xlsx,.csv,.txt,.tsv,.pdf,.png,.jpg,.jpeg"
              :disabled="busy"
              @change="chooseImportFile"
            />
            <ElButton type="primary" plain :loading="reading" @click="orderPicker?.click()">
              {{
                reading ? '正在本地识别' : sourceFile || recognition ? '更换采购单' : '上传采购单'
              }}
            </ElButton>
            <ElButton link :icon="Download" @click="downloadTemplate">下载导入模板</ElButton>
            <ElButton
              v-if="products.length && !sourceFile && !importText"
              link
              @click="fillImportExample"
              >填入示例</ElButton
            >
            <span v-if="sourceFile || recognition" class="text-sm break-all" role="status">{{
              sourceFile?.name || recognition
            }}</span>
            <ElButton v-if="sourceFile || recognition" link @click="clearImportFile"
              >移除文件</ElButton
            >
          </div>
          <p
            v-if="!sourceFile && !recognition"
            class="mb-2 text-sm text-[var(--el-text-color-secondary)]"
          >
            支持 XLSX、CSV、TXT、TSV、PDF（最多 5 页）、JPG 和 PNG，文件不超过 5 MB。
          </p>
          <ElAlert
            v-if="recognition"
            type="warning"
            :closable="false"
            class="mb-2"
            title="请对照原件核对行数，删除标题和合计行。每行按货号、单位、数量填写，用逗号分隔。"
          />
          <ElInput
            v-if="!sourceFile"
            v-model="importText"
            type="textarea"
            :rows="recognition ? 7 : 4"
            aria-label="粘贴商品清单"
            placeholder="粘贴 SKU、单位、数量，或 SKU、数量"
            @input="importResult = undefined"
          />
          <ElButton
            v-if="!sourceFile || (!busy && !importResult)"
            class="mt-2"
            :disabled="!form.customer_id || (!sourceFile && !importText.trim())"
            @click="checkImport"
          >
            {{ sourceFile ? '重新核对当前文件' : recognition ? '确认明细并校验' : '解析并校验' }}
          </ElButton>
          <p v-if="sourceFile && busy" class="text-sm" role="status">正在核对采购单…</p>
          <template v-if="importResult">
            <ElTable v-if="importResult.items.length" :data="importResult.items" class="mt-2">
              <ElTableColumn prop="sku" label="SKU" min-width="130" />
              <ElTableColumn prop="name" label="商品" min-width="160" />
              <ElTableColumn prop="unit" label="单位" width="70" />
              <ElTableColumn prop="quantity" label="数量" width="80" />
              <ElTableColumn prop="unit_price" label="预计单价" width="110" />
              <ElTableColumn prop="amount" label="预计金额" width="110" />
            </ElTable>
            <ul v-if="importResult.errors.length" class="mt-2 text-sm text-red-600" role="alert">
              <li v-for="issue in importResult.errors" :key="issue.line + issue.message">
                {{ issue.line ? `第 ${issue.line} 行 · ` : '' }}{{ issue.source }}
                {{ issue.message }}
              </li>
            </ul>
            <ElButton v-else class="mt-2" type="primary" @click="applyImport">转开单草稿</ElButton>
          </template>
        </div>
      </ElFormItem>
      <ElButton
        v-if="importPage && form.customer_id && importApplied"
        class="mb-4"
        @click="importApplied = false"
      >
        重新识别采购单
      </ElButton>
      <ElFormItem v-if="!quote && form.customer_id && !importPage" label="订货商品" required>
        <ElSelect
          :model-value="undefined"
          :disabled="!form.customer_id"
          filterable
          remote
          :remote-method="searchProducts"
          placeholder="搜索名称、编号或货号"
          @change="addProduct"
        >
          <ElOption
            v-for="product in products"
            :key="product.id"
            :value="product.id"
            :disabled="!availableUnit(product)"
            :label="product.name_zh + ' · ' + product.sku_no"
          />
        </ElSelect>
      </ElFormItem>
      <ElTable
        v-if="items.length"
        :data="items"
        :row-key="(row) => row.id + ':' + (row.order_unit ?? '')"
        class="mb-4"
      >
        <ElTableColumn v-if="importPage" prop="sku_no" label="SKU" width="145" />
        <ElTableColumn prop="name_zh" label="商品" />
        <ElTableColumn label="单位" width="170">
          <template #default="{ row }">
            <ElSelect
              v-if="!quote && !exchange && !importPage && row.order_units?.length"
              v-model="row.order_unit"
              aria-label="订货单位"
              @change="changeOrderUnit(row)"
            >
              <ElOption
                :value="row.unit_code"
                :label="row.unit_code"
                :disabled="unitTaken(row.id, row.unit_code, row)"
              />
              <ElOption
                v-for="unit in row.order_units"
                :key="unit.unit_code"
                :value="unit.unit_code"
                :disabled="unitTaken(row.id, unit.unit_code, row)"
                :label="unit.unit_code + '（' + unit.factor + ' ' + row.unit_code + '）'"
              />
            </ElSelect>
            <span v-else>{{ row.order_unit ?? row.unit_code }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="数量" width="160">
          <template #default="{ row }"
            ><ElInputNumber
              v-model="row.quantity"
              :disabled="!!quote"
              :min="1"
              :max="999999"
              :precision="0"
              @change="preview = undefined"
          /></template>
        </ElTableColumn>
        <ElTableColumn v-if="!quote" width="70">
          <template #default="{ $index }"
            ><ElButton link type="danger" @click="removeProduct($index)">移除</ElButton></template
          >
        </ElTableColumn>
      </ElTable>
      <ElFormItem v-if="form.customer_id" label="交货方式" required>
        <ElRadioGroup v-model="form.delivery">
          <ElRadioButton value="DELIVERY">配送</ElRadioButton>
          <ElRadioButton value="PICKUP">自提</ElRadioButton>
        </ElRadioGroup>
      </ElFormItem>
      <ElFormItem
        v-if="
          form.delivery === 'DELIVERY' && addresses.length && (!addressId || addresses.length > 1)
        "
        label="常用地址"
      >
        <ElSelect v-model="addressId" placeholder="选择经销商的收货地址" @change="selectAddress">
          <ElOption
            v-for="item in addresses"
            :key="item.id"
            :value="item.id"
            :label="`${item.recipient} · ${item.phone} · ${item.address}`"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem v-if="form.delivery === 'DELIVERY' && addressId" label="收货信息">
        <div class="assisted-address">
          <div>
            <strong>{{ form.recipient }} · {{ form.phone }}</strong>
            <p>{{ form.address }}</p>
          </div>
          <ElButton link type="primary" @click="editDelivery">修改本单地址</ElButton>
        </div>
      </ElFormItem>
      <div
        v-if="form.customer_id && (form.delivery === 'PICKUP' || !addressId)"
        class="assisted-contact"
      >
        <ElFormItem label="联系人" required>
          <ElInput v-model.trim="form.recipient" maxlength="80" @input="editDelivery" />
        </ElFormItem>
        <ElFormItem label="联系电话" required>
          <ElInput v-model.trim="form.phone" maxlength="24" @input="editDelivery" />
        </ElFormItem>
      </div>
      <ElFormItem
        v-if="form.customer_id && form.delivery === 'DELIVERY' && !addressId"
        label="收货地址"
        required
      >
        <ElInput v-model.trim="form.address" maxlength="255" @input="editDelivery" />
      </ElFormItem>
      <details v-if="form.customer_id">
        <summary class="assisted-options">更多订单选项</summary>
        <ElFormItem label="销售归属">
          <div class="w-full">
            <div v-for="(share, index) in shares" :key="index" class="mb-2 flex flex-wrap gap-2">
              <ElSelect
                v-model="share.employee_id"
                filterable
                remote
                clearable
                placeholder="选择实际参与销售的员工"
                :remote-method="searchEmployees"
                class="!w-64"
                @focus="searchEmployees('')"
                @change="preview = undefined"
              >
                <ElOption
                  v-for="employee in employees"
                  :key="employee.id"
                  :value="employee.id"
                  :label="employee.name"
                  :disabled="
                    shares.some(
                      (row, position) => position !== index && row.employee_id === employee.id
                    )
                  "
                />
              </ElSelect>
              <ElInputNumber
                v-model="share.ratio"
                :min="0.0001"
                :max="100"
                :precision="4"
                aria-label="员工分配比例"
                @change="preview = undefined"
              />
              <span>%</span>
              <ElButton
                link
                type="danger"
                @click="
                  () => {
                    shares.splice(index, 1)
                    preview = undefined
                  }
                "
                >移除</ElButton
              >
            </div>
            <ElButton
              v-if="shares.length < 20"
              @click="
                () => {
                  shares.push({ ratio: shares.length ? undefined : 100 })
                  preview = undefined
                }
              "
            >
              添加销售员工
            </ElButton>
            <div class="text-sm"
              >{{
                form.store_id === 0 ? '留空时按经销商负责人归属。' : '留空时按门店渠道归属。'
              }}员工分配合计不得超过 100%。</div
            >
          </div>
        </ElFormItem>
        <ElFormItem label="期望交货日">
          <ElDatePicker
            v-model="form.requested_date"
            type="date"
            value-format="YYYY-MM-DD"
            @change="preview = undefined"
          />
        </ElFormItem>
        <ElFormItem label="客户采购单号">
          <ElInput
            v-model.trim="form.customer_po_no"
            maxlength="120"
            @input="preview = undefined"
          />
        </ElFormItem>
        <ElFormItem label="订单备注"
          ><ElInput
            v-model.trim="form.remark"
            maxlength="1000"
            type="textarea"
            @input="preview = undefined"
        /></ElFormItem>
      </details>
    </ElForm>
    <template v-if="preview">
      <h2 ref="reviewHeading" class="mb-3 text-base font-semibold" tabindex="-1">核对订单</h2>
      <dl class="assisted-review">
        <div
          ><dt>经销商</dt
          ><dd>{{ customers.find((item) => item.id === form.customer_id)?.name_zh }}</dd></div
        >
        <div
          ><dt>接单渠道</dt
          ><dd>{{ channels.find((item) => item.id === form.store_id)?.name }}</dd></div
        >
        <div
          ><dt>联系人</dt><dd>{{ form.recipient }} · {{ form.phone }}</dd></div
        >
        <div
          ><dt>交付</dt><dd>{{ form.delivery === 'PICKUP' ? '自提' : form.address }}</dd></div
        >
        <div v-if="form.requested_date"
          ><dt>期望交货日</dt><dd>{{ form.requested_date }}</dd></div
        >
        <div v-if="form.customer_po_no"
          ><dt>客户采购单号</dt><dd>{{ form.customer_po_no }}</dd></div
        >
        <div v-if="form.remark"
          ><dt>订单备注</dt><dd>{{ form.remark }}</dd></div
        >
      </dl>
      <p v-if="shares.length" class="mb-2 text-sm">
        销售归属
        {{
          shares
            .map(
              (row) =>
                `${employees.find((item) => item.id === row.employee_id)?.name} ${row.ratio}%`
            )
            .join('、')
        }}
      </p>
      <ElTable :data="preview.items" row-key="id">
        <ElTableColumn label="计价依据" min-width="145"
          ><template #default="{ row }">{{
            preview?.price_reasons?.[row.id]
          }}</template></ElTableColumn
        >
        <ElTableColumn prop="name_zh" label="商品" />
        <ElTableColumn label="数量" width="120">
          <template #default="{ row }">
            <div v-for="part in row.order_lines" :key="part.unit_code"
              >{{ part.order_quantity }} {{ part.unit_code }}</div
            >
            <span v-if="!row.order_lines"
              >{{ row.order_quantity ?? row.quantity - (row.gift_quantity ?? 0) }}
              {{ row.order_unit ?? row.unit_code }}</span
            >
          </template>
        </ElTableColumn>
        <ElTableColumn label="采购单价" width="120">
          <template #default="{ row }">
            <div v-for="part in row.order_lines" :key="part.unit_code">{{ part.order_price }}</div>
            <span v-if="!row.order_lines">{{ row.order_price ?? row.price }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="amount" label="小计" width="120" />
      </ElTable>
      <p v-if="preview.promotion?.gift" class="mt-3 text-right">
        {{ preview.promotion.name }} · 赠 {{ preview.promotion.gift.name }} ×
        {{ preview.promotion.gift.quantity }} {{ preview.promotion.gift.unit }}
      </p>
      <p v-if="Number(preview.fees) || Number(preview.discount)" class="mt-3 text-right">
        商品小计 ¥{{ preview.subtotal }} · 运费及杂费 ¥{{ preview.fees }} ·
        {{ preview.promotion?.name || '折扣' }} −¥{{ preview.discount }}
      </p>
      <section v-if="preview.commission_estimate" class="mt-3 text-sm">
        <strong
          >整单发货试算 · 员工提成 ¥{{ preview.commission_estimate.EMPLOYEE }} · 门店佣金 ¥{{
            preview.commission_estimate.STORE
          }}</strong
        >
        <p>按当前规则估算，提交时锁定规则，实际按发货批次及退货冲正结算。</p>
        <p v-for="note in preview.commission_estimate.notes" :key="note" class="text-warning">{{
          note
        }}</p>
      </section>
      <p v-if="preview.tax" class="mt-3 text-right"
        >{{ dealerOrderTaxLabel(preview.tax) }} ¥{{ preview.tax.amount }}</p
      >
      <ElAlert
        v-if="preview.is_temporary_transfer"
        class="mt-3"
        type="warning"
        :closable="false"
        title="本笔订单为跨渠道「临时调货」，将按当前门店履约库存并同步显示在经销商订单中。"
      />
      <p class="mt-3 text-right font-semibold">订货合计 ¥{{ preview.total }}</p>
      <p v-if="preview.exchange_difference !== undefined" class="mt-2 text-right">
        原单冲减 ¥{{ preview.exchange_credit }} · 换货差额 ¥{{ preview.exchange_difference }}
      </p>
      <p v-if="exchange" class="mt-2 text-right text-sm"> 原单冲减和换出单应收分别记账。 </p>
      <p v-if="preview.credit?.enabled" class="mt-2 text-right text-sm">
        账期 Net {{ preview.credit.payment_terms_days }} · 可用额度 ¥{{
          preview.credit.available_amount
        }}
      </p>
      <ElAlert
        v-if="preview.credit?.enabled && preview.credit.can_submit === false"
        class="mt-3"
        type="error"
        :closable="false"
        :title="
          Number(preview.credit.overdue_amount) > 0 && preview.credit.block_overdue
            ? '存在逾期应收，暂不能提交账期订单'
            : '订单金额超出当前可用授信额度'
        "
      />
    </template>
    <template #footer>
      <ElButton v-if="!importPage && !preview" :disabled="busy" @click="visible = false"
        >关闭</ElButton
      >
      <ElButton v-if="preview" :disabled="busy" @click="preview = undefined">返回修改</ElButton>
      <ElButton v-else type="primary" :loading="busy" :disabled="!ready" @click="save(false)">
        试算并核对
      </ElButton>
      <ElButton
        v-if="preview"
        type="primary"
        :loading="busy"
        :disabled="!ready || preview.credit?.can_submit === false"
        @click="save(true)"
        >提交审核</ElButton
      >
    </template>
  </component>
</template>

<script setup lang="ts">
  import { ElCard, ElDialog, ElMessage } from 'element-plus'
  import { Download } from '@element-plus/icons-vue'
  import { saveBlobFile } from '@/utils/download'
  import request from '@/utils/http'
  import { HttpError } from '@/utils/http/error'
  import {
    dealerOrderTaxLabel,
    type DealerQuote,
    type DealerQuoteProduct,
    type DealerOrderTax,
    type DealerQuoteItem
  } from '@/api/waimao/dealer-quotation'

  const props = defineProps<{
    customer?: { id: number; name: string; number: string }
    quote?: DealerQuote
    exchange?: {
      returnId: number
      dealer_store_id: number
      customer_id: number
      customer: string
      delivery: string
      recipient: string
      phone: string
      address: string
    }
    reorder?: {
      id: number
      dealer_store_id: number
      customer_id: number
      customer: string
      items: DealerQuoteItem[]
    }
  }>()
  const emit = defineEmits<{ saved: [] }>()
  const visible = defineModel<boolean>()
  const route = useRoute()
  const router = useRouter()
  const importPage = route.meta.dmsSection === 'assisted-import'
  const sourceFile = shallowRef<File>()
  const orderPicker = ref<HTMLInputElement>()
  const recognition = ref('')
  const reading = ref(false)
  const importText = ref('')
  const importApplied = ref(false)
  const importResult = ref<{
    items: Array<{
      product_id: number
      sku: string
      name: string
      unit: string
      base_unit: string
      unit_code?: string
      quantity: number
      unit_price: string
      amount: string
    }>
    errors: Array<{ line: number; source: string; message: string }>
  }>()
  const channels = ref<Array<{ id: number; name: string }>>([])
  const customers = ref<
    Array<{ id: number; name_zh: string; customer_no: string; is_temporary_transfer?: boolean }>
  >([])
  const selectedCustomer = computed(() =>
    customers.value.find((item) => item.id === form.customer_id)
  )
  const addresses = ref<Array<{ id: number; recipient: string; phone: string; address: string }>>(
    []
  )
  const addressId = ref<number>()
  const products = ref<Array<DealerQuoteProduct & Pick<DealerQuoteItem, 'sku_no' | 'unit_code'>>>(
    []
  )
  const items = ref<
    (Pick<DealerQuoteItem, 'id' | 'sku_no' | 'name_zh' | 'unit_code' | 'quantity' | 'order_unit'> &
      Pick<DealerQuoteProduct, 'order_units'> & {
        dealer_min_quantity?: number
        dealer_order_multiple?: number
      })[]
  >([])
  const employees = ref<Array<{ id: number; name: string }>>([])
  const shares = ref<Array<{ employee_id?: number; ratio?: number }>>([])
  const preview = ref<{
    price_reasons?: Record<number, string>
    commission_estimate?: { EMPLOYEE: string; STORE: string; notes: string[] } | null
    items: DealerQuoteItem[]
    subtotal: string
    fees: string
    discount: string
    promotion?: {
      id: number
      name: string
      gift?: { name: string; quantity: number; unit: string }
    }
    total: string
    is_temporary_transfer?: boolean
    preview_key: string
    tax: DealerOrderTax | null
    exchange_credit?: string
    exchange_difference?: string
    credit?: {
      enabled: boolean
      payment_terms_days: number
      block_overdue: boolean
      overdue_amount: string
      available_amount: string
      can_submit?: boolean
    }
  }>()
  const assignedCustomer = computed(() => {
    const source = props.exchange ?? props.quote ?? props.reorder
    return source ? { id: source.customer_id, name: source.customer, number: '' } : props.customer
  })
  const busy = ref(false)
  const reviewHeading = ref<HTMLElement>()
  const form = reactive({
    store_id: -1,
    customer_id: 0,
    delivery: 'DELIVERY',
    recipient: '',
    phone: '',
    address: '',
    requested_date: '',
    customer_po_no: '',
    remark: ''
  })
  const ready = computed(
    () =>
      form.store_id >= 0 &&
      form.customer_id > 0 &&
      items.value.length > 0 &&
      items.value.every((item) => Number.isInteger(item.quantity) && item.quantity > 0) &&
      shares.value.every((row) => !!row.employee_id && !!row.ratio) &&
      shares.value.reduce((total, row) => total + Math.round(Number(row.ratio) * 10000), 0) <=
        1000000 &&
      !!form.recipient &&
      /^\+?[0-9() -]{5,24}$/.test(form.phone) &&
      (form.delivery === 'PICKUP' || !!form.address)
  )
  let pending: Parameters<typeof request.post>[0]['data']

  watch(
    () => [form.store_id, form.customer_id, importPage || visible.value] as const,
    async ([store_id, customer_id, open], _, onCleanup) => {
      addresses.value = []
      addressId.value = undefined
      if (!open || store_id < 0 || !customer_id) return
      let current = true
      onCleanup(() => {
        current = false
      })
      const result = await request.get<{ addresses: typeof addresses.value }>({
        url: '/api/dealer-orders/options',
        params: { store_id, customer_id, kind: 'addresses' }
      })
      if (!current) return
      addresses.value = result.addresses
      if (
        addresses.value.length === 1 &&
        form.delivery === 'DELIVERY' &&
        !form.recipient &&
        !form.phone &&
        !form.address
      ) {
        addressId.value = addresses.value[0].id
        selectAddress(addressId.value)
      }
    }
  )

  watch(
    () => importPage || visible.value,
    async (open) => {
      if (open) {
        channels.value = (
          await request.get<{ channels: typeof channels.value }>({
            url: '/api/dealer-orders/options'
          })
        ).channels
        form.store_id = channels.value.length === 1 ? channels.value[0].id : -1
        form.customer_id = 0
        Object.assign(form, { delivery: 'DELIVERY', recipient: '', phone: '', address: '' })
        const source = props.quote ?? props.reorder
        if (source) {
          form.store_id = source.dealer_store_id
          items.value = source.items
            .flatMap((item) =>
              item.order_lines
                ? item.order_lines.map((part) => ({
                    ...item,
                    order_unit: part.unit_code,
                    quantity: part.order_quantity
                  }))
                : [
                    {
                      ...item,
                      quantity: item.order_quantity ?? item.quantity - (item.gift_quantity ?? 0)
                    }
                  ]
            )
            .filter((item) => item.quantity > 0)
        }
        if (assignedCustomer.value) {
          const { id, name, number } = assignedCustomer.value
          customers.value = [{ id, name_zh: name, customer_no: number }]
          form.customer_id = id
        }
        if (props.exchange) {
          form.store_id = props.exchange.dealer_store_id
          form.delivery = props.exchange.delivery
          form.recipient = props.exchange.recipient
          form.phone = props.exchange.phone
          form.address = props.exchange.address
          await searchProducts('')
        } else if (!source && form.store_id >= 0) {
          if (assignedCustomer.value) await searchProducts('')
          else await searchCustomers('')
        }
      }
    },
    { immediate: true }
  )

  async function changeChannel() {
    employees.value = []
    shares.value = []
    if (!assignedCustomer.value) {
      form.customer_id = 0
      customers.value = []
    }
    await changeCustomer()
    if (!assignedCustomer.value) await searchCustomers('')
  }

  async function searchEmployees(keyword: string) {
    const store_id = form.store_id
    const result = await request.get<{ employees: typeof employees.value }>({
      url: '/api/dealer-orders/options',
      params: { store_id, keyword, kind: 'employee' }
    })
    if (form.store_id !== store_id) return
    const selected = employees.value.filter((item) =>
      shares.value.some((row) => row.employee_id === item.id)
    )
    employees.value = [
      ...selected,
      ...result.employees.filter((item) => !selected.some((row) => row.id === item.id))
    ]
  }

  async function searchCustomers(keyword: string) {
    const store_id = form.store_id
    const result = await request.get<{ customers: typeof customers.value }>({
      url: '/api/dealer-orders/options',
      params: { store_id, keyword }
    })
    if (form.store_id === store_id) customers.value = result.customers
  }

  async function changeCustomer() {
    items.value = []
    recognition.value = ''
    importText.value = ''
    importApplied.value = false
    sourceFile.value = undefined
    importResult.value = undefined
    products.value = []
    Object.assign(form, { recipient: '', phone: '', address: '', customer_po_no: '' })
    editDelivery()
    if (form.customer_id) await searchProducts('')
  }

  function editDelivery() {
    addressId.value = undefined
    preview.value = undefined
  }

  function selectAddress(id: number) {
    const selected = addresses.value.find((item) => item.id === id)
    if (!selected) return
    const { recipient, phone, address } = selected
    Object.assign(form, { recipient, phone, address })
    preview.value = undefined
  }

  async function searchProducts(keyword: string) {
    const { store_id, customer_id } = form
    const result = await request.get<{ records: typeof products.value }>({
      url: '/api/dealer-orders/options',
      params: { store_id, customer_id, keyword, limit: 30 }
    })
    if (form.store_id === store_id && form.customer_id === customer_id)
      products.value = result.records
  }

  function downloadTemplate() {
    saveBlobFile(
      new Blob(['\uFEFFSKU,单位,数量\r\n'], { type: 'text/csv;charset=utf-8' }),
      '采购单导入模板.csv'
    )
  }

  async function chooseImportFile(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ''
    if (!file || busy.value) return
    if (/\.(?:pdf|jpe?g|png)$/i.test(file.name)) {
      reading.value = true
      busy.value = true
      try {
        const { readOrder } = await import('@waimao/order-recognition')
        const result = await readOrder(file)
        clearImportFile()
        importText.value = result.text
        recognition.value = `${result.usedOcr ? '本地 OCR' : 'PDF 文本'} · ${file.name}`
      } catch (error) {
        ElMessage.error((error as Error).message)
      } finally {
        reading.value = false
        busy.value = false
      }
      return
    }
    clearImportFile()
    sourceFile.value = file
    await checkImport()
  }

  function clearImportFile() {
    recognition.value = ''
    importText.value = ''
    sourceFile.value = undefined
    importResult.value = undefined
  }

  function fillImportExample() {
    const [product] = products.value
    const multiple = product.dealer_order_multiple
    const quantity = Math.ceil(product.dealer_min_quantity / multiple) * multiple
    sourceFile.value = undefined
    importText.value = `SKU\t单位\t数量\n${product.sku_no || product.id}\t${product.unit_code}\t${quantity}`
    importResult.value = undefined
  }

  async function checkImport() {
    if (busy.value) return
    busy.value = true
    importResult.value = undefined
    try {
      const { store_id, customer_id } = form
      const data = sourceFile.value
        ? new FormData()
        : { store_id, customer_id, text: importText.value }
      if (data instanceof FormData && sourceFile.value) {
        data.append('store_id', String(store_id))
        data.append('customer_id', String(customer_id))
        data.append('file', sourceFile.value)
      }
      importResult.value = await request.post<NonNullable<typeof importResult.value>>({
        url: '/api/sales-orders/assisted/import',
        data
      })
    } finally {
      busy.value = false
    }
  }

  function applyImport() {
    if (!importResult.value || importResult.value.errors.length) return
    items.value = importResult.value.items.map(
      ({ product_id, sku, name, base_unit, unit_code, quantity }) => ({
        id: product_id,
        sku_no: sku,
        name_zh: name,
        unit_code: base_unit,
        order_unit: unit_code,
        quantity
      })
    )
    sourceFile.value = undefined
    importText.value = ''
    recognition.value = ''
    importApplied.value = true
    importResult.value = undefined
    preview.value = undefined
  }

  function unitTaken(id: number, code: string, current?: (typeof items.value)[number]) {
    return items.value.some(
      (row) => row !== current && row.id === id && (row.order_unit ?? row.unit_code) === code
    )
  }

  function availableUnit(product: DealerQuoteProduct) {
    const units = [product.unit_code, ...(product.order_units ?? []).map((unit) => unit.unit_code)]
    return units.find((code) => !unitTaken(product.id, code))
  }

  function addProduct(id: number) {
    const product = products.value.find((row) => row.id === id)
    if (!product) return
    const unit = availableUnit(product)
    if (!unit) return
    const line = { ...product, order_unit: unit, quantity: 1 }
    changeOrderUnit(line)
    items.value.push(line)
  }

  function changeOrderUnit(row: (typeof items.value)[number]) {
    const factor = row.order_units?.find((unit) => unit.unit_code === row.order_unit)?.factor ?? 1
    const multiple = row.dealer_order_multiple ?? 1
    let divisor = multiple
    let remainder = factor
    // 包装数量换算后仍须满足基本单位的订货倍数。
    while (remainder > 0) {
      const next = divisor % remainder
      divisor = remainder
      remainder = next
    }
    const step = multiple / divisor
    row.quantity = Math.ceil((row.dealer_min_quantity ?? 1) / factor / step) * step
    preview.value = undefined
  }

  function removeProduct(index: number) {
    items.value.splice(index, 1)
    preview.value = undefined
  }

  async function save(submit: boolean) {
    if (busy.value || !ready.value) return
    busy.value = true
    try {
      if (!submit) {
        pending = {
          ...form,
          requested_date: form.requested_date || '',
          customer_po_no: form.customer_po_no,
          quote_id: props.quote?.id,
          reorder_id: props.reorder?.id,
          exchange_return_id: props.exchange?.returnId,
          address: form.delivery === 'DELIVERY' ? form.address : '',
          items: props.quote
            ? []
            : items.value.map((row) => ({
                product_id: row.id,
                quantity: row.quantity,
                unit_code: row.order_unit === row.unit_code ? undefined : row.order_unit
              })),
          sales_shares: Object.fromEntries(
            shares.value.map((row) => [row.employee_id!, String(row.ratio)])
          ),
          request_id: crypto.randomUUID()
        }
        preview.value = await request.post<NonNullable<typeof preview.value>>({
          url: '/api/sales-orders/assisted',
          headers: { 'Content-Type': 'application/json' },
          data: pending
        })
        await nextTick()
        reviewHeading.value?.focus()
        return
      }
      const result = await request.post<{ id: number; sales_no: string }>({
        url: '/api/sales-orders/assisted',
        headers: { 'Content-Type': 'application/json' },
        data: { ...pending, submit: true, preview_key: preview.value?.preview_key }
      })
      visible.value = false
      if (importPage) await router.push({ name: 'DmsOrders', query: { id: String(result.id) } })
      ElMessage.success(`订货单 ${result.sales_no} 已提交审核`)
      emit('saved')
    } catch (failure) {
      if (submit && failure instanceof HttpError && failure.code === 409) {
        preview.value = undefined
      }
    } finally {
      busy.value = false
    }
  }
</script>

<style scoped>
  .assisted-contact,
  .assisted-review {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 16px;
  }

  .assisted-options {
    margin: 4px 0 14px;
    color: var(--el-color-primary);
    cursor: pointer;
  }

  .assisted-address {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 4px 12px;
    width: 100%;
    padding: 8px 12px;
    line-height: 1.5;
    overflow-wrap: anywhere;
    background: var(--el-fill-color-light);
    border-radius: var(--el-border-radius-base);
  }

  .assisted-review {
    gap: 12px 20px;
    margin-bottom: 16px;
    padding: 12px 16px;
    background: var(--el-fill-color-light);
    border-radius: var(--el-border-radius-base);
  }

  .assisted-review dt {
    font-size: 12px;
    color: var(--el-text-color-secondary);
  }

  .assisted-review dd {
    overflow-wrap: anywhere;
  }

  @media (max-width: 580px) {
    .assisted-contact,
    .assisted-review {
      grid-template-columns: minmax(0, 1fr);
    }
  }
</style>
