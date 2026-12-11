<template>
  <section class="waimao-procurement-orders-page">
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
            type="danger"
            plain
            :icon="Delete"
            :disabled="selectedRows.length === 0"
            @click="deleteSelected"
            >删除</ElButton
          >
          <ElButton :icon="Refresh" :loading="loading" :disabled="!meta" @click="loadRows"
            >刷新</ElButton
          >
          <ElButton :icon="List" :loading="boardLoading" :disabled="!meta" @click="openBoard"
            >采购看板</ElButton
          >
          <ElButton
            v-if="canOpenFollowRecords"
            :icon="Calendar"
            :disabled="!meta"
            @click="router.push(PURCHASE_FOLLOW_RECORDS_PATH)"
          >
            跟踪记录
          </ElButton>
          <ElButton
            v-if="hasAuth('export')"
            :icon="Download"
            :loading="exporting"
            :disabled="selectedRows.length === 0"
            @click="exportMerge"
            >合并导出</ElButton
          >
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增</ElButton
          >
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
        <ElTableColumn label="操作" width="400" fixed="right">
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
              v-if="canViewPayment"
              link
              type="primary"
              :icon="Wallet"
              @click="openPayment(row)"
              >付款</ElButton
            >
            <ElButton
              v-if="canCreateFollowRecord"
              link
              type="primary"
              :icon="Calendar"
              @click="openFollow(row)"
              >跟踪</ElButton
            >
            <ElButton
              v-if="canViewInbound"
              link
              type="primary"
              :icon="Box"
              @click="openInboundInfo(row)"
              >入库信息</ElButton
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

    <ElDialog v-model="boardVisible" title="采购看板" width="560px">
      <ElDescriptions v-loading="boardLoading" :column="2" border>
        <ElDescriptionsItem label="采购订单总数">{{
          boardPayload?.total_orders ?? 0
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="待处理订单">{{
          boardPayload?.pending_orders ?? 0
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="已完成订单">{{
          boardPayload?.completed_orders ?? 0
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="采购总金额">{{
          boardPayload?.total_amount ?? '0.00'
        }}</ElDescriptionsItem>
      </ElDescriptions>
      <template #footer>
        <ElButton @click="boardVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="dialogVisible" :title="dialogTitle" width="1180px" destroy-on-close>
      <ElDescriptions v-if="dialogReadOnly" :column="3" border class="readonly-summary">
        <ElDescriptionsItem v-for="item in readOnlySummary" :key="item.label" :label="item.label">
          {{ item.value }}
        </ElDescriptionsItem>
      </ElDescriptions>
      <ElForm
        v-else
        v-loading="detailLoading"
        class="procurement-order-form"
        label-width="112px"
        :model="form"
      >
        <ElFormItem
          v-for="field in meta?.formFields || []"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect
            v-if="field.type === 'supplier'"
            v-model="form.supplier_id"
            clearable
            filterable
            remote
            :remote-method="searchSuppliers"
            :loading="supplierLoading"
            placeholder="搜索供应商编号或名称"
          >
            <ElOption
              v-for="option in supplierOptions"
              :key="option.value"
              :label="option.label"
              :value="option.value"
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
            :precision="4"
            controls-position="right"
          />
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput v-else-if="field.type === 'readonly'" v-model="form[field.key]" disabled />
          <ElInput v-else v-model="form[field.key]" />
        </ElFormItem>
      </ElForm>

      <div class="detail-head">
        <div>
          <h2>采购明细</h2>
          <p>{{ detailItems.length }} 项产品，合计 {{ totalAmountText }}</p>
        </div>
        <div v-if="!dialogReadOnly" class="head-actions">
          <ElButton :icon="List" :disabled="!canLoadSalesItems" @click="loadSalesItems"
            >匹配销售明细</ElButton
          >
          <ElButton :icon="Plus" @click="openProductPicker">添加产品</ElButton>
        </div>
      </div>

      <ElTable
        v-if="dialogReadOnly"
        v-loading="detailLoading"
        class="detail-table"
        :data="detailItems"
        height="380"
        row-key="product_id"
        border
      >
        <ElTableColumn type="index" label="编号" width="70" fixed="left" />
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" fixed="left" />
        <ElTableColumn prop="sku_no" label="产品货号" min-width="110" />
        <ElTableColumn prop="name_zh" label="产品名称(中文)" min-width="180" />
        <ElTableColumn label="产品图片" width="100">
          <template #default="{ row }">
            <ElImage
              v-if="row.pic"
              :src="String(row.pic)"
              :preview-src-list="[String(row.pic)]"
              preview-teleported
              fit="contain"
              class="product-image"
            />
            <span v-else>-</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="unit_name" label="单位" width="80" />
        <ElTableColumn prop="purchase_price" label="采购指导价(RMB)" width="150" />
        <ElTableColumn label="单价" width="110">
          <template #default="{ row }">{{ readOnlyUnitPrice(row) }}</template>
        </ElTableColumn>
        <ElTableColumn prop="current_purchase_qty" label="数量" width="100" />
        <ElTableColumn label="总价" width="120">
          <template #default="{ row }">{{ readOnlyItemAmount(row) }}</template>
        </ElTableColumn>
        <ElTableColumn prop="package_unit" label="包装单位" width="100" />
        <ElTableColumn prop="inner_qty" label="内装数量" width="100" />
        <ElTableColumn prop="length_cm" label="长(cm)" width="90" />
        <ElTableColumn prop="width_cm" label="宽(cm)" width="90" />
        <ElTableColumn prop="height_cm" label="高(cm)" width="90" />
        <ElTableColumn prop="volume_m3" label="体积(m3)" width="110" />
        <ElTableColumn prop="gross_weight" label="毛重(kg)" width="100" />
        <ElTableColumn prop="net_weight" label="净重(kg)" width="100" />
        <ElTableColumn prop="box_count" label="件数(箱数)" width="110" />
        <ElTableColumn prop="total_net_weight" label="总净重(kg)" width="110" />
        <ElTableColumn prop="total_gross_weight" label="总毛重(kg)" width="110" />
      </ElTable>

      <ElTable v-else class="detail-table" :data="detailItems" height="280" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="SKU" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="产品名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn prop="inventory_qty" label="库存" width="100" />
        <ElTableColumn prop="order_qty" label="销售数量" width="110" />
        <ElTableColumn prop="purchased_qty" label="已采购" width="100" />
        <ElTableColumn label="采购数量" width="150">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.current_purchase_qty"
              :min="0"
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
        <ElTableColumn label="操作" width="90" fixed="right">
          <template #default="{ $index }">
            <ElButton link type="danger" :icon="Delete" @click="removeItem($index)">移除</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <template #footer>
        <ElButton @click="dialogVisible = false">{{ dialogReadOnly ? '关闭' : '取消' }}</ElButton>
        <ElButton v-if="!dialogReadOnly" type="primary" :loading="saving" @click="saveRow"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="productPickerVisible" title="选择产品" width="960px">
      <div class="picker-toolbar">
        <ElInput
          v-model="productKeyword"
          clearable
          :prefix-icon="Search"
          placeholder="搜索产品编号、SKU 或中文名"
          @keyup.enter="reloadProducts"
        />
        <ElButton type="primary" :icon="Search" @click="reloadProducts">查询</ElButton>
      </div>
      <ElTable v-loading="productLoading" :data="productRows" height="420" row-key="product_id">
        <ElTableColumn prop="product_no" label="产品编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sku_no" label="SKU" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="中文名称" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="unit_name" label="单位" width="90" />
        <ElTableColumn prop="inventory_qty" label="库存" width="100" />
        <ElTableColumn prop="supplier_price" label="供应商价" width="120" />
        <ElTableColumn prop="unit_price" label="默认单价" width="120" />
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

    <ElDrawer
      v-model="inboundInfoVisible"
      :title="inboundInfoPayload?.title || '入库收货信息'"
      size="88%"
    >
      <div v-loading="inboundInfoLoading" class="inbound-info-drawer">
        <ElDescriptions v-if="inboundInfoPayload" :column="2" border>
          <ElDescriptionsItem
            v-for="stat in inboundInfoPayload.stats || []"
            :key="stat.label"
            :label="stat.label"
          >
            {{ stat.value }}
          </ElDescriptionsItem>
        </ElDescriptions>

        <section
          v-for="section in inboundInfoPayload?.sections || []"
          :key="section.title"
          class="inbound-info-section"
        >
          <h3>{{ section.title }}</h3>
          <ElTable :data="section.rows || []" border>
            <ElTableColumn
              v-for="(header, columnIndex) in section.headers || []"
              :key="`${section.title}-${columnIndex}`"
              :label="header"
              min-width="140"
              show-overflow-tooltip
            >
              <template #default="{ row }">
                {{ optionText(row[columnIndex]) }}
              </template>
            </ElTableColumn>
          </ElTable>
        </section>
      </div>
      <template #footer>
        <ElButton @click="inboundInfoVisible = false">关闭</ElButton>
      </template>
    </ElDrawer>

    <ElDrawer v-model="followVisible" :title="followTitle" size="680px">
      <div v-loading="followLoading" class="payment-drawer">
        <ElForm label-width="96px" :model="followForm">
          <ElFormItem label="跟踪日期" required>
            <ElDatePicker v-model="followForm.follow_date" type="date" value-format="YYYY-MM-DD" />
          </ElFormItem>
          <ElFormItem label="跟踪详情" required>
            <ElInput v-model="followForm.content" type="textarea" :rows="4" maxlength="4000" />
          </ElFormItem>
          <ElFormItem>
            <ElButton type="primary" :loading="followSaving" @click="saveFollow">保存跟踪</ElButton>
          </ElFormItem>
        </ElForm>

        <ElTable :data="followPayload?.rows || []" height="360">
          <ElTableColumn label="实际跟踪日期" min-width="150">
            <template #default="{ row }">{{ row[0] }}</template>
          </ElTableColumn>
          <ElTableColumn label="跟踪详情" min-width="220" show-overflow-tooltip>
            <template #default="{ row }">{{ row[1] }}</template>
          </ElTableColumn>
          <ElTableColumn label="创建人" width="110">
            <template #default="{ row }">{{ row[2] }}</template>
          </ElTableColumn>
          <ElTableColumn label="创建时间" min-width="170">
            <template #default="{ row }">{{ row[3] }}</template>
          </ElTableColumn>
        </ElTable>
      </div>
    </ElDrawer>

    <ElDrawer v-model="paymentVisible" :title="paymentTitle" size="92%">
      <div v-loading="paymentLoading" class="payment-drawer">
        <div class="summary-grid">
          <div class="summary-item">
            <span>订单金额</span>
            <strong>{{ optionText(paymentPayload?.total_amount) }}</strong>
          </div>
          <div class="summary-item">
            <span>已付金额</span>
            <strong>{{ optionText(paymentPayload?.sum_amount) }}</strong>
          </div>
          <div class="summary-item">
            <span>付款状态</span>
            <strong>{{ optionText(paymentPayload?.payment_status) }}</strong>
          </div>
        </div>

        <div class="drawer-actions">
          <ElButton v-if="canCreatePayment" type="primary" :icon="Plus" @click="openPaymentForm()"
            >登记付款</ElButton
          >
          <ElSelect
            v-if="canUpdatePayment"
            v-model="paymentStatus"
            placeholder="付款状态"
            class="status-select"
            @change="updatePaymentStatus"
          >
            <ElOption
              v-for="option in paymentPayload?.payment_status_options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </div>

        <ElTable :data="paymentPayload?.rows || []" height="420" row-key="id">
          <ElTableColumn prop="no" label="#" width="64" />
          <ElTableColumn prop="payee_name" label="账户名" min-width="180" show-overflow-tooltip />
          <ElTableColumn prop="bank_name" label="开户行" min-width="140" show-overflow-tooltip />
          <ElTableColumn prop="account_no" label="银行账户" min-width="180" show-overflow-tooltip />
          <ElTableColumn
            prop="settlement_account_name"
            label="结算账户"
            min-width="180"
            show-overflow-tooltip
          />
          <ElTableColumn prop="amount" label="付款金额" width="120" />
          <ElTableColumn prop="payment_type_text" label="付款类型" width="120" />
          <ElTableColumn prop="payment_date" label="付款日期" width="120" />
          <ElTableColumn
            prop="voucher_image"
            label="付款图片"
            min-width="160"
            show-overflow-tooltip
          />
          <ElTableColumn prop="remark" label="备注" min-width="160" show-overflow-tooltip />
          <ElTableColumn prop="created_by_name" label="创建人" min-width="110" />
          <ElTableColumn prop="created_at" label="创建时间" min-width="170" />
          <ElTableColumn prop="updated_by_name" label="更新人" min-width="110" />
          <ElTableColumn prop="updated_at" label="更新时间" min-width="170" />
          <ElTableColumn label="操作" width="120" fixed="right">
            <template #default="{ row }">
              <ElButton
                v-if="canUpdatePayment"
                link
                type="primary"
                :icon="Edit"
                @click="openPaymentForm(Number(row.id))"
              >
                编辑
              </ElButton>
              <ElButton
                v-if="canDeletePayment"
                link
                type="danger"
                :icon="Delete"
                @click="deletePaymentRecord(Number(row.id))"
              >
                删除
              </ElButton>
            </template>
          </ElTableColumn>
        </ElTable>
      </div>
    </ElDrawer>

    <ElDialog v-model="paymentFormVisible" :title="paymentFormTitle" width="640px" destroy-on-close>
      <ElForm
        v-loading="paymentFormLoading"
        class="payment-form"
        label-width="120px"
        :model="paymentForm"
      >
        <ElAlert
          :title="`付款剩余余额：${optionText(paymentFormPayload?.remaining_amount)}`"
          type="info"
          :closable="false"
          class="mb-4"
        />
        <ElFormItem label="付款日期" required>
          <ElDatePicker v-model="paymentForm.payment_date" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="收款方">
          <ElInput v-model="paymentForm.payee_name" disabled />
        </ElFormItem>
        <ElFormItem label="收款账户名">
          <ElInput v-model="paymentForm.payee_account_name" clearable />
        </ElFormItem>
        <ElFormItem label="开户银行">
          <ElInput v-model="paymentForm.payee_bank_name" clearable />
        </ElFormItem>
        <ElFormItem label="银行账号">
          <ElInput v-model="paymentForm.payee_account_no" clearable />
        </ElFormItem>
        <ElFormItem label="结算账户">
          <ElSelect v-model="paymentForm.settlement_account_id" filterable clearable>
            <ElOption
              v-for="option in paymentFormPayload?.settlement_accounts || []"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="付款类型">
          <ElSelect v-model="paymentForm.payment_type_code" filterable clearable>
            <ElOption
              v-for="option in paymentFormPayload?.payment_types || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="付款金额" required>
          <ElInputNumber
            v-model="paymentForm.amount"
            :min="0"
            :precision="4"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="付款凭证">
          <ElInput v-model="paymentForm.voucher_image" clearable />
          <ArtMaterialUpload
            class="mt-2"
            :auto-upload="false"
            :limit="1"
            :show-file-list="true"
            :on-change="selectPaymentVoucher"
            :on-remove="clearPaymentVoucher"
          >
            <ElButton :icon="Upload">上传图片</ElButton>
          </ArtMaterialUpload>
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="paymentForm.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="paymentFormVisible = false">取消</ElButton>
        <ElButton
          v-if="Number(paymentForm.payment_id || 0) > 0 ? canUpdatePayment : canCreatePayment"
          type="primary"
          :loading="paymentSaving"
          @click="savePaymentRecord"
          >保存</ElButton
        >
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    Box,
    Calendar,
    CopyDocument,
    Delete,
    Download,
    Edit,
    List,
    Plus,
    Refresh,
    Search,
    Upload,
    Wallet
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox, type UploadFile } from 'element-plus'
  import {
    fetchCloneProcurementOrder,
    fetchDeleteProcurementOrder,
    fetchDeleteProcurementOrderPayment,
    fetchDownloadProcurementOrderMerge,
    fetchDownloadProcurementOrderTemplate,
    fetchProcurementOrderInboundInfo,
    fetchProcurementOrderDetail,
    fetchProcurementOrderFollowInfo,
    fetchProcurementOrderBoard,
    fetchProcurementOrderList,
    fetchProcurementOrderMeta,
    fetchProcurementOrderPaymentForm,
    fetchProcurementOrderPaymentInfo,
    fetchProcurementOrderProducts,
    fetchProcurementOrderSalesItems,
    fetchProcurementOrderSuppliers,
    fetchProcurementOrderTemplates,
    fetchSaveProcurementOrder,
    fetchSaveProcurementOrderFollow,
    fetchSaveProcurementOrderPayment,
    fetchUpdateProcurementOrderPaymentStatus
  } from '@/api/waimao/procurement'
  import type {
    ProcurementOrderDetailPayload,
    ProcurementOrderBoard,
    ProcurementOrderField,
    ProcurementOrderFollowPayload,
    ProcurementOrderInboundInfoPayload,
    ProcurementOrderItem,
    ProcurementOrderMeta,
    ProcurementOrderPaymentFormPayload,
    ProcurementOrderPaymentPayload,
    ProcurementOrderProductItem,
    ProcurementOrderTemplatePayload,
    ProcurementOrderTemplateRow,
    ProcurementSupplierOption
  } from '@/api/waimao/procurement'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useMenuStore } from '@/store/modules/menu'
  import { saveBlobFile } from '@/utils/download'
  import { hasMenuAuth, hasMenuPath } from '@/utils/menu-tree'
  import { useRoute, useRouter } from 'vue-router'

  defineOptions({ name: 'WaimaoProcurementOrders' })

  const PURCHASE_FOLLOW_RECORDS_PATH = '/waimao/source-permissions/yw-caigoudingdan-genzongjilu'
  const PURCHASE_PAYMENT_PATH = '/waimao/source-permissions/yw-caigoudingdan-fukuan-detail'
  const PURCHASE_INBOUND_PATH = '/waimao/source-permissions/yw-caigoudingdan-ruku'
  const { hasAuth } = useAuth()
  const route = useRoute()
  const router = useRouter()
  const menuStore = useMenuStore()
  const canOpenFollowRecords = computed(() =>
    hasMenuPath(menuStore.menuList, PURCHASE_FOLLOW_RECORDS_PATH)
  )
  const canCreateFollowRecord = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_FOLLOW_RECORDS_PATH, 'create')
  )
  const canViewPayment = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_PAYMENT_PATH, 'view')
  )
  const canCreatePayment = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_PAYMENT_PATH, 'create')
  )
  const canUpdatePayment = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_PAYMENT_PATH, 'update')
  )
  const canDeletePayment = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_PAYMENT_PATH, 'delete')
  )
  const canViewInbound = computed(() =>
    hasMenuAuth(menuStore.menuList, PURCHASE_INBOUND_PATH, 'view')
  )

  type ProcurementOrderForm = Record<string, string | number | undefined> & {
    id?: number
    sales_order_id?: number
    supplier_id?: number
  }
  interface ProcurementPaymentForm {
    purchase_order_id: number
    payment_id: number
    settlement_account_id: number
    payment_date: string
    amount: number
    payment_type_code: string
    payee_name: string
    payee_account_name: string
    payee_bank_name: string
    payee_account_no: string
    voucher_image: string
    remark: string
  }
  interface ProcurementFollowForm {
    purchase_order_id: number
    follow_date: string
    content: string
  }

  const page = reactive({ page: 1, limit: 15 })
  const productPage = reactive({ page: 1, limit: 10 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<ProcurementOrderForm>({})
  const rows = ref<ProcurementOrderItem[]>([])
  const selectedRows = ref<ProcurementOrderItem[]>([])
  const boardPayload = ref<ProcurementOrderBoard | null>(null)
  const detailItems = ref<ProcurementOrderProductItem[]>([])
  const supplierOptions = ref<ProcurementSupplierOption[]>([])
  const productRows = ref<ProcurementOrderProductItem[]>([])
  const templatePayload = ref<ProcurementOrderTemplatePayload | null>(null)
  const paymentPayload = ref<ProcurementOrderPaymentPayload | null>(null)
  const followPayload = ref<ProcurementOrderFollowPayload | null>(null)
  const inboundInfoPayload = ref<ProcurementOrderInboundInfoPayload | null>(null)
  const inboundSourceRow = ref<ProcurementOrderItem | null>(null)
  const paymentFormPayload = ref<ProcurementOrderPaymentFormPayload | null>(null)
  const paymentVoucherFile = ref<File | null>(null)
  const total = ref(0)
  const productTotal = ref(0)
  const productKeyword = ref('')
  const paymentStatus = ref('')
  const templateOrderId = ref(0)
  const paymentOrderId = ref(0)
  const paymentOrderLabel = ref('')
  const meta = ref<ProcurementOrderMeta | null>(null)
  const detailPayload = ref<ProcurementOrderDetailPayload | null>(null)
  const loading = ref(false)
  const boardLoading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const pageReady = ref(false)
  const saving = ref(false)
  const supplierLoading = ref(false)
  const productLoading = ref(false)
  const paymentLoading = ref(false)
  const followLoading = ref(false)
  const followSaving = ref(false)
  const paymentFormLoading = ref(false)
  const paymentSaving = ref(false)
  const inboundInfoLoading = ref(false)
  const templateLoading = ref(false)
  const exporting = ref(false)
  const cloningId = ref(0)
  const downloadingTemplateId = ref(0)
  const dialogVisible = ref(false)
  const dialogReadOnly = ref(false)
  const boardVisible = ref(false)
  const productPickerVisible = ref(false)
  const templateVisible = ref(false)
  const inboundInfoVisible = ref(false)
  const paymentVisible = ref(false)
  const followVisible = ref(false)
  const paymentFormVisible = ref(false)
  const statusColumns = ['purchase_status_text', 'payment_status_text']
  const paymentForm = reactive<ProcurementPaymentForm>({
    purchase_order_id: 0,
    payment_id: 0,
    settlement_account_id: 0,
    payment_date: '',
    amount: 0,
    payment_type_code: '',
    payee_name: '',
    payee_account_name: '',
    payee_bank_name: '',
    payee_account_no: '',
    voucher_image: '',
    remark: ''
  })
  const followForm = reactive<ProcurementFollowForm>({
    purchase_order_id: 0,
    follow_date: '',
    content: ''
  })

  const pageTitle = computed(() => meta.value?.title || '采购订单')
  const dialogTitle = computed(() => {
    if (dialogReadOnly.value) {
      const purchaseNo = String(route.query.purchaseNo || '')
      return purchaseNo ? `采购订单 ${purchaseNo}` : '采购订单详情'
    }
    return detailPayload.value?.title || `${Number(form.id || 0) > 0 ? '编辑' : '新增'}采购订单`
  })
  const readOnlySourceRow = computed(() =>
    rows.value.find((row) => Number(row.id || 0) === Number(form.id || 0))
  )
  const readOnlySummary = computed(() => {
    const row = readOnlySourceRow.value || ({} as ProcurementOrderItem)
    const supplierName = optionText(form.supplier_name) || optionText(row.supplier_name) || '-'
    const formTotalAmount = Number(form.total_amount || 0)
    const totalAmount = formTotalAmount > 0 ? formTotalAmount : Number(row.total_amount || 0)
    return [
      { label: '供应商名称', value: supplierName },
      { label: '销售订单', value: optionText(form.sales_no) || '-' },
      { label: '订单状态', value: optionText(form.purchase_status_code) || '-' },
      { label: '单据日期', value: optionText(form.order_date) || '-' },
      { label: '付款状态', value: optionText(row.payment_status_text) || '-' },
      { label: '预计交货日期', value: optionText(form.expected_delivery_date) || '-' },
      { label: '其他费用', value: optionText(form.other_fee_amount) || '0' },
      { label: '优惠金额', value: optionText(form.discount_amount) || '0' },
      { label: '明细总金额', value: Number(row.detail_amount || totalAmount).toFixed(2) },
      { label: '总金额', value: totalAmount.toFixed(2) },
      { label: '备注', value: optionText(form.remark) || '-' },
      { label: '创建人', value: optionText(row.created_by_name) || '-' },
      { label: '创建时间', value: optionText(row.created_at) || '-' }
    ]
  })
  const paymentTitle = computed(() => `${paymentOrderLabel.value || '采购订单'} 付款信息`)
  const followTitle = computed(() => `${followPayload.value?.purchase_no || '采购订单'} 跟踪记录`)
  const paymentFormTitle = computed(
    () => `${Number(paymentForm.payment_id || 0) > 0 ? '编辑' : '登记'}付款`
  )
  const templateRows = computed(() =>
    (templatePayload.value?.sections || []).flatMap((section) => section.rows || [])
  )
  const canLoadSalesItems = computed(
    () => Number(form.sales_order_id || 0) > 0 && Number(form.supplier_id || 0) > 0
  )
  const totalAmountText = computed(() => {
    const detailTotal = detailItems.value.reduce(
      (sum, item) => sum + Number(item.current_purchase_qty || 0) * Number(item.unit_price || 0),
      0
    )
    const otherFee = Number(form.other_fee_amount || 0)
    const discount = Number(form.discount_amount || 0)
    return (detailTotal + otherFee - discount).toFixed(2)
  })

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      folder_path: 130,
      purchase_no: 150,
      sales_no: 150,
      supplier_name: 190,
      product_summary: 130,
      purchase_status_text: 120,
      payment_status_text: 120,
      detail_amount: 120,
      total_amount: 120,
      created_by_name: 120,
      created_at: 170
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
    form.sales_order_id = 0
    form.supplier_id = undefined
    detailItems.value = []
    detailPayload.value = null
    supplierOptions.value = []
  }

  const formatCell = (row: ProcurementOrderItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const optionText = (value: string | number | undefined) => String(value ?? '')

  const fieldOptions = (field: ProcurementOrderField) => {
    if (field.optionKey === 'status_options') {
      return detailPayload.value?.status_options || []
    }
    return field.options || []
  }

  const applyDetailPayload = (payload: ProcurementOrderDetailPayload) => {
    detailPayload.value = payload
    const defaults = payload.defaults || {}
    form.id = Number(defaults.id || 0)
    form.sales_order_id = Number(defaults.sales_order_id || 0)
    const supplierId = Number(defaults.supplier_id || 0)
    form.supplier_id = supplierId > 0 ? supplierId : undefined
    ;(meta.value?.formFields || []).forEach((field) => {
      if (field.key === 'supplier_id') {
        return
      }
      form[field.key] = defaultFieldValue(field, defaults[field.key] as string | number | undefined)
    })
    detailItems.value = Array.isArray(defaults.items) ? defaults.items.map(normalizeItem) : []
    const supplierName = optionText(defaults.supplier_name)
    if (form.supplier_id && supplierName) {
      supplierOptions.value = [{ value: form.supplier_id, label: supplierName }]
    }
  }

  const defaultFieldValue = (field: ProcurementOrderField, value: string | number | undefined) => {
    if (field.type === 'number') {
      return Number(value || 0)
    }
    return optionText(value)
  }

  const normalizeItem = (item: ProcurementOrderProductItem): ProcurementOrderProductItem => {
    const productId = Number(item.product_id || item.id || 0)
    const quantity = Number(item.current_purchase_qty ?? item.quantity ?? 1)
    const unitPrice = Number(item.unit_price || item.supplier_price || item.purchase_price || 0)
    return {
      ...item,
      product_id: productId,
      current_purchase_qty: Number.isFinite(quantity) && quantity >= 0 ? quantity : 0,
      quantity: Number.isFinite(quantity) && quantity >= 0 ? quantity : 0,
      unit_price: Number.isFinite(unitPrice) ? unitPrice : 0
    }
  }

  const itemAmount = (row: ProcurementOrderProductItem) => {
    const amount = Number(row.current_purchase_qty || 0) * Number(row.unit_price || 0)
    return amount.toFixed(2)
  }

  const readOnlyUnitPrice = (row: ProcurementOrderProductItem) => {
    const purchasePrice = Number(row.purchase_price || 0)
    const unitPrice = purchasePrice > 0 ? purchasePrice : Number(row.unit_price || 0)
    return unitPrice.toFixed(2)
  }

  const readOnlyItemAmount = (row: ProcurementOrderProductItem) => {
    const quantity = Number(row.current_purchase_qty ?? row.quantity ?? 0)
    return (quantity * Number(readOnlyUnitPrice(row))).toFixed(2)
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchProcurementOrderMeta()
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
      const result = await fetchProcurementOrderList({ ...page, ...filters })
      rows.value = result.records
      total.value = result.total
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

  const openBoard = async () => {
    boardVisible.value = true
    boardLoading.value = true
    try {
      boardPayload.value = await fetchProcurementOrderBoard()
    } finally {
      boardLoading.value = false
    }
  }

  const openForm = async (row?: ProcurementOrderItem, salesOrderId = 0) => {
    resetForm()
    dialogReadOnly.value = false
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchProcurementOrderDetail(Number(row?.id || 0), salesOrderId)
      applyDetailPayload(result.payload)
      if (!row?.id) {
        await searchSuppliers('')
      }
    } finally {
      detailLoading.value = false
    }
  }

  const openReadOnlyDetail = async (row: ProcurementOrderItem) => {
    resetForm()
    dialogReadOnly.value = true
    dialogVisible.value = true
    detailLoading.value = true
    try {
      const result = await fetchProcurementOrderDetail(Number(row.id || 0), 0)
      applyDetailPayload(result.payload)
    } finally {
      detailLoading.value = false
    }
  }

  const syncSalesOrderDraft = async () => {
    if (route.path !== '/waimao/procurement/orders') {
      return
    }

    const salesOrderId = Number(route.query.salesOrderId || 0)
    if (salesOrderId <= 0) {
      dialogVisible.value = false
      return
    }
    if (!pageReady.value) {
      return
    }

    await openForm(undefined, salesOrderId)
  }

  const syncPurchaseOrderDetail = async () => {
    if (route.path !== '/waimao/procurement/orders' || !pageReady.value) {
      return
    }

    const purchaseOrderId = Number(route.query.detailOrderId || 0)
    if (purchaseOrderId <= 0) {
      return
    }

    const purchaseNo = String(route.query.purchaseNo || '')
    if (Object.prototype.hasOwnProperty.call(filters, 'bianhao')) {
      filters.bianhao = purchaseNo
      page.page = 1
      await loadRows()
    }

    await openReadOnlyDetail({
      id: purchaseOrderId,
      purchase_no: purchaseNo
    } as ProcurementOrderItem)
  }

  const searchSuppliers = async (keyword: string) => {
    supplierLoading.value = true
    try {
      const result = await fetchProcurementOrderSuppliers(keyword)
      supplierOptions.value = result.items
    } finally {
      supplierLoading.value = false
    }
  }

  const loadSalesItems = async () => {
    if (!canLoadSalesItems.value) {
      ElMessage.warning('请先选择销售订单和供应商')
      return
    }
    const result = await fetchProcurementOrderSalesItems(
      Number(form.sales_order_id || 0),
      Number(form.supplier_id || 0)
    )
    detailItems.value = result.items.map(normalizeItem)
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
      const result = await fetchProcurementOrderProducts({
        ...productPage,
        keyword: productKeyword.value,
        supplier_id: Number(form.supplier_id || 0)
      })
      productRows.value = result.records.map(normalizeItem)
      productTotal.value = result.total
    } finally {
      productLoading.value = false
    }
  }

  const addProduct = (row: ProcurementOrderProductItem) => {
    const productId = Number(row.product_id || 0)
    if (!productId) {
      return
    }
    const existing = detailItems.value.find((item) => Number(item.product_id) === productId)
    if (existing) {
      existing.current_purchase_qty = Number(existing.current_purchase_qty || 0) + 1
      existing.quantity = existing.current_purchase_qty
      ElMessage.success('已增加采购数量')
      return
    }
    detailItems.value.push(normalizeItem(row))
    ElMessage.success('产品已加入采购明细')
  }

  const removeItem = (index: number) => {
    detailItems.value.splice(index, 1)
  }

  const saveRow = async () => {
    if (!Number(form.supplier_id || 0)) {
      ElMessage.warning('请选择供应商')
      return
    }
    if (detailItems.value.length === 0) {
      ElMessage.warning('请至少添加一个产品')
      return
    }

    saving.value = true
    try {
      await fetchSaveProcurementOrder({
        ...form,
        items: detailItems.value.map((item) => ({
          product_id: Number(item.product_id || 0),
          current_purchase_qty: optionText(item.current_purchase_qty ?? item.quantity ?? 1),
          quantity: optionText(item.current_purchase_qty ?? item.quantity ?? 1),
          unit_price: optionText(item.unit_price ?? 0)
        }))
      })
      ElMessage.success('采购订单已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个采购订单？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteProcurementOrder(String(id))
    ElMessage.success('采购订单已删除')
    loadRows()
  }

  const deleteSelected = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      return
    }
    try {
      await ElMessageBox.confirm(`确认删除选中的 ${ids.length} 个采购订单？`, '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteProcurementOrder(ids.join(','))
    ElMessage.success('采购订单已删除')
    selectedRows.value = []
    loadRows()
  }

  const cloneRow = async (row: ProcurementOrderItem) => {
    try {
      await ElMessageBox.confirm(`确认返单「${row.purchase_no || row.id}」？`, '返单确认', {
        type: 'info'
      })
    } catch {
      return
    }

    cloningId.value = row.id
    try {
      await fetchCloneProcurementOrder(row.id)
      ElMessage.success('返单成功')
      loadRows()
    } finally {
      cloningId.value = 0
    }
  }

  const exportMerge = async () => {
    const ids = selectedRows.value.map((row) => Number(row.id || 0)).filter((id) => id > 0)
    if (ids.length === 0) {
      ElMessage.warning('请先选择采购订单')
      return
    }

    exporting.value = true
    try {
      const result = await fetchDownloadProcurementOrderMerge(ids)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('采购订单已导出')
    } finally {
      exporting.value = false
    }
  }

  const openTemplateExport = async (row: ProcurementOrderItem) => {
    templateOrderId.value = Number(row.id || 0)
    if (!templateOrderId.value) {
      return
    }

    templateVisible.value = true
    templatePayload.value = null
    templateLoading.value = true
    try {
      templatePayload.value = await fetchProcurementOrderTemplates(templateOrderId.value)
    } catch (error) {
      templateVisible.value = false
      ElMessage.error(error instanceof Error ? error.message : '模板列表加载失败')
    } finally {
      templateLoading.value = false
    }
  }

  const downloadTemplate = async (row: ProcurementOrderTemplateRow) => {
    const templateId = Number(row.template_id || 0)
    if (!templateOrderId.value || !templateId) {
      return
    }

    downloadingTemplateId.value = templateId
    try {
      const result = await fetchDownloadProcurementOrderTemplate(templateOrderId.value, templateId)
      saveBlobFile(result.blob, result.filename)
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '采购订单模板导出失败')
    } finally {
      downloadingTemplateId.value = 0
    }
  }

  const loadInboundInfo = async () => {
    const purchaseOrderId = Number(inboundSourceRow.value?.id || 0)
    if (!purchaseOrderId) {
      return
    }

    inboundInfoLoading.value = true
    try {
      inboundInfoPayload.value = await fetchProcurementOrderInboundInfo(purchaseOrderId)
    } finally {
      inboundInfoLoading.value = false
    }
  }

  const openInboundInfo = async (row: ProcurementOrderItem) => {
    if (!canViewInbound.value || !Number(row.id || 0)) {
      return
    }

    inboundSourceRow.value = row
    inboundInfoPayload.value = null
    inboundInfoVisible.value = true
    await loadInboundInfo()
  }

  const today = () => {
    const now = new Date()
    const year = now.getFullYear()
    const month = String(now.getMonth() + 1).padStart(2, '0')
    const day = String(now.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
  }

  const loadFollowInfo = async () => {
    if (!followForm.purchase_order_id) {
      return
    }
    followLoading.value = true
    try {
      followPayload.value = await fetchProcurementOrderFollowInfo(followForm.purchase_order_id)
    } finally {
      followLoading.value = false
    }
  }

  const openFollow = async (row: ProcurementOrderItem) => {
    followForm.purchase_order_id = Number(row.id || 0)
    if (!followForm.purchase_order_id) {
      return
    }
    followForm.follow_date = today()
    followForm.content = ''
    followPayload.value = null
    followVisible.value = true
    await loadFollowInfo()
  }

  const saveFollow = async () => {
    if (!followForm.follow_date || !followForm.content.trim()) {
      ElMessage.warning('请填写跟踪日期和跟踪详情')
      return
    }
    followSaving.value = true
    try {
      await fetchSaveProcurementOrderFollow({ ...followForm })
      ElMessage.success('跟踪记录已保存')
      followForm.content = ''
      await loadFollowInfo()
    } finally {
      followSaving.value = false
    }
  }

  const loadPaymentInfo = async () => {
    if (!paymentOrderId.value) {
      paymentPayload.value = null
      return
    }

    paymentLoading.value = true
    try {
      const result = await fetchProcurementOrderPaymentInfo(paymentOrderId.value)
      paymentPayload.value = result
      paymentStatus.value = optionText(result.payment_status)
      paymentOrderLabel.value = optionText(result.purchase_no || paymentOrderId.value)
    } finally {
      paymentLoading.value = false
    }
  }

  const openPayment = async (row: ProcurementOrderItem) => {
    paymentOrderId.value = Number(row.id || 0)
    if (!paymentOrderId.value) {
      return
    }

    paymentOrderLabel.value = optionText(row.purchase_no || row.id)
    paymentPayload.value = null
    paymentVisible.value = true
    await loadPaymentInfo()
  }

  const resetPaymentForm = () => {
    paymentForm.purchase_order_id = paymentOrderId.value
    paymentForm.payment_id = 0
    paymentForm.settlement_account_id = 0
    paymentForm.payment_date = today()
    paymentForm.amount = 0
    paymentForm.payment_type_code = ''
    paymentForm.payee_name = ''
    paymentForm.payee_account_name = ''
    paymentForm.payee_bank_name = ''
    paymentForm.payee_account_no = ''
    paymentForm.voucher_image = ''
    paymentForm.remark = ''
    paymentVoucherFile.value = null
    paymentFormPayload.value = null
  }

  const applyPaymentFormPayload = (payload: ProcurementOrderPaymentFormPayload) => {
    paymentFormPayload.value = payload
    paymentForm.purchase_order_id = Number(payload.purchase_order_id || paymentOrderId.value)
    paymentForm.payment_id = Number(payload.payment_id || 0)
    paymentForm.settlement_account_id = Number(payload.settlement_account_id || 0)
    paymentForm.payment_date = optionText(payload.payment_date || today())
    paymentForm.amount = Number(payload.amount || 0)
    paymentForm.payment_type_code = optionText(payload.payment_type_code)
    paymentForm.payee_name = optionText(payload.payee_name)
    paymentForm.payee_account_name = optionText(payload.payee_account_name)
    paymentForm.payee_bank_name = optionText(payload.payee_bank_name)
    paymentForm.payee_account_no = optionText(payload.payee_account_no)
    paymentForm.voucher_image = optionText(payload.voucher_image)
    paymentForm.remark = optionText(payload.remark)
  }

  const openPaymentForm = async (paymentId = 0) => {
    if (!paymentOrderId.value) {
      return
    }
    if (paymentId > 0 ? !canUpdatePayment.value : !canCreatePayment.value) {
      return
    }

    resetPaymentForm()
    paymentFormVisible.value = true
    paymentFormLoading.value = true
    try {
      const result = await fetchProcurementOrderPaymentForm(paymentOrderId.value, paymentId)
      applyPaymentFormPayload(result.form)
    } finally {
      paymentFormLoading.value = false
    }
  }

  const selectPaymentVoucher = (file: UploadFile) => {
    paymentVoucherFile.value = file.raw || null
  }

  const clearPaymentVoucher = () => {
    paymentVoucherFile.value = null
  }

  const savePaymentRecord = async () => {
    if (
      !paymentForm.purchase_order_id ||
      !paymentForm.payment_date ||
      Number(paymentForm.amount || 0) <= 0
    ) {
      ElMessage.warning('请填写付款日期和金额')
      return
    }

    paymentSaving.value = true
    try {
      await fetchSaveProcurementOrderPayment({
        purchase_order_id: paymentForm.purchase_order_id,
        payment_id: paymentForm.payment_id,
        payee_name: paymentForm.payee_name,
        payee_account_name: paymentForm.payee_account_name,
        payee_bank_name: paymentForm.payee_bank_name,
        payee_account_no: paymentForm.payee_account_no,
        settlement_account_id: paymentForm.settlement_account_id,
        payment_date: paymentForm.payment_date,
        amount: paymentForm.amount,
        payment_type_code: paymentForm.payment_type_code,
        remark: paymentForm.remark,
        voucher_image: paymentForm.voucher_image,
        voucher_file: paymentVoucherFile.value
      })
      ElMessage.success('付款记录已保存')
      paymentFormVisible.value = false
      await loadPaymentInfo()
      await loadRows()
    } finally {
      paymentSaving.value = false
    }
  }

  const deletePaymentRecord = async (paymentId: number) => {
    if (!canDeletePayment.value || !paymentId || !paymentOrderId.value) {
      return
    }
    try {
      await ElMessageBox.confirm('确认删除这条付款记录？', '删除确认', { type: 'warning' })
    } catch {
      return
    }

    await fetchDeleteProcurementOrderPayment({
      purchase_order_id: paymentOrderId.value,
      ids: String(paymentId)
    })
    ElMessage.success('付款记录已删除')
    await loadPaymentInfo()
    await loadRows()
  }

  const updatePaymentStatus = async () => {
    if (!canUpdatePayment.value || !paymentOrderId.value || !paymentStatus.value) {
      return
    }

    await fetchUpdateProcurementOrderPaymentStatus({
      purchase_order_id: paymentOrderId.value,
      status: paymentStatus.value
    })
    ElMessage.success('付款状态已更新')
    await loadPaymentInfo()
    await loadRows()
  }

  const openPaymentFromRoute = async () => {
    const paymentOrderId = Number(route.query.paymentOrderId || 0)
    if (!paymentOrderId || !canViewPayment.value) {
      return
    }

    await openPayment({
      id: paymentOrderId,
      purchase_no: String(route.query.purchaseNo || paymentOrderId)
    } as ProcurementOrderItem)
  }

  watch(
    () =>
      `${route.path}:${String(route.query.salesOrderId || '')}:${String(route.query.detailOrderId || '')}`,
    async () => {
      await syncSalesOrderDraft()
      await syncPurchaseOrderDetail()
    },
    { flush: 'post' }
  )

  onMounted(async () => {
    await loadPage()
    pageReady.value = true
    await syncSalesOrderDraft()
    await syncPurchaseOrderDetail()
    await openPaymentFromRoute()
  })
</script>

<style lang="scss" scoped>
  .waimao-procurement-orders-page {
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

    :deep(.el-select),
    :deep(.el-date-editor) {
      width: 210px;
    }
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .procurement-order-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .procurement-order-form :deep(.el-form-item:nth-last-child(-n + 1)) {
    grid-column: 1 / -1;
  }

  .detail-head {
    padding-top: 10px;
    border-top: 1px solid var(--art-border-color);
  }

  .detail-table {
    margin-bottom: 4px;
  }

  .readonly-summary {
    margin-bottom: 18px;
  }

  .product-image {
    width: 56px;
    height: 56px;
  }

  .picker-toolbar {
    margin-bottom: 12px;
  }

  .picker-toolbar .el-input {
    width: 360px;
  }

  .payment-drawer {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
  }

  .summary-item {
    padding: 12px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
    border-radius: 8px;
  }

  .summary-item span {
    display: block;
    margin-bottom: 6px;
    font-size: 12px;
    color: var(--art-gray-500);
  }

  .summary-item strong {
    font-size: 16px;
    font-weight: 600;
    color: var(--art-text-gray-900);
  }

  .drawer-actions {
    display: flex;
    gap: 8px;
    align-items: center;
    justify-content: space-between;
  }

  .status-select {
    width: 180px;
  }

  .payment-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .inbound-info-section {
    margin-top: 20px;
  }

  .inbound-info-section h3 {
    margin: 0 0 10px;
    font-size: 15px;
    font-weight: 600;
  }

  .payment-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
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

    .procurement-order-form {
      grid-template-columns: 1fr;
    }

    .procurement-order-form :deep(.el-form-item),
    .payment-form,
    .summary-grid,
    .filters :deep(.el-form-item),
    .filters :deep(.el-input),
    .filters :deep(.el-select),
    .filters :deep(.el-date-editor) {
      width: 100%;
    }

    .summary-grid,
    .payment-form {
      grid-template-columns: 1fr;
    }

    .drawer-actions {
      flex-direction: column;
      align-items: flex-start;
    }
  }
</style>
