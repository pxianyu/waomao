<template>
  <section class="waimao-shipping-orders-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="!meta"
            @click="openExportRange"
          >
            全部导出
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Refresh"
            :disabled="!meta"
            @click="openExportTaskDrawer"
          >
            导出任务
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="selectedRows.length === 0"
            @click="openMergeTemplateExport"
          >
            合并导出
          </ElButton>
          <ElButton v-if="hasAuth('view')" :icon="Tickets" @click="openBoard">出运看板</ElButton>
        </div>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            :placeholder="`选择${field.label}`"
            @change="reload"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElDatePicker
            v-else-if="field.type === 'date'"
            v-model="filters[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
            @change="reload"
          />
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :placeholder="`输入${field.label}`"
            :prefix-icon="Search"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" :disabled="!meta" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTabs v-if="meta?.statusTabs?.length" v-model="activeStatus" class="status-tabs">
        <ElTabPane
          v-for="tab in meta.statusTabs"
          :key="String(tab.value)"
          :label="tab.label"
          :name="String(tab.value)"
        />
      </ElTabs>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @selection-change="selectedRows = $event"
      >
        <ElTableColumn type="selection" width="46" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTag v-if="statusColumns.includes(column.key)" effect="plain" type="info">
              {{ formatCell(row, column.key) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="280" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Edit"
              @click="openStatusDialog(row)"
              >状态</ElButton
            >
            <ElButton
              v-if="hasAuth('export')"
              link
              type="primary"
              :icon="Download"
              @click="openTemplateExport(row)"
              >导出</ElButton
            >
            <ElButton
              v-if="hasAuth('delete')"
              link
              type="danger"
              :icon="Delete"
              :loading="deletingId === row.id"
              @click="deleteRow(row)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="pager">
        <ElPagination
          v-model:current-page="page.page"
          v-model:page-size="page.limit"
          background
          layout="prev, pager, next, total"
          :total="total"
          @current-change="loadRows"
        />
      </div>
    </div>

    <ElDialog v-model="dialogVisible" :title="dialogTitle" width="1180px" destroy-on-close>
      <ElForm
        v-loading="detailLoading"
        class="shipping-order-form"
        label-width="118px"
        :model="form"
      >
        <ElFormItem label="销售订单">
          <ElInput v-model="form.sales_no" disabled />
        </ElFormItem>
        <ElFormItem label="客户">
          <ElInput v-model="form.customer_name" disabled />
        </ElFormItem>
        <ElFormItem label="销售日期">
          <ElInput v-model="form.sales_order_date" disabled />
        </ElFormItem>
        <ElFormItem label="交货日期">
          <ElInput v-model="form.delivery_date" disabled />
        </ElFormItem>
        <ElFormItem label="出运单号">
          <ElInput v-model="form.shipping_no" disabled />
        </ElFormItem>
        <ElFormItem label="服务商">
          <ElSelect
            v-model="form.service_provider_id"
            clearable
            filterable
            remote
            :remote-method="searchServiceProviders"
            :loading="providerLoading"
            placeholder="搜索服务商编号、名称或联系人"
          >
            <ElOption
              v-for="option in serviceProviderOptions"
              :key="option.value"
              :label="option.label"
              :value="option.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="出运状态" required>
          <ElSelect v-model="form.status" filterable>
            <ElOption
              v-for="option in detailPayload?.status_options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="订舱日期">
          <ElDatePicker v-model="form.order_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="报检日期">
          <ElDatePicker v-model="form.inspection_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="委托日期">
          <ElDatePicker v-model="form.consignment_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="预计开船">
          <ElDatePicker v-model="form.etd" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="预计到港">
          <ElDatePicker v-model="form.eta" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="装柜日期">
          <ElDatePicker v-model="form.container_loaded_at" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="实际出运">
          <ElDatePicker
            v-model="form.actual_departure_date"
            type="date"
            value-format="YYYY-MM-DD"
          />
        </ElFormItem>
        <ElFormItem label="装运港">
          <ElSelect v-model="form.loading_port_code" filterable clearable>
            <ElOption
              v-for="option in detailPayload?.loading_ports || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="目的港">
          <ElSelect v-model="form.destination_port_code" filterable clearable>
            <ElOption
              v-for="option in detailPayload?.destination_ports || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="运输方式">
          <ElSelect v-model="form.transport_mode_code" filterable clearable>
            <ElOption
              v-for="option in detailPayload?.transport_modes || []"
              :key="option.value"
              :label="option.label"
              :value="option.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="船名">
          <ElInput v-model="form.ship_name" clearable />
        </ElFormItem>
        <ElFormItem label="航次">
          <ElInput v-model="form.voyage_no" clearable />
        </ElFormItem>
        <ElFormItem label="柜号">
          <ElInput v-model="form.container_no" clearable />
        </ElFormItem>
        <ElFormItem label="封号">
          <ElInput v-model="form.seal_no" clearable />
        </ElFormItem>
        <ElFormItem label="报关单号">
          <ElInput v-model="form.customs_declaration_no" clearable />
        </ElFormItem>
        <ElFormItem label="提单号">
          <ElInput v-model="form.bill_of_lading_no" clearable />
        </ElFormItem>
        <ElFormItem label="物流单号">
          <ElInput v-model="form.logistics_no" clearable />
        </ElFormItem>
        <ElFormItem label="出口公司">
          <ElInput v-model="form.export_company" clearable />
        </ElFormItem>
        <ElFormItem label="出口联系人">
          <ElInput v-model="form.export_company_contact" clearable />
        </ElFormItem>
        <ElFormItem label="出口电话">
          <ElInput v-model="form.export_company_phone" clearable />
        </ElFormItem>
        <ElFormItem label="出口邮箱">
          <ElInput v-model="form.export_company_email" clearable />
        </ElFormItem>
        <ElFormItem label="出口地址" class="form-item-wide">
          <ElInput v-model="form.export_company_address" clearable />
        </ElFormItem>
        <ElFormItem label="收货公司">
          <ElInput v-model="form.consignee_company" clearable />
        </ElFormItem>
        <ElFormItem label="收货联系人">
          <ElInput v-model="form.consignee_contact" clearable />
        </ElFormItem>
        <ElFormItem label="收货电话">
          <ElInput v-model="form.consignee_phone" clearable />
        </ElFormItem>
        <ElFormItem label="收货邮箱">
          <ElInput v-model="form.consignee_email" clearable />
        </ElFormItem>
        <ElFormItem label="收货地址" class="form-item-wide">
          <ElInput v-model="form.consignee_address" clearable />
        </ElFormItem>
        <ElFormItem v-for="index in 10" :key="`shuxing${index}`" :label="`属性${index}`">
          <ElInput v-model="form[`shuxing${index}`]" clearable />
        </ElFormItem>
        <ElFormItem label="备注" class="form-item-full">
          <ElInput v-model="form.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>

      <div class="detail-head">
        <div>
          <h2>出运明细</h2>
          <p>{{ detailItems.length }} 项产品，出运数量 {{ totalQuantity }}</p>
        </div>
      </div>

      <ElTable
        class="detail-table"
        :data="detailItems"
        height="300"
        row-key="sales_order_item_id"
        show-summary
        :summary-method="shippingItemSummary"
      >
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="SKU" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="spec_zh" label="规格" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="unit_code" label="单位" width="90" />
        <ElTableColumn prop="order_qty" label="订单数量" width="110" />
        <ElTableColumn prop="other_shipped_qty" label="已出运" width="110" />
        <ElTableColumn prop="pending_qty" label="待出运" width="110" />
        <ElTableColumn prop="quantity" label="本次出运" width="160">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.quantity"
              :min="0"
              :precision="4"
              controls-position="right"
              @update:model-value="recalculateShippingItem(row)"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn prop="package_unit" label="包装单位" width="100" />
        <ElTableColumn prop="inner_qty" label="内包装数量" width="120" />
        <ElTableColumn prop="volume_m3" label="单件体积" width="100" />
        <ElTableColumn prop="gross_weight" label="单件毛重" width="100" />
        <ElTableColumn prop="net_weight" label="单件净重" width="100" />
        <ElTableColumn prop="case_qty" label="总箱数" width="100" />
        <ElTableColumn prop="total_gross_weight" label="总毛重" width="100" />
        <ElTableColumn prop="total_net_weight" label="总净重" width="100" />
        <ElTableColumn prop="total_volume_m3" label="总体积" width="100" />
      </ElTable>

      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton v-if="canSaveCurrentForm" type="primary" :loading="saving" @click="saveRow"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="statusDialogVisible" title="修改运输状态" width="420px" destroy-on-close>
      <ElForm label-width="92px">
        <ElFormItem label="出运单号">
          <ElInput :model-value="statusForm.shipping_no" disabled />
        </ElFormItem>
        <ElFormItem label="运输状态">
          <ElSelect v-model="statusForm.status" class="status-select">
            <ElOption
              v-for="option in meta?.statusOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="statusDialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="savingStatus" @click="saveStatus">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="templateVisible" :title="templatePayload?.title || '模板导出'" width="760px">
      <ElTable v-loading="templateLoading" :data="templateRows" row-key="template_id">
        <ElTableColumn prop="type_label" label="类型" min-width="120" show-overflow-tooltip />
        <ElTableColumn
          prop="template_name"
          label="模板名称"
          min-width="190"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="export_name"
          label="导出文件命名"
          min-width="150"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_by" label="创建人" width="110" />
        <ElTableColumn label="操作" width="110" fixed="right">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              :icon="Download"
              :loading="downloadingTemplateId === Number(row.template_id || 0)"
              @click="downloadTemplate(row)"
            >
              导出
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer>
        <ElButton @click="templateVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="exportRangeVisible" title="全部导出" width="420px" destroy-on-close>
      <ElForm class="export-range-form" label-width="92px" :model="exportRangeForm">
        <ElFormItem label="起始条">
          <ElInputNumber v-model="exportRangeForm.num1" :min="1" controls-position="right" />
        </ElFormItem>
        <ElFormItem label="结束条">
          <ElInputNumber v-model="exportRangeForm.num2" :min="1" controls-position="right" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="exportRangeVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="exportRangeSaving" @click="createExportRange">
          创建任务
        </ElButton>
      </template>
    </ElDialog>

    <ElDrawer v-model="exportTaskVisible" title="导出任务" size="860px">
      <ElTable v-loading="exportTaskLoading" :data="exportTaskRows" height="520" row-key="id">
        <ElTableColumn prop="id" label="任务ID" width="90" />
        <ElTableColumn label="状态" width="110">
          <template #default="{ row }">
            <ElTag :type="taskStatusType(row.status)" effect="plain">
              {{ taskStatusText(row.status) }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="row_count" label="行数" width="90" />
        <ElTableColumn prop="file_name" label="文件名" min-width="180" show-overflow-tooltip />
        <ElTableColumn
          prop="error_message"
          label="失败原因"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_at" label="创建时间" width="170" />
        <ElTableColumn prop="finished_at" label="完成时间" width="170" />
        <ElTableColumn label="操作" width="160" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status === 'SUCCESS'"
              link
              type="primary"
              :icon="Download"
              :loading="downloadExportTaskId === row.id"
              @click="downloadExportTask(row)"
            >
              下载
            </ElButton>
            <ElButton
              v-if="row.status === 'FAILED'"
              link
              type="primary"
              :icon="Refresh"
              :loading="retryExportTaskId === row.id"
              @click="retryExportTask(row)"
            >
              重试
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="exportTaskPage.page"
          v-model:page-size="exportTaskPage.limit"
          background
          layout="prev, pager, next, total"
          :total="exportTaskTotal"
          @current-change="loadExportTasks"
        />
      </div>
    </ElDrawer>

    <ElDrawer v-model="boardVisible" title="出运看板" size="920px">
      <div v-loading="boardLoading" class="board-drawer">
        <div class="board-summary">
          <div v-for="item in boardSummaryItems" :key="item.label" class="summary-item">
            <span>{{ item.label }}</span>
            <strong>{{ item.value }}</strong>
          </div>
        </div>
        <ElTable :data="boardRows" height="560" row-key="sales_order_id">
          <ElTableColumn prop="sales_no" label="销售订单" min-width="140" show-overflow-tooltip />
          <ElTableColumn prop="customer_name" label="客户" min-width="160" show-overflow-tooltip />
          <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
          <ElTableColumn prop="sku_no" label="SKU" min-width="110" show-overflow-tooltip />
          <ElTableColumn prop="name_zh" label="产品名称" min-width="170" show-overflow-tooltip />
          <ElTableColumn prop="order_qty" label="订单数量" width="110" />
          <ElTableColumn prop="shipped_qty" label="已出运" width="100" />
          <ElTableColumn prop="pending_qty" label="待出运" width="100" />
          <ElTableColumn prop="item_status_text" label="状态" width="100" />
          <ElTableColumn prop="delivery_date" label="交货日期" width="120" />
          <ElTableColumn prop="created_by_name" label="业务员" width="110" />
        </ElTable>
        <div class="pager">
          <ElPagination
            v-model:current-page="boardPage.page"
            v-model:page-size="boardPage.limit"
            background
            layout="prev, pager, next, total"
            :total="boardTotal"
            @current-change="loadBoard"
          />
        </div>
      </div>
    </ElDrawer>
  </section>
</template>

<script setup lang="ts">
  import { Delete, Download, Edit, Refresh, Search, Tickets } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { useRoute, useRouter } from 'vue-router'
  import {
    downloadShippingOrderExportTask,
    fetchDeleteShippingOrder,
    fetchCreateShippingOrderExportRange,
    fetchDownloadShippingOrderMergeTemplate,
    fetchDownloadShippingOrderTemplate,
    fetchSaveShippingOrder,
    fetchShippingOrderExportTasks,
    fetchShippingOrderBoard,
    fetchShippingOrderDetail,
    fetchShippingOrderList,
    fetchShippingOrderMeta,
    fetchShippingServiceProviders,
    fetchShippingOrderTemplates,
    fetchUpdateShippingOrderStatus,
    retryShippingOrderExportTask
  } from '@/api/waimao/shipping'
  import type {
    ShippingBoardItem,
    ShippingBoardPayload,
    ShippingField,
    ShippingOrderFormPayload,
    ShippingOrderExportTask,
    ShippingOrderItem,
    ShippingOrderMeta,
    ShippingOrderProductItem,
    ShippingServiceProviderItem,
    ShippingTemplatePayload,
    ShippingTemplateRow
  } from '@/api/waimao/shipping'
  import { useAuth } from '@/hooks/core/useAuth'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoShippingOrders' })

  type ShippingOrderForm = Record<string, string | number | undefined> & {
    id?: number
    sales_order_id?: number
    service_provider_id?: number
  }

  interface ServiceProviderOption {
    value: number
    label: string
  }

  const route = useRoute()
  const router = useRouter()
  const { hasAuth } = useAuth()
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<ShippingOrderForm>({})
  const rows = ref<ShippingOrderItem[]>([])
  const exportTaskRows = ref<ShippingOrderExportTask[]>([])
  const selectedRows = ref<ShippingOrderItem[]>([])
  const detailItems = ref<ShippingOrderProductItem[]>([])
  const serviceProviderOptions = ref<ServiceProviderOption[]>([])
  const templatePayload = ref<ShippingTemplatePayload | null>(null)
  const boardPayload = ref<ShippingBoardPayload | null>(null)
  const boardRows = ref<ShippingBoardItem[]>([])
  const total = ref(0)
  const exportTaskTotal = ref(0)
  const meta = ref<ShippingOrderMeta | null>(null)
  const detailPayload = ref<ShippingOrderFormPayload | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const templateLoading = ref(false)
  const boardLoading = ref(false)
  const exportTaskLoading = ref(false)
  const providerLoading = ref(false)
  const saving = ref(false)
  const exportRangeSaving = ref(false)
  const activeStatus = ref('ALL')
  const deletingId = ref<number>()
  const downloadingTemplateId = ref(0)
  const retryExportTaskId = ref(0)
  const downloadExportTaskId = ref(0)
  const templateOrderId = ref(0)
  const templateMergeIds = ref<number[]>([])
  const dialogVisible = ref(false)
  const statusDialogVisible = ref(false)
  const templateVisible = ref(false)
  const exportRangeVisible = ref(false)
  const exportTaskVisible = ref(false)
  const boardVisible = ref(false)
  const savingStatus = ref(false)
  const boardPage = reactive({ page: 1, limit: 30 })
  const exportTaskPage = reactive({ page: 1, limit: 10 })
  const exportRangeForm = reactive({ num1: 1, num2: 1 })
  const statusForm = reactive({
    id: 0,
    shipping_no: '',
    status: ''
  })
  const statusColumns = ['status_text']

  const pageTitle = computed(() => meta.value?.title || '出运单管理')
  const dialogTitle = computed(
    () => detailPayload.value?.title || `${Number(form.id || 0) > 0 ? '编辑' : '新增'}出运单`
  )
  const templateRows = computed(() =>
    (templatePayload.value?.sections || []).flatMap((section) => section.rows || [])
  )
  const boardTotal = computed(() => Number(boardPayload.value?.summary?.result_count || 0))
  const boardSummaryItems = computed(() => {
    const summary = boardPayload.value?.summary
    const paging = boardPayload.value?.paging
    return [
      { label: '结果产品', value: summary?.result_count ?? 0 },
      { label: '销售订单', value: summary?.sales_order_count ?? 0 },
      { label: '订单数量', value: summary?.product_total_qty ?? '-' },
      { label: '已出运', value: summary?.shipped_total_qty ?? '-' },
      { label: '待出运', value: summary?.pending_total_qty ?? '-' },
      { label: '本页待出运', value: paging?.page_pending_qty ?? '-' }
    ]
  })
  const totalQuantity = computed(() =>
    detailItems.value.reduce((sum, item) => sum + Number(item.quantity || 0), 0).toFixed(4)
  )
  const canSaveCurrentForm = computed(() => {
    if (Number(form.id || 0) > 0) {
      return hasAuth('update')
    }

    return hasAuth('create') || Number(form.sales_order_id || 0) > 0
  })

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      sales_no: 150,
      shipping_no: 150,
      product_summary: 150,
      status_text: 110,
      service_provider: 180,
      service_provider_name: 180,
      export_company: 180,
      consignee_company: 180,
      ship_name: 140,
      voyage_no: 120,
      container_no: 150,
      seal_no: 130,
      customs_declaration_no: 160,
      bill_of_lading_no: 160,
      consignment_date: 120,
      remark: 180,
      created_by_name: 120,
      updated_by_name: 120,
      created_at: 170,
      updated_at: 170
    }
    return widths[key] || 140
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field: ShippingField) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    form.sales_order_id = 0
    form.service_provider_id = undefined
    form.status = 'CREATED'
    detailItems.value = []
    detailPayload.value = null
    serviceProviderOptions.value = []
  }

  const formatCell = (row: ShippingOrderItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const optionText = (value: string | number | undefined) => String(value ?? '')

  const providerLabel = (item: ShippingServiceProviderItem) => {
    const no = optionText(item.provider_no)
    const name = optionText(item.name)
    const contact = optionText(item.contact_name)
    return [no, name, contact].filter(Boolean).join(' / ') || `服务商 ${item.id}`
  }

  const normalizeProviderOptions = (items: ShippingServiceProviderItem[]) =>
    items.map((item) => ({
      value: Number(item.id),
      label: providerLabel(item)
    }))

  const applyDetailPayload = (payload: ShippingOrderFormPayload) => {
    detailPayload.value = payload
    const defaults = payload.defaults || {}
    Object.keys(defaults).forEach((key) => {
      if (key === 'items') {
        return
      }
      const value = defaults[key] as string | number | undefined
      form[key] =
        key === 'id' || key === 'sales_order_id' || key === 'service_provider_id'
          ? Number(value || 0)
          : optionText(value)
    })
    form.id = Number(defaults.id || 0)
    form.sales_order_id = Number(defaults.sales_order_id || 0)
    const serviceProviderId = Number(defaults.service_provider_id || 0)
    form.service_provider_id = serviceProviderId > 0 ? serviceProviderId : undefined
    detailItems.value = Array.isArray(defaults.items) ? defaults.items.map(normalizeItem) : []

    const providerName = optionText(defaults.service_provider_name)
    if (form.service_provider_id && providerName) {
      serviceProviderOptions.value = [{ value: form.service_provider_id, label: providerName }]
    }
  }

  const normalizeItem = (item: ShippingOrderProductItem): ShippingOrderProductItem => {
    const itemId = Number(item.sales_order_item_id || 0)
    const quantity = Number(item.quantity || 0)
    return {
      ...item,
      sales_order_item_id: itemId,
      quantity: Number.isFinite(quantity) && quantity > 0 ? quantity : 0
    }
  }

  const formatShipmentMetric = (value: number) =>
    Number.isFinite(value) ? String(Number(value.toFixed(6))) : '0'

  const recalculateShippingItem = (item: ShippingOrderProductItem) => {
    const quantity = Math.max(0, Number(item.quantity || 0))
    const innerQuantity = Number(item.inner_qty || 0)
    const caseQuantity = innerQuantity > 0 ? quantity / innerQuantity : 0
    item.case_qty = formatShipmentMetric(caseQuantity)
    item.total_net_weight = formatShipmentMetric(caseQuantity * Number(item.net_weight || 0))
    item.total_gross_weight = formatShipmentMetric(caseQuantity * Number(item.gross_weight || 0))
    item.total_volume_m3 = formatShipmentMetric(caseQuantity * Number(item.volume_m3 || 0))
  }

  const shippingItemSummary = ({
    columns,
    data
  }: {
    columns: Array<{ property?: string }>
    data: ShippingOrderProductItem[]
  }) => {
    const sumProperties = new Set([
      'order_qty',
      'other_shipped_qty',
      'pending_qty',
      'quantity',
      'case_qty',
      'total_gross_weight',
      'total_net_weight',
      'total_volume_m3'
    ])
    return columns.map((column, index) => {
      if (index === 0) return '合计'
      const property = column.property || ''
      if (!sumProperties.has(property)) return ''
      const total = data.reduce((sum, item) => sum + Number(item[property] || 0), 0)
      return formatShipmentMetric(total)
    })
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchShippingOrderMeta()
      resetFilters()
    } finally {
      metaLoading.value = false
    }
  }

  const loadRows = async () => {
    if (!meta.value) {
      return
    }
    loading.value = true
    try {
      const result = await fetchShippingOrderList({
        ...page,
        ...filters,
        status_view: activeStatus.value === 'ALL' ? '' : activeStatus.value
      })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
    await openFormFromQuery()
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    resetFilters()
    activeStatus.value = 'ALL'
    reload()
  }

  const openForm = async (row?: ShippingOrderItem, salesOrderId = 0) => {
    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchShippingOrderDetail(Number(row?.id || 0), salesOrderId)
      applyDetailPayload(result.payload)
      await searchServiceProviders('')
    } catch (error) {
      dialogVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '出运单表单加载失败')
    } finally {
      detailLoading.value = false
    }
  }

  const openFormFromQuery = async () => {
    const salesOrderId = Number(route.query.sales_order_id || 0)
    if (salesOrderId <= 0) {
      return
    }
    const query = { ...route.query }
    delete query.sales_order_id
    const cleanHref = router.resolve({ path: route.path, query }).href
    window.history.replaceState(window.history.state, '', cleanHref)
    await openForm(undefined, salesOrderId)
  }

  const searchServiceProviders = async (keyword: string) => {
    providerLoading.value = true
    try {
      const result = await fetchShippingServiceProviders({ page: 1, limit: 50, keyword })
      serviceProviderOptions.value = normalizeProviderOptions(result.records)
    } finally {
      providerLoading.value = false
    }
  }

  const saveRow = async () => {
    if (!Number(form.sales_order_id || 0)) {
      ElMessage.warning('缺少销售订单')
      return
    }
    const items = detailItems.value
      .map((item) => ({
        sales_order_item_id: Number(item.sales_order_item_id || 0),
        quantity: optionText(item.quantity || 0)
      }))
      .filter((item) => item.sales_order_item_id > 0 && Number(item.quantity || 0) > 0)
    if (items.length === 0) {
      ElMessage.warning('请至少填写一个出运产品')
      return
    }

    saving.value = true
    try {
      await fetchSaveShippingOrder({ ...form, items })
      ElMessage.success('出运单已保存')
      dialogVisible.value = false
      await loadRows()
    } finally {
      saving.value = false
    }
  }

  const openStatusDialog = (row: ShippingOrderItem) => {
    statusForm.id = Number(row.id)
    statusForm.shipping_no = String(row.shipping_no || '')
    statusForm.status = String(row.status || '')
    statusDialogVisible.value = true
  }

  const saveStatus = async () => {
    if (statusForm.id <= 0 || !statusForm.status) {
      ElMessage.warning('请选择运输状态')
      return
    }

    savingStatus.value = true
    try {
      await fetchUpdateShippingOrderStatus(statusForm.id, statusForm.status)
      ElMessage.success('运输状态已更新')
      statusDialogVisible.value = false
      await loadRows()
    } finally {
      savingStatus.value = false
    }
  }

  const deleteRow = async (row: ShippingOrderItem) => {
    const id = Number(row.id)
    if (id <= 0) {
      ElMessage.warning('出运单无效')
      return
    }

    try {
      await ElMessageBox.confirm(`确认删除 ${row.shipping_no || '当前出运单'}？`, '删除出运单', {
        type: 'warning'
      })
    } catch {
      return
    }

    deletingId.value = id
    try {
      await fetchDeleteShippingOrder(String(id))
      ElMessage.success('出运单已删除')
      await loadRows()
    } finally {
      deletingId.value = undefined
    }
  }

  const openTemplateExport = async (row: ShippingOrderItem) => {
    const id = Number(row.id || 0)
    if (id <= 0) {
      return
    }

    templateOrderId.value = id
    templateMergeIds.value = []
    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      const result = await fetchShippingOrderTemplates({ id })
      templatePayload.value = result.payload
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const openMergeTemplateExport = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请选择要合并导出的出运单')
      return
    }

    templateOrderId.value = 0
    templateMergeIds.value = ids
    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      const result = await fetchShippingOrderTemplates({ ids: ids.join(','), mode: 'merge' })
      templatePayload.value = result.payload
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const openExportRange = () => {
    const end = Math.min(Math.max(total.value || 1, 1), 200)
    exportRangeForm.num1 = 1
    exportRangeForm.num2 = end
    exportRangeVisible.value = true
  }

  const createExportRange = async () => {
    const start = Number(exportRangeForm.num1 || 0)
    const end = Number(exportRangeForm.num2 || 0)
    if (!Number.isInteger(start) || start <= 0) {
      ElMessage.warning('起始条必须为正整数')
      return
    }
    if (!Number.isInteger(end) || end <= 0) {
      ElMessage.warning('结束条必须为正整数')
      return
    }
    if (end < start) {
      ElMessage.warning('结束条不能小于起始条')
      return
    }
    if (end - start + 1 > 200) {
      ElMessage.warning('一次最多导出 200 条，请分批导出')
      return
    }

    exportRangeSaving.value = true
    try {
      const task = await fetchCreateShippingOrderExportRange({
        ...filters,
        status_view: activeStatus.value,
        num1: start,
        num2: end
      })
      ElMessage.success(task.id ? `导出任务已创建：#${task.id}` : '导出任务已创建')
      exportRangeVisible.value = false
      openExportTaskDrawer()
    } finally {
      exportRangeSaving.value = false
    }
  }

  const openExportTaskDrawer = () => {
    exportTaskVisible.value = true
    exportTaskPage.page = 1
    loadExportTasks()
  }

  const loadExportTasks = async () => {
    exportTaskLoading.value = true
    try {
      const result = await fetchShippingOrderExportTasks({ ...exportTaskPage })
      exportTaskRows.value = result.records
      exportTaskTotal.value = result.total
    } finally {
      exportTaskLoading.value = false
    }
  }

  const retryExportTask = async (row: ShippingOrderExportTask) => {
    retryExportTaskId.value = row.id
    try {
      await retryShippingOrderExportTask(row.id)
      ElMessage.success('导出任务已重新提交')
      await loadExportTasks()
    } finally {
      retryExportTaskId.value = 0
    }
  }

  const downloadExportTask = async (row: ShippingOrderExportTask) => {
    downloadExportTaskId.value = row.id
    try {
      const result = await downloadShippingOrderExportTask(row.id)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } finally {
      downloadExportTaskId.value = 0
    }
  }

  const taskStatusText = (status?: string) => {
    const statusMap: Record<string, string> = {
      PENDING: '等待中',
      RUNNING: '执行中',
      SUCCESS: '已完成',
      FAILED: '失败'
    }
    return statusMap[String(status || '')] || '-'
  }

  const taskStatusType = (status?: string) => {
    if (status === 'SUCCESS') return 'success'
    if (status === 'FAILED') return 'danger'
    if (status === 'RUNNING') return 'warning'
    return 'info'
  }

  const downloadTemplate = async (row: ShippingTemplateRow) => {
    const templateId = Number(row.template_id || row.update_id || 0)
    if (templateId <= 0) {
      return
    }

    downloadingTemplateId.value = templateId
    try {
      const result =
        templateMergeIds.value.length > 0
          ? await fetchDownloadShippingOrderMergeTemplate(templateMergeIds.value, templateId)
          : await fetchDownloadShippingOrderTemplate(templateOrderId.value, templateId)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导出文件已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '出运模板导出失败')
    } finally {
      downloadingTemplateId.value = 0
    }
  }

  const boardParams = () => ({
    ...boardPage,
    bianhao: filters.keyword || '',
    djdate: filters.consignment_date || '',
    custom_key: filters.consignee_key || '',
    other_key: filters.remark_key || '',
    shipping_status: activeStatus.value === 'ALL' ? '' : activeStatus.value
  })

  const loadBoard = async () => {
    boardLoading.value = true
    try {
      const result = await fetchShippingOrderBoard(boardParams())
      boardPayload.value = result
      boardRows.value = result.items || []
      if (result.paging?.page && result.paging.page !== boardPage.page) {
        boardPage.page = result.paging.page
      }
    } finally {
      boardLoading.value = false
    }
  }

  const openBoard = async () => {
    boardVisible.value = true
    boardPage.page = 1
    await loadBoard()
  }

  watch(activeStatus, reload)
  onMounted(loadPage)
