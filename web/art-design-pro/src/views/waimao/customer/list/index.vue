<template>
  <section class="waimao-customer-page">
    <div
      v-if="route.meta.dmsSection !== 'customer-types'"
      v-loading="metaLoading"
      class="page-panel"
    >
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <div class="head-actions">
          <ElButton v-if="isDmsDealerPage && !isPublicPool" type="primary" plain @click="openCare"
            >客户经营</ElButton
          >
          <ElSegmented
            v-if="modeOptions.length > 1"
            v-model="listMode"
            :options="modeOptions"
            :disabled="!meta"
            @change="switchMode"
          />
          <ElTooltip content="刷新">
            <ElButton :icon="Refresh" circle :disabled="!meta" @click="loadRows" />
          </ElTooltip>
          <ElButton
            v-if="canOpenDuplicateCheck && !isPublicPool && !isDmsDealerPage"
            :icon="Search"
            :disabled="!meta"
            @click="openDuplicateEntry"
            >查重</ElButton
          >
          <ElButton
            v-if="hasAuth('import') && !isPublicPool && !isDmsDealerPage"
            :icon="Upload"
            :disabled="!meta || isPublicPool"
            @click="openImport('upsert')"
            >导入</ElButton
          >
          <ElButton
            v-if="hasAuth('import') && !isPublicPool && !isDmsDealerPage"
            :icon="Upload"
            :disabled="!meta || isPublicPool"
            @click="openImport('update_only')"
            >导入更新</ElButton
          >
          <ElButton
            v-if="hasAuth('export') && !isPublicPool && !isDmsDealerPage"
            :icon="Download"
            :loading="exporting"
            :disabled="!meta || isPublicPool"
            @click="exportCurrentRows"
            >导出当前页</ElButton
          >
          <ElButton
            v-if="hasAuth('export') && !isPublicPool && !isDmsDealerPage"
            :icon="Download"
            :loading="exportingSelected"
            :disabled="!selectedRows.length || isPublicPool"
            @click="exportSelectedRows"
            >导出选中</ElButton
          >
          <ElButton
            v-if="hasAuth('export') && !isPublicPool"
            :icon="Download"
            :loading="exportingAll"
            :disabled="!meta || isPublicPool"
            @click="exportAllRows"
            >{{ isDmsDealerPage ? '导出 Excel' : '导出全部' }}</ElButton
          >
          <ElButton
            v-if="!isPublicPool && !isDmsDealerPage && router.hasRoute('DmsCustomerTypes')"
            :icon="UserFilled"
            :disabled="!meta || isPublicPool"
            @click="router.push({ name: 'DmsCustomerTypes' })"
            >客户类型</ElButton
          >
          <ElButton
            v-if="hasAuth('main_column_config') && !isPublicPool && !isDmsDealerPage"
            :icon="Setting"
            :disabled="!meta || isPublicPool"
            @click="openFieldConfig"
            >配置</ElButton
          >
          <ElButton
            v-if="canOpenFollowRecords && !isPublicPool && !isDmsDealerPage"
            :icon="Document"
            :disabled="!meta || isPublicPool"
            @click="router.push(CUSTOMER_ROUTE_PATHS.followRecords)"
            >跟踪记录</ElButton
          >
          <ElButton
            v-if="hasAuth('create') && !isPublicPool"
            type="primary"
            :icon="Plus"
            :disabled="!meta || isPublicPool"
            @click="openForm()"
            >{{ isDmsDealerPage ? '新增经销商' : '新增' }}</ElButton
          >
        </div>
      </div>

      <ElForm
        class="filters"
        :class="{ 'dealer-filters': isDmsDealerPage }"
        :inline="true"
        :model="filters"
        @submit.prevent="reload"
      >
        <ElFormItem v-for="field in searchFields" :key="field.key" :label="searchFieldLabel(field)">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            filterable
            :placeholder="searchFieldPlaceholder(field)"
            @change="reload"
          >
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else
            v-model="filters[field.key]"
            clearable
            :placeholder="searchFieldPlaceholder(field)"
            :prefix-icon="Search"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" native-type="submit" :icon="Search" :disabled="!meta"
            >查询</ElButton
          >
          <ElButton :icon="Refresh" :disabled="!meta" @click="reset">重置</ElButton>
          <ElButton
            v-if="!isPublicPool && !isDmsDealerPage"
            :icon="Filter"
            :disabled="!meta"
            @click="advancedVisible = true"
            >高级搜索</ElButton
          >
        </ElFormItem>
        <ElFormItem v-if="!isPublicPool && !isDmsDealerPage" label="未联系">
          <ElButtonGroup>
            <ElButton
              v-for="item in quickFollowOptions"
              :key="item.value"
              :type="filters.newgenzongtime === item.value ? 'primary' : 'default'"
              @click="applyQuickFollow(item.value)"
              >{{ item.label }}</ElButton
            >
          </ElButtonGroup>
        </ElFormItem>
      </ElForm>

      <div v-if="isDmsDealerPage" class="dealer-quick-filters" aria-label="经销商经营状态">
        <ElButton
          v-for="item in dealerQuickFilters"
          :key="item.value"
          :type="(filters.dealer_focus || '') === item.value ? 'primary' : 'default'"
          :aria-pressed="(filters.dealer_focus || '') === item.value"
          @click="applyDealerFocus(item.value)"
          >{{ item.label }}</ElButton
        >
      </div>

      <div v-if="inHandover" class="batch-toolbar">
        <span
          >交接员工 #{{ handover }} · 已选
          {{ selectedRows.length }} 家。请另行核对未结订单与待办，历史提成保留原归属。</span
        >
        <div class="batch-actions">
          <ElButton
            v-if="hasAuth('assign')"
            type="primary"
            :disabled="!selectedRows.length"
            @click="openBatchAction('owner')"
            >分配负责人</ElButton
          >
          <span v-else>需客户分配权限</span>
          <ElButton
            v-if="router.hasRoute('DmsTasks')"
            @click="router.push({ name: 'DmsTasks', query: { handover } })"
            >交接待办</ElButton
          >
          <ElButton
            v-if="router.hasRoute('DmsOrders')"
            @click="
              router.push({
                name: 'DmsOrders',
                query: { handover_owner_id: handover, queue: 'review' }
              })
            "
            >待审核订单</ElButton
          >
          <ElButton
            v-if="router.hasRoute('DmsShipments')"
            @click="router.push({ name: 'DmsShipments', query: { handover_owner_id: handover } })"
            >待发货订单</ElButton
          >
          <ElButton @click="router.replace({ name: 'DmsDealers' })">退出交接</ElButton>
        </div>
      </div>
      <div v-if="!isDmsDealerPage" class="batch-toolbar">
        <span>{{ selectedRows.length ? `已选 ${selectedRows.length} 项` : '未选择客户' }}</span>
        <div class="batch-actions">
          <ElButton
            v-if="hasAuth('update') && !isPublicPool"
            size="small"
            :disabled="selectedRows.length !== 1"
            @click="editSelectedRow"
            >编辑</ElButton
          >
          <ElButton
            v-if="hasAuth('delete') && !isPublicPool"
            size="small"
            type="danger"
            :disabled="!selectedRows.length"
            @click="deleteSelectedRows"
            >删除</ElButton
          >
          <ElDropdown
            v-if="hasAuth('update') && !isPublicPool"
            :disabled="!selectedRows.length || isPublicPool"
            @command="openBatchAction"
          >
            <ElButton size="small" :disabled="!selectedRows.length || isPublicPool"
              >批量操作</ElButton
            >
            <template #dropdown>
              <ElDropdownMenu>
                <ElDropdownItem command="follow">添加跟踪</ElDropdownItem>
                <ElDropdownItem command="progress">修改进度</ElDropdownItem>
                <ElDropdownItem command="type">修改类型</ElDropdownItem>
                <ElDropdownItem command="source">修改来源</ElDropdownItem>
                <ElDropdownItem v-if="hasAuth('assign')" command="owner">分配负责人</ElDropdownItem>
                <ElDropdownItem command="content">修改内容</ElDropdownItem>
              </ElDropdownMenu>
            </template>
          </ElDropdown>
          <ElButton
            v-if="hasAuth('update') && !isPublicPool"
            size="small"
            :disabled="!selectedRows.length || isPublicPool"
            @click="moveSelectedToPublicPool"
            >移入公海</ElButton
          >
          <ElButton
            v-if="hasAuth('update') && isPublicPool"
            size="small"
            type="primary"
            :loading="actionSaving"
            @click="claimSelectedRows"
            >批量领取</ElButton
          >
        </div>
      </div>

      <ElTable
        v-loading="loading"
        :data="rows"
        height="560"
        @selection-change="handleSelectionChange"
        @sort-change="handleSortChange"
      >
        <ElTableColumn
          v-if="!isDmsDealerPage || (inHandover && hasAuth('assign'))"
          type="selection"
          width="46"
        />
        <ElTableColumn v-if="isDmsDealerPage" label="经销商 / 联系人" min-width="220">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openOverview(row)">{{ row.name_zh }}</ElButton>
            <div class="dealer-cell-detail">
              {{ row.customer_no }} · {{ row.contact_name }} · {{ row.phone || '—' }}
            </div>
            <div v-if="row.source_name !== '无'" class="dealer-cell-detail">{{
              row.source_name
            }}</div>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="isDmsDealerPage" label="等级 / 业务员" min-width="120">
          <template #default="{ row }">
            <div>{{ row.dealer_price_level_name || '标准价' }}</div>
            <div class="dealer-cell-detail">{{ row.owner_name }}</div>
          </template>
        </ElTableColumn>
        <ElTableColumn
          v-if="isDmsDealerPage && meta?.dealerActivity.orders"
          label="本月订货"
          min-width="108"
          align="right"
        >
          <template #default="{ row }">{{ formatCell(row, 'dealer_month_amount') }}</template>
        </ElTableColumn>
        <ElTableColumn
          v-if="isDmsDealerPage && meta?.dealerActivity.balances"
          label="当前未清"
          min-width="108"
          align="right"
        >
          <template #default="{ row }">{{ formatCell(row, 'dealer_unpaid_amount') }}</template>
        </ElTableColumn>
        <ElTableColumn v-if="isDmsDealerPage" label="最近订货 / 跟进" min-width="150">
          <template #default="{ row }">
            <div v-if="meta?.dealerActivity.orders">{{
              row.dealer_last_order_date || '暂无订货'
            }}</div>
            <div class="dealer-cell-detail">{{ row.latest_follow_at || '暂无跟进' }}</div>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="route.meta.dmsSection === 'dealers'" label="经销商状态" width="108">
          <template #default="{ row }">
            <ElTag
              effect="plain"
              :type="
                row.dealer_status === 'ACTIVE'
                  ? 'success'
                  : row.dealer_status === 'PENDING'
                    ? 'warning'
                    : 'info'
              "
            >
              {{ dealerStatuses[row.dealer_status as keyof typeof dealerStatuses] }}
            </ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn
          v-for="column in displayColumns"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="columnWidth(column.key)"
          :sortable="sortableColumns.has(column.key) ? 'custom' : false"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <ElTooltip v-if="column.key === 'folder_path'" content="打开客户专属文件夹">
              <ElButton
                link
                :icon="FolderOpened"
                @click="openExternalValue(row.folder_path, '文件夹地址')"
              />
            </ElTooltip>
            <ElTooltip v-else-if="column.key === 'website'" content="打开客户网站">
              <ElButton link :icon="Link" @click="openExternalValue(row.website, '客户网站')" />
            </ElTooltip>
            <ElButton
              v-else-if="column.key === 'customer_no'"
              link
              type="primary"
              aria-label="客户概览"
              @click="openOverview(row)"
              >{{ formatCell(row, column.key) }}</ElButton
            >
            <ElTag
              v-else-if="column.key === 'follow_status_name' && !isPublicPool"
              class="clickable-cell"
              effect="plain"
              role="button"
              tabindex="0"
              type="success"
              aria-label="修改跟进进度"
              @click="openSingleProgress(row)"
              @keydown.enter="openSingleProgress(row)"
            >
              {{ formatCell(row, column.key) }}
            </ElTag>
            <a
              v-else-if="column.key === 'email' && row.email"
              class="cell-link"
              :href="`mailto:${row.email}`"
              >{{ row.email }}</a
            >
            <ElButton
              v-else-if="column.key === 'contact_name' && !isPublicPool"
              link
              type="primary"
              aria-label="联系人"
              @click="openContacts(row)"
              >{{ formatCell(row, column.key) }}</ElButton
            >
            <ElButton
              v-else-if="column.key === 'remark'"
              link
              type="primary"
              aria-label="修改备注"
              @click="openSingleRemark(row)"
              >{{ formatCell(row, column.key) }}</ElButton
            >
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn
          label="操作"
          :width="isDmsDealerPage ? 262 : isPublicPool ? 100 : 430"
          fixed="right"
        >
          <template #default="{ row }">
            <template v-if="isPublicPool">
              <ElButton
                v-if="hasAuth('update')"
                link
                type="primary"
                :icon="UserFilled"
                @click="claimRow(row.id)"
                >领取</ElButton
              >
            </template>
            <template v-else>
              <ElButton v-if="hasAuth('update')" link type="primary" @click="openFollow(row)"
                >跟进</ElButton
              >
              <ElButton v-if="hasAuth('view')" link type="primary" @click="openContacts(row)"
                >联系人</ElButton
              >
              <ElButton v-if="hasAuth('update')" link type="warning" @click="openReminder(row)"
                >提醒</ElButton
              >
              <ElButton
                v-if="!isDmsDealerPage && canOpenQuotations"
                link
                type="success"
                @click="createQuotation(row)"
                >报价</ElButton
              >
              <ElButton
                v-if="
                  isDmsDealerPage &&
                  canQuoteDealer &&
                  row.dealer_status === 'ACTIVE' &&
                  row.customer_no
                "
                link
                type="primary"
                @click="router.push({ name: 'DmsQuotes', query: { customer_no: row.customer_no } })"
                >报价</ElButton
              >
              <ElButton
                v-if="isDmsDealerPage && canAssistDealer && row.dealer_status === 'ACTIVE'"
                link
                type="primary"
                @click="startDealerOrder(row.id, row.name_zh, row.customer_no || '')"
                >代客下单</ElButton
              >
              <ElButton
                v-if="!isDmsDealerPage && canOpenSalesOrders"
                link
                type="primary"
                @click="createSalesOrder(row)"
                >订单</ElButton
              >
              <ElButton
                v-if="hasAuth('update')"
                link
                type="primary"
                :icon="Edit"
                @click="openForm(row)"
                >编辑</ElButton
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
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="pager">
        <ElPagination
          v-model:current-page="page.page"
          v-model:page-size="page.limit"
          background
          :page-sizes="[10, 20, 30, 40, 50, 60, 70, 80, 90]"
          :total="total"
          layout="sizes, prev, pager, next, total"
          @current-change="loadRows"
          @size-change="handlePageSizeChange"
        />
      </div>
    </div>

    <ElDrawer v-model="fieldConfigVisible" title="客户列表属性配置" size="820px">
      <ElAlert
        v-if="fieldConfigPayload?.note"
        class="field-config-note"
        :title="fieldConfigPayload.note"
        type="info"
        :closable="false"
      />
      <div class="default-page-size">
        <span>默认显示条数</span>
        <ElInputNumber
          v-model="page.limit"
          :min="5"
          :max="100"
          controls-position="right"
          @change="handlePageSizeChange"
        />
      </div>
      <ElTable v-loading="fieldConfigLoading" :data="fieldConfigPayload?.rows || []" height="620">
        <ElTableColumn prop="field_type" label="属性类型" width="120" />
        <ElTableColumn prop="field_label_zh" label="属性名称" min-width="150" />
        <ElTableColumn label="宽度" width="130">
          <template #default="{ row }">
            <ElInputNumber
              v-model="row.width"
              :min="60"
              :max="600"
              controls-position="right"
              @change="saveFieldConfig(row, 'width')"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="是否可用" width="100">
          <template #default="{ row }">
            <ElSwitch
              v-model="row.enabled"
              :active-value="1"
              :inactive-value="0"
              @change="saveFieldConfig(row, 'enabled')"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="列表可见" width="100">
          <template #default="{ row }">
            <ElSwitch
              v-model="row.list_visible"
              :active-value="1"
              :inactive-value="0"
              :disabled="row.enabled !== 1"
              @change="saveFieldConfig(row, 'list_visible')"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="搜索可见" width="100">
          <template #default="{ row }">
            <ElSwitch
              v-model="row.search_visible"
              :active-value="1"
              :inactive-value="0"
              :disabled="row.enabled !== 1"
              @change="saveFieldConfig(row, 'search_visible')"
            />
          </template>
        </ElTableColumn>
        <ElTableColumn label="顺序" width="100" fixed="right">
          <template #default="{ row }">
            <ElButton link :icon="ArrowUp" @click="moveFieldConfig(row, 'up')" />
            <ElButton link :icon="ArrowDown" @click="moveFieldConfig(row, 'down')" />
          </template>
        </ElTableColumn>
      </ElTable>
    </ElDrawer>

    <ElDialog v-model="advancedVisible" title="高级搜索" width="760px">
      <ElAlert
        class="advanced-tip"
        title="高级查询会查询客户其他联系人的信息"
        type="info"
        :closable="false"
        show-icon
      />
      <ElForm class="advanced-form" label-width="96px" :model="advancedFilters">
        <ElFormItem label="客户编号"
          ><ElInput v-model="advancedFilters.customer_no" clearable
        /></ElFormItem>
        <ElFormItem label="客户名称"
          ><ElInput v-model="advancedFilters.name" clearable
        /></ElFormItem>
        <ElFormItem label="联系人"
          ><ElInput v-model="advancedFilters.contact" clearable
        /></ElFormItem>
        <ElFormItem label="邮箱"><ElInput v-model="advancedFilters.email" clearable /></ElFormItem>
        <ElFormItem label="电话"><ElInput v-model="advancedFilters.phone" clearable /></ElFormItem>
        <ElFormItem label="地址"
          ><ElInput v-model="advancedFilters.address" clearable
        /></ElFormItem>
        <ElFormItem label="所属人员">
          <ElSelect v-model="advancedFilters.owner_user_id" filterable clearable>
            <ElOption
              v-for="option in ownerOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="国家">
          <ElSelect v-model="advancedFilters.country_code" filterable clearable>
            <ElOption
              v-for="option in countryOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="客户来源">
          <ElSelect v-model="advancedFilters.source_code" filterable clearable>
            <ElOption
              v-for="option in sourceOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="客户类型">
          <ElSelect v-model="advancedFilters.type_id" filterable clearable>
            <ElOption
              v-for="option in categoryOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="跟进进度">
          <ElSelect v-model="advancedFilters.follow_status_code" filterable clearable>
            <ElOption
              v-for="option in meta?.progressOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="WhatsApp"
          ><ElInput v-model="advancedFilters.whatsapp" clearable
        /></ElFormItem>
        <ElFormItem label="创建时间">
          <ElDatePicker
            v-model="advancedCreatedRange"
            type="daterange"
            value-format="YYYY-MM-DD"
            start-placeholder="开始日期"
            end-placeholder="结束日期"
          />
        </ElFormItem>
        <ElFormItem label="备注"><ElInput v-model="advancedFilters.remark" clearable /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="resetAdvancedSearch">重置</ElButton>
        <ElButton type="primary" @click="applyAdvancedSearch">搜索</ElButton>
      </template>
    </ElDialog>

    <ElDrawer v-model="overviewVisible" :title="`${activeCustomerName} 客户详情`" size="900px">
      <div v-loading="overviewLoading">
        <ElButton
          v-if="
            overview?.detail.id && overview.detail.dealer_status === 'ACTIVE' && canAssistDealer
          "
          class="mb-3"
          @click="
            startDealerOrder(
              overview.detail.id,
              activeCustomerName,
              overview.detail.customer_no ?? ''
            )
          "
        >
          代客下单
        </ElButton>
        <ElSteps
          v-if="overview"
          class="customer-progress"
          :active="overviewProgressActive"
          simple
          finish-status="success"
        >
          <ElStep
            v-for="option in meta?.progressOptions || []"
            :key="String(option.value)"
            :title="option.label"
          />
        </ElSteps>
        <ElDescriptions v-if="overview" :column="2" border>
          <ElDescriptionsItem label="客户编号">{{
            overview.detail.customer_no || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="跟进进度">{{
            optionLabel(meta?.progressOptions || [], overview.detail.follow_status_code)
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="国家">{{
            optionLabel(countryOptions, overview.detail.country_code)
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="联系人">{{
            overview.detail.contact_name || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="邮箱">{{ overview.detail.email || '-' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="电话">{{
            overview.detail.phone || overview.detail.mobile || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="客户来源">{{
            optionLabel(sourceOptions, overview.detail.source_code)
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="客户类型">{{
            optionLabel(categoryOptions, overview.detail.category_id)
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="WhatsApp">{{
            overview.detail.whatsapp || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="地址">{{ overview.detail.address || '-' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="网站">{{ overview.detail.website || '-' }}</ElDescriptionsItem>
          <ElDescriptionsItem label="文件夹">{{
            overview.detail.folder_path || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="创建时间">{{
            overview.detail.created_at || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="更新人">{{
            overview.detail.updated_by_name || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="更新时间">{{
            overview.detail.updated_at || '-'
          }}</ElDescriptionsItem>
          <ElDescriptionsItem label="备注" :span="2">{{
            overview.detail.remark || '-'
          }}</ElDescriptionsItem>
        </ElDescriptions>
        <ElTabs v-if="overview" class="overview-tabs">
          <ElTabPane label="跟踪信息">
            <ElTable :data="overview.follows" height="360">
              <ElTableColumn prop="follow_at" label="实际跟踪日期" width="150" />
              <ElTableColumn prop="follow_method_name" label="跟踪方式" width="130" />
              <ElTableColumn
                prop="content"
                label="跟踪详情"
                min-width="220"
                show-overflow-tooltip
              />
              <ElTableColumn prop="created_at" label="创建时间" width="170" />
              <ElTableColumn prop="created_by_name" label="跟踪人" width="120" />
            </ElTable>
          </ElTabPane>
          <ElTabPane label="负责人交接">
            <ElTable :data="overview.owner_transfers" height="360" empty-text="暂无交接记录">
              <ElTableColumn prop="previous_owner" label="原负责人" min-width="110" />
              <ElTableColumn prop="owner" label="新负责人" min-width="110" />
              <ElTableColumn prop="operator" label="操作人" min-width="110" />
              <ElTableColumn prop="reason" label="分配原因" min-width="170" show-overflow-tooltip />
              <ElTableColumn prop="created_at" label="交接时间" width="170" />
            </ElTable>
          </ElTabPane>
          <ElTabPane label="其他联系人">
            <ElTable :data="overview.contacts" height="360">
              <ElTableColumn prop="name" label="姓名" width="120" />
              <ElTableColumn prop="position" label="职位" width="120" />
              <ElTableColumn prop="email" label="邮箱" min-width="170" />
              <ElTableColumn prop="phone" label="电话" width="140" />
              <ElTableColumn prop="remark" label="备注" min-width="160" />
              <ElTableColumn prop="updated_by_name" label="更新人" width="120" />
              <ElTableColumn prop="updated_at" label="更新时间" width="170" />
            </ElTable>
          </ElTabPane>
          <ElTabPane label="报价信息">
            <ElTable :data="overview.quotations" height="360">
              <ElTableColumn prop="quotation_no" label="编号" width="150" />
              <ElTableColumn prop="trade_term_code" label="价格条款" width="120" />
              <ElTableColumn prop="final_amount" label="报价总金额" width="140" />
              <ElTableColumn prop="updated_by_name" label="更新人" width="120" />
              <ElTableColumn prop="created_at" label="创建时间" width="170" />
              <ElTableColumn v-if="canOpenQuotations" label="操作" width="90" fixed="right">
                <template #default="{ row }">
                  <ElButton link type="primary" @click="openQuotation(row.id)">查看</ElButton>
                </template>
              </ElTableColumn>
            </ElTable>
          </ElTabPane>
          <ElTabPane label="订单信息">
            <ElTable :data="overview.sales_orders" height="360">
              <ElTableColumn prop="sales_no" label="编号" width="150" />
              <ElTableColumn prop="sales_status_text" label="订单状态" width="130" />
              <ElTableColumn prop="trade_term_code" label="价格条款" width="120" />
              <ElTableColumn prop="final_amount" label="订单总金额" width="140" />
              <ElTableColumn prop="payment_status_text" label="收款状态" width="130" />
              <ElTableColumn prop="updated_by_name" label="更新人" width="120" />
              <ElTableColumn prop="created_at" label="创建时间" width="170" />
              <ElTableColumn v-if="canOpenSalesOrders" label="操作" width="90" fixed="right">
                <template #default="{ row }">
                  <ElButton link type="primary" @click="openSalesOrder(row.id)">查看</ElButton>
                </template>
              </ElTableColumn>
            </ElTable>
          </ElTabPane>
        </ElTabs>
      </div>
    </ElDrawer>

    <ElDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}${isDmsDealerPage ? '经销商' : '客户'}`"
      width="780px"
    >
      <ElForm v-loading="detailLoading" class="customer-form" label-width="112px" :model="form">
        <ElFormItem
          v-for="field in visibleFormFields"
          :key="field.key"
          :label="field.label"
          :required="field.required"
        >
          <ElSelect v-if="field.type === 'select'" v-model="form[field.key]" filterable clearable>
            <ElOption
              v-for="option in field.options || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
          <ElInput
            v-else-if="field.type === 'textarea'"
            v-model="form[field.key]"
            type="textarea"
            :rows="3"
          />
          <ElInput
            v-else
            v-model="form[field.key]"
            :type="field.key === 'email' ? 'email' : 'text'"
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="dialogVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth(Number(form.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :loading="saving"
          :disabled="detailLoading"
          @click="saveRow"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="duplicateVisible" title="客户查重" width="820px">
      <ElForm class="duplicate-form" :model="duplicateForm" label-width="86px">
        <ElFormItem label="客户名称">
          <ElInput v-model="duplicateForm.name" clearable />
        </ElFormItem>
        <ElFormItem label="联系人">
          <ElInput v-model="duplicateForm.contact" clearable />
        </ElFormItem>
        <ElFormItem label="邮箱">
          <ElInput v-model="duplicateForm.email" clearable />
        </ElFormItem>
        <ElFormItem label="电话">
          <ElInput v-model="duplicateForm.phone" clearable />
        </ElFormItem>
        <ElFormItem label="WhatsApp">
          <ElInput v-model="duplicateForm.whatsapp" clearable />
        </ElFormItem>
        <ElFormItem label="模糊查重">
          <ElSwitch v-model="duplicateFuzzy" />
        </ElFormItem>
      </ElForm>

      <ElAlert
        v-if="duplicateMessage"
        class="duplicate-alert"
        :title="duplicateMessage"
        :type="duplicateRows.length ? 'warning' : 'success'"
        show-icon
      />
      <ElTable v-loading="duplicateLoading" :data="duplicateRows" height="260">
        <ElTableColumn prop="customer_no" label="客户编号" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="name_zh" label="客户名称" min-width="170" show-overflow-tooltip />
        <ElTableColumn prop="contact_name" label="联系人" min-width="120" show-overflow-tooltip />
        <ElTableColumn prop="email" label="邮箱" min-width="170" show-overflow-tooltip />
        <ElTableColumn prop="phone" label="电话" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="whatsapp" label="WhatsApp" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="owner_name" label="所属人员" min-width="120" show-overflow-tooltip />
      </ElTable>

      <template #footer>
        <ElButton @click="duplicateVisible = false">关闭</ElButton>
        <ElButton @click="resetDuplicateCheck">重置</ElButton>
        <ElButton type="primary" :loading="duplicateLoading" @click="runDuplicateCheck"
          >查询</ElButton
        >
      </template>
    </ElDialog>

    <DealerAssistedOrder
      v-if="dealerAssistVisible && orderingCustomer"
      v-model="dealerAssistVisible"
      :customer="orderingCustomer"
    />

    <CustomerCare
      v-if="careVisible"
      :initial-focus="careFocus"
      :methods="meta?.followMethodOptions || []"
      :editable="hasAuth('update')"
      @close="closeCare"
      @saved="loadRows"
    />
    <ElDrawer v-model="followVisible" :title="`${activeCustomerName} 跟进记录`" size="560px">
      <ElForm class="action-form" label-width="86px" :model="followForm">
        <ElFormItem label="跟踪方式" required>
          <ElSelect v-model="followForm.follow_method_code" filterable clearable>
            <ElOption
              v-for="option in meta?.followMethodOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="跟踪日期">
          <ElDatePicker v-model="followForm.follow_at" type="date" value-format="YYYY-MM-DD" />
        </ElFormItem>
        <ElFormItem label="跟踪详情" required>
          <ElInput
            v-model="followForm.content"
            placeholder="记录需求、处理结果和下一步事项"
            type="textarea"
            :rows="4"
          />
        </ElFormItem>
      </ElForm>
      <div class="drawer-actions">
        <ElButton
          v-if="hasAuth('update')"
          type="primary"
          :loading="actionSaving"
          @click="saveFollow"
          >保存跟进</ElButton
        >
      </div>
      <ElTimeline class="follow-timeline">
        <ElTimelineItem
          v-for="log in followLogs"
          :key="log.id"
          :timestamp="log.follow_at || log.created_at || ''"
        >
          <div class="follow-card">
            <div class="follow-card__meta"
              >{{ log.follow_method_name || log.follow_method_code || '-' }} ·
              {{ log.created_by_name || '-' }}</div
            >
            <div class="follow-card__content">{{ log.content || '-' }}</div>
          </div>
        </ElTimelineItem>
      </ElTimeline>
    </ElDrawer>

    <ElDrawer v-model="contactsVisible" :title="`${activeCustomerName} 联系人`" size="760px">
      <div v-if="contactCustomer" class="contact-summary">
        <strong>{{ contactCustomer.name_zh || '客户' }}</strong>
        <span>{{ contactCustomer.customer_no || '-' }}</span>
        <span>{{ contactCustomer.contact_name || '-' }}</span>
        <span>{{ contactCustomer.phone || '-' }}</span>
        <span>{{ contactCustomer.email || '-' }}</span>
      </div>
      <div class="drawer-actions">
        <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openContactForm()"
          >新增联系人</ElButton
        >
      </div>
      <ElTable v-loading="contactsLoading" :data="contactRows" height="460">
        <ElTableColumn prop="name" label="姓名" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="position" label="职位" min-width="110" show-overflow-tooltip />
        <ElTableColumn prop="email" label="邮箱" min-width="170" show-overflow-tooltip />
        <ElTableColumn prop="phone" label="电话" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="remark" label="备注" min-width="160" show-overflow-tooltip />
        <ElTableColumn
          prop="created_by_name"
          label="创建人"
          min-width="110"
          show-overflow-tooltip
        />
        <ElTableColumn prop="created_at" label="创建时间" min-width="160" show-overflow-tooltip />
        <ElTableColumn
          prop="updated_by_name"
          label="更新人"
          min-width="110"
          show-overflow-tooltip
        />
        <ElTableColumn prop="updated_at" label="更新时间" min-width="160" show-overflow-tooltip />
        <ElTableColumn label="操作" width="130" fixed="right">
          <template #default="{ row }">
            <ElButton v-if="hasAuth('update')" link type="primary" @click="openContactForm(row)"
              >编辑</ElButton
            >
            <ElButton v-if="hasAuth('delete')" link type="danger" @click="deleteContact(row.id)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
    </ElDrawer>

    <ElDialog
      v-model="contactDialogVisible"
      :title="`${contactForm.id ? '编辑' : '新增'}联系人`"
      width="520px"
    >
      <ElForm label-width="86px" :model="contactForm">
        <ElFormItem label="姓名" required>
          <ElInput v-model="contactForm.name" clearable />
        </ElFormItem>
        <ElFormItem label="职位">
          <ElInput v-model="contactForm.position" clearable />
        </ElFormItem>
        <ElFormItem label="邮箱">
          <ElInput v-model="contactForm.email" clearable />
        </ElFormItem>
        <ElFormItem label="电话">
          <ElInput v-model="contactForm.phone" clearable />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="contactForm.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="contactDialogVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth(Number(contactForm.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :loading="contactSaving"
          @click="saveContact"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElCard v-if="route.meta.dmsSection === 'customer-types'">
      <template #header><h1 class="text-xl font-semibold">客户类型</h1></template>
      <div class="drawer-actions">
        <ElForm class="type-filter" :inline="true" :model="typeFilters">
          <ElFormItem label="分类名称">
            <ElInput v-model="typeFilters.name" clearable placeholder="请输入分类名称" />
          </ElFormItem>
          <ElFormItem>
            <ElButton :icon="Search" @click="loadTypes">查询</ElButton>
            <ElButton @click="resetTypeFilters">重置</ElButton>
          </ElFormItem>
        </ElForm>
        <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openTypeForm()"
          >新增类型</ElButton
        >
      </div>
      <ElTable v-loading="typeLoading" :data="typeRows" height="460">
        <ElTableColumn prop="id" label="编号" width="90" />
        <ElTableColumn prop="name" label="分类名称" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="parent_name" label="上级分类" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="sort" label="排序" width="90" />
        <ElTableColumn prop="updated_at" label="更新时间" min-width="160" show-overflow-tooltip />
        <ElTableColumn
          v-if="hasAuth('update') || hasAuth('delete')"
          label="操作"
          width="130"
          fixed="right"
        >
          <template #default="{ row }">
            <ElButton v-if="hasAuth('update')" link type="primary" @click="openTypeForm(row)"
              >编辑</ElButton
            >
            <ElButton v-if="hasAuth('delete')" link type="danger" @click="deleteType(row.id)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
    </ElCard>

    <ElDialog
      v-model="typeDialogVisible"
      :title="`${typeForm.id ? '编辑' : '新增'}客户类型`"
      width="520px"
    >
      <ElForm label-width="86px" :model="typeForm">
        <ElFormItem label="上级分类">
          <ElSelect v-model="typeForm.parent_id" filterable>
            <ElOption
              v-for="option in typeOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="Number(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="分类名称" required>
          <ElInput v-model="typeForm.name" clearable />
        </ElFormItem>
        <ElFormItem label="排序">
          <ElInputNumber v-model="typeForm.sort" :min="0" :step="1" controls-position="right" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="typeDialogVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth(Number(typeForm.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :loading="typeSaving"
          @click="saveType"
          >保存</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="reminderVisible" :title="`${activeCustomerName} 提醒`" width="520px">
      <ElForm label-width="86px" :model="reminderForm">
        <ElFormItem label="提醒日期" required>
          <ElDatePicker
            v-model="reminderForm.remind_at"
            type="datetime"
            value-format="YYYY-MM-DD HH:mm:ss"
          />
        </ElFormItem>
        <ElFormItem label="提醒内容" required>
          <ElInput v-model="reminderForm.content" type="textarea" :rows="4" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="reminderVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth('update')"
          type="primary"
          :loading="actionSaving"
          @click="saveReminder"
          >保存提醒</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="batchActionVisible" :title="batchActionTitle" width="620px">
      <ElForm class="batch-form" label-width="86px" :model="batchForm">
        <template v-if="batchAction === 'follow'">
          <ElFormItem label="跟踪方式" required>
            <ElSelect v-model="batchForm.follow_method_code" filterable clearable>
              <ElOption
                v-for="option in meta?.followMethodOptions || []"
                :key="String(option.value)"
                :label="option.label"
                :value="String(option.value)"
              />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="跟踪日期" required>
            <ElDatePicker v-model="batchForm.follow_at" type="date" value-format="YYYY-MM-DD" />
          </ElFormItem>
          <ElFormItem label="跟踪详情" required>
            <ElInput v-model="batchForm.content" type="textarea" :rows="4" />
          </ElFormItem>
        </template>
        <ElFormItem v-if="batchAction === 'progress'" label="跟进进度" required>
          <ElSelect v-model="batchForm.value" filterable clearable>
            <ElOption
              v-for="option in meta?.progressOptions || []"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="batchAction === 'type'" label="客户类型" required>
          <ElSelect v-model="batchForm.value" filterable clearable>
            <ElOption
              v-for="option in categoryOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="batchAction === 'source'" label="客户来源" required>
          <ElSelect v-model="batchForm.value" filterable clearable>
            <ElOption
              v-for="option in sourceOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="batchAction === 'owner'" label="负责人" required>
          <ElSelect v-model="batchForm.value" filterable clearable>
            <ElOption
              v-for="option in ownerOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElCheckbox
          v-if="batchAction === 'owner' && inHandover && canFollowOrders"
          v-model="followOrders"
          >为接手员工生成待审核或待发货直营订单的跟进任务（每家一条，保留原业绩归属）</ElCheckbox
        >
        <ElFormItem v-if="batchAction === 'owner'" label="分配原因" required>
          <ElInput v-model="batchForm.content" type="textarea" :maxlength="255" show-word-limit />
        </ElFormItem>
        <template v-if="batchAction === 'content'">
          <ElFormItem label="修改内容" required>
            <ElSelect v-model="batchForm.field">
              <ElOption label="客户名称" value="name_zh" />
              <ElOption label="备注" value="remark" />
              <ElOption label="WhatsApp" value="whatsapp" />
            </ElSelect>
          </ElFormItem>
          <ElFormItem label="修改方式" required>
            <ElRadioGroup v-model="batchForm.mode">
              <ElRadioButton label="prepend">前面添加</ElRadioButton>
              <ElRadioButton label="append">后面添加</ElRadioButton>
              <ElRadioButton label="replace">完全替换</ElRadioButton>
            </ElRadioGroup>
          </ElFormItem>
          <ElFormItem label="内容" required>
            <ElInput v-model="batchForm.content" clearable />
          </ElFormItem>
        </template>
      </ElForm>
      <template #footer>
        <ElButton @click="batchActionVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth('update')"
          type="primary"
          :loading="actionSaving"
          @click="saveBatchAction"
          >保存</ElButton
        >
      </template>
    </ElDialog>
    <ElDialog
      v-model="importVisible"
      :title="importMode === 'update_only' ? '客户导入更新' : '导入客户'"
      width="560px"
    >
      <ElForm label-width="96px">
        <ElFormItem label="导入模板">
          <ElButton :icon="Download" @click="downloadImportTemplate">下载模板</ElButton>
        </ElFormItem>
        <ElFormItem label="xls/csv 文件">
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".xls,.csv"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="pickImportFile"
            >
              <ElButton :icon="Upload">选择文件</ElButton>
            </ArtMaterialUpload>
            <span class="file-name">{{ importFile?.name || '未选择文件' }}</span>
          </div>
        </ElFormItem>
      </ElForm>
      <p v-if="importMessage" class="import-message">{{ importMessage }}</p>
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="importing" @click="importRows">导入</ElButton>
      </template>
    </ElDialog>
  </section>
</template>

<script setup lang="ts">
  import {
    ArrowDown,
    ArrowUp,
    Delete,
    Document,
    Download,
    Edit,
    Filter,
    FolderOpened,
    Link,
    Plus,
    Refresh,
    Search,
    Setting,
    Upload,
    UserFilled
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { saveAs } from 'file-saver'
  import type { UploadFile } from 'element-plus'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useMenuStore } from '@/store/modules/menu'
  import { useUserStore } from '@/store/modules/user'
  import { validateEmail } from '@/utils/form/validator'
  import { hasMenuPath } from '@/utils/menu-tree'
  import CustomerCare from './CustomerCare.vue'
  import DealerAssistedOrder from '../../dealer/orders/DealerAssistedOrder.vue'
  import {
    CustomerDetail,
    CustomerContactItem,
    CustomerContactPayload,
    CustomerContactSummary,
    CustomerField,
    CustomerFieldConfig,
    CustomerFieldConfigPayload,
    CustomerFollowLog,
    CustomerItem,
    CustomerMeta,
    CustomerOverview,
    CustomerPayload,
    downloadDealerCustomers,
    CustomerTypeItem,
    CustomerTypePayload,
    fetchClaimCustomers,
    fetchBatchAddCustomerFollow,
    fetchBatchUpdateCustomerContent,
    fetchBatchUpdateCustomerOwner,
    fetchBatchUpdateCustomerProgress,
    fetchBatchUpdateCustomerSource,
    fetchBatchUpdateCustomerType,
    fetchCustomerDetail,
    fetchCustomerDuplicateCheck,
    fetchCustomerContacts,
    fetchCustomerImportTemplate,
    fetchCustomerContactDetail,
    fetchCustomerFollowLogs,
    fetchCustomerFieldConfigs,
    fetchCustomerList,
    fetchCustomerMeta,
    fetchCustomerOverview,
    fetchCustomerTypeMeta,
    fetchCustomerTypes,
    fetchDeleteCustomer,
    fetchDeleteCustomerContacts,
    fetchDeleteCustomerTypes,
    fetchExportAllCustomers,
    fetchExportCurrentCustomers,
    fetchExportSelectedCustomers,
    fetchImportCustomers,
    fetchMoveCustomersToPublicPool,
    fetchMoveCustomerFieldConfig,
    fetchSaveCustomerContact,
    fetchSaveCustomerFollow,
    fetchSaveCustomerReminder,
    fetchSaveCustomer,
    fetchSaveCustomerFieldConfig,
    fetchSaveCustomerType
  } from '@/api/waimao/customer'
  import { saveBlobFile } from '@/utils/download'

  defineOptions({ name: 'WaimaoCustomerList' })

  const PUBLIC_POOL_AUTH_MARK = 'waimao.page.custom_gonghai_list'
  const PUBLIC_POOL_COLUMN_KEYS = new Set([
    'customer_no',
    'follow_status_name',
    'name_zh',
    'country_name',
    'current_time',
    'email',
    'latest_follow_at',
    'contact_name',
    'source_name',
    'category_name',
    'phone',
    'whatsapp',
    'owner_name',
    'remark',
    'created_at',
    'updated_by_name',
    'updated_at'
  ])
  /** 经销商资料只保留建立和履约需要的客户字段。 */
  const DMS_DEALER_FORM_KEYS = new Set([
    'category_id',
    'name_zh',
    'contact_name',
    'source_code',
    'dealer_status',
    'dealer_price_level_id',
    'dealer_sales_region',
    'phone',
    'email',
    'address',
    'remark'
  ])
  /** 经销商资料表单使用经销业务的字段名称。 */
  const DMS_DEALER_FORM_LABELS: Record<string, string> = {
    category_id: '经销商类别',
    name_zh: '经销商名称',
    email: '报价接收邮箱',
    dealer_status: '经销商状态',
    dealer_price_level_id: '经销商等级'
  }
  const DUPLICATE_CHECK_AUTH_MARK = 'waimao.page.custom_chachong_list'
  const CUSTOMER_TYPE_AUTH_MARK = 'waimao.source.custom_type'
  const CUSTOMER_ROUTE_PATHS = {
    normal: '/waimao/dms-customers/dealers',
    public: '/waimao/customer/public-pool',
    duplicate: '/waimao/customer/duplicate-check',
    followRecords: '/waimao/dms-customers/follow-records',
    quotations: '/waimao/quotation/orders',
    salesOrders: '/waimao/order/sales'
  } as const
  const route = useRoute()
  const dealerStatuses = { NONE: '待开通', PENDING: '待审核', ACTIVE: '已启用', DISABLED: '已停用' }
  const router = useRouter()
  const menuStore = useMenuStore()
  const userStore = useUserStore()
  const pageSizeStorageKey = `waimao:customer:page-size:${String(userStore.info.tenantId || 0)}:${String(userStore.info.userId || 0)}`
  const storedPageSize = Number(localStorage.getItem(pageSizeStorageKey) || 30)
  const page = reactive({
    page: 1,
    limit: storedPageSize >= 5 && storedPageSize <= 100 ? storedPageSize : 30,
    sort_by: '',
    sort_order: 'desc' as 'asc' | 'desc'
  })
  const filters = reactive<Record<string, string>>({})
  const advancedFilters = reactive({
    customer_no: '',
    name: '',
    contact: '',
    email: '',
    phone: '',
    address: '',
    owner_user_id: '',
    country_code: '',
    source_code: '',
    type_id: '',
    follow_status_code: '',
    whatsapp: '',
    remark: ''
  })
  const form = reactive<CustomerPayload>({})
  const duplicateForm = reactive({
    name: '',
    contact: '',
    email: '',
    phone: '',
    whatsapp: ''
  })
  const followForm = reactive({
    customer_id: 0,
    follow_method_code: '',
    follow_at: '',
    content: ''
  })
  const contactForm = reactive<CustomerContactPayload>({
    id: 0,
    customer_id: 0,
    name: '',
    position: '',
    email: '',
    phone: '',
    remark: ''
  })
  const typeFilters = reactive({ name: '' })
  const typeForm = reactive<CustomerTypePayload>({
    id: 0,
    parent_id: 0,
    name: '',
    sort: 0
  })
  const reminderForm = reactive({
    customer_id: 0,
    remind_at: '',
    content: ''
  })
  const batchForm = reactive({
    value: '',
    field: 'name_zh' as 'name_zh' | 'remark' | 'whatsapp',
    mode: 'replace' as 'prepend' | 'append' | 'replace',
    content: '',
    follow_method_code: '',
    follow_at: ''
  })
  const rows = ref<CustomerItem[]>([])
  const overview = ref<CustomerOverview | null>(null)
  const fieldConfigPayload = ref<CustomerFieldConfigPayload | null>(null)
  const selectedRows = ref<CustomerItem[]>([])
  const duplicateRows = ref<CustomerItem[]>([])
  const followLogs = ref<CustomerFollowLog[]>([])
  const contactRows = ref<CustomerContactItem[]>([])
  const contactCustomer = ref<CustomerContactSummary | null>(null)
  const typeRows = ref<CustomerTypeItem[]>([])
  const importFile = ref<File | null>(null)
  const importMode = ref<'upsert' | 'update_only'>('upsert')
  const importMessage = ref('')
  const total = ref(0)
  const careVisible = ref(false)
  const careFocus = ref('all')
  function closeCare() {
    careVisible.value = false
    if (!route.query.care) return
    const query = { ...route.query }
    delete query.care
    void router.replace({ query })
  }
  function openCare() {
    careFocus.value = 'all'
    careVisible.value = true
  }
  watch(
    () => [route.name, route.query.care],
    () => {
      if (route.name !== 'DmsDealers' || !['due', 'risk', 'new'].includes(String(route.query.care)))
        return
      careFocus.value = String(route.query.care)
      careVisible.value = true
    },
    { immediate: true }
  )
  const meta = ref<CustomerMeta | null>(null)
  const typeMeta = ref<Pick<
    CustomerMeta,
    'title' | 'searchFields' | 'columns' | 'formFields'
  > | null>(null)
  const listMode = ref<'normal' | 'public'>('normal')
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const saving = ref(false)
  const duplicateVisible = ref(false)
  const duplicateLoading = ref(false)
  const duplicateFuzzy = ref(false)
  const duplicateMessage = ref('')
  const followVisible = ref(false)
  const contactsVisible = ref(false)
  const contactsLoading = ref(false)
  const contactDialogVisible = ref(false)
  const contactSaving = ref(false)
  const typeLoading = ref(false)
  const typeDialogVisible = ref(false)
  const typeSaving = ref(false)
  const reminderVisible = ref(false)
  const overviewVisible = ref(false)
  const dealerAssistVisible = ref(false)
  const orderingCustomer = ref<{ id: number; name: string; number: string }>()
  const followOrders = ref(false)
  const canFollowOrders = computed(
    () =>
      router.hasRoute('DmsOrders') &&
      router.hasRoute('DmsTasks') &&
      [
        'waimao.page.dealer_orders.direct',
        'waimao.page.dealer_orders.view',
        'waimao.page.gongzuorenwu_list.create'
      ].every((mark) => userStore.getUserInfo.permissions?.includes(mark))
  )
  const canAssistDealer = computed(() =>
    userStore.getUserInfo.permissions?.some(
      (permission) => permission === '*' || permission === 'waimao.page.dealer_orders.create'
    )
  )
  const canQuoteDealer = computed(
    () =>
      router.hasRoute('DmsQuotes') &&
      userStore.getUserInfo.permissions?.some(
        (permission) => permission === '*' || permission === 'waimao.page.dealer_quotes.create'
      )
  )
  const overviewLoading = ref(false)
  const fieldConfigVisible = ref(false)
  const fieldConfigLoading = ref(false)
  const advancedVisible = ref(false)
  const advancedCreatedRange = ref<string[]>([])
  const importVisible = ref(false)
  const importing = ref(false)
  const exporting = ref(false)
  const exportingSelected = ref(false)
  const exportingAll = ref(false)
  const batchActionVisible = ref(false)
  const actionSaving = ref(false)
  const batchAction = ref<'follow' | 'progress' | 'type' | 'source' | 'owner' | 'content'>(
    'progress'
  )
  const activeCustomerName = ref('')
  const dialogVisible = ref(false)
  const { hasAuth } = useAuth()

  const routeAuthMark = computed(() => String(route.meta.authMark || ''))
  const canOpenCustomerList = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.normal)
  )
  const canOpenPublicPool = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.public)
  )
  const canOpenDuplicateCheck = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.duplicate)
  )
  const canOpenFollowRecords = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.followRecords)
  )
  const canOpenQuotations = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.quotations)
  )
  const canOpenSalesOrders = computed(() =>
    hasMenuPath(menuStore.menuList, CUSTOMER_ROUTE_PATHS.salesOrders)
  )
  const isDmsDealerPage = computed(() => route.meta.dmsSection === 'dealers')
  const pageTitle = computed(() => {
    if (isDmsDealerPage.value) {
      return '经销商管理'
    }
    return String(route.meta.title || '') || meta.value?.title || '客户列表'
  })
  const overviewProgressActive = computed(() => {
    const code = String(overview.value?.detail.follow_status_code || '')
    const index = (meta.value?.progressOptions || []).findIndex(
      (option) => String(option.value) === code
    )
    return index < 0 ? 0 : index + 1
  })
  const isPublicPool = computed(() => listMode.value === 'public')
  const searchFields = computed<CustomerField[]>(() =>
    isDmsDealerPage.value && meta.value
      ? [
          { key: 'keyword', label: '经销商', type: 'text' },
          {
            key: 'owner_user_id',
            label: '业务员',
            type: 'select',
            options: ownerOptions.value
          },
          {
            key: 'type_id',
            label: '类别',
            type: 'select',
            options: categoryOptions.value
          },
          {
            key: 'dealer_price_level_id',
            label: '等级',
            type: 'select',
            options: [
              { value: '0', label: '标准价' },
              ...(meta.value.formFields.find((field) => field.key === 'dealer_price_level_id')
                ?.options || [])
            ]
          },
          { key: 'source_code', label: '客户来源', type: 'select', options: sourceOptions.value },
          ...meta.value.searchFields.filter((field) => field.key === 'dealer_status')
        ]
      : meta.value?.searchFields || []
  )
  const dealerQuickFilters = computed(() => [
    { value: '', label: '全部' },
    { value: 'follow', label: '待跟进' },
    ...(meta.value?.dealerActivity?.balances ? [{ value: 'unpaid', label: '待回款' }] : []),
    ...(meta.value?.dealerActivity?.orders ? [{ value: 'inactive', label: '长期未订货' }] : []),
    { value: 'pending', label: '待审核' },
    { value: 'active', label: '已启用' },
    { value: 'disabled', label: '已停用' }
  ])
  const visibleFormFields = computed(() => {
    const fields = meta.value?.formFields || []
    if (!isDmsDealerPage.value) {
      return fields
    }
    return fields
      .filter((field) => DMS_DEALER_FORM_KEYS.has(field.key))
      .map((field) => ({
        ...field,
        label: DMS_DEALER_FORM_LABELS[field.key] || field.label,
        options:
          field.key === 'dealer_status'
            ? field.options?.map((option) =>
                option.value === 'NONE' ? { ...option, label: '待开通' } : option
              )
            : field.options
      }))
  })
  const categoryOptions = computed(
    () => meta.value?.formFields.find((field) => field.key === 'category_id')?.options || []
  )
  const typeOptions = computed(
    () => typeMeta.value?.formFields.find((field) => field.key === 'parent_id')?.options || []
  )
  const sourceOptions = computed(
    () => meta.value?.formFields.find((field) => field.key === 'source_code')?.options || []
  )
  const countryOptions = computed(
    () => meta.value?.formFields.find((field) => field.key === 'country_code')?.options || []
  )
  const ownerOptions = computed(
    () => meta.value?.searchFields.find((field) => field.key === 'owner_user_id')?.options || []
  )
  const displayColumns = computed(() => {
    const columns = meta.value?.columns || []
    if (isDmsDealerPage.value) return []
    if (!isPublicPool.value) {
      return columns
    }
    return columns
      .filter((column) => PUBLIC_POOL_COLUMN_KEYS.has(column.key))
      .map((column) => (column.key === 'owner_name' ? { ...column, label: '原所属人员' } : column))
  })
  const batchActionTitle = computed(() => {
    const titles = {
      follow: '批量添加跟踪',
      progress: '批量修改跟进进度',
      type: '批量修改客户类型',
      source: '批量修改客户来源',
      owner: '批量分配负责人',
      content: '批量修改内容'
    }
    return titles[batchAction.value]
  })
  const modeOptions = computed(() => {
    const options: { label: string; value: 'normal' | 'public' }[] = []
    if (canOpenCustomerList.value) {
      options.push({ label: '客户列表', value: 'normal' })
    }
    if (canOpenPublicPool.value) {
      options.push({ label: '客户公海', value: 'public' })
    }
    return options
  })
  const quickFollowOptions = [
    { label: '三天', value: '1' },
    { label: '一周', value: '2' },
    { label: '一月', value: '3' }
  ]
  const sortableColumns = new Set([
    'customer_no',
    'follow_status_name',
    'name_zh',
    'country_name',
    'current_time',
    'email',
    'latest_follow_at',
    'contact_name',
    'source_name',
    'category_name',
    'phone',
    'whatsapp',
    'owner_name',
    'created_at',
    'updated_by_name',
    'updated_at'
  ])

  const columnWidth = (key: string) => {
    const widths: Record<string, number> = {
      customer_no: 150,
      folder_path: 90,
      website: 80,
      follow_status_name: 130,
      name_zh: 190,
      country_name: 150,
      current_time: 110,
      email: 190,
      latest_follow_at: 170,
      latest_follow_content: 200,
      follow_alert_text: 190,
      contact_name: 130,
      source_name: 150,
      category_name: 150,
      phone: 150,
      whatsapp: 150,
      owner_name: 130,
      remark: 180,
      created_at: 170,
      updated_by_name: 130,
      updated_at: 170
    }
    return Number(
      meta.value?.columns.find((column) => column.key === key)?.width || widths[key] || 130
    )
  }

  const resetFilters = () => {
    Object.keys(filters).forEach((key) => {
      delete filters[key]
    })
    ;(meta.value?.searchFields || []).forEach((field) => {
      filters[field.key] = ''
    })
  }

  const resetAdvancedFiltersState = () => {
    Object.keys(advancedFilters).forEach((key) => {
      advancedFilters[key as keyof typeof advancedFilters] = ''
    })
    advancedCreatedRange.value = []
  }

  const resetForm = () => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    const defaults = meta.value?.formDefaults || {}
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, defaults[field.key])
          : String(defaults[field.key] || '')
    })
    if (isDmsDealerPage.value) {
      form.source_code = String(
        sourceOptions.value.find((option) => option.label === '业务员拓展')?.value ?? ''
      )
    }
  }

  const fillForm = (detail: CustomerDetail) => {
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = Number(detail.id || 0)
    ;(meta.value?.formFields || []).forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, detail[field.key])
          : String(detail[field.key] || '')
    })
  }

  const optionValue = (field: CustomerField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const optionLabel = (
    options: { value: string | number; label: string }[],
    value: string | number | undefined
  ) => {
    const text = String(value ?? '')
    return options.find((item) => String(item.value) === text)?.label || text || '-'
  }

  const formatCell = (row: CustomerItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    if (key === 'dealer_month_amount' || key === 'dealer_unpaid_amount') {
      return new Intl.NumberFormat('zh-CN', { style: 'currency', currency: 'CNY' }).format(
        Number(value)
      )
    }
    return String(value)
  }

  const searchFieldLabel = (field: CustomerField) =>
    isPublicPool.value && field.key === 'owner_user_id' ? '原所属人员' : field.label

  const searchFieldPlaceholder = (field: CustomerField) => {
    if (isDmsDealerPage.value && field.key === 'keyword') {
      return '名称、编号、联系人、电话'
    }
    if (isPublicPool.value && field.key === 'keyword') {
      return '编号.名称.邮箱.电话'
    }
    return `${field.type === 'select' ? '选择' : '输入'}${searchFieldLabel(field)}`
  }

  const loadMeta = async () => {
    metaLoading.value = true
    try {
      meta.value = await fetchCustomerMeta()
      resetFilters()
      resetForm()
    } finally {
      metaLoading.value = false
    }
  }

  let listRequest = 0
  const loadRows = async () => {
    if (!meta.value) {
      return
    }
    if (routeAuthMark.value === DUPLICATE_CHECK_AUTH_MARK) {
      resetRows()
      return
    }
    const request = ++listRequest
    loading.value = true
    try {
      const result = await fetchCustomerList({
        ...page,
        ...filters,
        dealer_view: isDmsDealerPage.value ? '1' : undefined,
        public_pool: isPublicPool.value ? '1' : '0'
      })
      if (request !== listRequest) return
      rows.value = result.records
      selectedRows.value = []
      total.value = result.total
    } finally {
      if (request === listRequest) loading.value = false
    }
  }

  const applyRouteEntry = () => {
    listMode.value = routeAuthMark.value === PUBLIC_POOL_AUTH_MARK ? 'public' : 'normal'
    selectedRows.value = []
    if (routeAuthMark.value !== DUPLICATE_CHECK_AUTH_MARK) {
      duplicateVisible.value = false
    }
  }

  const handover = computed(() =>
    isDmsDealerPage.value && /^[1-9]\d*$/.test(String(route.query.handover))
      ? String(route.query.handover)
      : ''
  )
  const inHandover = computed(
    () => !!handover.value && String(filters.owner_user_id) === handover.value
  )
  function applyHandover() {
    resetFilters()
    resetAdvancedFiltersState()
    selectedRows.value = []
    filters.owner_user_id = advancedFilters.owner_user_id = handover.value
    page.page = 1
  }
  watch(handover, (id, previous) => {
    if (meta.value && isDmsDealerPage.value && (id || previous)) {
      applyHandover()
      void loadRows()
    }
  })
  const loadPage = async () => {
    applyRouteEntry()
    if (route.meta.dmsSection === 'customer-types') {
      await loadTypes()
      return
    }
    await loadMeta()
    if (handover.value) applyHandover()
    if (routeAuthMark.value === DUPLICATE_CHECK_AUTH_MARK) {
      resetRows()
      await nextTick()
      openDuplicateDialog()
      return
    }
    await loadRows()
  }

  const reload = () => {
    page.page = 1
    loadRows()
  }

  const applyQuickFollow = (value: string) => {
    filters.newgenzongtime = filters.newgenzongtime === value ? '' : value
    reload()
  }

  /** 切换经营状态时从第一页查询，保留当前输入的客户条件。 */
  const applyDealerFocus = (value: string) => {
    filters.dealer_focus = value
    reload()
  }

  const applyAdvancedSearch = () => {
    Object.assign(filters, advancedFilters)
    filters.created_start = advancedCreatedRange.value[0] || ''
    filters.created_end = advancedCreatedRange.value[1] || ''
    advancedVisible.value = false
    reload()
  }

  const resetAdvancedSearch = () => {
    resetAdvancedFiltersState()
    Object.keys(advancedFilters).forEach((key) => {
      delete filters[key]
    })
    delete filters.created_start
    delete filters.created_end
  }

  const handleSortChange = ({ prop, order }: { prop: string; order: string | null }) => {
    page.sort_by = order ? prop : ''
    page.sort_order = order === 'ascending' ? 'asc' : 'desc'
    reload()
  }

  const handlePageSizeChange = () => {
    localStorage.setItem(pageSizeStorageKey, String(page.limit))
    page.page = 1
    loadRows()
  }

  const switchMode = async () => {
    page.page = 1
    selectedRows.value = []
    const targetPath =
      listMode.value === 'public' ? CUSTOMER_ROUTE_PATHS.public : CUSTOMER_ROUTE_PATHS.normal
    if (route.path !== targetPath) {
      await router.push(targetPath)
      return
    }
    loadRows()
  }

  const resetRows = () => {
    rows.value = []
    selectedRows.value = []
    total.value = 0
  }

  const reset = () => {
    resetFilters()
    resetAdvancedFiltersState()
    reload()
  }

  const openForm = async (row?: CustomerItem) => {
    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      const result = await fetchCustomerDetail(row.id)
      fillForm(result.detail)
    } catch (error) {
      dialogVisible.value = false
      throw error
    } finally {
      detailLoading.value = false
    }
  }

  const openOverview = async (row: CustomerItem) => {
    overviewVisible.value = true
    overviewLoading.value = true
    overview.value = null
    activeCustomerName.value = row.name_zh || '客户'
    try {
      overview.value = await fetchCustomerOverview(row.id)
    } finally {
      overviewLoading.value = false
    }
  }

  const saveRow = async () => {
    if (!String(form.name_zh || '').trim()) {
      ElMessage.warning('客户名称不能为空')
      return
    }
    if (isDmsDealerPage.value && form.email && !validateEmail(String(form.email).trim())) {
      ElMessage.warning('请输入有效的报价接收邮箱')
      return
    }

    saving.value = true
    try {
      await fetchSaveCustomer({ ...form })
      ElMessage.success('客户已保存')
      dialogVisible.value = false
      loadRows()
    } finally {
      saving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个客户？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteCustomer(String(id))
    ElMessage.success('客户已删除')
    loadRows()
  }

  const editSelectedRow = () => {
    const row = selectedRows.value[0]
    if (row) {
      openForm(row)
    }
  }

  const deleteSelectedRows = async () => {
    const ids = selectedIds()
    if (!ids) {
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认删除选中的 ${selectedRows.value.length} 个客户？`,
        '删除确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    await fetchDeleteCustomer(ids)
    ElMessage.success('客户已删除')
    loadRows()
  }

  const handleSelectionChange = (selection: CustomerItem[]) => {
    selectedRows.value = selection
  }

  const selectedIds = () =>
    selectedRows.value
      .map((row) => row.id)
      .filter(Boolean)
      .join(',')

  const openExternalValue = (value: string | number | undefined, label: string) => {
    const target = String(value || '').trim()
    if (!target) {
      ElMessage.warning(`${label}为空`)
      return
    }
    window.open(target, '_blank', 'noopener')
  }

  const createQuotation = (row: CustomerItem) => {
    router.push({
      path: CUSTOMER_ROUTE_PATHS.quotations,
      query: { create: '1', customerId: String(row.id), customerName: row.name_zh }
    })
  }

  const createSalesOrder = (row: CustomerItem) => {
    router.push({
      path: CUSTOMER_ROUTE_PATHS.salesOrders,
      query: { create: '1', customerId: String(row.id), customerName: row.name_zh }
    })
  }

  /** 从列表或详情直接打开该经销商的代客下单表单。 */
  const startDealerOrder = (id: number, name: string, number: string) => {
    orderingCustomer.value = { id, name, number }
    dealerAssistVisible.value = true
  }

  const openQuotation = (id: number) => {
    router.push({ path: CUSTOMER_ROUTE_PATHS.quotations, query: { editId: String(id) } })
  }

  const openSalesOrder = (id: number) => {
    router.push({ path: CUSTOMER_ROUTE_PATHS.salesOrders, query: { editId: String(id) } })
  }

  const openDownloadUrl = (url: string) => {
    if (!url) {
      ElMessage.warning('导出文件地址为空')
      return
    }
    const link = document.createElement('a')
    link.href = url
    link.target = '_blank'
    link.rel = 'noopener'
    document.body.appendChild(link)
    link.click()
    link.remove()
  }

  const openImport = (mode: 'upsert' | 'update_only') => {
    importFile.value = null
    importMode.value = mode
    importMessage.value = ''
    importVisible.value = true
  }

  const pickImportFile = (uploadFile: UploadFile) => {
    importFile.value = uploadFile.raw || null
  }

  const downloadImportTemplate = async () => {
    const result = await fetchCustomerImportTemplate(importMode.value)
    saveBlobFile(result.blob, result.filename)
  }

  const importRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }
    importing.value = true
    try {
      const result = await fetchImportCustomers(importFile.value, importMode.value)
      importMessage.value = `导入完成：新增 ${result.inserted || 0} 条，更新 ${result.updated || 0} 条`
      ElMessage.success(importMessage.value)
      importVisible.value = false
      loadRows()
    } finally {
      importing.value = false
    }
  }

  const exportCurrentRows = async () => {
    exporting.value = true
    try {
      const result = await fetchExportCurrentCustomers({
        ...page,
        ...filters,
        public_pool: isPublicPool.value ? '1' : '0'
      })
      openDownloadUrl(result.download_url)
      ElMessage.success('客户当前页导出已生成')
    } finally {
      exporting.value = false
    }
  }

  const exportSelectedRows = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择客户')
      return
    }

    exportingSelected.value = true
    try {
      const result = await fetchExportSelectedCustomers(ids)
      openDownloadUrl(result.download_url)
      ElMessage.success('选中客户导出已生成')
    } finally {
      exportingSelected.value = false
    }
  }

  const exportAllRows = async () => {
    exportingAll.value = true
    try {
      if (isDmsDealerPage.value) {
        const { blob, filename } = await downloadDealerCustomers(filters)
        saveAs(blob, filename)
        return
      }
      const result = await fetchExportAllCustomers({
        ...filters,
        public_pool: isPublicPool.value ? '1' : '0'
      })
      openDownloadUrl(result.download_url)
      ElMessage.success('客户全部导出已生成')
    } finally {
      exportingAll.value = false
    }
  }

  const claimRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认领取这个公海客户？', '领取确认', { type: 'warning' })
    } catch {
      return
    }
    const result = await fetchClaimCustomers(String(id))
    ElMessage.success(`已领取 ${result.claimed_count} 个客户`)
    loadRows()
  }

  const claimSelectedRows = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择客户')
      return
    }
    try {
      await ElMessageBox.confirm(
        `确认领取 ${selectedRows.value.length} 个公海客户？`,
        '批量领取确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    actionSaving.value = true
    try {
      const result = await fetchClaimCustomers(ids)
      ElMessage.success(`已领取 ${result.claimed_count} 个客户`)
      loadRows()
    } finally {
      actionSaving.value = false
    }
  }

  const openFollow = async (row: CustomerItem) => {
    followForm.customer_id = row.id
    followForm.follow_method_code = optionDefault(meta.value?.followMethodOptions || [])
    followForm.follow_at = new Date().toISOString().slice(0, 10)
    followForm.content = ''
    activeCustomerName.value = row.name_zh || '客户'
    followVisible.value = true
    const result = await fetchCustomerFollowLogs(row.id)
    followLogs.value = result.items
  }

  const saveFollow = async () => {
    if (!followForm.follow_method_code || !followForm.content.trim()) {
      ElMessage.warning('请填写跟踪方式和跟踪详情')
      return
    }
    actionSaving.value = true
    try {
      await fetchSaveCustomerFollow({ ...followForm })
      ElMessage.success('跟进已记录')
      const result = await fetchCustomerFollowLogs(followForm.customer_id)
      followLogs.value = result.items
      followForm.content = ''
      loadRows()
    } finally {
      actionSaving.value = false
    }
  }

  const resetContactForm = (customerId: number) => {
    contactForm.id = 0
    contactForm.customer_id = customerId
    contactForm.name = ''
    contactForm.position = ''
    contactForm.email = ''
    contactForm.phone = ''
    contactForm.remark = ''
  }

  const loadContacts = async (customerId: number) => {
    contactsLoading.value = true
    try {
      const result = await fetchCustomerContacts(customerId)
      contactCustomer.value = result.customer
      contactRows.value = result.items
    } finally {
      contactsLoading.value = false
    }
  }

  const openContacts = async (row: CustomerItem) => {
    const customerId = Number(row.id || 0)
    activeCustomerName.value = row.name_zh || '客户'
    resetContactForm(customerId)
    contactsVisible.value = true
    await loadContacts(customerId)
  }

  const openContactForm = async (row?: CustomerContactItem) => {
    const customerId = Number(contactForm.customer_id || contactCustomer.value?.id || 0)
    resetContactForm(customerId)
    if (row?.id) {
      const result = await fetchCustomerContactDetail(customerId, row.id)
      contactForm.id = result.detail.id
      contactForm.name = result.detail.name || ''
      contactForm.position = result.detail.position || ''
      contactForm.email = result.detail.email || ''
      contactForm.phone = result.detail.phone || ''
      contactForm.remark = result.detail.remark || ''
    }
    contactDialogVisible.value = true
  }

  const saveContact = async () => {
    if (!String(contactForm.name || '').trim()) {
      ElMessage.warning('联系人姓名不能为空')
      return
    }

    contactSaving.value = true
    try {
      await fetchSaveCustomerContact({ ...contactForm })
      ElMessage.success('联系人已保存')
      contactDialogVisible.value = false
      await loadContacts(Number(contactForm.customer_id || 0))
    } finally {
      contactSaving.value = false
    }
  }

  const deleteContact = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个联系人？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    const result = await fetchDeleteCustomerContacts(
      Number(contactForm.customer_id || 0),
      String(id)
    )
    ElMessage.success(`已删除 ${result.deleted_count} 个联系人`)
    await loadContacts(Number(contactForm.customer_id || 0))
  }

  const resetTypeForm = (row?: CustomerTypeItem) => {
    typeForm.id = row?.id ?? 0
    typeForm.parent_id = Number(row?.parent_id || 0)
    typeForm.name = row?.name || ''
    typeForm.sort = Number(row?.sort || 0)
  }

  const loadTypeMeta = async () => {
    if (typeMeta.value) {
      return
    }
    typeMeta.value = await fetchCustomerTypeMeta()
  }

  const loadTypes = async () => {
    typeLoading.value = true
    try {
      const result = await fetchCustomerTypes({
        page: 1,
        limit: 200,
        name: typeFilters.name
      })
      typeRows.value = result.records
    } finally {
      typeLoading.value = false
    }
  }

  const resetTypeFilters = () => {
    typeFilters.name = ''
    loadTypes()
  }

  const openFieldConfig = async () => {
    fieldConfigVisible.value = true
    fieldConfigLoading.value = true
    try {
      fieldConfigPayload.value = await fetchCustomerFieldConfigs()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const refreshCustomerMeta = async () => {
    meta.value = await fetchCustomerMeta()
  }

  const saveFieldConfig = async (
    row: CustomerFieldConfig,
    field: 'width' | 'enabled' | 'list_visible' | 'search_visible'
  ) => {
    fieldConfigLoading.value = true
    try {
      fieldConfigPayload.value = await fetchSaveCustomerFieldConfig(
        row.id,
        field,
        Number(row[field])
      )
      await refreshCustomerMeta()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const moveFieldConfig = async (row: CustomerFieldConfig, direction: 'up' | 'down') => {
    fieldConfigLoading.value = true
    try {
      fieldConfigPayload.value = await fetchMoveCustomerFieldConfig(row.id, direction)
      await refreshCustomerMeta()
    } finally {
      fieldConfigLoading.value = false
    }
  }

  const openTypeForm = async (row?: CustomerTypeItem) => {
    await loadTypeMeta()
    resetTypeForm(row)
    typeDialogVisible.value = true
  }

  const saveType = async () => {
    if (!String(typeForm.name || '').trim()) {
      ElMessage.warning('客户类型名称不能为空')
      return
    }

    typeSaving.value = true
    try {
      await fetchSaveCustomerType({
        ...typeForm,
        name: String(typeForm.name || '').trim(),
        parent_id: Number(typeForm.parent_id || 0),
        sort: Number(typeForm.sort || 0)
      })
      ElMessage.success('客户类型已保存')
      typeDialogVisible.value = false
      typeMeta.value = null
      await loadTypes()
    } finally {
      typeSaving.value = false
    }
  }

  const deleteType = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个客户类型？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteCustomerTypes(String(id))
    ElMessage.success('客户类型已删除')
    typeMeta.value = null
    await loadTypes()
  }

  const openReminder = (row: CustomerItem) => {
    reminderForm.customer_id = row.id
    reminderForm.remind_at = ''
    reminderForm.content = ''
    activeCustomerName.value = row.name_zh || '客户'
    reminderVisible.value = true
  }

  const saveReminder = async () => {
    if (!reminderForm.remind_at || !reminderForm.content.trim()) {
      ElMessage.warning('请填写提醒日期和提醒内容')
      return
    }
    actionSaving.value = true
    try {
      await fetchSaveCustomerReminder({ ...reminderForm })
      ElMessage.success('提醒已保存')
      reminderVisible.value = false
    } finally {
      actionSaving.value = false
    }
  }

  const openBatchAction = (command: string | number | object) => {
    batchAction.value = String(command) as typeof batchAction.value
    resetBatchForm()
    batchActionVisible.value = true
  }

  const resetBatchForm = () => {
    followOrders.value = false
    batchForm.value = ''
    batchForm.field = 'name_zh'
    batchForm.mode = 'replace'
    batchForm.content = batchAction.value === 'follow' ? '请填写跟踪详情' : ''
    batchForm.follow_method_code = optionDefault(meta.value?.followMethodOptions || [])
    batchForm.follow_at = new Date().toISOString().slice(0, 10)
  }

  const saveBatchAction = async () => {
    if (
      batchAction.value === 'owner' &&
      inHandover.value &&
      String(batchForm.value) === handover.value
    ) {
      ElMessage.warning('请选择其他负责人')
      return
    }
    if (!['content', 'follow'].includes(batchAction.value) && !batchForm.value) {
      ElMessage.warning('请选择要批量修改的值')
      return
    }
    if (batchAction.value === 'content' && !batchForm.content.trim()) {
      ElMessage.warning('请填写修改内容')
      return
    }
    if (batchAction.value === 'owner' && !batchForm.content.trim()) {
      ElMessage.warning('请填写分配原因')
      return
    }
    if (
      batchAction.value === 'follow' &&
      (!batchForm.follow_method_code || !batchForm.follow_at || !batchForm.content.trim())
    ) {
      ElMessage.warning('请完整填写跟踪方式、日期和详情')
      return
    }
    actionSaving.value = true
    try {
      const ids = selectedIds()
      const result = await saveBatchActionRequest(ids)
      ElMessage.success(`已更新 ${result.updated_count} 个客户`)
      batchActionVisible.value = false
      loadRows()
    } finally {
      actionSaving.value = false
    }
  }

  const saveBatchActionRequest = async (ids: string) => {
    if (batchAction.value === 'follow') {
      return fetchBatchAddCustomerFollow(ids, {
        follow_method_code: batchForm.follow_method_code,
        follow_at: batchForm.follow_at,
        content: batchForm.content
      })
    }
    if (batchAction.value === 'progress') {
      return fetchBatchUpdateCustomerProgress(ids, batchForm.value)
    }
    if (batchAction.value === 'type') {
      return fetchBatchUpdateCustomerType(ids, batchForm.value)
    }
    if (batchAction.value === 'source') {
      return fetchBatchUpdateCustomerSource(ids, batchForm.value)
    }
    if (batchAction.value === 'owner') {
      return fetchBatchUpdateCustomerOwner(
        ids,
        batchForm.value,
        batchForm.content.trim(),
        inHandover.value ? Number(handover.value) : 0,
        inHandover.value && followOrders.value
      )
    }
    return fetchBatchUpdateCustomerContent(ids, batchForm.field, batchForm.mode, batchForm.content)
  }

  const openSingleProgress = (row: CustomerItem) => {
    selectedRows.value = [row]
    openBatchAction('progress')
    batchForm.value = String(row.follow_status_code || '')
  }

  const openSingleRemark = (row: CustomerItem) => {
    selectedRows.value = [row]
    openBatchAction('content')
    batchForm.field = 'remark'
    batchForm.mode = 'replace'
    batchForm.content = row.remark === '无' ? '' : String(row.remark || '')
  }

  const moveSelectedToPublicPool = async () => {
    try {
      await ElMessageBox.confirm(
        `确认将 ${selectedRows.value.length} 个客户移入公海？`,
        '移入公海确认',
        { type: 'warning' }
      )
    } catch {
      return
    }
    const result = await fetchMoveCustomersToPublicPool(selectedIds())
    ElMessage.success(`已移入 ${result.updated_count} 个客户`)
    loadRows()
  }

  const optionDefault = (options: { value: string | number; label: string }[]) => {
    return String(options[0]?.value ?? '')
  }

  const resetDuplicateCheck = () => {
    Object.assign(duplicateForm, {
      name: '',
      contact: '',
      email: '',
      phone: '',
      whatsapp: ''
    })
    duplicateFuzzy.value = false
    duplicateMessage.value = ''
    duplicateRows.value = []
  }

  const openDuplicateDialog = () => {
    resetDuplicateCheck()
    duplicateVisible.value = true
  }

  const openDuplicateEntry = async () => {
    if (route.path !== CUSTOMER_ROUTE_PATHS.duplicate) {
      await router.push(CUSTOMER_ROUTE_PATHS.duplicate)
      return
    }
    openDuplicateDialog()
  }

  const runDuplicateCheck = async () => {
    const payload = {
      ...duplicateForm,
      fuzzy: duplicateFuzzy.value ? '1' : '0'
    }
    const hasValue = Object.entries(duplicateForm).some(([, value]) => String(value).trim() !== '')
    if (!hasValue) {
      ElMessage.warning('请至少填入一项信息!')
      return
    }

    duplicateLoading.value = true
    try {
      const result = await fetchCustomerDuplicateCheck(payload)
      duplicateRows.value = result.items
      duplicateMessage.value = result.message
    } finally {
      duplicateLoading.value = false
    }
  }

  watch(
    () => route.meta.authMark,
    async () => {
      applyRouteEntry()
      page.page = 1
      if (!meta.value) {
        await loadPage()
        return
      }
      if (routeAuthMark.value === CUSTOMER_TYPE_AUTH_MARK) {
        await loadTypes()
        return
      }
      if (routeAuthMark.value === DUPLICATE_CHECK_AUTH_MARK) {
        resetRows()
        await nextTick()
        openDuplicateDialog()
        return
      }
      await loadRows()
    }
  )

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .waimao-customer-page {
    min-width: 0;
  }

  .page-panel {
    padding: 18px;
    background: var(--default-box-color);
    border: 1px solid var(--default-border);
    border-radius: 8px;
  }

  .page-head {
    display: flex;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
  }

  .head-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: flex-end;
  }

  .page-head h1 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: var(--art-gray-900);
    letter-spacing: 0;
  }

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-700);
    letter-spacing: 0;
  }

  .filters {
    margin-bottom: 8px;
  }

  .dealer-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 20px;
    margin-bottom: 16px;

    :deep(.el-form-item) {
      flex: 0 0 auto;
      margin: 0;
    }

    :deep(.el-input),
    :deep(.el-select) {
      width: 150px;
    }

    :deep(.el-form-item:first-child .el-input) {
      width: 230px;
    }
  }

  .dealer-quick-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;

    .el-button {
      margin-left: 0;
    }
  }

  .dealer-cell-detail {
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }

  .advanced-tip,
  .field-config-note,
  .customer-progress {
    margin-bottom: 16px;
  }

  .advanced-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .default-page-size {
    display: flex;
    gap: 12px;
    align-items: center;
    margin-bottom: 12px;
    font-size: 14px;
  }

  .clickable-cell,
  .cell-link {
    cursor: pointer;
  }

  .cell-link {
    color: var(--el-color-primary);
  }

  .overview-tabs {
    margin-top: 16px;
  }

  .batch-toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    min-height: 38px;
    margin-bottom: 8px;
    font-size: 13px;
    color: var(--art-gray-600);
  }

  .batch-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .customer-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .customer-form :deep(.el-form-item:nth-last-child(-n + 2)) {
    grid-column: 1 / -1;
  }

  .duplicate-form {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0 12px;
  }

  .duplicate-alert {
    margin-bottom: 12px;
  }

  .action-form {
    margin-bottom: 12px;
  }

  .drawer-actions {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 16px;
  }

  .contact-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 16px;
    align-items: center;
    padding: 10px 12px;
    margin-bottom: 12px;
    font-size: 13px;
    color: var(--art-gray-600);
    background: var(--art-gray-100);
    border-radius: 6px;
  }

  .contact-summary strong {
    font-size: 15px;
    color: var(--art-text-gray-900);
  }

  .follow-timeline {
    padding-right: 8px;
  }

  .follow-card__meta {
    font-size: 12px;
    line-height: 20px;
    color: var(--art-gray-600);
  }

  .follow-card__content {
    margin-top: 4px;
    line-height: 1.7;
    color: var(--art-text-gray-800);
    word-break: break-word;
  }

  @media (width <= 768px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .head-actions {
      justify-content: flex-start;
    }

    .batch-toolbar {
      flex-direction: column;
      align-items: flex-start;
    }

    .customer-form {
      grid-template-columns: 1fr;
    }

    .customer-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .duplicate-form {
      grid-template-columns: 1fr;
    }

    .advanced-form {
      grid-template-columns: 1fr;
    }
  }
</style>
