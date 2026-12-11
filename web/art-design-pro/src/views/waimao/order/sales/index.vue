<template>
  <section class="waimao-sales-order-page">
    <div v-loading="metaLoading" class="page-panel">
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton
            v-if="hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length !== 1"
            @click="openSelectedForm"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete')"
            :icon="Delete"
            :disabled="selectedRows.length === 0"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton :icon="Refresh" :disabled="!meta" @click="reload">刷新</ElButton>
          <ElDropdown
            v-if="hasAuth('create')"
            :disabled="selectedRows.length !== 1"
            @command="openSelectedPurchaseCommand"
          >
            <ElButton :icon="ShoppingCart" :disabled="selectedRows.length !== 1">
              采购<ElIcon class="el-icon--right"><ArrowDown /></ElIcon>
            </ElButton>
            <template #dropdown>
              <ElDropdownMenu>
                <ElDropdownItem command="single">单一采购</ElDropdownItem>
                <ElDropdownItem command="batch">批量采购</ElDropdownItem>
              </ElDropdownMenu>
            </template>
          </ElDropdown>
          <ElButton
            v-if="hasAuth('create')"
            :icon="CopyDocument"
            :disabled="selectedRows.length !== 1"
            @click="cloneSelected"
            >返单</ElButton
          >
          <ElButton
            v-if="canOpenFollowRecords"
            :icon="Calendar"
            :disabled="!meta"
            @click="router.push(SALES_FOLLOW_RECORDS_PATH)"
          >
            跟踪记录
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="!meta"
            @click="exportCurrentPage"
            >当前导出</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="selectedRows.length === 0"
            @click="exportSelectedRows"
            >选中导出</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :disabled="!meta"
            @click="openExportRange"
            >全部导出</ElButton
          >
          <ElButton
            v-if="hasAuth('export')"
            :icon="Refresh"
            :disabled="!meta"
            @click="openExportTaskDrawer"
          >
            导出任务
          </ElButton>
          <ElButton type="primary" :icon="Plus" :disabled="!meta" @click="openForm()"
            >新增</ElButton
          >
        </div>
      </div>

      <ElTabs v-model="statusView" class="status-tabs" @tab-change="reload">
        <ElTabPane
          v-for="view in meta?.statusViews || []"
          :key="String(view.value)"
          :label="view.label"
          :name="String(view.value)"
        />
      </ElTabs>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElDatePicker
            v-if="field.type === 'date'"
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

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        row-key="id"
        @selection-change="selectedRows = $event"
      >
        <ElTableColumn type="selection" width="46" fixed="left" />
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
        <ElTableColumn label="操作" width="580" fixed="right">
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
              v-if="hasAuth('create')"
              link
              type="primary"
              :icon="CopyDocument"
              :loading="cloningId === row.id"
              @click="cloneRow(row)"
              >返单</ElButton
            >
            <ElButton link type="primary" :icon="Money" @click="openReceipt(row)">收款</ElButton>
            <ElButton link type="primary" :icon="Wallet" @click="openPayment(row)">付款</ElButton>
            <ElButton
              v-if="hasAuth('create')"
              link
              type="primary"
              :icon="ShoppingCart"
              @click="openPurchase(row)"
              >采购</ElButton
            >
            <ElButton
              v-if="canOpenShippingInfo"
              link
              type="primary"
              :icon="Ship"
              @click="openShipping(row)"
              >出运</ElButton
            >
            <ElButton
              v-if="canOpenOutboundInfo"
              link
              type="primary"
              :icon="Box"
              @click="openOutbound(row)"
              >出库</ElButton
            >
            <ElButton
              v-if="canOpenProfitInfo"
              link
              type="primary"
              :icon="TrendCharts"
              @click="openProfit(row)"
              >利润</ElButton
            >
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="Calendar"
              @click="openFollow(row)"
              >跟踪</ElButton
            >
            <ElButton
              v-if="hasAuth('update')"
              link
              type="primary"
              :icon="EditPen"
              @click="openRemark(row)"
              >备注</ElButton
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
              @click="deleteRow(row.id)"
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

    <ElDialog v-model="dialogVisible" :title="dialogTitle" width="1080px" destroy-on-close>
      <ElForm v-loading="detailLoading" class="sales-order-form" label-width="112px" :model="form">
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect
            v-if="field.type === 'customer'"
            v-model="form.customer_id"
            clearable
            filterable
            remote
            :remote-method="searchCustomers"
            :loading="customerLoading"
            placeholder="搜索客户编号或名称"
          >
            <ElOption
              v-for="option in customerOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
          <ElSelect
            v-else-if="field.type === 'select'"
            v-model="form[field.key]"
            filterable
            clearable
          >
            <ElOption
              v-for="option in fieldOptions(field)"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElDatePicker
            v-else-if="field.type === 'date'"
            v-model="form[field.key]"
            type="date"
            value-format="YYYY-MM-DD"
            :placeholder="`选择${field.label}`"
          />
          <ElInputNumber
            v-else-if="field.type === 'number'"
            v-model="form[field.key]"
            :min="0"
            controls-position="right"
          />
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>

      <div class="detail-head">
        <div>
          <h2>产品明细</h2>
          <p>{{ detailItems.length }} 项产品</p>
        </div>
        <ElButton :icon="Plus" @click="openProductPicker">添加产品</ElButton>
      </div>

      <ElTable class="detail-table" :data="detailItems" height="280" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="spec_en" label="规格" min-width="140" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn label="数量" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.quantity"
              :min="0.0001"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="单价" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.unit_price"
              :min="0"
              :precision="4"
              controls-position="right"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="金额" width="120">
          <template #default="{ row }">
            {{ itemAmount(row) }}
          </template>
        </ElTableColumn>
        <ElTableColumn label="备注" min-width="160">
          <template #default="{ row }">
            <ElInput v-model="row.remark" clearable />
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ $index }">
            <ElButton link type="danger" :icon="Delete" @click="removeItem($index)">移除</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="saveRow">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="productPickerVisible" title="选择产品" width="960px">
      <div class="picker-toolbar">
        <ElInput
          v-model="productKeyword"
          clearable
          :prefix-icon="Search"
          placeholder="搜索产品编号、SKU、中文名或英文名"
          @keyup.enter="reloadProducts"
        />
        <ElButton type="primary" :icon="Search" @click="reloadProducts">查询</ElButton>
      </div>
      <ElTable v-loading="productLoading" :data="productRows" height="420" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="SKU" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="中文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="name_en" label="英文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn prop="unit_price" label="默认单价" width="120" />
        <ElTableColumn prop="inventory_qty" label="库存" width="110" />
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" :icon="Plus" @click="addProduct(row)">添加</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <div class="pager">
        <ElPagination
          v-model:current-page="productPage.page"
          v-model:page-size="productPage.limit"
          background
          layout="prev, pager, next, total"
          :total="productTotal"
          @current-change="loadProducts"
        />
      </div>
      <template #footer>
        <ElButton @click="productPickerVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="templateVisible" :title="templatePayload?.title || '模板导出'" width="760px">
      <ElTable v-loading="templateLoading" :data="templateRows" row-key="template_id">
        <ElTableColumn prop="type_label" label="类型" min-width="120" show-overflow-tooltip />
        <ElTableColumn
          prop="template_name"
          label="模板名称"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="export_name"
          label="导出文件命名"
          min-width="160"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_by" label="创建人" width="110" />
        <ElTableColumn label="操作" width="110" fixed="right">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              :icon="Download"
              :loading="downloadingTemplateId === row.template_id"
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

    <ElDialog v-model="exportRangeVisible" title="全部导出" width="520px" destroy-on-close>
      <ElForm class="action-form" label-width="92px" :model="exportRangeForm">
        <ElFormItem label="起始条" required>
          <ElInputNumber v-model="exportRangeForm.num1" :min="1" :precision="0" />
        </ElFormItem>
        <ElFormItem label="结束条" required>
          <ElInputNumber v-model="exportRangeForm.num2" :min="1" :precision="0" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="exportRangeVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="exportRangeSaving" @click="createExportRange">
          创建导出任务
        </ElButton>
      </template>
    </ElDialog>

    <ElDrawer v-model="exportTaskVisible" title="导出任务" size="760px">
      <ElTable v-loading="exportTaskLoading" :data="exportTaskRows" row-key="id" height="520">
        <ElTableColumn prop="id" label="任务ID" width="90" />
        <ElTableColumn prop="status" label="状态" width="110">
          <template #default="{ row }">
            <ElTag :type="taskStatusType(row.status)">
              {{ taskStatusText(row.status) }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="row_count" label="行数" width="90" />
        <ElTableColumn prop="file_name" label="文件名" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="error_message" label="错误" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="created_at" label="创建时间" width="170" />
        <ElTableColumn label="操作" width="150" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="row.status === 'SUCCESS'"
              link
              type="primary"
              :loading="downloadExportTaskId === row.id"
              @click="downloadExportTask(row)"
            >
              下载
            </ElButton>
            <ElButton
              v-if="row.status === 'FAILED'"
              link
              type="primary"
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

    <ElDrawer v-model="followVisible" :title="followTitle" size="560px">
      <ElForm class="action-form" label-width="86px" :model="followForm">
        <ElFormItem label="跟踪日期">
          <ElDatePicker v-model="followForm.follow_at" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="跟踪详情" required>
          <ElInput v-model="followForm.content" type="textarea" :rows="4" />
        </ElFormItem>
      </ElForm>
      <div class="drawer-actions">
        <ElButton type="primary" :loading="followSaving" @click="saveFollow">保存跟踪</ElButton>
      </div>
      <ElTimeline v-loading="followLoading" class="follow-timeline">
        <ElTimelineItem
          v-for="log in followLogs"
          :key="log.id"
          :timestamp="log.follow_at || log.created_at || ''"
        >
          <div class="follow-card">
            <div class="follow-card__meta">{{ log.created_by_name || '-' }}</div>
            <div class="follow-card__content">{{ log.content || '-' }}</div>
          </div>
        </ElTimelineItem>
      </ElTimeline>
    </ElDrawer>

    <ElDrawer v-model="purchaseVisible" :title="purchaseTitle" size="720px">
      <div v-loading="purchaseLoading" class="purchase-drawer">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem label="采购单数">
            {{ purchasePayload?.summary.purchase_order_count || 0 }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="采购状态">
            {{ purchasePayload?.summary.procurement_status_text || '-' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="销售数量">
            {{ purchasePayload?.summary.sales_total_qty_text || '-' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="已采购数量">
            {{ purchasePayload?.summary.purchased_total_qty_text || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <ElForm class="action-form purchase-form" label-width="86px" :model="purchaseForm">
          <ElFormItem label="供应商" required>
            <ElSelect
              v-model="purchaseForm.supplier_id"
              clearable
              filterable
              remote
              :remote-method="searchPurchaseSuppliers"
              :loading="supplierLoading"
              placeholder="搜索供应商编号或名称"
            >
              <ElOption
                v-for="option in supplierOptions"
                :key="String(option.value)"
                :label="option.label"
                :value="Number(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem v-if="hasAuth('update')" label="采购状态">
            <ElSelect v-model="purchaseForm.status">
              <ElOption
                v-for="option in purchasePayload?.status_options || []"
                :key="String(option.value)"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
          </ElFormItem>
        </ElForm>

        <div class="drawer-actions">
          <ElButton
            type="primary"
            :icon="ShoppingCart"
            :loading="creatingPurchase"
            @click="createPurchase"
            >快速创建</ElButton
          >
          <ElButton :icon="EditPen" @click="openDetailedPurchase">按明细创建</ElButton>
          <ElButton :icon="ShoppingCart" @click="openBatchPurchase">批量采购</ElButton>
          <ElButton
            v-if="hasAuth('update')"
            :loading="purchaseStatusSaving"
            @click="savePurchaseStatus"
            >保存状态</ElButton
          >
        </div>

        <div
          v-for="section in purchasePayload?.sections || []"
          :key="section.title"
          class="flow-section"
        >
          <div class="flow-section__head">
            <h3>{{ section.title }}</h3>
            <p>{{ section.rows.length }} 条</p>
          </div>
          <ElTable :data="section.rows" height="220">
            <ElTableColumn
              v-for="(header, index) in section.headers"
              :key="`${section.title}-${header}-${index}`"
              :label="header"
              :min-width="index === 0 ? 80 : 130"
              show-overflow-tooltip
            >
              <template #default="{ row }">
                <ElImage
                  v-if="flowImageCell(row[index])"
                  class="flow-cell-image"
                  :src="flowImageCell(row[index])?.src"
                  :alt="flowImageCell(row[index])?.alt || '产品图片'"
                  fit="cover"
                  preview-teleported
                />
                <span v-else>{{ formatFlowCell(row[index]) }}</span>
              </template>
            </ElTableColumn>
          </ElTable>
        </div>
      </div>
    </ElDrawer>

    <ElDrawer v-model="shippingVisible" :title="shippingTitle" size="88%">
      <div v-loading="shippingLoading" class="shipping-drawer">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem label="出运单数">
            {{ shippingPayload?.record_count_text || '0个结果' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="出运状态">
            {{ shippingPayload?.status_text || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <div v-if="canUpdateShippingInfo" class="shipping-status-editor">
          <span>设置出运状态</span>
          <ElSelect v-model="shippingForm.status">
            <ElOption
              v-for="option in shippingPayload?.status_select_options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElButton type="primary" :loading="shippingStatusSaving" @click="saveShippingStatus"
            >保存状态</ElButton
          >
        </div>

        <div
          v-for="section in shippingPayload?.sections || []"
          :key="section.title"
          class="flow-section"
        >
          <div class="flow-section__head">
            <h3>{{ section.title }}</h3>
            <p>{{ section.rows.length }} 条</p>
          </div>
          <ElTable :data="section.rows" height="240">
            <ElTableColumn
              v-for="(header, index) in section.headers"
              :key="`${section.title}-${header}-${index}`"
              :label="header"
              :min-width="index === 0 ? 80 : 140"
              show-overflow-tooltip
            >
              <template #default="{ row }">
                <ElImage
                  v-if="flowImageCell(row[index])"
                  class="flow-cell-image"
                  :src="flowImageCell(row[index])?.src"
                  :alt="flowImageCell(row[index])?.alt || '产品图片'"
                  fit="cover"
                  preview-teleported
                />
                <span v-else>{{ formatFlowCell(row[index]) }}</span>
              </template>
            </ElTableColumn>
          </ElTable>
        </div>
      </div>
    </ElDrawer>

    <ElDrawer v-model="outboundVisible" :title="outboundTitle" size="88%">
      <div v-loading="outboundLoading" class="outbound-drawer">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem label="出库记录">
            {{ outboundPayload?.record_count_text || '0次出库记录' }}
          </ElDescriptionsItem>
          <ElDescriptionsItem label="出库状态">
            {{ outboundPayload?.status_text || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <div
          v-for="section in outboundPayload?.sections || []"
          :key="section.title"
          class="flow-section"
        >
          <div class="flow-section__head">
            <h3>{{ section.title }}</h3>
            <p>{{ section.rows.length }} 条</p>
          </div>
          <ElTable :data="section.rows" height="240">
            <ElTableColumn
              v-for="(header, index) in section.headers"
              :key="`${section.title}-${header}-${index}`"
              :label="header"
              :min-width="index === 0 ? 80 : 140"
              show-overflow-tooltip
            >
              <template #default="{ row }">
                <ElImage
                  v-if="flowImageCell(row[index])"
                  class="flow-cell-image"
                  :src="flowImageCell(row[index])?.src"
                  :alt="flowImageCell(row[index])?.alt || '产品图片'"
                  fit="cover"
                  preview-teleported
                />
                <span v-else>{{ formatFlowCell(row[index]) }}</span>
              </template>
            </ElTableColumn>
          </ElTable>
        </div>
      </div>
    </ElDrawer>

    <ElDrawer v-model="financeVisible" :title="financeTitle" size="88%">
      <div v-loading="financeLoading" class="finance-drawer">
        <ElDescriptions :column="2" border>
          <ElDescriptionsItem
            v-for="item in financeSummaryItems"
            :key="item.label"
            :label="item.label"
          >
            {{ item.value || '-' }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <div class="drawer-actions">
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :aria-label="financeMode === 'receipt' ? '登记收款' : '登记付款'"
            @click="openFinanceForm()"
          >
            {{ financeMode === 'receipt' ? '登记收款' : '登记付款' }}
          </ElButton>
        </div>

        <template v-if="financeMode === 'receipt' && receiptPayload">
          <div class="receipt-status-editor">
            <span>收款状态</span>
            <ElSelect v-model="receiptStatus" :disabled="!hasAuth('update')">
              <ElOption
                v-for="option in receiptPayload.receipt_status_options"
                :key="option.value"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
            <ElButton
              v-if="hasAuth('update')"
              type="primary"
              :loading="receiptStatusSaving"
              @click="saveReceiptStatus"
              >提交保存</ElButton
            >
          </div>

          <ElTabs v-model="receiptTab">
            <ElTabPane label="收客户货款" name="customer">
              <div class="flow-section">
                <div class="flow-section__head">
                  <h3>收客户货款</h3>
                  <p>{{ receiptPayload.customer_rows.length }} 条</p>
                </div>
                <ElTable :data="receiptPayload.customer_rows" height="320">
                  <ElTableColumn prop="no" label="No." width="70" fixed="left" />
                  <ElTableColumn prop="settlement_account_name" label="结算账户" min-width="160" />
                  <ElTableColumn prop="receipt_type_text" label="收款类型" min-width="120" />
                  <ElTableColumn prop="payment_date" label="收款日期" width="120" />
                  <ElTableColumn prop="amount" label="收款金额" min-width="120" />
                  <ElTableColumn prop="exchange_rate" label="汇率" min-width="100" />
                  <ElTableColumn prop="rmb_amount" label="兑人民币金额" min-width="140" />
                  <ElTableColumn
                    prop="voucher_image"
                    label="收款图片"
                    min-width="140"
                    show-overflow-tooltip
                  />
                  <ElTableColumn prop="remark" label="备注" min-width="180" show-overflow-tooltip />
                  <ElTableColumn prop="created_by_name" label="创建人" min-width="110" />
                  <ElTableColumn prop="created_at" label="创建时间" min-width="170" />
                  <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
                  <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
                  <ElTableColumn label="操作" width="130" fixed="right">
                    <template #default="{ row }">
                      <ElButton
                        v-if="hasAuth('update')"
                        link
                        type="primary"
                        :icon="Edit"
                        @click="openFinanceForm(row.id)"
                        >编辑</ElButton
                      >
                      <ElButton
                        v-if="hasAuth('delete')"
                        link
                        type="danger"
                        :icon="Delete"
                        @click="deleteFinanceRecord(row.id)"
                        >删除</ElButton
                      >
                    </template>
                  </ElTableColumn>
                </ElTable>
                <div class="finance-summary">
                  <span
                    >收款金额合计：{{ receiptPayload.summary.customer_amount_text || '0' }}</span
                  >
                  <span
                    >兑人民币合计：{{
                      receiptPayload.summary.customer_rmb_amount_text || '0'
                    }}</span
                  >
                </div>
              </div>
            </ElTabPane>

            <ElTabPane label="收退税款" name="rebate">
              <div class="flow-section">
                <div class="flow-section__head">
                  <h3>关联采购订单</h3>
                  <p>{{ receiptPayload.purchase_rows.length }} 条</p>
                </div>
                <ElTable :data="receiptPayload.purchase_rows" height="280">
                  <ElTableColumn prop="no" label="No." width="70" fixed="left" />
                  <ElTableColumn prop="purchase_no" label="采购订单编号" min-width="150" />
                  <ElTableColumn
                    prop="supplier_name"
                    label="供应商"
                    min-width="160"
                    show-overflow-tooltip
                  />
                  <ElTableColumn prop="purchase_status_text" label="订单状态" min-width="120" />
                  <ElTableColumn prop="order_date" label="单据日期" width="120" />
                  <ElTableColumn prop="expected_delivery_date" label="预计交货日期" width="130" />
                  <ElTableColumn prop="total_amount" label="采购总金额" min-width="130" />
                  <ElTableColumn prop="remark" label="备注" min-width="180" show-overflow-tooltip />
                  <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
                  <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
                </ElTable>
                <div class="finance-summary">
                  合计：{{ receiptPayload.summary.purchase_amount_text || '0' }}
                </div>
                <div class="receipt-status-editor">
                  <span>退税金额</span>
                  <ElInputNumber
                    v-model="taxRebateAmount"
                    :min="0"
                    :precision="4"
                    controls-position="right"
                    :disabled="!hasAuth('update')"
                  />
                  <ElButton
                    v-if="hasAuth('update')"
                    type="primary"
                    :loading="taxRebateSaving"
                    @click="saveTaxRebateAmount"
                    >提交保存</ElButton
                  >
                </div>
              </div>
            </ElTabPane>
          </ElTabs>
        </template>

        <template v-else-if="paymentPayload">
          <div class="flow-section">
            <div class="flow-section__head">
              <h3>一般付款项</h3>
              <p>{{ paymentPayload.general_rows.length }} 条</p>
            </div>
            <ElTable :data="paymentPayload.general_rows" height="280">
              <ElTableColumn prop="no" label="No." width="70" fixed="left" />
              <ElTableColumn
                prop="payee_name"
                label="收款方"
                min-width="140"
                show-overflow-tooltip
              />
              <ElTableColumn
                prop="account_name"
                label="账户名"
                min-width="140"
                show-overflow-tooltip
              />
              <ElTableColumn
                prop="bank_name"
                label="开户行"
                min-width="140"
                show-overflow-tooltip
              />
              <ElTableColumn
                prop="account_no"
                label="银行账户"
                min-width="160"
                show-overflow-tooltip
              />
              <ElTableColumn prop="is_paid_text" label="是否已付款" width="110" />
              <ElTableColumn prop="settlement_account_name" label="结算账户" min-width="140" />
              <ElTableColumn prop="payment_date" label="付款日期" width="120" />
              <ElTableColumn prop="amount" label="付款金额" min-width="120" />
              <ElTableColumn prop="payment_type_text" label="付款类型" min-width="120" />
              <ElTableColumn
                prop="voucher_image"
                label="付款图片"
                min-width="120"
                show-overflow-tooltip
              />
              <ElTableColumn prop="remark" label="备注" min-width="160" show-overflow-tooltip />
              <ElTableColumn prop="created_by_name" label="创建人" min-width="110" />
              <ElTableColumn prop="created_at" label="创建时间" min-width="170" />
              <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
              <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
              <ElTableColumn label="操作" width="130" fixed="right">
                <template #default="{ row }">
                  <ElButton
                    v-if="hasAuth('update')"
                    link
                    type="primary"
                    :icon="Edit"
                    @click="openFinanceForm(row.id)"
                    >编辑</ElButton
                  >
                  <ElButton
                    v-if="hasAuth('delete')"
                    link
                    type="danger"
                    :icon="Delete"
                    @click="deleteFinanceRecord(row.id)"
                    >删除</ElButton
                  >
                </template>
              </ElTableColumn>
            </ElTable>
            <div class="finance-summary"
              >合计：{{ paymentPayload.summary.general_amount_text || '0' }}</div
            >
          </div>

          <div class="flow-section">
            <div class="flow-section__head">
              <h3>采购成本项</h3>
              <p>{{ paymentPayload.purchase_rows.length }} 条</p>
            </div>
            <ElTable :data="paymentPayload.purchase_rows" height="260">
              <ElTableColumn prop="no" label="No." width="70" fixed="left" />
              <ElTableColumn prop="purchase_no" label="采购订单编号" min-width="150" />
              <ElTableColumn
                prop="supplier_name"
                label="供应商"
                min-width="160"
                show-overflow-tooltip
              />
              <ElTableColumn prop="purchase_status_text" label="订单状态" min-width="120" />
              <ElTableColumn prop="order_date" label="单据日期" width="120" />
              <ElTableColumn prop="expected_delivery_date" label="预计交货日期" width="130" />
              <ElTableColumn prop="total_amount" label="采购总金额" min-width="130" />
              <ElTableColumn prop="remark" label="备注" min-width="180" show-overflow-tooltip />
              <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
              <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
              <ElTableColumn label="操作" width="90" fixed="right">
                <template #default="{ row }">
                  <ElButton link type="primary" @click="openPurchaseOrderDetail(row)"
                    >查看</ElButton
                  >
                </template>
              </ElTableColumn>
            </ElTable>
            <div class="finance-summary"
              >合计：{{ paymentPayload.summary.purchase_amount_text || '0' }}</div
            >
            <div class="purchase-cost-editor">
              <span>采购成本总金额</span>
              <ElInputNumber
                v-model="purchaseCostAmount"
                :min="0"
                :precision="4"
                controls-position="right"
              />
              <ElButton
                v-if="hasAuth('update')"
                type="primary"
                :loading="purchaseCostSaving"
                @click="savePurchaseCost"
                >提交保存</ElButton
              >
            </div>
          </div>
        </template>
      </div>
    </ElDrawer>

    <ElDialog v-model="financeFormVisible" :title="financeFormTitle" width="640px" destroy-on-close>
      <ElForm
        v-loading="financeFormLoading"
        class="finance-form"
        label-width="104px"
        :model="financeForm"
      >
        <template v-if="financeMode === 'receipt'">
          <ElFormItem label="收款日期" required>
            <ElDatePicker
              v-model="financeForm.payment_date"
              type="date"
              value-format="YYYY-MM-DD"
            />
          </ElFormItem>
          <ElFormItem label="结算账户">
            <ElSelect v-model="financeForm.settlement_account_id" filterable clearable>
              <ElOption
                v-for="option in receiptFormPayload?.settlement_accounts || []"
                :key="String(option.value)"
                :label="option.label"
                :value="Number(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="收款类型">
            <ElSelect v-model="financeForm.receipt_type_code" filterable clearable>
              <ElOption
                v-for="option in receiptFormPayload?.receipt_types || []"
                :key="String(option.value)"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="收款金额" required>
            <ElInputNumber
              v-model="financeForm.amount"
              :min="0"
              :precision="4"
              controls-position="right"
            />
          </ElFormItem>
          <ElFormItem label="汇率" required>
            <ElInputNumber
              v-model="financeForm.exchange_rate"
              :min="0"
              :precision="6"
              controls-position="right"
            />
          </ElFormItem>
        </template>

        <template v-else>
          <ElFormItem label="服务商">
            <ElSelect
              v-model="financeForm.service_provider_id"
              filterable
              clearable
              @change="applyPaymentServiceProvider"
            >
              <ElOption
                v-for="option in paymentFormPayload?.service_providers || []"
                :key="String(option.value)"
                :label="option.label"
                :value="Number(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="付款日期" required>
            <ElDatePicker
              v-model="financeForm.payment_date"
              type="date"
              value-format="YYYY-MM-DD"
            />
          </ElFormItem>
          <ElFormItem label="收款方">
            <ElInput v-model="financeForm.payee_name" clearable />
          </ElFormItem>
          <ElFormItem label="账户名">
            <ElInput v-model="financeForm.payee_account_name" clearable />
          </ElFormItem>
          <ElFormItem label="开户行">
            <ElInput v-model="financeForm.payee_bank_name" clearable />
          </ElFormItem>
          <ElFormItem label="银行账户">
            <ElInput v-model="financeForm.payee_account_no" clearable />
          </ElFormItem>
          <ElFormItem label="结算账户">
            <ElSelect v-model="financeForm.settlement_account_id" filterable clearable>
              <ElOption
                v-for="option in paymentFormPayload?.settlement_accounts || []"
                :key="String(option.value)"
                :label="option.label"
                :value="Number(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="付款类型">
            <ElSelect v-model="financeForm.payment_type_code" filterable clearable>
              <ElOption
                v-for="option in paymentFormPayload?.payment_types || []"
                :key="String(option.value)"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="是否已付款">
            <ElSelect v-model="financeForm.is_paid">
              <ElOption
                v-for="option in paymentFormPayload?.paid_flags || []"
                :key="String(option.value)"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="付款金额" required>
            <ElInputNumber
              v-model="financeForm.amount"
              :min="0"
              :precision="4"
              controls-position="right"
            />
          </ElFormItem>
        </template>

        <ElFormItem label="凭证图片">
          <ElImage
            v-if="financeForm.voucher_image"
            class="mr-3 size-16 rounded"
            :src="financeForm.voucher_image"
            :preview-src-list="[financeForm.voucher_image]"
            preview-teleported
            fit="cover"
          />
          <ArtMaterialUpload
            :auto-upload="false"
            :limit="1"
            :show-file-list="true"
            accept=".jpg,.jpeg,.png,.gif,.webp"
            :on-change="selectFinanceVoucher"
            :on-remove="clearFinanceVoucher"
          >
            <ElButton :icon="Upload">选择图片</ElButton>
          </ArtMaterialUpload>
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="financeForm.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="financeFormVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="financeSaving" @click="saveFinanceRecord">保存</ElButton>
      </template>
    </ElDialog>
    <ElDialog v-model="remarkVisible" title="编辑备注" width="520px" destroy-on-close>
      <ElForm class="action-form" label-width="72px" :model="remarkForm">
        <ElFormItem label="订单">
          <ElInput v-model="remarkForm.sales_no" disabled />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="remarkForm.remark" type="textarea" :rows="5" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="remarkVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="remarkSaving" @click="saveRemark">保存</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    ArrowDown,
    Box,
    Calendar,
    CopyDocument,
    Delete,
    Download,
    Edit,
    EditPen,
    Money,
    Plus,
    Refresh,
    Search,
    Ship,
    ShoppingCart,
    TrendCharts,
    Upload,
    Wallet
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox, type UploadFile } from 'element-plus'
  import {
    downloadSalesOrderExportTask,
    fetchCloneSalesOrder,
    fetchCreateSalesOrderPurchase,
    fetchCreateSalesOrderExportRange,
    fetchDeleteSalesOrderPayment,
    fetchDeleteSalesOrderReceipt,
    fetchDeleteSalesOrder,
    fetchDownloadSalesOrderTemplate,
    fetchSalesOrderCustomers,
    fetchSalesOrderDetail,
    fetchSalesOrderFollowLogs,
    fetchSalesOrderFromQuotation,
    fetchSalesOrderFromSample,
    fetchSalesOrderList,
    fetchSalesOrderMeta,
    fetchSalesOrderPaymentForm,
    fetchSalesOrderPaymentInfo,
    fetchSalesOrderOutboundInfo,
    fetchSalesOrderProducts,
    fetchSalesOrderPurchaseInfo,
    fetchSalesOrderPurchaseSuppliers,
    fetchSalesOrderShippingInfo,
    fetchSalesOrderReceiptForm,
    fetchSalesOrderReceiptInfo,
    fetchSalesOrderTemplates,
    fetchSalesOrderExportTasks,
    fetchSaveSalesOrderPayment,
    fetchSaveSalesOrderPurchaseCost,
    fetchSaveSalesOrderFollow,
    fetchSaveSalesOrderReceipt,
    fetchUpdateSalesOrderReceiptStatus,
    fetchUpdateSalesOrderShippingStatus,
    fetchUpdateSalesOrderTaxRebate,
    fetchSaveSalesOrderRemark,
    fetchSaveSalesOrder,
    fetchUpdateSalesOrderPurchaseStatus,
    retrySalesOrderExportTask
  } from '@/api/waimao/sales-order'
  import type {
    SalesOrderDetailPayload,
    SalesOrderDictOption,
    SalesOrderField,
    SalesOrderFlowCell,
    SalesOrderPaymentFormPayload,
    SalesOrderPaymentPayload,
    SalesOrderReceiptFormPayload,
    SalesOrderReceiptPayload,
    SalesOrderFollowLog,
    SalesOrderItem,
    SalesOrderMeta,
    SalesOrderOption,
    SalesOrderOutboundPayload,
    SalesOrderPurchaseCostRow,
    SalesOrderPurchasePayload,
    SalesOrderShippingPayload,
    SalesOrderProductItem,
    SalesOrderExportTask,
    SalesOrderTemplatePayload,
    SalesOrderTemplateRow
  } from '@/api/waimao/sales-order'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useMenuStore } from '@/store/modules/menu'
  import { saveBlobFile } from '@/utils/download'
  import { hasMenuAuth, hasMenuPath } from '@/utils/menu-tree'
  import { useRoute, useRouter } from 'vue-router'

  defineOptions({ name: 'WaimaoOrderSales' })

  type SalesOrderForm = Record<string, string | number | undefined> & {
    id?: number
    customer_id?: number
    quotation_id?: number
  }
  type SalesOrderFinanceMode = 'receipt' | 'payment'
  interface SalesOrderFinanceForm {
    sales_order_id: number
    payment_id: number
    service_provider_id?: number
    settlement_account_id: number
    payment_date: string
    amount: number
    exchange_rate: number
    receipt_type_code: string
    payment_type_code: string
    is_paid: string | number
    payee_name: string
    payee_account_name: string
    payee_bank_name: string
    payee_account_no: string
    voucher_image: string
    remark: string
  }

  const page = reactive({ page: 1, limit: 15 })
  const productPage = reactive({ page: 1, limit: 10 })
  const exportTaskPage = reactive({ page: 1, limit: 10 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<SalesOrderForm>({})
  const rows = ref<SalesOrderItem[]>([])
  const selectedRows = ref<SalesOrderItem[]>([])
  const exportTaskRows = ref<SalesOrderExportTask[]>([])
  const detailItems = ref<SalesOrderProductItem[]>([])
  const customerOptions = ref<SalesOrderOption[]>([])
  const productRows = ref<SalesOrderProductItem[]>([])
  const templatePayload = ref<SalesOrderTemplatePayload | null>(null)
  const followLogs = ref<SalesOrderFollowLog[]>([])
  const purchasePayload = ref<SalesOrderPurchasePayload | null>(null)
  const shippingPayload = ref<SalesOrderShippingPayload | null>(null)
  const outboundPayload = ref<SalesOrderOutboundPayload | null>(null)
  const financePayload = ref<SalesOrderReceiptPayload | SalesOrderPaymentPayload | null>(null)
  const receiptFormPayload = ref<SalesOrderReceiptFormPayload | null>(null)
  const paymentFormPayload = ref<SalesOrderPaymentFormPayload | null>(null)
  const financeVoucherFile = ref<File | null>(null)
  const supplierOptions = ref<SalesOrderOption[]>([])
  const total = ref(0)
  const productTotal = ref(0)
  const exportTaskTotal = ref(0)
  const productKeyword = ref('')
  const statusView = ref('ALL')
  const templateOrderId = ref(0)
  const followOrderId = ref(0)
  const followOrderLabel = ref('')
  const purchaseOrderId = ref(0)
  const purchaseOrderLabel = ref('')
  const shippingOrderId = ref(0)
  const shippingOrderLabel = ref('')
  const outboundOrderId = ref(0)
  const outboundOrderLabel = ref('')
  const financeOrderId = ref(0)
  const financeOrderLabel = ref('')
  const financeMode = ref<SalesOrderFinanceMode>('receipt')
  const purchaseCostAmount = ref(0)
  const receiptStatus = ref('UNRECEIVED')
  const receiptTab = ref('customer')
  const taxRebateAmount = ref(0)
  const followForm = reactive({
    sales_order_id: 0,
    follow_at: '',
    content: ''
  })
  const purchaseForm = reactive({
    sales_order_id: 0,
    supplier_id: undefined as number | undefined,
    status: ''
  })
  const shippingForm = reactive({
    sales_order_id: 0,
    status: ''
  })
  const exportRangeForm = reactive({
    num1: 1,
    num2: 1
  })
  const remarkForm = reactive({
    id: 0,
    sales_no: '',
    remark: ''
  })
  const financeForm = reactive<SalesOrderFinanceForm>({
    sales_order_id: 0,
    payment_id: 0,
    service_provider_id: undefined,
    settlement_account_id: 0,
    payment_date: '',
    amount: 0,
    exchange_rate: 1,
    receipt_type_code: '',
    payment_type_code: '',
    is_paid: '0',
    payee_name: '',
    payee_account_name: '',
    payee_bank_name: '',
    payee_account_no: '',
    voucher_image: '',
    remark: ''
  })
  const SALES_FOLLOW_RECORDS_PATH = '/waimao/source-permissions/yw-xiaoshoudingdan-genzongjilu'
  const SALES_SHIPPING_PATH = '/waimao/source-permissions/yw-xiaoshoudingdan-chuyun'
  const SALES_OUTBOUND_PATH = '/waimao/source-permissions/yw-xiaoshoudingdan-chuku'
  const SALES_PROFIT_PATH = '/waimao/source-permissions/yw-xiaoshoudingdan-lirun'
  const route = useRoute()
  const router = useRouter()
  const menuStore = useMenuStore()
  const meta = ref<SalesOrderMeta | null>(null)
  const detailPayload = ref<SalesOrderDetailPayload | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const templateLoading = ref(false)
  const followLoading = ref(false)
  const purchaseLoading = ref(false)
  const shippingLoading = ref(false)
  const outboundLoading = ref(false)
  const financeLoading = ref(false)
  const financeFormLoading = ref(false)
  const saving = ref(false)
  const financeSaving = ref(false)
  const purchaseCostSaving = ref(false)
  const receiptStatusSaving = ref(false)
  const taxRebateSaving = ref(false)
  const followSaving = ref(false)
  const remarkSaving = ref(false)
  const creatingPurchase = ref(false)
  const purchaseStatusSaving = ref(false)
  const shippingStatusSaving = ref(false)
  const exportRangeSaving = ref(false)
  const exportTaskLoading = ref(false)
  const customerLoading = ref(false)
  const supplierLoading = ref(false)
  const productLoading = ref(false)
  const cloningId = ref(0)
  const downloadingTemplateId = ref(0)
  const retryExportTaskId = ref(0)
  const downloadExportTaskId = ref(0)
  const dialogVisible = ref(false)
  const productPickerVisible = ref(false)
  const templateVisible = ref(false)
  const followVisible = ref(false)
  const purchaseVisible = ref(false)
  const shippingVisible = ref(false)
  const outboundVisible = ref(false)
  const exportRangeVisible = ref(false)
  const exportTaskVisible = ref(false)
  const financeVisible = ref(false)
  const financeFormVisible = ref(false)
  const remarkVisible = ref(false)
  const statusColumns = [
    'sales_status_text',
    'shipping_status_text',
    'payment_status_text',
    'procurement_status_text'
  ]

  const { hasAuth } = useAuth()
  const canOpenFollowRecords = computed(() =>
    hasMenuPath(menuStore.menuList, SALES_FOLLOW_RECORDS_PATH)
  )
  const canOpenShippingInfo = computed(() => hasMenuPath(menuStore.menuList, SALES_SHIPPING_PATH))
  const canUpdateShippingInfo = computed(() =>
    hasMenuAuth(menuStore.menuList, SALES_SHIPPING_PATH, 'update')
  )
  const canOpenOutboundInfo = computed(() => hasMenuPath(menuStore.menuList, SALES_OUTBOUND_PATH))
  const canOpenProfitInfo = computed(() => hasMenuPath(menuStore.menuList, SALES_PROFIT_PATH))
  const pageTitle = computed(() => meta.value?.title || '销售订单')
  const dialogTitle = computed(
    () => detailPayload.value?.title || `${Number(form.id || 0) > 0 ? '编辑' : '新增'}销售订单`
  )
  const templateRows = computed(() =>
    (templatePayload.value?.sections || []).flatMap((section) => section.rows || [])
  )
  const followTitle = computed(() => `${followOrderLabel.value || '销售订单'} 跟踪记录`)
  const purchaseTitle = computed(() => `${purchaseOrderLabel.value || '销售订单'} 采购信息`)
  const shippingTitle = computed(() => `${shippingOrderLabel.value || '销售订单'} 出运信息`)
  const outboundTitle = computed(() => `${outboundOrderLabel.value || '销售订单'} 出库信息`)
  const financeTitle = computed(
    () =>
      `${financeOrderLabel.value || '销售订单'} ${financeMode.value === 'receipt' ? '收款信息' : '付款信息'}`
  )
  const financeFormTitle = computed(
    () =>
      `${Number(financeForm.payment_id || 0) > 0 ? '编辑' : '登记'}${financeMode.value === 'receipt' ? '收款' : '付款'}`
  )
  const paymentPayload = computed(() =>
    financeMode.value === 'payment'
      ? (financePayload.value as SalesOrderPaymentPayload | null)
      : null
  )
  const receiptPayload = computed(() =>
    financeMode.value === 'receipt'
      ? (financePayload.value as SalesOrderReceiptPayload | null)
      : null
  )
  const financeSummaryItems = computed(() => {
    if (!financePayload.value) {
      return []
    }
    if (financeMode.value === 'receipt') {
      const payload = financePayload.value as SalesOrderReceiptPayload
      return [
        { label: '客户收款记录', value: String(payload.summary.customer_count || 0) },
        { label: '客户收款金额', value: optionText(payload.summary.customer_amount_text) },
        { label: '订单总金额', value: optionText(payload.summary.total_amount) },
        { label: '收款状态', value: optionText(payload.summary.receipt_status_text) }
      ]
    }

    const payload = financePayload.value as SalesOrderPaymentPayload
    return [
      { label: '一般付款', value: String(payload.summary.general_count || 0) },
      { label: '关联采购订单', value: String(payload.summary.purchase_count || 0) },
      { label: '一般付款金额', value: optionText(payload.summary.general_amount_text) },
      { label: '采购订单合计', value: optionText(payload.summary.purchase_amount_text) },
      { label: '采购成本总金额', value: optionText(payload.purchase_cost_amount) }
    ]
  })

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      folder_path: 130,
      sales_no: 150,
      customer_name: 190,
      product_summary: 130,
      sales_status_text: 120,
      shipping_status_text: 120,
      payment_status_text: 120,
      procurement_status_text: 120,
      final_amount: 120,
      owner_name: 120,
      updated_at: 170
    }
    return widths[key] || 130
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    form.customer_id = 0
    form.quotation_id = 0
    detailItems.value = []
    detailPayload.value = null
    customerOptions.value = []
  }

  const formatCell = (row: SalesOrderItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const optionText = (value: string | number | undefined) => String(value ?? '')

  const flowImageCell = (value: SalesOrderFlowCell | undefined) => {
    if (typeof value !== 'object' || value?.type !== 'image' || !value.src) {
      return null
    }
    return value
  }

  const formatFlowCell = (value: SalesOrderFlowCell | undefined) => {
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const fieldOptions = (field: SalesOrderField) => {
    const optionKey = field.optionKey || ''
    const rawOptions = optionKey
      ? detailPayload.value?.options?.[optionKey] || []
      : field.options || []
    return rawOptions.map((option: SalesOrderDictOption | SalesOrderOption) => {
      const value = 'item_value' in option ? option.item_value : option.value
      const label = 'item_label' in option ? option.item_label : option.label
      return {
        value: optionText(value),
        label: optionText(label || value)
      }
    })
  }

  const applyDetailPayload = (payload: SalesOrderDetailPayload) => {
    detailPayload.value = payload
    const defaults = payload.defaults || {}
    form.id = Number(defaults.id || 0)
    form.customer_id = Number(defaults.customer_id || 0)
    form.quotation_id = Number(defaults.quotation_id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      if (field.key === 'customer_id') {
        return
      }
      form[field.key] = defaultFieldValue(field, defaults[field.key] as string | number | undefined)
    })
    detailItems.value = Array.isArray(defaults.items) ? defaults.items.map(normalizeItem) : []
    const customerName = optionText(defaults.customer_name)
    if (form.customer_id && customerName) {
      customerOptions.value = [{ value: form.customer_id, label: customerName }]
    }
  }

  const defaultFieldValue = (field: SalesOrderField, value: string | number | undefined) => {
    if (field.type === 'number') {
      if (field.key === 'exchange_rate' && (value === undefined || value === '')) {
        return 1
      }
      return Number(value || 0)
    }
    return optionText(value)
  }

  const normalizeItem = (item: SalesOrderProductItem): SalesOrderProductItem => {
    const productId = Number(item.product_id || item.id || 0)
    const quantity = Number(item.quantity || 1)
    const unitPrice = Number(item.unit_price || 0)
    return {
      ...item,
      product_id: productId,
      quantity: Number.isFinite(quantity) && quantity > 0 ? quantity : 1,
      unit_price: Number.isFinite(unitPrice) ? unitPrice : 0,
      remark: optionText(item.remark)
    }
  }

  const itemAmount = (row: SalesOrderProductItem) => {
    const amount = Number(row.quantity || 0) * Number(row.unit_price || 0)
    return amount.toFixed(2)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchSalesOrderMeta()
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
      const result = await fetchSalesOrderList({
        ...page,
        ...filters,
        status_view: statusView.value
      })
      rows.value = result.records
      total.value = result.total
      selectedRows.value = []
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    await loadMeta()
    await loadRows()
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const openSelectedForm = () => {
    const row = selectedRows.value[0]
    if (row) {
      openForm(row)
    }
  }

  const openSelectedPurchaseCommand = async (command: string) => {
    const row = selectedRows.value[0]
    if (!row) return
    if (command === 'batch') {
      await router.push({
        path: '/waimao/procurement/pending',
        query: { batchSalesOrderId: String(row.id), salesNo: optionText(row.sales_no) }
      })
      return
    }
    await router.push({
      path: '/waimao/procurement/orders',
      query: { salesOrderId: String(row.id) }
    })
  }

  const cloneSelected = () => {
    const row = selectedRows.value[0]
    if (row) {
      cloneRow(row)
    }
  }

  const deleteSelected = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      return
    }
    try {
      await ElMessageBox.confirm(`确认删除选中的 ${ids.length} 个销售订单？`, '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteSalesOrder(ids.join(','))
    ElMessage.success('销售订单已删除')
    loadRows()
  }

  const openForm = async (row?: SalesOrderItem) => {
    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchSalesOrderDetail(Number(row?.id || 0), 0)
      applyDetailPayload(result.payload)
      if (!row?.id) {
        await searchCustomers('')
      }
    } finally {
      detailLoading.value = false
    }
  }

  const openFormFromQuotation = async (quotationId: number) => {
    if (!quotationId) {
      return
    }

    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchSalesOrderFromQuotation(quotationId)
      applyDetailPayload(result.payload)
    } catch (error) {
      dialogVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '报价单转销售订单失败')
    } finally {
      detailLoading.value = false
    }
  }

  const openFormFromSample = async (sampleOrderId: number) => {
    if (!sampleOrderId) {
      return
    }

    resetForm()
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchSalesOrderFromSample(sampleOrderId)
      applyDetailPayload(result.payload)
    } catch (error) {
      dialogVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '寄样单转销售订单失败')
    } finally {
      detailLoading.value = false
    }
  }

  const searchCustomers = async (keyword: string) => {
    customerLoading.value = true
    try {
      const result = await fetchSalesOrderCustomers(keyword)
      customerOptions.value = result.items
    } finally {
      customerLoading.value = false
    }
  }

  const openProductPicker = async () => {
    productPickerVisible.value = true
    productKeyword.value = ''
    productPage.page = 1
    await loadProducts()
  }

  const reloadProducts = () => {
    productPage.page = 1
    loadProducts()
  }

  const loadProducts = async () => {
    productLoading.value = true
    try {
      const result = await fetchSalesOrderProducts({
        ...productPage,
        keyword: productKeyword.value
      })
      productRows.value = result.records.map(normalizeItem)
      productTotal.value = result.total
    } finally {
      productLoading.value = false
    }
  }

  const addProduct = (row: SalesOrderProductItem) => {
    const productId = Number(row.product_id || 0)
    if (!productId) {
      return
    }
    const existing = detailItems.value.find((item) => Number(item.product_id) === productId)
    if (existing) {
      existing.quantity = Number(existing.quantity || 0) + 1
      ElMessage.success('已增加产品数量')
      return
    }
    detailItems.value.push(normalizeItem(row))
    ElMessage.success('产品已加入销售明细')
  }

  const removeItem = (index: number) => {
    detailItems.value.splice(index, 1)
  }

  const saveRow = async () => {
    if (!Number(form.customer_id || 0)) {
      ElMessage.warning('请选择客户')
      return
    }
    if (detailItems.value.length === 0) {
      ElMessage.warning('请至少添加一个产品')
      return
    }

    saving.value = true
    try {
      await fetchSaveSalesOrder({
        ...form,
        items: detailItems.value.map((item) => ({
          product_id: Number(item.product_id || 0),
          quantity: optionText(item.quantity || 1),
          unit_price: optionText(item.unit_price || 0),
          remark: optionText(item.remark)
        }))
      })
      ElMessage.success('销售订单已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个销售订单？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteSalesOrder(String(id))
    ElMessage.success('销售订单已删除')
    loadRows()
  }

  const openRemark = (row: SalesOrderItem) => {
    remarkForm.id = Number(row.id || 0)
    remarkForm.sales_no = optionText(row.sales_no || row.id)
    remarkForm.remark = optionText(row.remark)
    remarkVisible.value = true
  }

  const saveRemark = async () => {
    if (!remarkForm.id) {
      return
    }

    remarkSaving.value = true
    try {
      await fetchSaveSalesOrderRemark({
        id: remarkForm.id,
        remark: remarkForm.remark
      })
      ElMessage.success('备注已保存')
      remarkVisible.value = false
      await loadRows()
    } finally {
      remarkSaving.value = false
    }
  }

  const cloneRow = async (row: SalesOrderItem) => {
    try {
      await ElMessageBox.confirm(`确认返单「${row.sales_no || row.id}」？`, '返单确认', {
        type: 'info'
      })
    } catch {
      return
    }

    cloningId.value = row.id
    try {
      await fetchCloneSalesOrder(row.id)
      ElMessage.success('返单成功')
      loadRows()
    } finally {
      cloningId.value = 0
    }
  }

  const today = () => new Date().toISOString().slice(0, 10)

  const loadFinanceInfo = async () => {
    if (!financeOrderId.value) {
      financePayload.value = null
      return
    }

    financeLoading.value = true
    try {
      const result =
        financeMode.value === 'receipt'
          ? await fetchSalesOrderReceiptInfo(financeOrderId.value)
          : await fetchSalesOrderPaymentInfo(financeOrderId.value)
      financePayload.value = result
      if (financeMode.value === 'receipt') {
        const payload = result as SalesOrderReceiptPayload
        receiptStatus.value = optionText(payload.summary.receipt_status || 'UNRECEIVED')
        taxRebateAmount.value = Number(payload.tax_rebate_amount || 0)
      } else {
        purchaseCostAmount.value = Number(
          (result as SalesOrderPaymentPayload).purchase_cost_amount || 0
        )
      }
      const salesNo = result.sales_order?.sales_no || String(financeOrderId.value)
      financeOrderLabel.value = salesNo
    } finally {
      financeLoading.value = false
    }
  }

  const openFinance = async (row: SalesOrderItem, mode: SalesOrderFinanceMode) => {
    financeOrderId.value = Number(row.id || 0)
    if (!financeOrderId.value) {
      return
    }

    financeMode.value = mode
    financeOrderLabel.value = optionText(row.sales_no || row.id)
    financePayload.value = null
    financeVisible.value = true
    await loadFinanceInfo()
  }

  const openReceipt = (row: SalesOrderItem) => openFinance(row, 'receipt')

  const openReceiptFromRoute = async () => {
    const salesOrderId = Number(route.query.receiptOrderId || 0)
    if (!salesOrderId) {
      return
    }

    await openReceipt({
      id: salesOrderId,
      sales_no: String(route.query.salesNo || salesOrderId)
    } as SalesOrderItem)
  }

  const openPayment = (row: SalesOrderItem) => openFinance(row, 'payment')

  const openPaymentFromRoute = async () => {
    const salesOrderId = Number(route.query.paymentOrderId || 0)
    if (!salesOrderId) {
      return
    }

    await openPayment({
      id: salesOrderId,
      sales_no: String(route.query.salesNo || salesOrderId)
    } as SalesOrderItem)
  }

  const saveReceiptStatus = async () => {
    if (!financeOrderId.value) return
    receiptStatusSaving.value = true
    try {
      await fetchUpdateSalesOrderReceiptStatus({
        sales_order_id: financeOrderId.value,
        status: receiptStatus.value
      })
      ElMessage.success('收款状态已保存')
      await loadFinanceInfo()
      await loadRows()
    } finally {
      receiptStatusSaving.value = false
    }
  }

  const saveTaxRebateAmount = async () => {
    if (!financeOrderId.value) return
    taxRebateSaving.value = true
    try {
      await fetchUpdateSalesOrderTaxRebate({
        sales_order_id: financeOrderId.value,
        tax_rebate_amount: taxRebateAmount.value
      })
      ElMessage.success('退税金额已保存')
      await loadFinanceInfo()
    } finally {
      taxRebateSaving.value = false
    }
  }

  const savePurchaseCost = async () => {
    if (!financeOrderId.value) {
      return
    }
    try {
      await ElMessageBox.confirm('确认保存采购成本总金额？', '保存确认', { type: 'warning' })
    } catch {
      return
    }

    purchaseCostSaving.value = true
    try {
      await fetchSaveSalesOrderPurchaseCost({
        sales_order_id: financeOrderId.value,
        purchase_cost_amount: purchaseCostAmount.value
      })
      ElMessage.success('采购成本总金额已保存')
      await loadFinanceInfo()
      await loadRows()
    } finally {
      purchaseCostSaving.value = false
    }
  }

  const openPurchaseOrderDetail = async (row: SalesOrderPurchaseCostRow) => {
    const purchaseOrderId = Number(row.id || 0)
    if (!purchaseOrderId) {
      ElMessage.warning('采购订单不存在')
      return
    }

    financeVisible.value = false
    await router.push({
      path: '/waimao/procurement/orders',
      query: {
        detailOrderId: String(purchaseOrderId),
        purchaseNo: optionText(row.purchase_no)
      }
    })
  }

  const resetFinanceForm = () => {
    financeForm.sales_order_id = financeOrderId.value
    financeForm.payment_id = 0
    financeForm.service_provider_id = undefined
    financeForm.settlement_account_id = 0
    financeForm.payment_date = today()
    financeForm.amount = 0
    financeForm.exchange_rate = 1
    financeForm.receipt_type_code = ''
    financeForm.payment_type_code = ''
    financeForm.is_paid = '0'
    financeForm.payee_name = ''
    financeForm.payee_account_name = ''
    financeForm.payee_bank_name = ''
    financeForm.payee_account_no = ''
    financeForm.voucher_image = ''
    financeForm.remark = ''
    financeVoucherFile.value = null
    receiptFormPayload.value = null
    paymentFormPayload.value = null
  }

  const applyReceiptFormPayload = (payload: SalesOrderReceiptFormPayload) => {
    receiptFormPayload.value = payload
    financeForm.sales_order_id = Number(payload.sales_order_id || financeOrderId.value)
    financeForm.payment_id = Number(payload.payment_id || 0)
    financeForm.settlement_account_id = Number(payload.settlement_account_id || 0)
    financeForm.payment_date = optionText(payload.payment_date || today())
    financeForm.amount = Number(payload.amount || 0)
    financeForm.exchange_rate = Number(payload.exchange_rate || 1)
    financeForm.receipt_type_code = optionText(payload.receipt_type_code)
    financeForm.voucher_image = optionText(payload.voucher_image)
    financeForm.remark = optionText(payload.remark)
  }

  const applyPaymentFormPayload = (payload: SalesOrderPaymentFormPayload) => {
    paymentFormPayload.value = payload
    financeForm.sales_order_id = Number(payload.sales_order_id || financeOrderId.value)
    financeForm.payment_id = Number(payload.payment_id || 0)
    financeForm.settlement_account_id = Number(payload.settlement_account_id || 0)
    financeForm.payment_date = optionText(payload.payment_date || today())
    financeForm.amount = Number(payload.amount || 0)
    financeForm.payment_type_code = optionText(payload.payment_type_code)
    financeForm.is_paid = optionText(payload.is_paid || '0')
    financeForm.payee_name = optionText(payload.payee_name)
    financeForm.payee_account_name = optionText(payload.payee_account_name)
    financeForm.payee_bank_name = optionText(payload.payee_bank_name)
    financeForm.payee_account_no = optionText(payload.payee_account_no)
    financeForm.service_provider_id =
      Number(
        payload.service_providers.find(
          (provider) =>
            provider.name === financeForm.payee_name &&
            optionText(provider.bank_name) === financeForm.payee_bank_name &&
            optionText(provider.account_no) === financeForm.payee_account_no
        )?.value || 0
      ) || undefined
    financeForm.voucher_image = optionText(payload.voucher_image)
    financeForm.remark = optionText(payload.remark)
  }

  const applyPaymentServiceProvider = (providerId?: number) => {
    const provider = paymentFormPayload.value?.service_providers.find(
      (item) => Number(item.value) === Number(providerId || 0)
    )
    if (!provider) {
      return
    }

    financeForm.payee_name = provider.name
    financeForm.payee_account_name = optionText(provider.account_name || provider.name)
    financeForm.payee_bank_name = optionText(provider.bank_name)
    financeForm.payee_account_no = optionText(provider.account_no)
  }

  const openFinanceForm = async (paymentId = 0) => {
    if (!financeOrderId.value) {
      return
    }
    if (paymentId > 0 && !hasAuth('update')) {
      ElMessage.warning('没有编辑权限')
      return
    }
    if (paymentId <= 0 && !hasAuth('create')) {
      ElMessage.warning('没有新增权限')
      return
    }

    resetFinanceForm()
    financeFormVisible.value = true
    financeFormLoading.value = true
    try {
      if (financeMode.value === 'receipt') {
        const result = await fetchSalesOrderReceiptForm(financeOrderId.value, paymentId)
        applyReceiptFormPayload(result.form)
      } else {
        const result = await fetchSalesOrderPaymentForm(financeOrderId.value, paymentId)
        applyPaymentFormPayload(result.form)
      }
    } finally {
      financeFormLoading.value = false
    }
  }

  const selectFinanceVoucher = (file: UploadFile) => {
    financeVoucherFile.value = file.raw || null
  }

  const clearFinanceVoucher = () => {
    financeVoucherFile.value = null
  }

  const saveFinanceRecord = async () => {
    if (
      !financeForm.sales_order_id ||
      !financeForm.payment_date ||
      Number(financeForm.amount || 0) <= 0
    ) {
      ElMessage.warning(
        financeMode.value === 'receipt' ? '请填写收款日期和金额' : '请填写付款日期和金额'
      )
      return
    }
    if (financeMode.value === 'receipt' && Number(financeForm.exchange_rate || 0) <= 0) {
      ElMessage.warning('请填写大于0的汇率')
      return
    }

    financeSaving.value = true
    try {
      if (financeMode.value === 'receipt') {
        await fetchSaveSalesOrderReceipt({
          sales_order_id: financeForm.sales_order_id,
          payment_id: financeForm.payment_id,
          settlement_account_id: financeForm.settlement_account_id,
          receipt_type_code: financeForm.receipt_type_code,
          payment_date: financeForm.payment_date,
          amount: financeForm.amount,
          exchange_rate: financeForm.exchange_rate,
          remark: financeForm.remark,
          voucher_image: financeForm.voucher_image,
          voucher_file: financeVoucherFile.value
        })
      } else {
        await fetchSaveSalesOrderPayment({
          sales_order_id: financeForm.sales_order_id,
          payment_id: financeForm.payment_id,
          payee_name: financeForm.payee_name,
          payee_account_name: financeForm.payee_account_name,
          payee_bank_name: financeForm.payee_bank_name,
          payee_account_no: financeForm.payee_account_no,
          settlement_account_id: financeForm.settlement_account_id,
          payment_date: financeForm.payment_date,
          amount: financeForm.amount,
          payment_type_code: financeForm.payment_type_code,
          is_paid: financeForm.is_paid,
          remark: financeForm.remark,
          voucher_image: financeForm.voucher_image,
          voucher_file: financeVoucherFile.value
        })
      }
      ElMessage.success(financeMode.value === 'receipt' ? '收款记录已保存' : '付款记录已保存')
      financeFormVisible.value = false
      await loadFinanceInfo()
      await loadRows()
    } finally {
      financeSaving.value = false
    }
  }

  const deleteFinanceRecord = async (paymentId: number) => {
    if (!paymentId || !financeOrderId.value) {
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除这条${financeMode.value === 'receipt' ? '收款' : '付款'}记录？`,
        '删除确认',
        { type: 'warning' }
      )
    } catch {
      return
    }

    if (financeMode.value === 'receipt') {
      await fetchDeleteSalesOrderReceipt({
        sales_order_id: financeOrderId.value,
        ids: String(paymentId)
      })
      ElMessage.success('收款记录已删除')
    } else {
      await fetchDeleteSalesOrderPayment({
        sales_order_id: financeOrderId.value,
        ids: String(paymentId)
      })
      ElMessage.success('付款记录已删除')
    }
    await loadFinanceInfo()
    await loadRows()
  }

  const loadFollowLogs = async () => {
    if (!followOrderId.value) {
      followLogs.value = []
      return
    }

    followLoading.value = true
    try {
      const result = await fetchSalesOrderFollowLogs(followOrderId.value)
      followLogs.value = result.items
      const salesNo = result.sales_order?.sales_no || String(followOrderId.value)
      const customerName = result.sales_order?.customer_name || ''
      followOrderLabel.value = customerName ? `${salesNo} ${customerName}` : salesNo
    } finally {
      followLoading.value = false
    }
  }

  const openFollow = async (row: SalesOrderItem) => {
    followOrderId.value = Number(row.id || 0)
    if (!followOrderId.value) {
      return
    }

    followForm.sales_order_id = followOrderId.value
    followForm.follow_at = today()
    followForm.content = ''
    followOrderLabel.value = optionText(row.sales_no || row.id)
    followVisible.value = true
    await loadFollowLogs()
  }

  const saveFollow = async () => {
    if (!followForm.sales_order_id || !followForm.content.trim()) {
      ElMessage.warning('请填写跟踪详情')
      return
    }

    followSaving.value = true
    try {
      await fetchSaveSalesOrderFollow({ ...followForm })
      ElMessage.success('跟踪记录已保存')
      followForm.content = ''
      await loadFollowLogs()
    } finally {
      followSaving.value = false
    }
  }

  const purchaseStatusValue = (payload: SalesOrderPurchasePayload) => {
    const override = optionText(payload.summary.procurement_status_override).toUpperCase()
    if (['PENDING', 'PARTIAL', 'DONE'].includes(override)) {
      return override
    }

    const text = optionText(payload.summary.procurement_status_text)
    if (text === '部分采购') {
      return 'PARTIAL'
    }
    if (text === '全部采购') {
      return 'DONE'
    }
    return 'PENDING'
  }

  const loadPurchaseInfo = async () => {
    if (!purchaseOrderId.value) {
      purchasePayload.value = null
      return
    }

    purchaseLoading.value = true
    try {
      const result = await fetchSalesOrderPurchaseInfo(purchaseOrderId.value)
      purchasePayload.value = result
      purchaseForm.status = purchaseStatusValue(result)
      const salesNo = result.sales_order?.sales_no || String(purchaseOrderId.value)
      purchaseOrderLabel.value = salesNo
    } finally {
      purchaseLoading.value = false
    }
  }

  const searchPurchaseSuppliers = async (keyword: string) => {
    supplierLoading.value = true
    try {
      const result = await fetchSalesOrderPurchaseSuppliers(keyword)
      supplierOptions.value = result.items
    } finally {
      supplierLoading.value = false
    }
  }

  const openPurchase = async (row: SalesOrderItem) => {
    purchaseOrderId.value = Number(row.id || 0)
    if (!purchaseOrderId.value) {
      return
    }

    purchaseForm.sales_order_id = purchaseOrderId.value
    purchaseForm.supplier_id = undefined
    purchaseForm.status = ''
    supplierOptions.value = []
    purchasePayload.value = null
    purchaseOrderLabel.value = optionText(row.sales_no || row.id)
    purchaseVisible.value = true
    await Promise.all([loadPurchaseInfo(), searchPurchaseSuppliers('')])
  }

  const createPurchase = async () => {
    if (!purchaseForm.sales_order_id || !purchaseForm.supplier_id) {
      ElMessage.warning('请选择供应商')
      return
    }

    creatingPurchase.value = true
    try {
      const result = await fetchCreateSalesOrderPurchase({
        sales_order_id: purchaseForm.sales_order_id,
        supplier_id: purchaseForm.supplier_id
      })
      const purchaseNo = result.purchase_order?.purchase_no || ''
      ElMessage.success(purchaseNo ? `采购单 ${purchaseNo} 已创建` : '采购单已创建')
      await loadPurchaseInfo()
      await loadRows()
    } finally {
      creatingPurchase.value = false
    }
  }

  const openDetailedPurchase = async () => {
    if (!purchaseForm.sales_order_id) {
      return
    }

    purchaseVisible.value = false
    await router.push({
      path: '/waimao/procurement/orders',
      query: { salesOrderId: String(purchaseForm.sales_order_id) }
    })
  }

  const openBatchPurchase = async () => {
    if (!purchaseForm.sales_order_id) return
    purchaseVisible.value = false
    await router.push({
      path: '/waimao/procurement/pending',
      query: {
        batchSalesOrderId: String(purchaseForm.sales_order_id),
        salesNo: purchaseOrderLabel.value
      }
    })
  }

  const savePurchaseStatus = async () => {
    if (!purchaseForm.sales_order_id || !purchaseForm.status) {
      ElMessage.warning('请选择采购状态')
      return
    }

    purchaseStatusSaving.value = true
    try {
      await fetchUpdateSalesOrderPurchaseStatus({
        sales_order_id: purchaseForm.sales_order_id,
        status: purchaseForm.status
      })
      ElMessage.success('采购状态已更新')
      await loadPurchaseInfo()
      await loadRows()
    } finally {
      purchaseStatusSaving.value = false
    }
  }

  const loadShippingInfo = async () => {
    if (!shippingOrderId.value) {
      shippingPayload.value = null
      return
    }

    shippingLoading.value = true
    try {
      const result = await fetchSalesOrderShippingInfo(shippingOrderId.value)
      shippingPayload.value = result
      shippingForm.status = optionText(result.status_text)
      shippingOrderLabel.value = result.subject || String(shippingOrderId.value)
    } finally {
      shippingLoading.value = false
    }
  }

  const openShipping = async (row: SalesOrderItem) => {
    shippingOrderId.value = Number(row.id || 0)
    if (!shippingOrderId.value) {
      return
    }

    shippingForm.sales_order_id = shippingOrderId.value
    shippingForm.status = ''
    shippingPayload.value = null
    shippingOrderLabel.value = optionText(row.sales_no || row.id)
    shippingVisible.value = true
    await loadShippingInfo()
  }

  const saveShippingStatus = async () => {
    if (!shippingForm.sales_order_id || !shippingForm.status) {
      ElMessage.warning('请选择出运状态')
      return
    }

    shippingStatusSaving.value = true
    try {
      await fetchUpdateSalesOrderShippingStatus({ ...shippingForm })
      ElMessage.success('出运状态已更新')
      await loadShippingInfo()
      await loadRows()
    } finally {
      shippingStatusSaving.value = false
    }
  }

  const openOutbound = async (row: SalesOrderItem) => {
    outboundOrderId.value = Number(row.id || 0)
    if (!outboundOrderId.value) {
      return
    }

    outboundPayload.value = null
    outboundOrderLabel.value = optionText(row.sales_no || row.id)
    outboundVisible.value = true
    outboundLoading.value = true
    try {
      const result = await fetchSalesOrderOutboundInfo(outboundOrderId.value)
      outboundPayload.value = result
      outboundOrderLabel.value = result.subject || String(outboundOrderId.value)
    } finally {
      outboundLoading.value = false
    }
  }

  const openProfit = async (row: SalesOrderItem) => {
    const salesNo = optionText(row.sales_no)
    if (!salesNo) {
      return
    }

    await router.push({
      path: '/waimao/finance/order-profits',
      query: { salesNo }
    })
  }

  const openExportRange = () => {
    const end = Math.min(Math.max(total.value || 1, 1), 200)
    exportRangeForm.num1 = 1
    exportRangeForm.num2 = end
    exportRangeVisible.value = true
  }

  const createExportTask = async (
    params: Parameters<typeof fetchCreateSalesOrderExportRange>[0]
  ) => {
    const task = await fetchCreateSalesOrderExportRange(params)
    ElMessage.success(task.id ? `导出任务已创建：#${task.id}` : '导出任务已创建')
    openExportTaskDrawer()
  }

  const exportCurrentPage = async () => {
    const start = (page.page - 1) * page.limit + 1
    const end = Math.min(page.page * page.limit, total.value)
    if (end < start) {
      ElMessage.warning('当前页没有可导出的记录')
      return
    }
    await createExportTask({ ...filters, status_view: statusView.value, num1: start, num2: end })
  }

  const exportSelectedRows = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      return
    }
    await createExportTask({ ids: ids.join(',') })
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
      await createExportTask({
        ...filters,
        status_view: statusView.value,
        num1: start,
        num2: end
      })
      exportRangeVisible.value = false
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
      const result = await fetchSalesOrderExportTasks({ ...exportTaskPage })
      exportTaskRows.value = result.records
      exportTaskTotal.value = result.total
    } finally {
      exportTaskLoading.value = false
    }
  }

  const retryExportTask = async (row: SalesOrderExportTask) => {
    retryExportTaskId.value = row.id
    try {
      await retrySalesOrderExportTask(row.id)
      ElMessage.success('导出任务已重新提交')
      await loadExportTasks()
    } finally {
      retryExportTaskId.value = 0
    }
  }

  const downloadExportTask = async (row: SalesOrderExportTask) => {
    downloadExportTaskId.value = row.id
    try {
      const result = await downloadSalesOrderExportTask(row.id)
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

  const openTemplateExport = async (row: SalesOrderItem) => {
    templateOrderId.value = Number(row.id || 0)
    if (!templateOrderId.value) {
      return
    }

    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      templatePayload.value = await fetchSalesOrderTemplates(templateOrderId.value)
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const downloadTemplate = async (row: SalesOrderTemplateRow) => {
    const templateId = Number(row.template_id || 0)
    if (!templateOrderId.value || !templateId) {
      return
    }

    downloadingTemplateId.value = templateId
    try {
      const result = await fetchDownloadSalesOrderTemplate(templateOrderId.value, templateId)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '销售订单模板导出失败')
    } finally {
      downloadingTemplateId.value = 0
    }
  }

  const openPendingQuotationForm = async () => {
    const quotationId = Number(route.query.quotationId || 0)
    if (!quotationId) {
      return
    }

    await openFormFromQuotation(quotationId)
  }

  const openPendingSampleForm = async () => {
    const sampleOrderId = Number(route.query.sampleOrderId || 0)
    if (!sampleOrderId) {
      return
    }

    await openFormFromSample(sampleOrderId)
  }

  const openPendingCustomerForm = async () => {
    const customerId = Number(route.query.customerId || 0)
    if (String(route.query.create || '') !== '1' || customerId <= 0) {
      return
    }

    await openForm()
    form.customer_id = customerId
    customerOptions.value = [
      { value: customerId, label: String(route.query.customerName || customerId) }
    ]
  }

  const openPendingEditForm = async () => {
    const id = Number(route.query.editId || 0)
    if (id > 0) {
      await openForm({ id } as SalesOrderItem)
    }
  }

  onMounted(async () => {
    await loadPage()
    await openPendingEditForm()
    await openPendingCustomerForm()
    await openPendingQuotationForm()
    await openPendingSampleForm()
    await openReceiptFromRoute()
    await openPaymentFromRoute()
  })
</script>

<style lang="scss" scoped>
  .waimao-sales-order-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .page-head,
  .detail-head {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
  }

  .page-head h1,
  .detail-head h2 {
    margin: 0;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .page-head h1 {
    font-size: 20px;
  }

  .detail-head h2 {
    font-size: 16px;
  }

  .page-head p,
  .detail-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .head-actions,
  .picker-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
  }

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .sales-order-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .finance-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .sales-order-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
  }

  .finance-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
  }

  .detail-head {
    padding-top: 10px;
    border-top: 1px solid var(--art-border-color);
  }

  .detail-table {
    margin-bottom: 4px;
  }

  .picker-toolbar {
    margin-bottom: 12px;
  }

  .picker-toolbar .el-input {
    width: 360px;
  }

  .drawer-actions {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 16px;
  }

  .follow-timeline {
    padding-top: 4px;
  }

  .purchase-drawer,
  .shipping-drawer,
  .outbound-drawer,
  .finance-drawer {
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .receipt-status-editor,
  .shipping-status-editor {
    display: flex;
    gap: 12px;
    align-items: center;
  }

  .receipt-status-editor > span,
  .shipping-status-editor > span {
    min-width: 72px;
    font-weight: 600;
  }

  .receipt-status-editor .el-select,
  .receipt-status-editor .el-input-number,
  .shipping-status-editor .el-select {
    width: 220px;
  }

  .purchase-form {
    padding-top: 4px;
  }

  .flow-section {
    padding-top: 12px;
    border-top: 1px solid var(--art-border-color);
  }

  .flow-section__head {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
  }

  .flow-section__head h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--art-text-gray-900);
    letter-spacing: 0;
  }

  .flow-section__head p {
    margin: 0;
    font-size: 13px;
    color: var(--art-gray-500);
    letter-spacing: 0;
  }

  .flow-cell-image {
    width: 44px;
    height: 44px;
    border-radius: 4px;
  }

  .finance-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 16px;
    justify-content: flex-end;
    padding-top: 10px;
    font-size: 13px;
    color: var(--art-gray-600);
    letter-spacing: 0;
  }

  .purchase-cost-editor {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    padding-top: 12px;
  }

  .follow-card {
    padding: 10px 12px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .follow-card__meta {
    margin-bottom: 6px;
    font-size: 13px;
    color: var(--art-gray-600);
  }

  .follow-card__content {
    font-size: 14px;
    line-height: 1.7;
    color: var(--art-text-gray-900);
    white-space: pre-wrap;
  }

  @media (width <= 768px) {
    .page-head,
    .detail-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .head-actions,
    .picker-toolbar {
      justify-content: flex-start;
      width: 100%;
    }

    .picker-toolbar .el-input {
      width: 100%;
    }

    .sales-order-form {
      grid-template-columns: 1fr;
    }

    .finance-form {
      grid-template-columns: 1fr;
    }

    .sales-order-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .finance-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }
  }
</style>