</script>

<style scoped lang="scss">
  .waimao-shipping-orders-page {
    padding: 16px;
  }

  .page-panel {
    padding: 18px;
    background: var(--el-bg-color);
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;
  }

  .page-head,
  .detail-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;

    h1,
    h2 {
      margin: 0;
      font-size: 20px;
      font-weight: 650;
      color: var(--el-text-color-primary);
      letter-spacing: 0;
    }

    h2 {
      font-size: 16px;
    }

    p {
      margin: 6px 0 0;
      color: var(--art-text-gray-600);
      letter-spacing: 0;
    }
  }

  .head-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
  }

  .filters {
    margin-bottom: 10px;

    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .status-tabs {
    margin-bottom: 10px;
  }

  .shipping-order-form {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0 14px;
  }

  .shipping-order-form :deep(.el-form-item) {
    margin-bottom: 14px;
  }

  .shipping-order-form :deep(.el-select),
  .shipping-order-form :deep(.el-date-editor) {
    width: 100%;
  }

  .form-item-wide {
    grid-column: span 2;
  }

  .form-item-full {
    grid-column: 1 / -1;
  }

  .detail-head {
    margin: 6px 0 10px;
  }

  .detail-table {
    margin-bottom: 8px;
  }

  .board-summary {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 12px;
  }

  .summary-item {
    min-width: 0;
    padding: 10px 12px;
    border: 1px solid var(--el-border-color-light);
    border-radius: 8px;

    span {
      display: block;
      color: var(--art-text-gray-600);
    }

    strong {
      display: block;
      margin-top: 4px;
      font-size: 18px;
      color: var(--el-text-color-primary);
      overflow-wrap: anywhere;
    }
  }

  .status-select {
    width: 100%;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  @media (width <= 900px) {
    .page-head,
    .detail-head {
      flex-direction: column;
      gap: 12px;
      align-items: stretch;
    }

    .head-actions {
      justify-content: flex-start;
    }

    .filters {
      :deep(.el-form-item),
      :deep(.el-input),
      :deep(.el-select),
      :deep(.el-date-editor) {
        width: 100%;
      }
    }

    .shipping-order-form {
      grid-template-columns: 1fr;
    }

    .board-summary {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .shipping-order-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }
  }
</style>
