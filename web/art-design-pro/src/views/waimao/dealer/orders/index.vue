<template>
  <div>
    <ElCard shadow="never">
      <template #header>
        <div class="dealer-orders-head">
          <div>
            <h1>{{ route.meta.title }}</h1>
            <p v-if="section === 'shipments' && overdue">已过期望交货日且仍待发货</p>
            <p v-else-if="section === 'shipments'">确认库存并登记发货批次</p>
            <p v-else-if="section === 'after-sales'">查看退换货、补发和退款进度</p>
            <p v-else>查看经销商订货单及处理进度</p>
          </div>
          <ElButton
            v-if="section === 'after-sales' && canApplyReturn"
            type="primary"
            @click="openReturnForm()"
          >
            新增售后
          </ElButton>
          <ElButton
            v-if="section === 'orders' && hasAuth('create')"
            type="primary"
            @click="
              () => {
                exchangeOrder = undefined
                reorder = undefined
                assistedVisible = true
              }
            "
          >
            代客下单
          </ElButton>
        </div>
      </template>
      <ElTabs
        v-if="section === 'orders'"
        v-model="queue"
        @tab-change="
          () => {
            status = ''
            search()
          }
        "
      >
        <ElTabPane label="全部订单" name="all" />
        <ElTabPane label="有效订单" name="confirmed" />
        <ElTabPane label="待审核" name="review" />
        <ElTabPane label="待发货" name="ship" />
      </ElTabs>
      <div v-if="section === 'after-sales'" class="mb-4 flex flex-wrap gap-2">
        <ElInput
          v-model="returnKeyword"
          placeholder="售后单号、订单、经销商或商品"
          class="!w-64"
          clearable
          @keyup.enter="search"
          @clear="search"
        />
        <ElSelect
          v-model="returnStatus"
          placeholder="全部售后状态"
          class="!w-36"
          clearable
          @change="search"
        >
          <ElOption label="处理中" value="PROCESSING" />
          <ElOption
            v-for="(label, code) in returnStates"
            :key="code"
            :label="label"
            :value="code"
          />
        </ElSelect>
        <ElDatePicker
          v-model="returnMonth"
          type="month"
          value-format="YYYY-MM"
          placeholder="全部申请月份"
          @change="search"
        />
        <ElSelect
          v-model="returnKind"
          placeholder="全部售后类型"
          class="!w-36"
          clearable
          @change="search"
        >
          <ElOption v-for="(label, code) in returnKinds" :key="code" :label="label" :value="code" />
        </ElSelect>
        <ElButton @click="search">查询</ElButton>
        <ElButton v-if="hasAuth('export')" :loading="exporting" @click="exportReturns"
          >导出 Excel</ElButton
        >
      </div>
      <div v-else class="mb-4 flex flex-wrap gap-2">
        <ElCheckbox v-if="section === 'shipments'" v-model="overdue" @change="search">
          仅超期订单
        </ElCheckbox>
        <ElInput
          v-model="keyword"
          placeholder="订单号、采购单号、经销商或渠道"
          clearable
          class="!w-64"
          @keyup.enter="search"
          @clear="search"
        />
        <ElSelect
          v-if="queue === 'all'"
          v-model="status"
          placeholder="全部状态"
          clearable
          class="!w-36"
          @change="search"
        >
          <ElOption v-for="(label, code) in states" :key="code" :label="label" :value="code" />
        </ElSelect>
        <ElSelect
          v-model="scopedStore"
          placeholder="全部接单渠道"
          clearable
          class="!w-42"
          aria-label="接单渠道"
          @change="search"
        >
          <ElOption
            v-for="channel in channels"
            :key="channel.id"
            :label="channel.name"
            :value="channel.id"
          />
        </ElSelect>
        <ElSelect v-model="source" placeholder="全部来源" clearable class="!w-36" @change="search">
          <ElOption label="自主订货" value="SELF" />
          <ElOption label="代客下单" value="ASSISTED" />
        </ElSelect>
        <ElSelect
          v-model="temporaryTransfer"
          placeholder="全部类型"
          clearable
          class="!w-34"
          @change="search"
        >
          <ElOption label="临时调货" value="1" />
          <ElOption label="常规订货" value="0" />
        </ElSelect>
        <ElDatePicker
          v-model="dates"
          type="daterange"
          value-format="YYYY-MM-DD"
          start-placeholder="开始日期"
          end-placeholder="结束日期"
          @change="search"
        />
        <ElButton @click="search">查询</ElButton>
        <ElButton
          v-if="
            keyword ||
            status ||
            source ||
            temporaryTransfer ||
            dates?.length ||
            overdue ||
            scopedStore !== undefined ||
            scopedProduct ||
            scopedCustomer ||
            scopedEmployee ||
            handoverOwner ||
            queryId('id')
          "
          @click="resetFilters"
        >
          重置
        </ElButton>
        <ElButton v-if="orderMenu && hasAuth('export')" :loading="exporting" @click="exportOrders()"
          >导出筛选结果</ElButton
        >
        <ElButton
          v-if="shipmentMenu && hasAuth('export')"
          :loading="exporting"
          @click="exportOrders('shipments')"
          >导出发货批次</ElButton
        >
      </div>
      <ElTable v-if="section === 'after-sales'" v-loading="loading" :data="returnRows" row-key="id">
        <ElTableColumn label="售后单 / 原订单" min-width="185">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openReturnOrder(row.order_id, row.id)"
              >#{{ row.id }}</ElButton
            >
            <span class="order-cell-secondary">{{ row.sales_no }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="经销商 / 渠道" min-width="152">
          <template #default="{ row }">
            {{ row.customer }}<span class="order-cell-secondary">{{ row.channel }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="商品 / 数量" min-width="190">
          <template #default="{ row }">
            <div v-for="item in row.items" :key="item.id"
              >{{ item.name_zh }} × {{ item.quantity }} {{ item.unit_code }}</div
            >
          </template>
        </ElTableColumn>
        <ElTableColumn label="类型 / 状态" min-width="125">
          <template #default="{ row }">
            {{ returnKinds[row.kind]
            }}<span class="order-cell-secondary"
              >{{ returnStates[row.status] }} ·
              {{ row.source === 'ASSISTED' ? '员工代办' : '客户申请' }}</span
            >
          </template>
        </ElTableColumn>
        <ElTableColumn prop="amount" label="售后金额" min-width="100" align="right" />
        <ElTableColumn prop="refund_amount" label="退款金额" min-width="100" align="right" />
        <ElTableColumn prop="created_at" label="申请时间" min-width="155" />
        <ElTableColumn label="操作" width="100">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openReturnOrder(row.order_id, row.id)"
              >详情 / 处理</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <ElTable v-else v-loading="loading" :data="rows" row-key="id">
        <ElTableColumn label="订单 / 日期" min-width="160">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openOrder(row)">{{ row.sales_no }}</ElButton>
            <span class="order-cell-secondary">{{ row.order_date }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="经销商 / 渠道" min-width="180">
          <template #default="{ row }">
            <span>{{ row.customer }}</span>
            <ElTag
              v-if="row.is_temporary_transfer"
              type="warning"
              size="small"
              class="ml-1 align-middle"
              >临时调货</ElTag
            >
            <span class="order-cell-secondary">
              {{ row.channel }} · {{ row.source === 'SELF' ? '自主订货' : '代客下单' }}
            </span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="total" label="金额（元）" min-width="115" align="right" />
        <ElTableColumn label="订单 / 履约" min-width="148">
          <template #default="{ row }">
            {{ states[row.sales_status_code] }}
            <span class="order-cell-secondary">
              {{ shippingStates[row.shipping_status] }}
            </span>
            <ElTag v-if="row.cancel_request?.status === 'PENDING'" type="warning" size="small"
              >取消待审核</ElTag
            >
            <ElTag v-if="row.revisions.at(-1)?.status === 'PENDING'" type="warning" size="small"
              >变更待审核</ElTag
            >
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="210">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openOrder(row)">详情</ElButton>
            <ElButton
              v-if="orderMenu && row.sales_status_code === 'DEALER_PENDING' && hasAuth('approve')"
              link
              type="primary"
              @click="openAction(row, 'confirm')"
              >确认</ElButton
            >
            <ElButton
              v-if="
                row.sales_status_code === 'DEALER_CONFIRMED' &&
                row.shipping_status !== 'SHIPPED' &&
                row.cancel_request?.status !== 'PENDING' &&
                row.revisions.at(-1)?.status !== 'PENDING' &&
                shipmentMenu &&
                hasAuth('ship')
              "
              link
              type="primary"
              @click="openAction(row, 'ship')"
              >发货</ElButton
            >
            <ElButton
              v-if="orderMenu && row.sales_status_code === 'DEALER_PENDING' && hasAuth('approve')"
              link
              type="danger"
              @click="reject(row)"
              >拒绝</ElButton
            >
          </template>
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
    </ElCard>
    <DealerReturnForm
      v-if="returnCreateVisible"
      v-model="returnCreateVisible"
      :order="returnOrder"
      @saved="refreshReturns"
    />
    <DealerAssistedOrder
      v-if="assistedVisible"
      v-model="assistedVisible"
      :reorder="reorder"
      :exchange="exchangeOrder"
      @saved="exchangeOrder ? refreshReturns() : search()"
    />

    <ElDialog
      :model-value="!!current"
      title="订货单详情"
      width="min(800px, 96vw)"
      @close="current = undefined"
    >
      <div v-if="current" :id="printDocument ? undefined : 'dealer-order-print'">
        <h2 class="mb-4 text-xl font-semibold">订货单 {{ current.sales_no }}</h2>
        <p
          >{{ current.customer }} · {{ current.channel }} ·
          {{ states[current.sales_status_code] }}</p
        >
        <p class="my-2"
          >{{ current.delivery === 'DELIVERY' ? '配送' : '自提' }} · {{ current.recipient }} ·
          {{ current.phone }} {{ current.address }}</p
        >
        <p v-if="current.requested_date" class="my-2">期望交货日期 {{ current.requested_date }}</p>
        <p v-if="current.customer_po_no" class="my-2">客户采购单号 {{ current.customer_po_no }}</p>
        <section v-if="current.revisions.length" class="my-4">
          <h3 class="font-semibold">订单变更</h3>
          <div
            v-for="revision in [...current.revisions].reverse()"
            :key="revision.version"
            class="mt-3"
          >
            <p
              >第 {{ revision.version }} 次变更 · {{ cancelStates[revision.status] }} ·
              {{ revision.reason }}</p
            >
            <p v-for="line in revision.previous_items" :key="line.id">
              {{ line.name_zh }} · {{ line.quantity }} →
              {{ revision.items.find((item) => item.id === line.id)?.quantity ?? 0 }}
              {{ line.unit_code }}
            </p>
            <p>金额 ¥{{ revision.previous_total }} → ¥{{ revision.total }}</p>
            <p v-if="revision.review_reason">审核说明 {{ revision.review_reason }}</p>
            <div
              v-if="orderMenu && revision.status === 'PENDING' && hasAuth('approve')"
              class="mt-2"
            >
              <ElButton
                :loading="saving"
                @click="reviewRevision(current, revision.version, 'reject')"
                >拒绝变更</ElButton
              >
              <ElButton
                type="primary"
                :loading="saving"
                @click="reviewRevision(current, revision.version, 'approve')"
                >通过变更</ElButton
              >
            </div>
          </div>
        </section>
        <div v-if="current.cancel_request" class="my-3">
          <p
            >取消申请{{ cancelStates[current.cancel_request.status] }}，{{
              current.cancel_request.reason
            }}</p
          >
          <p v-if="current.cancel_request.review_reason"
            >审核说明 {{ current.cancel_request.review_reason }}</p
          >
          <div
            v-if="orderMenu && current.cancel_request.status === 'PENDING' && hasAuth('approve')"
            class="mt-2"
          >
            <ElButton :loading="saving" @click="reviewCancellation(current, 'reject')"
              >拒绝取消</ElButton
            >
            <ElButton
              type="primary"
              :loading="saving"
              @click="reviewCancellation(current, 'approve')"
              >取消待发商品</ElButton
            >
          </div>
        </div>
        <table class="w-full border-collapse text-left">
          <thead
            ><tr><th>商品</th><th>单位</th><th>数量</th><th>单价</th><th>金额</th></tr></thead
          >
          <tbody>
            <tr v-for="item in current.items" :key="item.id" class="border-b border-gray-200">
              <td>{{ item.name_zh }} {{ item.spec_zh }}</td>
              <td>
                <div v-for="part in item.order_lines" :key="part.unit_code">{{
                  part.unit_code
                }}</div>
                <template v-if="!item.order_lines">
                  {{ item.order_unit ?? item.unit_code }}
                  <small v-if="item.order_unit" class="block"
                    >每{{ item.order_unit }} {{ item.unit_factor }} {{ item.unit_code }}</small
                  >
                </template>
              </td>
              <td>
                <div v-for="part in item.order_lines" :key="part.unit_code">{{
                  part.order_quantity
                }}</div>
                <span v-if="!item.order_lines">{{
                  item.order_quantity ?? item.quantity - (item.gift_quantity ?? 0)
                }}</span>
                <span v-if="item.gift_quantity"
                  >（赠 {{ item.gift_quantity }} {{ item.unit_code }}）</span
                >
              </td>
              <td>
                <div v-for="part in item.order_lines" :key="part.unit_code">{{
                  part.order_price
                }}</div>
                <span v-if="!item.order_lines">{{ item.order_price ?? item.price }}</span>
              </td>
              <td>{{ item.amount }}</td>
            </tr>
          </tbody>
        </table>
        <p class="my-3 text-right"
          >商品 ¥{{ current.subtotal }} · 运费及杂费 ¥{{ current.fees }} ·
          <template v-if="current.promotion?.gift">
            {{ current.promotion.name }} · 赠 {{ current.promotion.gift.name }} ×
            {{ current.promotion.gift.quantity }} {{ current.promotion.gift.unit }}
          </template>
          <template v-else
            >{{ current.promotion?.name || '折扣' }} ¥{{ current.discount }}</template
          ></p
        >
        <p v-if="current.tax" class="text-right"
          >{{ dealerOrderTaxLabel(current.tax) }} ¥{{ current.tax.amount }}</p
        >
        <p class="text-right font-semibold">合计 ¥{{ current.total }}</p>
        <p v-if="current.exchange_return_id" class="text-right">
          换货 #{{ current.exchange_return_id }} · 原订单 {{ current.exchange_original_no }} · 差额
          ¥{{ current.exchange_difference }}
        </p>
        <p v-if="current.remark" class="mt-3 whitespace-pre-wrap">{{ current.remark }}</p>
      </div>
      <template v-if="current">
        <h3 class="mb-2 mt-5 font-semibold">发货批次</h3>
        <ElTable :data="shipments" row-key="id">
          <ElTableColumn prop="id" label="批次" width="75" />
          <ElTableColumn label="类型" width="75">
            <template #default="{ row }">{{
              row.replacement_return_id ? '补发' : '发货'
            }}</template>
          </ElTableColumn>
          <ElTableColumn prop="carrier" label="承运商" />
          <ElTableColumn prop="tracking_no" label="运单号" />
          <ElTableColumn prop="received_at" label="签收时间" />
          <ElTableColumn label="操作" width="115"
            ><template #default="{ row }"
              ><ElButton link @click="printOrder(row)">打印发货单</ElButton></template
            ></ElTableColumn
          >
        </ElTable>
        <h3 class="mb-2 mt-5 font-semibold">售后处理</h3>
        <ElTable :data="returns" row-key="id" highlight-current-row :current-row-key="activeReturn">
          <ElTableColumn prop="id" label="售后编号" width="95" />
          <ElTableColumn label="售后类型" width="105">
            <template #default="{ row }">{{ returnKinds[row.kind] }}</template>
          </ElTableColumn>
          <ElTableColumn prop="reason" label="售后原因" />
          <ElTableColumn label="凭证" width="90">
            <template #default="{ row }">
              <ElButton
                v-if="row.has_attachment"
                link
                type="primary"
                @click="viewReturnAttachment(row.id)"
                >查看</ElButton
              >
            </template>
          </ElTableColumn>
          <ElTableColumn label="状态" width="100"
            ><template #default="{ row }">{{ returnStates[row.status] }}</template></ElTableColumn
          >
          <ElTableColumn prop="refund_amount" label="退款金额" />
          <ElTableColumn v-if="afterSalesMenu" label="操作" min-width="145">
            <template #default="{ row }">
              <template v-if="row.status === 'PENDING' && hasAuth('approve')">
                <ElButton type="primary" link @click="changeReturn(row, 'approve')">同意</ElButton>
                <ElButton type="danger" link @click="changeReturn(row, 'reject')">拒绝</ElButton>
              </template>
              <ElButton
                v-if="row.status === 'APPROVED' && hasAuth('approve')"
                type="primary"
                link
                @click="prepareReturn(row)"
                >验收入库</ElButton
              >
              <ElButton
                v-if="row.status === 'REPLACEMENT_PENDING' && hasAuth('ship')"
                type="primary"
                link
                @click="replacement = { id: row.id, carrier: '', tracking_no: '', reason: '' }"
                >登记补发</ElButton
              >
              <ElButton
                v-if="
                  canCreateExchangeOrder &&
                  (row.status === 'EXCHANGE_READY' ||
                    (row.status === 'EXCHANGE_ORDERED' &&
                      ['DEALER_CANCELLED', 'DEALER_REJECTED'].includes(row.exchange_order_status)))
                "
                type="primary"
                link
                @click="startExchangeOrder(current, row.id)"
                >登记换出单</ElButton
              >
              <RouterLink
                v-if="row.exchange_order_no && orderMenu"
                :to="{ name: 'DmsOrders', query: { id: row.exchange_order_id } }"
              >
                {{ row.exchange_order_no }} · 差额 ¥{{ row.exchange_difference }}
              </RouterLink>
              <ElButton
                v-if="row.status === 'REFUND_PENDING' && hasAuth('settle')"
                type="primary"
                link
                @click="changeReturn(row, 'refund')"
                >确认线下出款</ElButton
              >
            </template>
          </ElTableColumn>
        </ElTable>
      </template>
      <template #footer>
        <ElButton
          v-if="current && shipments.length && canApplyReturn"
          @click="openReturnForm(current)"
          >代客售后</ElButton
        >
        <ElButton
          v-if="current && hasAuth('create')"
          @click="
            () => {
              exchangeOrder = undefined
              reorder = current
              assistedVisible = true
              current = undefined
            }
          "
        >
          按该单代客订货
        </ElButton>
        <ElButton @click="printOrder(undefined, true)">打印拣货单</ElButton>
        <ElButton type="primary" @click="printOrder()">打印订货单</ElButton>
      </template>
    </ElDialog>
    <ElDialog
      :model-value="!!returnAttachment"
      title="售后凭证"
      width="min(660px, 96vw)"
      @close="returnAttachment = ''"
    >
      <ElImage :src="returnAttachment" fit="contain" alt="售后凭证" class="w-full" />
    </ElDialog>
    <ElDialog v-model="returnVisible" title="退货验收" width="min(660px, 96vw)">
      <ElTable :data="returnLines" row-key="id">
        <ElTableColumn prop="name_zh" label="商品" />
        <ElTableColumn prop="quantity" label="退货数量" width="100" />
        <ElTableColumn label="良品入库数" width="170"
          ><template #default="{ row }"
            ><ElInputNumber
              v-model="row.good"
              :min="0"
              :max="row.quantity"
              :precision="0" /></template
        ></ElTableColumn>
      </ElTable>
      <p class="mt-3">剩余数量记为残品。</p>
      <template #footer
        ><ElButton type="primary" @click="changeReturn(receivingReturn!, 'receive')"
          >确认验收</ElButton
        ></template
      >
    </ElDialog>
    <ElDialog
      :model-value="!!replacement"
      title="登记补发"
      width="min(540px, 96vw)"
      @close="replacement = undefined"
    >
      <ElForm v-if="replacement" label-width="92px">
        <ElFormItem label="承运商" required>
          <ElInput v-model="replacement.carrier" :maxlength="100" />
        </ElFormItem>
        <ElFormItem label="运单号" required>
          <ElInput v-model="replacement.tracking_no" :maxlength="100" />
        </ElFormItem>
        <ElFormItem label="补发说明" required>
          <ElInput v-model="replacement.reason" type="textarea" :maxlength="500" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="
            !replacement?.carrier.trim() ||
            !replacement.tracking_no.trim() ||
            !replacement.reason.trim()
          "
          @click="sendReplacement"
          >确认补发</ElButton
        >
      </template>
    </ElDialog>
    <div v-if="printDocument" id="dealer-order-print" class="dealer-render-only">
      <h2>{{ printDocument.title }}</h2>
      <p>{{ current?.sales_no }} / {{ current?.customer }} / {{ current?.channel }}</p>
      <p v-if="printDocument.tracking_no"
        >{{ printDocument.carrier }} {{ printDocument.tracking_no }}</p
      >
      <p>{{ current?.recipient }} {{ current?.phone }} {{ current?.address }}</p>
      <table class="w-full text-left">
        <thead
          ><tr><th>货号</th><th>商品</th><th>单位</th><th>数量</th></tr></thead
        >
        <tbody
          ><tr v-for="line in printDocument.items" :key="line.id"
            ><td>{{ line.sku_no }}</td
            ><td>{{ line.name_zh }}</td
            ><td>{{ line.unit_code }}</td
            ><td>{{ line.quantity }}</td></tr
          ></tbody
        >
      </table>
    </div>
    <ElDialog
      :model-value="!!action"
      :title="action === 'confirm' ? '审核确认订单' : '登记本次发货'"
      width="min(700px, 96vw)"
      @close="action = undefined"
    >
      <ElForm v-if="action" label-width="100px">
        <template v-if="action === 'confirm'">
          <ElFormItem v-if="actionRow?.mode === 'SHARED'" label="发货仓库" required>
            <ElSelect v-model="warehouse" placeholder="选择发货仓库" :disabled="saving">
              <ElOption
                v-for="item in warehouses"
                :key="item.value"
                :label="item.label"
                :value="item.value"
              />
            </ElSelect>
          </ElFormItem>
          <template
            v-if="
              actionRow?.mode === 'SHARED' &&
              !actionRow.exchange_return_id &&
              warehouses.length > 1 &&
              actionRow.items.length > 1
            "
          >
            <ElFormItem label="默认发货">
              <span class="break-all">{{ actionRow.items[0].name_zh }} 及下方未单独选仓的商品</span>
            </ElFormItem>
            <ElFormItem v-for="line in actionRow.items.slice(1)" :key="line.id" label="单独选仓">
              <span class="break-all">{{ line.name_zh }}</span>
              <ElSelect
                v-model="allocations[line.id]"
                clearable
                placeholder="沿用发货仓库"
                :disabled="saving"
              >
                <ElOption
                  v-for="item in warehouses"
                  :key="item.value"
                  :label="item.label"
                  :value="item.value"
                />
              </ElSelect>
            </ElFormItem>
          </template>
          <ElFormItem label="审核说明"><ElInput v-model="reason" maxlength="500" /></ElFormItem>
        </template>
        <template v-else>
          <ElFormItem v-if="batchWarehouses[0]" label="本次出库仓">
            <ElSelect v-model="warehouse" :disabled="saving" @change="resetShipment">
              <ElOption
                v-for="id in batchWarehouses"
                :key="id"
                :label="(actionRow?.warehouse_names?.[id] ?? '仓库') + ' #' + id"
                :value="id"
              />
            </ElSelect>
          </ElFormItem>
          <ElTable :data="shipItems" row-key="id" class="mb-4">
            <ElTableColumn prop="name_zh" label="商品" />
            <ElTableColumn prop="remaining" label="待发数量" width="100" />
            <ElTableColumn label="本次发货" width="170">
              <template #default="{ row }"
                ><ElInputNumber v-model="row.quantity" :min="0" :max="row.remaining" :precision="0"
              /></template>
            </ElTableColumn>
          </ElTable>
          <ElFormItem label="承运商"><ElInput v-model="carrier" maxlength="100" /></ElFormItem>
          <ElFormItem label="运单号"><ElInput v-model="tracking" maxlength="100" /></ElFormItem>
        </template>
      </ElForm>
      <template #footer>
        <ElButton @click="action = undefined">取消</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="
            action === 'confirm'
              ? actionRow?.mode === 'SHARED' && !warehouse
              : !shipItems.some((item) => item.quantity > 0)
          "
          @click="submitAction"
          >确定</ElButton
        >
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { saveAs } from 'file-saver'
  import request from '@/utils/http'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useUserStore } from '@/store/modules/user'
  import {
    dealerOrderTaxLabel,
    type DealerOrderTax,
    type DealerQuoteItem
  } from '@/api/waimao/dealer-quotation'
  import DealerAssistedOrder from './DealerAssistedOrder.vue'
  import DealerReturnForm from './DealerReturnForm.vue'

  defineOptions({ name: 'WaimaoDealerOrders' })
  interface Order {
    warehouse_id: number
    warehouses: Record<number, number>
    warehouse_names: Record<number, string>
    id: number
    dealer_store_id: number
    customer_id: number
    sales_no: string
    sales_status_code: string
    shipping_status: string
    order_date: string
    customer: string
    channel: string
    mode: 'SHARED' | 'INDEPENDENT'
    source: string
    is_temporary_transfer?: boolean
    delivery: string
    recipient: string
    requested_date?: string | null
    customer_po_no?: string | null
    revisions: {
      version: number
      status: 'PENDING' | 'REJECTED' | 'APPROVED'
      reason: string
      review_reason: string | null
      previous_total: string
      total: string
      previous_items: Array<Pick<DealerQuoteItem, 'id' | 'name_zh' | 'unit_code' | 'quantity'>>
      items: Array<Pick<DealerQuoteItem, 'id' | 'name_zh' | 'unit_code' | 'quantity'>>
    }[]
    cancel_request?: {
      status: 'PENDING' | 'REJECTED' | 'APPROVED'
      reason: string
      review_reason?: string
    }
    phone: string
    address: string
    remark: string
    exchange_return_id?: number
    exchange_original_no?: string
    exchange_difference?: string
    subtotal: string
    fees: string
    discount: string
    promotion?: {
      id: number
      name: string
      gift?: { name: string; quantity: number; unit: string }
    }
    tax?: DealerOrderTax | null
    total: string
    items: DealerQuoteItem[]
  }
  interface Shipment {
    id: number
    replacement_return_id: number | null
    carrier: string
    tracking_no: string
    items: DealerQuoteItem[]
  }
  interface DealerReturn {
    id: number
    kind: string
    status: string
    reason: string
    refund_amount: string
    exchange_order_id: number | null
    exchange_order_no: string | null
    exchange_order_status: string | null
    exchange_difference: string | null
    has_attachment: number
    items: DealerQuoteItem[]
  }
  const { hasAuth } = useAuth()
  const user = useUserStore()
  const orderMenu = computed(() => user.info.permissions?.includes('waimao.menu.DmsOrders'))
  const shipmentMenu = computed(() => user.info.permissions?.includes('waimao.menu.DmsShipments'))
  const afterSalesMenu = computed(() =>
    user.info.permissions?.includes('waimao.menu.DmsAfterSales')
  )
  const canApplyReturn = computed(
    () => afterSalesMenu.value && user.info.afterSalesEnabled && hasAuth('create_return')
  )
  const canCreateExchangeOrder = computed(
    () => orderMenu.value && user.info.permissions?.includes('waimao.page.dealer_orders.create')
  )
  const route = useRoute()
  const router = useRouter()
  const section = computed(() => route.meta.dmsSection)
  const queryText = (key: string) => String(route.query[key] ?? '')
  const queryId = (key: string) =>
    /^\d+$/.test(queryText(key)) ? Number(queryText(key)) : undefined
  const rows = ref<Order[]>([])
  const returnRows = ref<
    Array<DealerReturn & { order_id: number; sales_no: string; customer: string; channel: string }>
  >([])
  const returnKeyword = ref('')
  const returnStatus = ref('')
  const returnKind = ref('')
  const returnMonth = ref('')
  const returnOrder = ref<Order>()
  const returnCreateVisible = ref(false)
  const activeReturn = ref<number>()
  const returnFilters = ref<{ keyword?: string; status?: string; month?: string; kind?: string }>(
    {}
  )
  const keyword = ref(queryText('keyword'))
  const status = ref('')
  const initialQueue = queryText('queue')
  const queue = ref(
    section.value === 'shipments'
      ? 'ship'
      : ['review', 'confirmed'].includes(initialQueue)
        ? initialQueue
        : 'all'
  )
  const overdue = ref(queryText('overdue') === '1')
  const channels = ref<Array<{ id: number; name: string }>>([])
  let loadedChannels = false
  const source = ref('')
  const temporaryTransfer = ref('')
  const dates = ref<[string, string] | undefined>(
    queryText('from') && queryText('to') ? [queryText('from'), queryText('to')] : undefined
  )
  const scopedStore = ref(queryId('store_id'))
  const scopedProduct = ref(queryId('product_id'))
  const scopedCustomer = ref(queryId('customer_id'))
  const scopedEmployee = ref(queryId('employee_id'))
  const handoverOwner = ref(queryId('handover_owner_id'))
  const exporting = ref(false)
  const filters = computed(() => ({
    keyword: keyword.value.trim(),
    status: queue.value === 'review' ? 'DEALER_PENDING' : status.value,
    confirmed: queue.value === 'confirmed' ? '1' : undefined,
    awaiting_shipment: queue.value === 'ship' ? '1' : undefined,
    overdue: overdue.value ? '1' : undefined,
    source: source.value,
    temporary_transfer: temporaryTransfer.value || undefined,
    store_id: scopedStore.value,
    product_id: scopedProduct.value,
    customer_id: scopedCustomer.value,
    employee_id: scopedEmployee.value,
    handover_owner_id: handoverOwner.value,
    from: dates.value?.[0],
    to: dates.value?.[1]
  }))
  const current = ref<Order>()
  const shipments = ref<Shipment[]>([])
  const returns = ref<DealerReturn[]>([])
  const returnAttachment = ref('')
  const returnVisible = ref(false)
  const receivingReturn = ref<DealerReturn>()
  const replacement = ref<{ id: number; carrier: string; tracking_no: string; reason: string }>()
  const returnLines = ref<Array<DealerQuoteItem & { good: number }>>([])
  const returnStates: Record<string, string> = {
    PENDING: '待审核',
    APPROVED: '待验收',
    REJECTED: '已拒绝',
    REFUND_PENDING: '待退款',
    COMPLETED: '已完成',
    REPLACEMENT_PENDING: '待补发',
    RESHIPPED: '补发待签收',
    EXCHANGE_READY: '待登记换出单',
    EXCHANGE_ORDERED: '换出单待履约'
  }
  const returnKinds: Record<string, string> = {
    RETURN: '常规退货',
    QUALITY: '质量退货',
    REFUND_ONLY: '仅退款',
    EXCHANGE: '换货',
    SHORT: '少发补货',
    DAMAGED: '破损补发'
  }
  const printDocument = ref<{
    title: string
    items: DealerQuoteItem[]
    carrier?: string
    tracking_no?: string
  }>()
  const page = ref(1)
  const total = ref(0)
  const loading = ref(false)
  const assistedVisible = ref(queryText('create') === '1' && hasAuth('create'))
  const exchangeOrder = ref<Order & { returnId: number }>()
  const reorder = ref<Order>()
  const states: Record<string, string> = {
    DEALER_PENDING: '待审核',
    DEALER_REJECTED: '审核拒绝',
    DEALER_CONFIRMED: '已确认',
    DEALER_COMPLETED: '已完成',
    DEALER_CANCELLED: '已取消',
    DEALER_PARTIAL_CANCELLED: '部分取消'
  }
  const shippingStates: Record<string, string> = {
    NOT_SHIPPED: '未发货',
    PARTIAL: '部分发货',
    SHIPPED: '已发货'
  }
  const cancelStates = { PENDING: '待审核', APPROVED: '已通过', REJECTED: '已拒绝' }
  const action = ref<'confirm' | 'ship'>()
  const actionRow = ref<Order>()
  const saving = ref(false)
  const warehouses = ref<Array<{ value: number; label: string }>>([])
  const warehouse = ref(0)
  const reason = ref('')
  const carrier = ref('')
  const tracking = ref('')
  const requestId = ref('')
  const allocations = ref<Record<number, number>>({})
  const pendingItems = ref<
    Array<{ id: number; name_zh: string; remaining: number; quantity: number; warehouse: number }>
  >([])
  const batchWarehouses = computed(() => [
    ...new Set(pendingItems.value.map((item) => item.warehouse))
  ])
  const shipItems = computed(() =>
    pendingItems.value.filter((item) => item.warehouse === warehouse.value)
  )

  function resetShipment() {
    carrier.value = ''
    tracking.value = ''
    requestId.value = crypto.randomUUID()
  }

  async function openAction(row: Order, kind: 'confirm' | 'ship') {
    actionRow.value = row
    if (kind === 'confirm') {
      reason.value = ''
      warehouse.value = 0
      allocations.value = {}
      if (row.mode === 'SHARED') {
        warehouses.value = (
          await request.get<{ items: typeof warehouses.value }>({
            url: '/api/dealer-orders/warehouses'
          })
        ).items
      }
    } else {
      resetShipment()
      pendingItems.value = row.items
        .map((item) => ({
          id: item.id,
          warehouse: row.warehouses?.[item.id] ?? row.warehouse_id ?? 0,
          name_zh: item.name_zh,
          remaining: item.quantity - (item.shipped_quantity ?? 0),
          quantity: 0
        }))
        .filter((item) => item.remaining > 0)
      warehouse.value = batchWarehouses.value[0] ?? 0
    }
    action.value = kind
  }

  async function submitAction() {
    if (!actionRow.value || !action.value || saving.value) return
    saving.value = true
    try {
      const id = actionRow.value.id
      if (action.value === 'confirm') {
        await request.post({
          url: '/api/dealer-orders/confirm',
          headers: { 'Content-Type': 'application/json' },
          data: {
            id,
            warehouse_id: warehouse.value,
            warehouses: allocations.value,
            reason: reason.value
          }
        })
        ElMessage.success('已确认订单并预占库存')
      } else {
        await request.post({
          url: '/api/dealer-orders/ship',
          headers: { 'Content-Type': 'application/json' },
          data: {
            id,
            request_id: requestId.value,
            carrier: carrier.value,
            tracking_no: tracking.value,
            items: shipItems.value
              .filter((item) => item.quantity > 0)
              .map((item) => ({ product_id: item.id, quantity: item.quantity }))
          }
        })
        ElMessage.success('已登记本次发货')
      }
      action.value = undefined
      await load()
    } finally {
      saving.value = false
    }
  }

  async function resetFilters() {
    keyword.value = ''
    status.value = ''
    source.value = ''
    temporaryTransfer.value = ''
    dates.value = undefined
    overdue.value = false
    scopedStore.value = undefined
    scopedProduct.value = undefined
    scopedCustomer.value = undefined
    scopedEmployee.value = undefined
    handoverOwner.value = undefined
    if (queryId('id')) {
      const rest = { ...route.query }
      delete rest.id
      await router.replace({ query: rest })
    }
    return search()
  }

  async function load() {
    loading.value = true
    try {
      if (section.value === 'after-sales') {
        const result = await request.get<
          Api.Common.PaginatedResponse<(typeof returnRows.value)[number]>
        >({
          url: '/api/dealer-orders/returns',
          params: { ...returnFilters.value, page: page.value, limit: 20 }
        })
        returnRows.value = result.records
        total.value = result.total
        return
      }
      const result = await request.get<
        Api.Common.PaginatedResponse<Order> & { channels?: typeof channels.value }
      >({
        url: '/api/dealer-orders',
        params: {
          page: page.value,
          id: queryId('id'),
          with_channels: loadedChannels ? undefined : '1',
          ...filters.value
        }
      })
      if (result.channels) {
        channels.value = result.channels
        loadedChannels = true
      }
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function search() {
    if (section.value === 'after-sales') {
      returnFilters.value = {
        keyword: returnKeyword.value.trim(),
        status: returnStatus.value,
        month: returnMonth.value,
        kind: returnKind.value
      }
    }
    page.value = 1
    return load()
  }

  async function reject(row: Order) {
    const result = await ElMessageBox.prompt('填写订单拒绝原因', '拒绝订单', {
      inputValidator: (value) => (value?.trim() ? true : '请输入拒绝原因')
    }).catch(() => undefined)
    if (!result) return
    await request.post({
      url: '/api/dealer-orders/reject',
      data: { id: row.id, reason: result.value }
    })
    ElMessage.success('订单已拒绝')
    await load()
  }

  async function reviewCancellation(row: Order, decision: 'approve' | 'reject') {
    const result = await ElMessageBox.prompt('请填写审核说明', '审核取消申请', {
      inputValidator: (value) => (value?.trim() ? true : '请输入说明')
    }).catch(() => undefined)
    if (!result) return
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-orders/cancel',
        data: { id: row.id, decision, reason: result.value }
      })
      ElMessage.success('取消申请已审核')
      await load()
      const updated = rows.value.find((item) => item.id === row.id)
      if (updated) await openOrder(updated)
      else current.value = undefined
    } finally {
      saving.value = false
    }
  }

  async function printOrder(shipment?: Shipment, picking = false) {
    if (shipment || picking) {
      printDocument.value = shipment
        ? {
            ...shipment,
            title: (shipment.replacement_return_id ? '补发单 ' : '发货单 ') + shipment.id
          }
        : {
            title: '拣货单',
            items: current
              .value!.items.map((line) => ({
                ...line,
                quantity:
                  line.quantity - (line.shipped_quantity ?? 0) - (line.cancelled_quantity ?? 0)
              }))
              .filter((line) => line.quantity > 0)
          }
      await nextTick()
    }
    window.print()
    printDocument.value = undefined
  }

  async function openOrder(row: Order) {
    current.value = row
    shipments.value = []
    returns.value = []
    const [shipping, afterSales] = await Promise.all([
      request.get<{ items: Shipment[] }>({
        url: '/api/dealer-orders/shipments',
        params: { id: row.id }
      }),
      request.get<{ items: DealerReturn[] }>({
        url: '/api/dealer-orders/returns',
        params: { order_id: row.id }
      })
    ])
    if (current.value?.id === row.id) {
      shipments.value = shipping.items
      returns.value = afterSales.items
    }
  }

  /** 由售后单定位获授权的原订单及对应处理记录。 */
  async function openReturnOrder(id: number, returnId: number) {
    const result = await request.get<Api.Common.PaginatedResponse<Order>>({
      url: '/api/dealer-orders',
      params: { id }
    })
    if (!result.records.length) {
      ElMessage.warning('原订单不存在或无权查看')
      return
    }
    activeReturn.value = returnId
    await openOrder(result.records[0])
  }

  /** 从售后列表选订单，或者直接使用已打开的原订单。 */
  function openReturnForm(order?: Order) {
    returnOrder.value = order
    returnCreateVisible.value = true
  }

  /** 代客登记后刷新售后列表及当前订单中的发货和售后状态。 */
  async function refreshReturns() {
    if (current.value) await openOrder(current.value)
    if (section.value === 'after-sales') await search()
  }

  /** 直接沿用原订单的经销商、渠道及交货资料登记换出单。 */
  function startExchangeOrder(order: Order, returnId: number) {
    exchangeOrder.value = { ...order, returnId }
    reorder.value = undefined
    assistedVisible.value = true
    current.value = undefined
  }

  async function reviewRevision(order: Order, version: number, action: 'approve' | 'reject') {
    const result = await ElMessageBox.prompt('请填写变更审核说明', '订单变更', {
      inputValidator: (value) => (value?.trim() ? true : '请输入说明')
    }).catch(() => undefined)
    if (!result || saving.value) return
    saving.value = true
    try {
      current.value = await request.post<Order>({
        url: '/api/dealer-orders/revise',
        data: { id: order.id, version, action, reason: result.value.trim() }
      })
      await load()
    } finally {
      saving.value = false
    }
  }

  async function viewReturnAttachment(id: number) {
    if (!current.value) return
    const result = await request.get<{ attachment: string }>({
      url: '/api/dealer-orders/returns',
      params: { order_id: current.value.id, attachment_id: id }
    })
    returnAttachment.value = result.attachment
  }

  function prepareReturn(row: DealerReturn) {
    receivingReturn.value = row
    returnLines.value = row.items.map((line) => ({ ...line, good: line.quantity }))
    returnVisible.value = true
  }

  async function sendReplacement() {
    if (!replacement.value || saving.value) return
    saving.value = true
    try {
      await request.post({
        url: '/api/dealer-orders/returns/change',
        data: { ...replacement.value, action: 'replace' }
      })
      replacement.value = undefined
      if (current.value) await openOrder(current.value)
      if (section.value === 'after-sales') await load()
      ElMessage.success('补发已登记')
    } finally {
      saving.value = false
    }
  }

  async function changeReturn(
    row: DealerReturn,
    action: 'approve' | 'reject' | 'receive' | 'refund'
  ) {
    const title = action === 'refund' ? '确认线下出款，请记录转账流水号' : '填写售后处理说明'
    const reason = await ElMessageBox.prompt(title, '售后处理', {
      inputValidator: (value) => !!value?.trim() || '请输入处理说明'
    })
      .then((result) => result.value)
      .catch(() => '')
    if (!reason) return
    await request.post({
      url: '/api/dealer-orders/returns/change',
      data: {
        id: row.id,
        action,
        reason,
        good:
          action === 'receive'
            ? returnLines.value
                .filter((line) => line.good > 0)
                .map((line) => ({ product_id: line.id, quantity: line.good }))
            : []
      }
    })
    returnVisible.value = false
    if (current.value) await openOrder(current.value)
    if (section.value === 'after-sales') await load()
    ElMessage.success('售后已更新')
  }

  async function exportOrders(document?: 'shipments') {
    exporting.value = true
    try {
      const { blob, filename } = await request.download({
        url: '/api/dealer-orders/export',
        params: { ...filters.value, document, format: 'xlsx' },
        fallbackFilename: document ? '经销商发货明细.xlsx' : '经销商订单明细.xlsx'
      })
      saveAs(blob, filename)
    } finally {
      exporting.value = false
    }
  }

  async function exportReturns() {
    exporting.value = true
    try {
      const { blob, filename } = await request.download({
        url: '/api/dealer-orders/returns/export',
        params: returnFilters.value,
        fallbackFilename: '经销商售后明细.xlsx'
      })
      saveAs(blob, filename)
    } finally {
      exporting.value = false
    }
  }

  onMounted(async () => {
    await load()
    if (queryId('id') && rows.value[0]) await openOrder(rows.value[0])
  })
</script>

<style scoped>
  .dealer-orders-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
  }

  .dealer-orders-head > div {
    margin-right: auto;
  }

  .dealer-orders-head h1 {
    font-size: 20px;
    font-weight: 700;
  }

  .dealer-orders-head p {
    margin: 4px 0 0;
    color: var(--el-text-color-secondary);
  }

  .order-cell-secondary {
    display: block;
    color: var(--art-gray-600);
    font-size: 13px;
  }

  .dealer-render-only {
    display: none;
  }

  @media print {
    .dealer-render-only {
      display: block;
    }
    :global(body:has(#dealer-order-print) *) {
      visibility: hidden;
    }
    :global(body:has(#dealer-order-print) #dealer-order-print),
    :global(body:has(#dealer-order-print) #dealer-order-print *) {
      visibility: visible;
    }
    :global(#dealer-order-print) {
      position: absolute;
      inset: 0;
      overflow: visible;
      width: 100%;
    }
  }
</style>
