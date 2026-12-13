<template>
  <section class="waimao-product-page">
    <div
      v-if="route.meta.dmsSection !== 'product-categories'"
      v-loading="metaLoading"
      class="page-panel"
    >
      <div class="page-head">
        <div>
          <h1>{{ pageTitle }}</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <WaimaoTableToolbar :summary="selectedSummary">
          <ElButton
            v-if="listView === 'sku' && hasAuth('update')"
            :disabled="!selectedRows.some((row) => row.status === 1)"
            :loading="saleStatusSaving"
            @click="changeSaleStatus(0)"
            >批量停售</ElButton
          >
          <ElButton
            v-if="listView === 'sku' && hasAuth('update')"
            :disabled="!selectedRows.some((row) => row.status === 0)"
            :loading="saleStatusSaving"
            @click="changeSaleStatus(1)"
            >批量恢复销售</ElButton
          >
          <ElButton
            v-if="canViewTemplates"
            :icon="Setting"
            @click="router.push({ name: 'DmsProductSpecTemplates' })"
            >规格模板</ElButton
          >
          <ElButton
            v-if="router.hasRoute('DmsProductAttributes')"
            :icon="Setting"
            @click="router.push({ name: 'DmsProductAttributes' })"
            >自定义属性</ElButton
          >
          <ElButton
            v-if="router.hasRoute('DmsProductCategories')"
            :icon="Setting"
            @click="router.push({ name: 'DmsProductCategories' })"
            >分类管理</ElButton
          >
          <ElButton
            v-if="listView === 'sku' && hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length === 0"
            @click="openBulkCategory"
            >批量改分类</ElButton
          >
          <ElButton
            v-if="listView === 'sku' && hasAuth('update')"
            :icon="Edit"
            :disabled="selectedRows.length === 0"
            @click="openBulkContent"
            >批量改内容</ElButton
          >
          <ElDropdown v-if="hasAuth('import')" trigger="click" @command="handleFileAction">
            <ElButton :icon="Upload" :disabled="!meta">导入</ElButton>
            <template #dropdown>
              <ElDropdownMenu>
                <ElDropdownItem command="import">导入商品</ElDropdownItem>
                <ElDropdownItem command="importWithImages">带图导入</ElDropdownItem>
              </ElDropdownMenu>
            </template>
          </ElDropdown>
          <ElDropdown v-if="hasAuth('export')" trigger="click" @command="handleFileAction">
            <ElButton :icon="Download" :disabled="!meta">导出</ElButton>
            <template #dropdown>
              <ElDropdownMenu>
                <ElDropdownItem
                  v-for="action in productExports"
                  :key="action.key"
                  :command="action.key"
                  :disabled="action.disabled || action.loading"
                >
                  {{ action.label }}
                </ElDropdownItem>
              </ElDropdownMenu>
            </template>
          </ElDropdown>
          <ElButton
            v-if="hasAuth('export')"
            :disabled="!selectedRows.length"
            @click="openQuickQuote"
          >
            极速报价
          </ElButton>
          <ElButton
            v-if="hasAuth('create')"
            type="primary"
            :icon="Plus"
            :disabled="!meta"
            @click="openForm()"
            >新增商品</ElButton
          >
        </WaimaoTableToolbar>
      </div>

      <ElAlert
        v-if="meta && hasAuth('create') && missingSetup.length"
        type="warning"
        :closable="false"
        show-icon
      >
        <template #title>
          新增商品前，请先添加{{ missingSetup.map((item) => item.label).join('和') }}。
          <template v-for="item in missingSetup" :key="item.name">
            <ElButton
              v-if="router.hasRoute(item.name)"
              link
              type="primary"
              @click="router.push({ name: item.name })"
            >
              管理{{ item.label }}
            </ElButton>
          </template>
          <ElButton link :loading="metaLoading" @click="loadMeta(false)">刷新选项</ElButton>
        </template>
      </ElAlert>
      <div v-if="meta" class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <ElCard shadow="never">
          <div>商品 SPU</div>
          <strong>{{ meta.productSummary.spu_count }}</strong>
        </ElCard>
        <ElCard shadow="never" class="cursor-pointer" @click="setListView('sku')">
          <div>商品 SKU</div>
          <strong>{{ meta.productSummary.sku_count }}</strong>
        </ElCard>
        <ElCard shadow="never">
          <div>在售 SKU</div>
          <strong>{{ meta.productSummary.on_sale_count }}</strong>
        </ElCard>
        <ElCard shadow="never" class="cursor-pointer" @click="setListView('sku')">
          <div>阶梯价 SKU</div>
          <strong>{{ meta.productSummary.tier_price_count }}</strong>
        </ElCard>
      </div>
      <div class="mt-3 flex gap-2">
        <ElButton :type="listView === 'spu' ? 'primary' : 'default'" @click="setListView('spu')">
          商品列表
        </ElButton>
        <ElButton :type="listView === 'sku' ? 'primary' : 'default'" @click="setListView('sku')">
          SKU 明细
        </ElButton>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem v-for="field in meta?.searchFields || []" :key="field.key" :label="field.label">
          <ElSelect
            v-if="field.type === 'select'"
            v-model="filters[field.key]"
            clearable
            filterable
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
        @selection-change="selectRows"
      >
        <ElTableColumn v-if="listView === 'sku'" type="selection" width="48" />
        <ElTableColumn
          v-for="column in meta?.columns || []"
          :key="column.key"
          :prop="column.key"
          :label="column.label"
          :min-width="column.width"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <div v-if="column.key === 'name_zh'" class="product-list-identity">
              <ElImage
                v-if="productImageUrl(row)"
                class="product-thumb"
                fit="cover"
                :preview-src-list="[productImageUrl(row)]"
                :src="productImageUrl(row)"
                preview-teleported
              >
                <template #error>
                  <span class="empty-image">-</span>
                </template>
              </ElImage>
              <div>
                <strong>{{ row.name_zh }}</strong>
                <small>{{ row.product_no }}</small>
              </div>
            </div>
            <div v-else-if="column.key === 'spec_zh'" class="product-list-sku">
              <template v-if="listView === 'spu'">
                {{ row.variant_count }} 种规格
                <small>{{ row.variant_specs || '默认规格' }}</small>
              </template>
              <template v-else>
                {{ row.spec_zh || '默认规格' }}
                <small>{{ [row.sku_no, row.unit_name].filter(Boolean).join(' · ') }}</small>
              </template>
            </div>
            <span v-else-if="column.key === 'dealer_standard_price'">{{
              standardPriceText(row)
            }}</span>
            <ElTag v-else-if="column.key === 'status'" :type="statusTagType(row)" effect="light">
              {{ statusText(row) }}
            </ElTag>
            <span v-else>{{ formatCell(row, column.key) }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn label="操作" width="210" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="previewProduct = row">详情</ElButton>
            <ElButton v-if="hasAuth('update')" link type="primary" @click="openForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="listView === 'sku' && hasAuth('create')"
              link
              type="primary"
              :loading="copyingId === row.id"
              @click="copyRow(row)"
              >复制</ElButton
            >
            <ElButton
              v-if="listView === 'sku' && hasAuth('delete')"
              link
              type="danger"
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

    <ElDialog
      :model-value="previewProduct !== null"
      title="商品详情"
      width="min(650px, calc(100vw - 32px))"
      @close="previewProduct = null"
    >
      <ElDescriptions v-if="previewProduct" :title="previewProduct.name_zh" :column="2" border>
        <ElDescriptionsItem label="商品编号">{{ previewProduct.product_no }}</ElDescriptionsItem>
        <ElDescriptionsItem label="分类">{{
          previewProduct.category_name || '—'
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="规格">{{
          previewProduct.spec_zh || '默认规格'
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="SKU">{{ previewProduct.sku_no || '—' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="标准售价"
          >¥{{ Number(previewProduct.dealer_standard_price).toFixed(2) }}</ElDescriptionsItem
        >
        <ElDescriptionsItem label="建议零售价"
          >¥{{ Number(previewProduct.suggested_retail_price).toFixed(2) }}</ElDescriptionsItem
        >
        <ElDescriptionsItem label="库存（厂家）">{{
          previewProduct.factory_stock
        }}</ElDescriptionsItem>
        <ElDescriptionsItem label="状态">{{
          previewProduct.status === 1 ? '在售' : '停售'
        }}</ElDescriptionsItem>
      </ElDescriptions>
      <template v-if="previewProduct" #footer>
        <ElButton @click="openProductSuppliers(previewProduct)">供应商</ElButton>
        <ElButton v-if="hasAuth('update')" type="primary" @click="editPreview">编辑商品</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="dialogVisible"
      :title="`${form.id ? '编辑' : '新增'}商品`"
      class="dms-product-dialog"
      width="min(1240px, calc(100vw - 32px))"
      top="clamp(8px, 2.5dvh, 24px)"
      :close-on-click-modal="false"
      :close-on-press-escape="!saving"
      :show-close="!saving"
      destroy-on-close
    >
      <div v-loading="detailLoading" class="product-editor">
        <ElForm
          v-if="meta && !detailLoading"
          :model="form"
          label-position="top"
          class="product-editor-grid"
          @submit.prevent
        >
          <div
            v-for="(sections, index) in productFormColumns"
            :key="index"
            class="product-editor-column"
          >
            <section v-for="section in sections" :key="section.key" class="product-editor-section">
              <h2 v-if="section.key !== 'tiers'">{{ section.title }}</h2>
              <DealerPriceSchemes
                v-if="section.key === 'tiers'"
                v-model="priceSchemes"
                v-model:enabled="tiersEnabled"
                :units="orderUnits"
                :options="meta.dealerPricing"
              />
              <div v-else-if="section.key === 'scope'" class="product-form product-form-scope">
                <ElFormItem label="启用可售范围" class="form-item-wide">
                  <ElSwitch v-model="sellScope.enabled" aria-label="启用可售范围" />
                </ElFormItem>
                <template v-if="sellScope.enabled">
                  <ElFormItem label="可售客户" class="form-item-wide">
                    <ElSelect
                      v-model="sellScope.customer_scope"
                      aria-label="可售客户"
                      @change="sellScope.target_ids = []"
                    >
                      <ElOption label="全部获授权客户" value="ALL" />
                      <ElOption label="指定经销商等级" value="LEVEL" />
                      <ElOption label="指定经销商" value="CUSTOMER" />
                    </ElSelect>
                  </ElFormItem>
                  <ElFormItem v-if="sellScope.customer_scope === 'LEVEL'" label="可售等级">
                    <ElSelect
                      v-model="sellScope.target_ids"
                      multiple
                      filterable
                      aria-label="可售等级"
                    >
                      <ElOption
                        v-for="level in meta?.dealerPricing.levels"
                        :key="level.id"
                        :label="level.name"
                        :value="level.id"
                      />
                    </ElSelect>
                  </ElFormItem>
                  <ElFormItem v-if="sellScope.customer_scope === 'CUSTOMER'" label="可售经销商">
                    <ElSelect
                      v-model="sellScope.target_ids"
                      multiple
                      filterable
                      remote
                      aria-label="可售经销商"
                      :remote-method="searchSellCustomers"
                      @visible-change="(visible) => visible && searchSellCustomers('')"
                    >
                      <ElOption
                        v-for="customer in sellCustomerOptions"
                        :key="customer.id"
                        :label="customer.name"
                        :value="customer.id"
                      />
                    </ElSelect>
                  </ElFormItem>
                  <details
                    class="scope-limits form-item-wide"
                    :open="
                      sellScope.regions.length || sellScope.store_ids.length ? true : undefined
                    "
                  >
                    <summary>区域及供货渠道限制</summary>
                    <ElFormItem label="授权销售区域">
                      <ElSelect
                        v-model="sellScope.regions"
                        multiple
                        filterable
                        allow-create
                        default-first-option
                        aria-label="授权销售区域"
                        placeholder="不限，输入区域代码后回车"
                      >
                        <ElOption
                          v-for="region in sellScope.regions"
                          :key="region"
                          :label="region"
                          :value="region"
                        />
                      </ElSelect>
                    </ElFormItem>
                    <ElFormItem label="供货渠道">
                      <ElSelect
                        v-model="sellScope.store_ids"
                        multiple
                        filterable
                        aria-label="供货渠道"
                        placeholder="不限"
                      >
                        <ElOption label="厂家直营" :value="0" />
                        <ElOption
                          v-for="store in meta?.dealerPricing.stores"
                          :key="store.id"
                          :label="store.name"
                          :value="store.id"
                        />
                      </ElSelect>
                    </ElFormItem>
                  </details>
                </template>
                <ElFormItem
                  v-if="
                    sellScope.enabled &&
                    sellScope.customer_scope === 'ALL' &&
                    !sellScope.regions.length &&
                    !sellScope.store_ids.length
                  "
                  label="普通目录展示"
                >
                  <ElSwitch v-model="sellScope.public_catalog" aria-label="普通目录展示" />
                </ElFormItem>
              </div>
              <div v-else class="product-form">
                <ElFormItem v-if="section.key === 'spec'" label="规格类型" class="form-item-wide">
                  <ElRadioGroup v-model="multiSpec" :disabled="savedVariantGroup">
                    <ElRadioButton :value="false">单规格</ElRadioButton>
                    <ElRadioButton :value="true">多规格</ElRadioButton>
                  </ElRadioGroup>
                </ElFormItem>
                <ElFormItem
                  v-for="field in section.fields"
                  :key="field.key"
                  :label="productFormLabels[field.key] || field.label"
                  :data-product-field="field.key"
                  :required="field.required"
                  :class="{
                    'form-item-wide':
                      field.type === 'image' ||
                      field.type === 'richtext' ||
                      field.type === 'textarea' ||
                      field.key === 'name_zh'
                  }"
                >
                  <ElSwitch
                    v-if="field.key === 'dealer_commission_enabled'"
                    v-model="form[field.key]"
                    active-value="1"
                    inactive-value="0"
                  />
                  <ElSelect
                    v-else-if="field.type === 'select'"
                    v-model="form[field.key]"
                    filterable
                    clearable
                  >
                    <ElOption
                      v-for="option in field.options || []"
                      :key="String(option.value)"
                      :label="option.label"
                      :value="String(option.value)"
                    />
                  </ElSelect>
                  <ElInputNumber
                    v-else-if="field.type === 'number'"
                    v-model="form[field.key]"
                    :min="
                      dealerQuantityFields.includes(field.key)
                        ? 1
                        : field.key === 'dealer_standard_price'
                          ? 0.0001
                          : 0
                    "
                    :precision="dealerQuantityFields.includes(field.key) ? 0 : undefined"
                    :placeholder="
                      field.key === 'dealer_max_quantity'
                        ? '不限'
                        : field.key === 'dealer_standard_price'
                          ? '输入每个订货单位的价格'
                          : undefined
                    "
                    controls-position="right"
                  />
                  <div v-else-if="field.type === 'image'" class="image-field">
                    <ElImage
                      v-if="form[field.key]"
                      class="form-image-preview"
                      fit="contain"
                      :src="assetUrl(String(form[field.key]))"
                      alt="商品主图"
                    />
                    <ArtMaterialUpload
                      accept=".jpg,.jpeg,.png,.gif,.webp"
                      :auto-upload="false"
                      :show-file-list="false"
                      :on-change="uploadProductImage"
                    >
                      <ElButton :icon="Upload" :loading="imageUploading">上传图片</ElButton>
                    </ArtMaterialUpload>
                    <ElButton v-if="form[field.key]" link @click="form[field.key] = ''"
                      >移除主图</ElButton
                    >
                  </div>
                  <ElInput
                    v-else-if="field.type === 'textarea'"
                    v-model="form[field.key]"
                    type="textarea"
                    :rows="3"
                  />
                  <ArtWangEditor
                    v-else-if="field.type === 'richtext'"
                    :model-value="String(form[field.key] ?? '')"
                    :upload-image="fetchUploadProductImage"
                    @image-busy="editorImageBusy = $event"
                    height="320px"
                    placeholder="填写商品介绍、使用说明或包装信息"
                    @update:model-value="form[field.key] = $event"
                  />
                  <ElInput v-else v-model="form[field.key]" />
                </ElFormItem>
                <div v-if="section.key === 'spec'" class="form-item-wide">
                  <ElFormItem label="辅助条码（多条码，最多 20 个）">
                    <div class="w-full space-y-2">
                      <div class="flex flex-wrap gap-2">
                        <ElInput
                          v-model="barcodeInput"
                          class="!w-64"
                          maxlength="200"
                          placeholder="输入条码按回车添加，支持逗号分隔"
                          @keyup.enter.prevent="addBarcodes"
                        />
                        <ElButton @click="addBarcodes">添加条码</ElButton>
                      </div>
                      <div v-if="extraBarcodes.length" class="flex flex-wrap gap-1.5">
                        <ElTag
                          v-for="(code, idx) in extraBarcodes"
                          :key="code"
                          closable
                          @close="extraBarcodes.splice(idx, 1)"
                        >
                          {{ code }}
                        </ElTag>
                      </div>
                    </div>
                  </ElFormItem>
                  <ElCheckbox
                    v-if="savedVariantGroup && existingVariants.length > 0 && hasAuth('update')"
                    v-model="syncCommonToVariants"
                    class="mb-2"
                  >
                    保存时将公共资料（名称/分类/品牌/起订量/限购/主图/详情/可售范围）同步至同组全部规格
                  </ElCheckbox>
                </div>
                <ProductVariants
                  v-if="section.key === 'spec' && multiSpec"
                  :ref="setVariantEditor"
                  v-model:current="variantCurrent"
                  :existing="existingVariants"
                  :auxiliary-units="auxiliaryUnits"
                  :saved-group="savedVariantGroup"
                  :can-create="hasAuth('create') && (!form.id || hasAuth('update'))"
                  :can-edit="hasAuth('update')"
                  :can-view-templates="canViewTemplates"
                  @edit="editVariant"
                />
                <div v-if="section.key === 'units'" class="form-item-wide">
                  <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <strong>辅助订货单位</strong>
                    <ElButton
                      size="small"
                      :disabled="!form.unit_code || auxiliaryUnits.length >= 20"
                      @click="auxiliaryUnits.push({ unit_code: '', factor: 2 })"
                      >添加单位</ElButton
                    >
                  </div>
                  <p class="mb-3 text-sm text-[var(--el-text-color-secondary)]">
                    每个 SKU 单独定价，库存统一按基本单位扣减。
                  </p>
                  <div
                    v-for="(row, unitIndex) in auxiliaryUnits"
                    :key="unitIndex"
                    class="auxiliary-unit"
                  >
                    <ElFormItem label="订货单位" required>
                      <ElSelect v-model="row.unit_code" aria-label="辅助订货单位" filterable>
                        <ElOption
                          v-for="option in unitOptions"
                          :key="String(option.value)"
                          :label="option.label"
                          :value="String(option.value)"
                          :disabled="
                            String(option.value) === String(form.unit_code) ||
                            auxiliaryUnits.some(
                              (unit) => unit !== row && unit.unit_code === String(option.value)
                            )
                          "
                        />
                      </ElSelect>
                    </ElFormItem>
                    <ElFormItem :label="'每单位含多少 ' + form.unit_code" required>
                      <ElInputNumber
                        v-model="row.factor"
                        :min="2"
                        :max="999999"
                        :precision="0"
                        controls-position="right"
                      />
                    </ElFormItem>
                    <ElFormItem label="订货价（元）" required>
                      <ElInputNumber
                        v-model="row.price"
                        :min="0.0001"
                        :precision="4"
                        :controls="false"
                      />
                    </ElFormItem>
                    <ElFormItem label="建议零售价（元）">
                      <ElInputNumber
                        v-model="row.suggested_retail_price"
                        :min="0"
                        :precision="4"
                        :controls="false"
                      />
                    </ElFormItem>
                    <ElFormItem label="单位条码（选填）">
                      <ElInput
                        v-model.trim="row.barcode"
                        maxlength="64"
                        placeholder="扫描此条码将自动按该单位加购"
                      />
                    </ElFormItem>
                    <ElButton link type="danger" @click="auxiliaryUnits.splice(unitIndex, 1)"
                      >移除此单位</ElButton
                    >
                  </div>
                </div>
                <template v-if="section.key === 'extra'">
                  <ElFormItem
                    v-for="attribute in activeAttributes"
                    :key="attribute.id"
                    :label="attribute.name"
                    :required="attribute.required"
                  >
                    <ElSelect
                      v-if="attribute.type === 'enum'"
                      v-model="attributeValues[attribute.id]"
                      clearable
                      placeholder="请选择"
                    >
                      <ElOption
                        v-for="option in attribute.options"
                        :key="option"
                        :label="option"
                        :value="option"
                      />
                    </ElSelect>
                    <ElInput
                      v-else
                      v-model="attributeValues[attribute.id]"
                      :type="attribute.type === 'number' ? 'number' : 'text'"
                      :maxlength="255"
                    />
                  </ElFormItem>
                  <div v-if="!activeAttributes.length" class="product-attribute-empty"
                    >当前分类暂无自定义属性</div
                  >
                </template>
              </div>
            </section>
          </div>
        </ElForm>
      </div>
      <template #footer>
        <ElButton :disabled="saving" @click="dialogVisible = false">取消</ElButton>
        <ElButton
          v-if="hasAuth(Number(form.id || 0) > 0 ? 'update' : 'create')"
          type="primary"
          :disabled="detailLoading || imageUploading || editorImageBusy"
          :loading="saving"
          @click="saveRow"
          >保存商品</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="bulkCategoryVisible" title="批量修改产品分类" width="520px">
      <ElForm label-width="96px" :model="bulkCategoryForm">
        <ElFormItem label="已选产品">
          <span>{{ selectedRows.length }} 条</span>
        </ElFormItem>
        <ElFormItem label="产品分类" required>
          <ElSelect
            v-model="bulkCategoryForm.category_id"
            filterable
            clearable
            placeholder="请选择产品分类"
          >
            <ElOption
              v-for="option in categoryOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="bulkCategoryVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="bulkSaving" @click="saveBulkCategory">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog v-model="bulkContentVisible" title="批量修改产品内容" width="680px">
      <ElForm class="bulk-content-form" label-width="112px" :model="bulkContentForm">
        <ElFormItem label="已选产品">
          <span>{{ selectedRows.length }} 条</span>
        </ElFormItem>
        <ElFormItem label="修改内容" required>
          <ElSelect v-model="bulkContentForm.field_key" filterable placeholder="请选择修改内容">
            <ElOption
              v-for="option in bulkContentFieldOptions"
              :key="option.value"
              :label="option.label"
              :value="option.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="修改方式" required>
          <ElRadioGroup v-model="bulkContentForm.mode">
            <ElRadioButton value="prepend">前面添加</ElRadioButton>
            <ElRadioButton value="append">后面添加</ElRadioButton>
            <ElRadioButton value="replace">完全替换</ElRadioButton>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem label="内容" required>
          <ElInput v-model="bulkContentForm.content" clearable placeholder="请输入修改内容" />
        </ElFormItem>
        <ElFormItem label="批量修改单位">
          <ElSelect v-model="bulkContentForm.unit_code" filterable clearable placeholder="不修改">
            <ElOption
              v-for="option in unitOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="批量修改包装单位">
          <ElSelect
            v-model="bulkContentForm.package_unit"
            filterable
            clearable
            placeholder="不修改"
          >
            <ElOption
              v-for="option in packageUnitOptions"
              :key="String(option.value)"
              :label="option.label"
              :value="String(option.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElAlert
          title="数字字段只能使用完全替换；单位和包装单位会与所选内容一并修改。"
          type="info"
          :closable="false"
          show-icon
        />
      </ElForm>
      <template #footer>
        <ElButton @click="bulkContentVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="bulkSaving" @click="saveBulkContent">保存</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="importVisible"
      :title="importWithImages ? '导入产品（带图片）' : '导入产品 CSV'"
      width="600px"
    >
      <ElForm label-width="92px">
        <ElFormItem label="导入模式">
          <ElRadioGroup v-model="importMode">
            <ElRadioButton label="upsert">新增并更新</ElRadioButton>
            <ElRadioButton label="update_only">只更新</ElRadioButton>
          </ElRadioGroup>
        </ElFormItem>
        <ElFormItem v-if="importWithImages" label="产品图片">
          <ArtMaterialUpload
            accept=".jpg,.jpeg,.png,.gif,.webp"
            multiple
            :auto-upload="false"
            :limit="100"
            :on-change="pickImportImageFiles"
            :on-remove="pickImportImageFiles"
          >
            <ElButton :icon="Upload">选择图片</ElButton>
            <template #tip>
              <div class="el-upload__tip">最多 100 张；CSV 图片地址列按原文件名匹配。</div>
            </template>
          </ArtMaterialUpload>
        </ElFormItem>
        <ElFormItem label="CSV 文件">
          <div class="upload-row">
            <ArtMaterialUpload
              accept=".csv"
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
      <WaimaoImportResult :result="importResult" />
      <template #footer>
        <ElButton @click="importVisible = false">取消</ElButton>
        <WaimaoFileActions inline :actions="importTemplateActions" @action="handleFileAction" />
        <ElButton :loading="previewing" :disabled="importing" @click="previewImportRows"
          >校验预览</ElButton
        >
        <ElButton type="primary" :loading="importing" :disabled="previewing" @click="importRows"
          >直接导入</ElButton
        >
      </template>
    </ElDialog>

    <ElDialog v-model="quickQuoteVisible" title="极速报价" width="860px">
      <ElTable
        v-loading="quickQuoteLoading"
        :data="quickQuoteTemplates"
        height="420"
        row-key="template_id"
      >
        <ElTableColumn prop="type_label" label="类型" width="160" />
        <ElTableColumn prop="template_name" label="模板" min-width="220" show-overflow-tooltip />
        <ElTableColumn prop="export_name" label="文件名" min-width="180" show-overflow-tooltip />
        <ElTableColumn prop="created_by_name" label="创建人" width="120" />
        <ElTableColumn label="操作" width="120" fixed="right">
          <template #default="{ row }">
            <ElButton
              link
              type="primary"
              :icon="Download"
              :loading="quickQuoteDownloadingId === row.template_id"
              @click="downloadQuickQuote(row)"
              >下载</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer>
        <ElButton @click="quickQuoteVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="productSupplierVisible"
      :title="`${productSupplierProduct?.product_no || ''} 产品供应商`"
      width="980px"
    >
      <div class="relation-toolbar">
        <span>{{ productSupplierProduct?.name_zh || '' }}</span>
        <div>
          <ElButton :icon="Upload" @click="openProductSupplierImport">批量导入添加</ElButton>
          <ElButton type="primary" :icon="Plus" @click="openProductSupplierForm()">添加</ElButton>
        </div>
      </div>
      <ElTable v-loading="productSupplierLoading" :data="productSupplierRows" height="430">
        <ElTableColumn prop="supplier_no" label="供应商编号" width="130" />
        <ElTableColumn prop="supplier_name" label="供应商名称" min-width="150" />
        <ElTableColumn prop="supplier_sku" label="供应商货号" width="130" />
        <ElTableColumn prop="purchase_price" label="采购价" width="110" />
        <ElTableColumn prop="tax_rate" label="税率(%)" width="90" />
        <ElTableColumn prop="min_order_qty" label="最小起订量" width="120" />
        <ElTableColumn prop="is_default_text" label="默认" width="80" />
        <ElTableColumn prop="rel_remark" label="备注" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="updated_by_name" label="更新人" width="100" />
        <ElTableColumn prop="updated_at_display" label="更新时间" width="165" />
        <ElTableColumn label="操作" width="130" fixed="right">
          <template #default="{ row }">
            <ElButton link type="primary" @click="openProductSupplierForm(row)">编辑</ElButton>
            <ElButton link type="danger" @click="deleteProductSupplier(row)">删除</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <template #footer>
        <ElButton @click="productSupplierVisible = false">关闭</ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="productSupplierFormVisible"
      :title="`${productSupplierForm.id ? '编辑' : '添加'}产品供应商`"
      width="560px"
      append-to-body
    >
      <ElForm label-width="104px" :model="productSupplierForm">
        <ElFormItem label="产品">
          <ElInput :model-value="productSupplierProductLabel" disabled />
        </ElFormItem>
        <ElFormItem label="供应商" required>
          <ElSelect
            v-model="productSupplierForm.supplier_id"
            filterable
            :disabled="Boolean(productSupplierForm.id)"
            placeholder="请选择供应商"
          >
            <ElOption
              v-for="option in supplierOptions"
              :key="option.value"
              :label="option.label"
              :value="option.value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="采购价">
          <ElInputNumber
            v-model="productSupplierForm.purchase_price"
            :min="0"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="供应商货号">
          <ElInput v-model="productSupplierForm.supplier_sku" />
        </ElFormItem>
        <ElFormItem label="税率(%)">
          <ElInputNumber
            v-model="productSupplierForm.tax_rate"
            :min="0"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="最小起订量">
          <ElInputNumber
            v-model="productSupplierForm.min_order_qty"
            :min="0"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="交期天数">
          <ElInputNumber
            v-model="productSupplierForm.lead_time_days"
            :min="0"
            controls-position="right"
          />
        </ElFormItem>
        <ElFormItem label="默认供应商">
          <ElSwitch
            v-model="productSupplierForm.is_default"
            :active-value="1"
            :inactive-value="0"
          />
        </ElFormItem>
        <ElFormItem label="备注">
          <ElInput v-model="productSupplierForm.remark" type="textarea" :rows="3" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="productSupplierFormVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="productSupplierSaving" @click="saveProductSupplier">
          保存
        </ElButton>
      </template>
    </ElDialog>

    <ElDialog
      v-model="productSupplierImportVisible"
      title="批量导入产品供应商"
      width="620px"
      append-to-body
    >
      <ElAlert
        title="CSV 中填写供应商编号或名称，并填写产品编号或产品货号；一次最多 200 条。"
        type="info"
        :closable="false"
        show-icon
      />
      <div class="relation-import-file">
        <ArtMaterialUpload
          accept=".csv"
          :auto-upload="false"
          :limit="1"
          :show-file-list="false"
          :on-change="pickProductSupplierImportFile"
        >
          <ElButton :icon="Upload">选择 CSV 文件</ElButton>
        </ArtMaterialUpload>
        <span>{{ productSupplierImportFile?.name || '未选择文件' }}</span>
      </div>
      <WaimaoImportResult :result="productSupplierImportResult" />
      <template #footer>
        <ElButton @click="productSupplierImportVisible = false">取消</ElButton>
        <ElButton
          :loading="productSupplierTemplateDownloading"
          @click="downloadProductSupplierImportTemplate"
        >
          下载模板
        </ElButton>
        <ElButton
          :loading="productSupplierImportPreviewing"
          :disabled="productSupplierImporting"
          @click="previewProductSupplierImport"
        >
          校验预览
        </ElButton>
        <ElButton
          type="primary"
          :loading="productSupplierImporting"
          :disabled="productSupplierImportPreviewing"
          @click="importProductSupplierRelations"
        >
          直接导入
        </ElButton>
      </template>
    </ElDialog>

    <ElCard v-if="route.meta.dmsSection === 'product-categories'">
      <template #header><h1 class="text-xl font-semibold">商品分类</h1></template>
      <div class="drawer-actions">
        <ElForm class="type-filter" :inline="true" :model="typeFilters">
          <ElFormItem label="分类名称">
            <ElInput v-model="typeFilters.name" clearable placeholder="请输入分类名称" />
          </ElFormItem>
          <ElFormItem>
            <ElButton :icon="Search" @click="searchTypes">查询</ElButton>
            <ElButton @click="resetTypeFilters">重置</ElButton>
          </ElFormItem>
        </ElForm>
        <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="openTypeForm()"
          >新增分类</ElButton
        >
      </div>
      <ElTable
        v-loading="typeLoading"
        :data="typeRows"
        row-key="id"
        default-expand-all
        empty-text="暂无商品分类"
      >
        <ElTableColumn prop="name" label="分类名称" min-width="150" show-overflow-tooltip />
        <ElTableColumn prop="parent_name" label="上级分类" min-width="130" show-overflow-tooltip />
        <ElTableColumn prop="product_count" label="商品数" width="105" />
        <ElTableColumn label="操作" width="270" fixed="right">
          <template #default="{ row }">
            <ElButton
              v-if="router.hasRoute('DmsProducts')"
              link
              type="primary"
              @click="router.push({ name: 'DmsProducts', query: { category_id: row.id } })"
            >
              查看商品
            </ElButton>
            <ElButton v-if="hasAuth('update')" link type="primary" @click="openTypeForm(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="hasAuth('create')"
              link
              type="primary"
              @click="openTypeForm(undefined, row.id)"
            >
              新增子类
            </ElButton>
            <ElButton v-if="hasAuth('delete')" link type="danger" @click="deleteType(row.id)"
              >删除</ElButton
            >
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="typePage"
        v-model:page-size="typePageSize"
        class="mt-4 justify-end"
        :page-sizes="[10, 20, 50]"
        :total="typeTotal"
        layout="total, sizes, prev, pager, next"
        @change="loadTypes"
      />
    </ElCard>

    <ElDialog
      v-model="typeDialogVisible"
      :title="`${typeForm.id ? '编辑' : '新增'}产品分类`"
      width="560px"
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
        <ElFormItem label="备注">
          <ElInput v-model="typeForm.remark" type="textarea" :rows="3" />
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
  </section>
</template>

<script setup lang="ts">
  import type { ComponentPublicInstance } from 'vue'
  import { Download, Edit, Plus, Refresh, Search, Setting, Upload } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import type { UploadFile, UploadFiles } from 'element-plus'
  import {
    ProductDetail,
    ProductBulkContentPayload,
    ProductField,
    ProductItem,
    ProductMeta,
    ProductOption,
    ProductOrderUnit,
    ProductPayload,
    ProductQuickQuoteTemplate,
    ProductTypeItem,
    ProductTypePayload,
    ProductVariant,
    ProductVariantDraft,
    fetchBulkUpdateProductCategory,
    updateProductSaleStatus,
    fetchBulkUpdateProductContent,
    fetchCopyProduct,
    fetchDeleteProduct,
    fetchDeleteProductTypes,
    fetchExportCurrentProducts,
    fetchExportSelectedProducts,
    fetchExportProducts,
    fetchImportProducts,
    fetchPreviewImportProducts,
    fetchProductImportTemplate,
    fetchProductQuickQuoteDownload,
    fetchProductQuickQuoteTemplates,
    fetchProductDetail,
    fetchProductList,
    fetchProductMeta,
    fetchProductTypeMeta,
    fetchProductTypes,
    fetchSaveProductType,
    fetchSaveProduct,
    fetchUploadProductImage
  } from '@/api/waimao/product'
  import type { WaimaoImportResult as WaimaoImportResultPayload } from '@/api/waimao/import'
  import { hasImportFailures, importResultMessage } from '@/api/waimao/import'
  import {
    fetchDeleteSupplierSummaryRelation,
    fetchImportSupplierSummary,
    fetchPreviewImportSupplierSummary,
    fetchSaveSupplierSummaryRelation,
    fetchSupplierList,
    fetchSupplierSummary,
    fetchSupplierSummaryImportTemplate
  } from '@/api/waimao/supplier'
  import type { SupplierSummaryItem } from '@/api/waimao/supplier'
  import WaimaoFileActions from '@/components/waimao/WaimaoFileActions.vue'
  import type { WaimaoFileAction } from '@/components/waimao/WaimaoFileActions.vue'
  import WaimaoImportResult from '@/components/waimao/WaimaoImportResult.vue'
  import WaimaoTableToolbar from '@/components/waimao/WaimaoTableToolbar.vue'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useUserStore } from '@/store/modules/user'
  import { saveBlobFile } from '@/utils/download'
  import {
    searchProductPricingCustomers,
    type DealerPriceScheme,
    type DealerSellScope,
    type ProductDealerConfig
  } from '@/api/waimao/product'
  import DealerPriceSchemes from './DealerPriceSchemes.vue'
  import ProductVariants from './ProductVariants.vue'

  defineOptions({ name: 'WaimaoProductList' })

  const route = useRoute()
  const router = useRouter()
  const { hasAuth } = useAuth()
  const user = useUserStore()
  const canViewTemplates = computed(
    () =>
      router.hasRoute('DmsProductSpecTemplates') &&
      (user.info.permissions?.some(
        (permission) =>
          permission === '*' || permission === 'waimao.page.product_spec_templates.view'
      ) ??
        false)
  )
  const page = reactive({ page: 1, limit: 15 })
  const filters = reactive<Record<string, string>>({})
  const form = reactive<ProductPayload>({})
  const existingVariants = ref<ProductVariant[]>([])
  const variantCurrent = ref<ProductVariantDraft>({ spec_zh: '', sku_no: '', dealer_barcode: '' })
  const extraBarcodes = ref<string[]>([])
  const barcodeInput = ref('')
  const syncCommonToVariants = ref(false)
  const addBarcodes = () => {
    const parts = barcodeInput.value
      .split(/[\r\n,，;；]+/)
      .map((item) => item.trim())
      .filter(Boolean)
    if (!parts.length) return
    const primary = String(form.dealer_barcode ?? '')
      .trim()
      .toLowerCase()
    const seen = new Set(extraBarcodes.value.map((item) => item.toLowerCase()))
    for (const code of parts) {
      if (code.length > 64) {
        ElMessage.warning(`条码「${code.slice(0, 16)}…」超过 64 字，已跳过`)
        continue
      }
      const key = code.toLowerCase()
      if (key === primary || seen.has(key)) continue
      if (extraBarcodes.value.length >= 20) {
        ElMessage.warning('单个规格最多维护 20 个辅助条码')
        break
      }
      seen.add(key)
      extraBarcodes.value.push(code)
    }
    barcodeInput.value = ''
  }
  let variantEditor: InstanceType<typeof ProductVariants> | null = null
  // 规格编辑器位于分区循环内，用函数引用接收唯一的编辑器实例。
  const setVariantEditor = (editor: Element | ComponentPublicInstance | null) => {
    variantEditor = editor as InstanceType<typeof ProductVariants> | null
  }
  const multiSpec = ref(false)
  const savedVariantGroup = ref(false)
  const tiersEnabled = ref(false)
  const priceSchemes = ref<DealerPriceScheme[]>([])
  const auxiliaryUnits = ref<
    (Omit<ProductOrderUnit, 'price' | 'suggested_retail_price'> & {
      price?: number
      suggested_retail_price?: number
    })[]
  >([])
  const defaultSellScope = { enabled: false, customer_scope: 'ALL', public_catalog: true } as const
  const sellScope = ref<DealerSellScope>({
    ...defaultSellScope,
    target_ids: [],
    regions: [],
    store_ids: []
  })
  const sellCustomerOptions = ref<Array<{ id: number; name: string }>>([])
  const dealerQuantityFields = [
    'dealer_min_quantity',
    'dealer_order_multiple',
    'dealer_max_quantity'
  ]
  const orderUnits = computed(() =>
    [String(form.unit_code ?? ''), ...auxiliaryUnits.value.map((row) => row.unit_code)].filter(
      Boolean
    )
  )
  const productFormLabels: Record<string, string> = {
    name_zh: '商品标题',
    category_id: '商品分类',
    product_no: '商品编号',
    sku_no: '规格货号',
    dealer_barcode: '主条码',
    unit_code: '基本订货单位',
    dealer_standard_price: '基准订货价（元）',
    suggested_retail_price: '建议零售价（元）',
    purchase_price: '基准进货价（元）',
    dealer_min_quantity: '最小起订量',
    dealer_max_quantity: '单次限购量',
    dealer_commission_enabled: '参与销售提成',
    pic: '商品主图',
    detail_html: '商品描述'
  }
  const productSections = [
    { key: 'basic', title: '基础信息', keys: ['name_zh', 'category_id', 'brand_id', 'product_no'] },
    { key: 'scope', title: '商品可售范围', keys: [] },
    { key: 'spec', title: '规格与条码', keys: ['sku_no', 'dealer_barcode', 'model', 'spec_zh'] },
    {
      key: 'price',
      title: '价格属性',
      keys: ['dealer_standard_price', 'suggested_retail_price', 'purchase_price']
    },
    { key: 'tiers', title: '阶梯定价', keys: [] },
    { key: 'media', title: '商品主图与描述', keys: ['pic', 'detail_html'] },
    { key: 'extra', title: '扩展商品资料', keys: ['remark'] },
    { key: 'units', title: '订货与包装单位', keys: ['unit_code', 'package_unit', 'inner_qty'] },
    {
      key: 'order',
      title: '订货规则',
      keys: ['status', 'dealer_min_quantity', 'dealer_order_multiple', 'dealer_max_quantity']
    },
    {
      key: 'shipping',
      title: '包装与物流',
      keys: ['length_cm', 'width_cm', 'height_cm', 'volume_m3', 'net_weight', 'gross_weight']
    },
    { key: 'commission', title: '提成', keys: ['dealer_commission_enabled'] }
  ]
  const productFields = computed<ProductField[]>(() => [
    ...(meta.value?.formFields ?? []),
    {
      key: 'status',
      label: '商品状态',
      type: 'select',
      options: [
        { value: '1', label: '在售' },
        { value: '0', label: '停售' }
      ]
    }
  ])
  const productFormColumns = computed(() => {
    const fields = new Map(productFields.value.map((field) => [field.key, field]))
    if (multiSpec.value) {
      fields.delete('sku_no')
      fields.delete('spec_zh')
      fields.delete('dealer_standard_price')
      fields.delete('suggested_retail_price')
    }
    const sections = productSections.map((section) => ({
      ...section,
      fields: section.keys.flatMap((key) => fields.get(key) ?? [])
    }))
    const side = sections.findIndex((section) => section.key === 'units')
    return [sections.slice(0, side), sections.slice(side)]
  })
  const attributeValues = ref<Record<number, string>>({})
  const editorImageBusy = ref(false)
  const activeAttributes = computed(() =>
    (meta.value?.attributes ?? []).filter(
      (field) => field.category_id === 0 || field.category_id === Number(form.category_id)
    )
  )
  const rows = ref<ProductItem[]>([])
  const listView = ref<'spu' | 'sku'>('spu')
  const previewProduct = ref<ProductItem | null>(null)
  const selectedRows = ref<ProductItem[]>([])
  const quickQuoteTemplates = ref<ProductQuickQuoteTemplate[]>([])
  const typeRows = ref<ProductTypeItem[]>([])
  const typePage = ref(1)
  const typePageSize = ref(20)
  const typeTotal = ref(0)
  const productSupplierRows = ref<SupplierSummaryItem[]>([])
  const supplierOptions = ref<Array<{ value: number; label: string }>>([])
  const productSupplierProduct = ref<ProductItem | null>(null)
  const productSupplierImportFile = ref<File | null>(null)
  const productSupplierImportResult = ref<WaimaoImportResultPayload | null>(null)
  const importMode = ref<'upsert' | 'update_only'>('upsert')
  const importFile = ref<File | null>(null)
  const importImageFiles = ref<File[]>([])
  const importWithImages = ref(false)
  const importResult = ref<WaimaoImportResultPayload | null>(null)
  const total = ref(0)
  const meta = ref<ProductMeta | null>(null)
  const loading = ref(false)
  const metaLoading = ref(false)
  const detailLoading = ref(false)
  const saving = ref(false)
  const copyingId = ref(0)
  const exporting = ref(false)
  const exportingWithImage = ref(false)
  const exportingCurrent = ref(false)
  const exportingCurrentWithImage = ref(false)
  const exportingSelected = ref(false)
  const exportingSelectedWithImage = ref(false)
  const importing = ref(false)
  const previewing = ref(false)
  const templateDownloading = ref(false)
  const imageUploading = ref(false)
  const quickQuoteLoading = ref(false)
  const typeLoading = ref(false)
  const quickQuoteDownloadingId = ref(0)
  const bulkSaving = ref(false)
  const saleStatusSaving = ref(false)
  const typeSaving = ref(false)
  const productSupplierLoading = ref(false)
  const productSupplierSaving = ref(false)
  const productSupplierImporting = ref(false)
  const productSupplierImportPreviewing = ref(false)
  const productSupplierTemplateDownloading = ref(false)
  const dialogVisible = ref(false)
  const bulkCategoryVisible = ref(false)
  const bulkContentVisible = ref(false)
  const importVisible = ref(false)
  const quickQuoteVisible = ref(false)
  const typeDialogVisible = ref(false)
  const productSupplierVisible = ref(false)
  const productSupplierFormVisible = ref(false)
  const productSupplierImportVisible = ref(false)
  const bulkCategoryForm = reactive<{ category_id: string }>({ category_id: '' })
  const bulkContentForm = reactive<ProductBulkContentPayload>({ ids: '' })
  const typeFilters = reactive<{ name: string }>({ name: '' })
  const typeForm = reactive<ProductTypePayload>({
    id: 0,
    parent_id: 0,
    name: '',
    sort: 0,
    remark: ''
  })
  const productSupplierForm = reactive<{
    id: number
    supplier_id?: number
    product_id: number
    purchase_price: number
    supplier_sku: string
    tax_rate: number
    currency_code: string
    min_order_qty: number
    lead_time_days: number
    is_default: number
    remark: string
  }>({
    id: 0,
    supplier_id: undefined,
    product_id: 0,
    purchase_price: 0,
    supplier_sku: '',
    tax_rate: 0,
    currency_code: 'CNY',
    min_order_qty: 0,
    lead_time_days: 0,
    is_default: 0,
    remark: ''
  })
  const typeMeta = ref<ProductMeta | null>(null)

  const pageTitle = computed(() =>
    route.meta.dmsSection === 'products' ? '商品中心' : meta.value?.title || '商品中心'
  )
  const selectedSummary = computed(() =>
    selectedRows.value.length > 0 ? `已选 ${selectedRows.value.length} 条` : ''
  )
  const productSupplierProductLabel = computed(() => {
    const product = productSupplierProduct.value
    return product ? `${product.product_no || ''} ${product.name_zh || ''}`.trim() : ''
  })
  const categoryOptions = computed<ProductOption[]>(() => fieldOptions('category_id'))
  const typeOptions = computed<ProductOption[]>(() => {
    return typeMeta.value?.formFields.find((field) => field.key === 'parent_id')?.options || []
  })
  const unitOptions = computed<ProductOption[]>(() => fieldOptions('unit_code'))
  const missingSetup = computed(() =>
    [
      { name: 'DmsProductCategories', label: '商品分类', options: categoryOptions.value },
      { name: 'DmsUnits', label: '计量单位', options: unitOptions.value }
    ].filter((item) => !item.options.length)
  )
  const packageUnitOptions = computed<ProductOption[]>(() => fieldOptions('package_unit'))
  const bulkContentFieldOptions = [
    { value: 'sku_no', label: '产品货号' },
    { value: 'name_zh', label: '产品名称(中文)' },
    { value: 'name_en', label: '产品名称(英文)' },
    { value: 'spec_zh', label: '规格描述(中文)' },
    { value: 'spec_en', label: '规格描述(英文)' },
    { value: 'hs_code', label: '海关编码' },
    { value: 'purchase_price', label: '采购指导价(RMB)' },
    { value: 'sales_price', label: '销售指导价(USD)' },
    { value: 'dealer_standard_price', label: '经销商标准销售价(人民币)' },
    { value: 'suggested_retail_price', label: '建议零售价/指导价(人民币)' },
    { value: 'inner_qty', label: '内装数量' },
    { value: 'length_cm', label: '长(cm)' },
    { value: 'width_cm', label: '宽(cm)' },
    { value: 'height_cm', label: '高(cm)' },
    { value: 'volume_m3', label: '体积(m3)' },
    { value: 'gross_weight', label: '毛重(kg)' },
    { value: 'net_weight', label: '净重(kg)' }
  ]
  const productExports = computed<WaimaoFileAction[]>(() => [
    {
      key: 'exportCurrent',
      label: '导出当前页',
      kind: 'export',
      loading: exportingCurrent.value,
      disabled: !meta.value
    },
    {
      key: 'exportCurrentWithImage',
      label: '带图导出当前页',
      kind: 'export',
      loading: exportingCurrentWithImage.value,
      disabled: !meta.value
    },
    {
      key: 'export',
      label: '导出全部',
      kind: 'export',
      loading: exporting.value,
      disabled: !meta.value
    },
    {
      key: 'exportWithImage',
      label: '带图导出全部',
      kind: 'export',
      loading: exportingWithImage.value,
      disabled: !meta.value
    },
    {
      key: 'exportSelected',
      label: '导出选中',
      kind: 'export',
      loading: exportingSelected.value,
      disabled: selectedRows.value.length === 0
    },
    {
      key: 'exportSelectedWithImage',
      label: '带图导出选中',
      kind: 'export',
      loading: exportingSelectedWithImage.value,
      disabled: selectedRows.value.length === 0
    }
  ])
  const importTemplateActions = computed<WaimaoFileAction[]>(() => [
    {
      key: 'importTemplate',
      label: '下载模板',
      kind: 'template',
      loading: templateDownloading.value
    }
  ])

  const productImageUrl = (row: ProductItem) => assetUrl(String(row.pic_url ?? row.pic ?? ''))

  const fieldOptions = (key: string): ProductOption[] => {
    return meta.value?.formFields.find((field) => field.key === key)?.options || []
  }

  const assetUrl = (value: string) => {
    const path = value.trim()
    if (!path || path === '/') {
      return ''
    }
    if (path.startsWith('data:')) {
      return path
    }
    if (path.startsWith('http://') || path.startsWith('https://')) {
      return /^https?:\/\/[^/]+\/?$/i.test(path) ? '' : path
    }

    const baseUrl = String(import.meta.env.VITE_API_URL || '').replace(/\/$/, '')
    return `${baseUrl}${path.startsWith('/') ? path : `/${path}`}`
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
    existingVariants.value = []
    variantCurrent.value = { spec_zh: '', sku_no: '', dealer_barcode: '' }
    extraBarcodes.value = []
    barcodeInput.value = ''
    syncCommonToVariants.value = false
    multiSpec.value = false
    savedVariantGroup.value = false
    attributeValues.value = {}
    editorImageBusy.value = false
    tiersEnabled.value = false
    priceSchemes.value = []
    auxiliaryUnits.value = []
    sellScope.value = { ...defaultSellScope, target_ids: [], regions: [], store_ids: [] }
    sellCustomerOptions.value = []
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = 0
    const defaults: ProductPayload = { dealer_commission_enabled: 1, ...meta.value?.formDefaults }
    productFields.value.forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, defaults[field.key])
          : defaultFieldValue(field, defaults[field.key])
    })
  }

  const selectedIds = () => selectedRows.value.map((row) => row.id).join(',')

  const resetBulkCategoryForm = () => {
    bulkCategoryForm.category_id = ''
  }

  const resetBulkContentForm = () => {
    Object.keys(bulkContentForm).forEach((key) => {
      delete bulkContentForm[key as keyof ProductBulkContentPayload]
    })
    bulkContentForm.ids = ''
    bulkContentForm.field_key = 'sku_no'
    bulkContentForm.mode = 'prepend'
    bulkContentForm.content = ''
    bulkContentForm.unit_code = ''
    bulkContentForm.package_unit = ''
  }

  const resetTypeForm = (row?: ProductTypeItem) => {
    typeForm.id = row?.id ?? 0
    typeForm.parent_id = Number(row?.parent_id || 0)
    typeForm.name = row?.name || ''
    typeForm.sort = Number(row?.sort || 0)
    typeForm.remark = row?.remark || ''
  }

  const fillForm = (
    detail: ProductDetail &
      ProductDealerConfig & {
        custom_attributes: Record<number, string> | null
        variants: ProductVariant[]
      }
  ) => {
    existingVariants.value = detail.variants
    savedVariantGroup.value = Boolean(detail.variant_parent_id)
    multiSpec.value = savedVariantGroup.value
    variantCurrent.value = {
      spec_zh: detail.spec_zh ?? '',
      sku_no: detail.sku_no ?? '',
      dealer_standard_price: Number(detail.dealer_standard_price),
      suggested_retail_price: Number(detail.suggested_retail_price),
      dealer_barcode: String(detail.dealer_barcode ?? '')
    }
    extraBarcodes.value = [...(detail.dealer_barcodes ?? [])]
    barcodeInput.value = ''
    syncCommonToVariants.value = false
    attributeValues.value = detail.custom_attributes ?? {}
    tiersEnabled.value = detail.dealer_tiers_enabled
    priceSchemes.value = detail.dealer_price_schemes
    auxiliaryUnits.value = (detail.dealer_order_units ?? []).map((row) => ({
      unit_code: row.unit_code,
      factor: row.factor,
      price: Number(row.price),
      suggested_retail_price:
        row.suggested_retail_price == null ? undefined : Number(row.suggested_retail_price),
      barcode: row.barcode ?? ''
    }))
    sellScope.value = detail.dealer_sell_scope ?? {
      ...defaultSellScope,
      target_ids: [],
      regions: [],
      store_ids: []
    }
    const savedScope = detail.dealer_sell_scope
    sellScope.value.enabled =
      savedScope?.enabled === true ||
      Boolean(
        savedScope &&
          (savedScope.customer_scope !== 'ALL' ||
            savedScope.regions.length > 0 ||
            savedScope.store_ids.length > 0)
      )
    sellCustomerOptions.value = []
    if (sellScope.value.customer_scope === 'CUSTOMER') {
      void searchSellCustomers('', sellScope.value.target_ids.join(','))
    }
    Object.keys(form).forEach((key) => {
      delete form[key]
    })
    form.id = Number(detail.id || 0)
    productFields.value.forEach((field) => {
      form[field.key] =
        field.type === 'select'
          ? optionValue(field, detail[field.key])
          : defaultFieldValue(field, detail[field.key])
    })
  }

  async function searchSellCustomers(keyword: string, ids?: string) {
    const scope = sellScope.value
    const { items } = await searchProductPricingCustomers({ store_id: 0, keyword, ids })
    if (scope !== sellScope.value || scope.customer_scope !== 'CUSTOMER') return
    const selected = sellCustomerOptions.value.filter((customer) =>
      scope.target_ids.includes(customer.id)
    )
    sellCustomerOptions.value = [
      ...selected.filter((customer) => !items.some((item) => item.id === customer.id)),
      ...items
    ]
  }

  const optionValue = (field: ProductField, value: string | number | undefined) => {
    const text = String(value ?? '')
    const option = (field.options || []).find(
      (item) => String(item.value) === text || item.label === text
    )
    return option ? String(option.value) : text
  }

  const defaultFieldValue = (field: ProductField, value: string | number | undefined) => {
    if (field.type === 'number') {
      if (value == null && ['dealer_max_quantity', 'dealer_standard_price'].includes(field.key)) {
        return undefined
      }
      return Number(value || 0)
    }
    return String(value || '')
  }

  const formatCell = (row: ProductItem, key: string) => {
    const value = row[key]
    if (value === undefined || value === null || value === '') {
      return '-'
    }
    return String(value)
  }

  const standardPriceText = (row: ProductItem) => {
    if (listView.value === 'sku') {
      return '¥' + Number(row.dealer_standard_price).toFixed(2)
    }
    const minimum = Number(row.min_dealer_standard_price).toFixed(2)
    const maximum = Number(row.max_dealer_standard_price).toFixed(2)
    return minimum === maximum ? '¥' + minimum : '¥' + minimum + ' ~ ¥' + maximum
  }

  const statusText = (row: ProductItem) => {
    const status = listView.value === 'spu' ? row.variant_status : row.status
    return status === 2 ? '部分在售' : status === 1 ? '在售' : '停售'
  }

  const statusTagType = (row: ProductItem) => {
    const status = listView.value === 'spu' ? row.variant_status : row.status
    return status === 2 ? 'warning' : status === 1 ? 'success' : 'info'
  }

  const loadMeta = async (resetState = true) => {
    metaLoading.value = true
    try {
      meta.value = await fetchProductMeta()
      if (resetState) {
        resetFilters()
        resetForm()
      }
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
      const result = await fetchProductList({ ...page, ...filters, view: listView.value })
      rows.value = result.records
      selectedRows.value = []
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  const loadPage = async () => {
    if (route.meta.dmsSection === 'product-categories') {
      await loadTypes()
      return
    }
    await loadMeta()
    if (typeof route.query.brand_id === 'string') {
      filters.brand_id = route.query.brand_id
    }
    if (typeof route.query.category_id === 'string') {
      filters.category_id = route.query.category_id
    }
    await loadRows()
    if (route.query.action === 'create') {
      await openForm()
    }
  }

  const refreshProducts = () => Promise.all([loadMeta(false), loadRows()])

  const reload = () => {
    page.page = 1
    loadRows()
  }

  function setListView(view: 'spu' | 'sku') {
    if (listView.value === view) return
    listView.value = view
    page.page = 1
    void loadRows()
  }

  // 商品中心被缓存时，从分类或品牌页跳转仍需刷新结果。
  watch([() => route.query.brand_id, () => route.query.category_id], ([brandId, categoryId]) => {
    if (
      route.name === 'DmsProducts' &&
      (typeof brandId === 'string' || typeof categoryId === 'string')
    ) {
      filters.brand_id = typeof brandId === 'string' ? brandId : ''
      filters.category_id = typeof categoryId === 'string' ? categoryId : ''
      reload()
    }
  })

  const selectRows = (selection: ProductItem[]) => {
    selectedRows.value = selection
  }

  const reset = () => {
    resetFilters()
    reload()
  }

  const openImport = (withImages = false) => {
    importMode.value = 'upsert'
    importFile.value = null
    importImageFiles.value = []
    importWithImages.value = withImages
    importResult.value = null
    importVisible.value = true
  }

  const handleFileAction = (key: string) => {
    const actions: Record<string, () => void> = {
      import: () => openImport(false),
      importWithImages: () => openImport(true),
      exportCurrent: () => exportCurrentRows(false),
      exportCurrentWithImage: () => exportCurrentRows(true),
      export: () => exportRows(false),
      exportWithImage: () => exportRows(true),
      exportSelected: () => exportSelectedRows(false),
      exportSelectedWithImage: () => exportSelectedRows(true),
      importTemplate: downloadImportTemplate
    }
    actions[key]?.()
  }

  const openBulkCategory = () => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先选择产品')
      return
    }
    resetBulkCategoryForm()
    bulkCategoryVisible.value = true
  }

  const openBulkContent = () => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先选择产品')
      return
    }
    resetBulkContentForm()
    bulkContentVisible.value = true
  }

  const openQuickQuote = async () => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先选择产品')
      return
    }
    quickQuoteVisible.value = true
    await loadQuickQuoteTemplates()
  }

  const loadProductSuppliers = async () => {
    const productId = Number(productSupplierProduct.value?.id || 0)
    if (productId <= 0) return

    productSupplierLoading.value = true
    try {
      const result = await fetchSupplierSummary({ page: 1, limit: 200, product_id: productId })
      productSupplierRows.value = result.records
    } finally {
      productSupplierLoading.value = false
    }
  }

  const loadSupplierOptions = async () => {
    if (supplierOptions.value.length > 0) return

    const result = await fetchSupplierList({ page: 1, limit: 200 })
    supplierOptions.value = result.records.map((supplier) => ({
      value: supplier.id,
      label: `${supplier.supplier_no || ''} ${supplier.name}`.trim()
    }))
  }

  const openProductSuppliers = async (product: ProductItem) => {
    productSupplierProduct.value = product
    productSupplierVisible.value = true
    await loadProductSuppliers()
  }

  const resetProductSupplierForm = (row?: SupplierSummaryItem) => {
    productSupplierForm.id = Number(row?.id || 0)
    productSupplierForm.supplier_id = row ? Number(row.supplier_id || 0) : undefined
    productSupplierForm.product_id = Number(productSupplierProduct.value?.id || 0)
    productSupplierForm.purchase_price = Number(row?.purchase_price || 0)
    productSupplierForm.supplier_sku = String(row?.supplier_sku || '')
    productSupplierForm.tax_rate = Number(row?.tax_rate || 0)
    productSupplierForm.currency_code = String(row?.currency_code || 'CNY')
    productSupplierForm.min_order_qty = Number(row?.min_order_qty || 0)
    productSupplierForm.lead_time_days = Number(row?.lead_time_days || 0)
    productSupplierForm.is_default = Number(row?.is_default || 0)
    productSupplierForm.remark = String(row?.rel_remark || '')
  }

  const openProductSupplierForm = async (row?: SupplierSummaryItem) => {
    await loadSupplierOptions()
    resetProductSupplierForm(row)
    productSupplierFormVisible.value = true
  }

  const openProductSupplierImport = () => {
    productSupplierImportFile.value = null
    productSupplierImportResult.value = null
    productSupplierImportVisible.value = true
  }

  const pickProductSupplierImportFile = (uploadFile: UploadFile) => {
    productSupplierImportFile.value = uploadFile.raw || null
    productSupplierImportResult.value = null
  }

  const downloadProductSupplierImportTemplate = async () => {
    productSupplierTemplateDownloading.value = true
    try {
      const result = await fetchSupplierSummaryImportTemplate()
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('供应商关系导入模板已生成')
    } finally {
      productSupplierTemplateDownloading.value = false
    }
  }

  const previewProductSupplierImport = async () => {
    if (!productSupplierImportFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    productSupplierImportPreviewing.value = true
    try {
      const result = await fetchPreviewImportSupplierSummary(productSupplierImportFile.value)
      productSupplierImportResult.value = result
      const message = importResultMessage(result, '供应商关系导入预览完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
      }
    } finally {
      productSupplierImportPreviewing.value = false
    }
  }

  const importProductSupplierRelations = async () => {
    if (!productSupplierImportFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }

    productSupplierImporting.value = true
    try {
      const result = await fetchImportSupplierSummary(productSupplierImportFile.value)
      productSupplierImportResult.value = result
      const message = importResultMessage(result, '供应商关系导入完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
        return
      }
      ElMessage.success(message)
      productSupplierImportVisible.value = false
      await loadProductSuppliers()
      await loadRows()
    } finally {
      productSupplierImporting.value = false
    }
  }

  const saveProductSupplier = async () => {
    if (Number(productSupplierForm.supplier_id || 0) <= 0) {
      ElMessage.warning('请选择供应商')
      return
    }

    productSupplierSaving.value = true
    try {
      await fetchSaveSupplierSummaryRelation({
        supplier_id: Number(productSupplierForm.supplier_id),
        product_id: productSupplierForm.product_id,
        purchase_price: productSupplierForm.purchase_price,
        supplier_sku: productSupplierForm.supplier_sku,
        tax_rate: productSupplierForm.tax_rate,
        currency_code: productSupplierForm.currency_code,
        min_order_qty: productSupplierForm.min_order_qty,
        lead_time_days: productSupplierForm.lead_time_days,
        is_default: productSupplierForm.is_default,
        remark: productSupplierForm.remark
      })
      ElMessage.success('产品供应商关系已保存')
      productSupplierFormVisible.value = false
      await loadProductSuppliers()
      await loadRows()
    } finally {
      productSupplierSaving.value = false
    }
  }

  const deleteProductSupplier = async (row: SupplierSummaryItem) => {
    try {
      await ElMessageBox.confirm('确认删除这条产品供应商关系？', '删除确认', {
        type: 'warning'
      })
    } catch {
      return
    }
    await fetchDeleteSupplierSummaryRelation(row.id, Number(row.supplier_id || 0))
    ElMessage.success('产品供应商关系已删除')
    await loadProductSuppliers()
    await loadRows()
  }

  const openTypeForm = async (row?: ProductTypeItem, parentId = 0) => {
    await loadTypeMeta()
    resetTypeForm(row)
    if (!row) typeForm.parent_id = parentId
    typeDialogVisible.value = true
  }

  const loadQuickQuoteTemplates = async () => {
    quickQuoteLoading.value = true
    try {
      const result = await fetchProductQuickQuoteTemplates()
      quickQuoteTemplates.value = result.items
    } finally {
      quickQuoteLoading.value = false
    }
  }

  const loadTypeMeta = async () => {
    if (typeMeta.value) {
      return
    }
    typeMeta.value = await fetchProductTypeMeta()
  }

  const loadTypes = async () => {
    typeLoading.value = true
    try {
      const result = await fetchProductTypes({
        page: typePage.value,
        limit: typePageSize.value,
        name: typeFilters.name
      })
      typeRows.value = result.records
      typeTotal.value = result.total
    } finally {
      typeLoading.value = false
    }
  }

  function searchTypes() {
    typePage.value = 1
    void loadTypes()
  }

  const resetTypeFilters = () => {
    typeFilters.name = ''
    searchTypes()
  }

  const pickImportFile = (uploadFile: UploadFile) => {
    importFile.value = uploadFile.raw || null
  }

  const pickImportImageFiles = (_uploadFile: UploadFile, uploadFiles: UploadFiles) => {
    importImageFiles.value = uploadFiles.flatMap((item) => (item.raw ? [item.raw] : []))
  }

  const previewImageMap = () =>
    Object.fromEntries(importImageFiles.value.map((file) => [file.name.toLowerCase(), file.name]))

  const uploadImportImages = async () => {
    const imageMap: Record<string, string> = {}
    for (const file of importImageFiles.value) {
      const result = await fetchUploadProductImage(file)
      imageMap[file.name.toLowerCase()] = result.path
    }
    return imageMap
  }

  const uploadProductImage = async (uploadFile: UploadFile) => {
    const rawFile = uploadFile.raw
    if (!rawFile) {
      return
    }

    const extension = rawFile.name.split('.').pop()?.toLowerCase()
    if (!['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(extension || '')) {
      ElMessage.warning('仅支持 jpg/jpeg/png/gif/webp 图片')
      return
    }

    imageUploading.value = true
    try {
      const result = await fetchUploadProductImage(rawFile)
      form.pic = result.path
      ElMessage.success('产品图片已上传')
    } finally {
      imageUploading.value = false
    }
  }

  const openForm = async (row?: { id: number }) => {
    resetForm()
    dialogVisible.value = true
    if (!row?.id) {
      return
    }

    detailLoading.value = true
    try {
      const result = await fetchProductDetail(row.id)
      fillForm(result.detail)
    } catch (error) {
      dialogVisible.value = false
      throw error
    } finally {
      detailLoading.value = false
    }
  }

  function editPreview() {
    const row = previewProduct.value
    previewProduct.value = null
    if (row) void openForm(row)
  }

  async function editVariant(id: number) {
    const confirmed = await ElMessageBox.confirm(
      '切换规格会放弃当前表单未保存的修改。',
      '编辑规格',
      {
        type: 'warning',
        confirmButtonText: '切换规格'
      }
    ).then(
      () => true,
      () => false
    )
    if (confirmed) await openForm({ id })
  }

  const saveRow = async () => {
    const missingField = productFormColumns.value
      .flat()
      .flatMap((section) => section.fields)
      .find((field) => field.required && !String(form[field.key] || '').trim())
    if (missingField) {
      ElMessage.warning(`${productFormLabels[missingField.key] || missingField.label}不能为空`)
      document
        .querySelector<HTMLElement>(
          `.dms-product-dialog [data-product-field="${missingField.key}"] input`
        )
        ?.focus()
      return
    }

    const specs = variantEditor?.prepareSave()
    if (specs?.error) {
      ElMessage.warning(specs.error)
      return
    }

    if (
      new Set(orderUnits.value).size !== orderUnits.value.length ||
      auxiliaryUnits.value.some((row) => !row.unit_code || !row.factor || !(Number(row.price) > 0))
    ) {
      ElMessage.warning('请检查辅助订货单位、换算倍数和订货价，单位不可重复。')
      return
    }

    saving.value = true
    try {
      const result = await fetchSaveProduct({
        ...form,
        ...(savedVariantGroup.value ? variantCurrent.value : specs?.first),
        variants: specs?.variants,
        variant_updates: specs?.variantUpdates,
        sync_common_to_variants: syncCommonToVariants.value,
        dealer_barcodes: extraBarcodes.value,
        brand_id: Number(form.brand_id) || null,
        custom_attributes: Object.fromEntries(
          activeAttributes.value.map(({ id }) => [id, attributeValues.value[id] ?? ''])
        ),
        dealer_sell_scope: sellScope.value,
        dealer_tiers_enabled: tiersEnabled.value,
        dealer_order_units: auxiliaryUnits.value.map((row) => ({
          unit_code: row.unit_code,
          factor: row.factor,
          price: String(row.price),
          suggested_retail_price:
            row.suggested_retail_price == null ? null : String(row.suggested_retail_price),
          ...(row.barcode?.trim() ? { barcode: row.barcode.trim() } : {})
        })),
        dealer_price_schemes: priceSchemes.value.map((scheme) => ({
          ...scheme,
          tiers: scheme.tiers.map((row, index) => ({
            ...row,
            min_quantity:
              index === 0 ? row.min_quantity : Number(scheme.tiers[index - 1].max_quantity) + 1
          }))
        }))
      })
      const supplierId = Number(route.query.supplierId || 0)
      if (!form.id && supplierId > 0 && result.product_id > 0) {
        await fetchSaveSupplierSummaryRelation({
          supplier_id: supplierId,
          product_id: result.product_id
        })
        ElMessage.success('产品已创建并关联供应商')
        window.opener?.postMessage({ type: 'supplier-product-linked', supplierId }, location.origin)
        window.close()
        return
      }
      ElMessage.success('产品已保存')
      dialogVisible.value = false
      await refreshProducts()
    } finally {
      saving.value = false
    }
  }

  /** 变更销售状态后重新加载当前筛选，停售商品会退出经销商可售目录。 */
  async function changeSaleStatus(status: 0 | 1) {
    const ids = selectedRows.value.filter((row) => row.status !== status).map((row) => row.id)
    if (status === 0) {
      try {
        await ElMessageBox.confirm(`停售所选的 ${ids.length} 个在售商品？`, '批量停售', {
          type: 'warning'
        })
      } catch {
        return
      }
    }
    saleStatusSaving.value = true
    try {
      const { updated } = await updateProductSaleStatus(ids, status)
      ElMessage.success(`已更新 ${updated} 个商品`)
      await refreshProducts()
    } finally {
      saleStatusSaving.value = false
    }
  }

  const saveBulkCategory = async () => {
    const ids = selectedIds()
    if (!ids) {
      ElMessage.warning('请先选择产品')
      return
    }
    if (!bulkCategoryForm.category_id) {
      ElMessage.warning('请选择产品分类')
      return
    }

    bulkSaving.value = true
    try {
      const result = await fetchBulkUpdateProductCategory(ids, bulkCategoryForm.category_id)
      ElMessage.success(`已更新 ${result.updated} 条产品`)
      bulkCategoryVisible.value = false
      loadRows()
    } finally {
      bulkSaving.value = false
    }
  }

  const bulkContentPayload = (): ProductBulkContentPayload => {
    return {
      ids: selectedIds(),
      field_key: bulkContentForm.field_key,
      mode: bulkContentForm.mode,
      content: String(bulkContentForm.content || ''),
      unit_code: bulkContentForm.unit_code || '',
      package_unit: bulkContentForm.package_unit || ''
    }
  }

  const saveBulkContent = async () => {
    const payload = bulkContentPayload()
    if (!payload.ids) {
      ElMessage.warning('请先选择产品')
      return
    }
    if (!payload.field_key) {
      ElMessage.warning('请选择要修改的产品内容')
      return
    }
    if (!String(payload.content ?? '').trim()) {
      ElMessage.warning('请输入修改内容')
      return
    }
    const numericFields = new Set([
      'purchase_price',
      'sales_price',
      'dealer_standard_price',
      'suggested_retail_price',
      'inner_qty',
      'length_cm',
      'width_cm',
      'height_cm',
      'volume_m3',
      'gross_weight',
      'net_weight'
    ])
    if (numericFields.has(payload.field_key) && payload.mode !== 'replace') {
      ElMessage.warning('数字字段只能使用完全替换')
      return
    }

    bulkSaving.value = true
    try {
      const result = await fetchBulkUpdateProductContent(payload)
      ElMessage.success(`已更新 ${result.updated} 条产品`)
      bulkContentVisible.value = false
      loadRows()
    } finally {
      bulkSaving.value = false
    }
  }

  const deleteRow = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个产品？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteProduct(String(id))
    ElMessage.success('产品已删除')
    await refreshProducts()
  }

  const copyRow = async (row: ProductItem) => {
    try {
      await ElMessageBox.confirm(
        `确认复制产品「${row.name_zh || row.product_no || row.id}」？`,
        '复制确认',
        { type: 'info' }
      )
    } catch {
      return
    }

    copyingId.value = row.id
    try {
      await fetchCopyProduct(row.id)
      ElMessage.success('产品已复制')
      await refreshProducts()
    } finally {
      copyingId.value = 0
    }
  }

  const saveType = async () => {
    if (!String(typeForm.name || '').trim()) {
      ElMessage.warning('产品分类名称不能为空')
      return
    }

    typeSaving.value = true
    try {
      await fetchSaveProductType({
        ...typeForm,
        name: String(typeForm.name || '').trim(),
        parent_id: Number(typeForm.parent_id || 0),
        sort: Number(typeForm.sort || 0),
        remark: String(typeForm.remark || '').trim()
      })
      ElMessage.success('产品分类已保存')
      typeDialogVisible.value = false
      typeMeta.value = null
      await loadTypes()
    } finally {
      typeSaving.value = false
    }
  }

  const deleteType = async (id: number) => {
    try {
      await ElMessageBox.confirm('确认删除这个产品分类？', '删除确认', { type: 'warning' })
    } catch {
      return
    }
    await fetchDeleteProductTypes(String(id))
    ElMessage.success('产品分类已删除')
    typeMeta.value = null
    await loadTypes()
  }

  const exportRows = async (withImage = false) => {
    const loadingRef = withImage ? exportingWithImage : exporting
    loadingRef.value = true
    try {
      const result = await fetchExportProducts({ ...filters }, withImage)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('产品导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '产品导出失败')
    } finally {
      loadingRef.value = false
    }
  }

  const exportCurrentRows = async (withImage = false) => {
    const loadingRef = withImage ? exportingCurrentWithImage : exportingCurrent
    loadingRef.value = true
    try {
      const result = await fetchExportCurrentProducts({ ...filters, ...page }, withImage)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('当前页产品导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '当前页产品导出失败')
    } finally {
      loadingRef.value = false
    }
  }

  const exportSelectedRows = async (withImage = false) => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先选择产品')
      return
    }

    const loadingRef = withImage ? exportingSelectedWithImage : exportingSelected
    loadingRef.value = true
    try {
      const ids = selectedRows.value.map((row) => row.id).join(',')
      const result = await fetchExportSelectedProducts(ids, withImage)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('选中产品导出已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '选中产品导出失败')
    } finally {
      loadingRef.value = false
    }
  }

  const downloadQuickQuote = async (template: ProductQuickQuoteTemplate) => {
    if (selectedRows.value.length === 0) {
      ElMessage.warning('请先选择产品')
      return
    }

    quickQuoteDownloadingId.value = template.template_id
    try {
      const ids = selectedRows.value.map((row) => row.id).join(',')
      const result = await fetchProductQuickQuoteDownload(ids, template.template_id)
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('极速报价文件已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '极速报价生成失败')
    } finally {
      quickQuoteDownloadingId.value = 0
    }
  }

  const importRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }
    if (importWithImages.value && importImageFiles.value.length === 0) {
      ElMessage.warning('请先选择产品图片')
      return
    }

    importing.value = true
    try {
      const imageMap = importWithImages.value ? await uploadImportImages() : {}
      const result = await fetchImportProducts(importFile.value, importMode.value, imageMap)
      importResult.value = result
      const message = importResultMessage(result, '产品导入完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
        importVisible.value = false
      }
      await refreshProducts()
    } finally {
      importing.value = false
    }
  }

  const previewImportRows = async () => {
    if (!importFile.value) {
      ElMessage.warning('请先选择 CSV 文件')
      return
    }
    if (importWithImages.value && importImageFiles.value.length === 0) {
      ElMessage.warning('请先选择产品图片')
      return
    }

    previewing.value = true
    try {
      const imageMap = importWithImages.value ? previewImageMap() : {}
      const result = await fetchPreviewImportProducts(importFile.value, importMode.value, imageMap)
      importResult.value = result
      const message = importResultMessage(result, '产品导入预览完成')
      if (hasImportFailures(result)) {
        ElMessage.warning(message)
      } else {
        ElMessage.success(message)
      }
    } finally {
      previewing.value = false
    }
  }

  const downloadImportTemplate = async () => {
    templateDownloading.value = true
    try {
      const result = await fetchProductImportTemplate()
      saveBlobFile(result.blob, result.filename)
      ElMessage.success('导入模板已生成')
    } catch (error) {
      ElMessage.error(error instanceof Error ? error.message : '导入模板下载失败')
    } finally {
      templateDownloading.value = false
    }
  }

  onMounted(loadPage)
</script>

<style lang="scss" scoped>
  .auxiliary-unit {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
    align-items: end;
    gap: 12px;
    padding: 12px;
    margin-bottom: 10px;
    background: var(--el-fill-color-lighter);
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 8px;
  }

  .auxiliary-unit :deep(.el-form-item) {
    margin-bottom: 0;
  }

  .auxiliary-unit :deep(.el-input-number) {
    width: 100%;
  }

  .product-list-identity {
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .product-list-identity small,
  .product-list-sku small {
    display: block;
    color: var(--el-text-color-secondary);
  }

  .product-list-identity > div {
    min-width: 0;
    overflow-wrap: anywhere;
  }

  .product-attribute-empty {
    color: var(--el-text-color-secondary);
  }
  .waimao-product-page {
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

  .upload-row {
    display: flex;
    gap: 12px;
    align-items: center;
  }

  .file-name {
    max-width: 280px;
    overflow: hidden;
    color: var(--art-gray-600);
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .product-thumb {
    width: 52px;
    height: 52px;
    background: var(--art-gray-100);
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .empty-image {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    color: var(--art-gray-500);
  }

  .image-field {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    width: 100%;
  }

  .form-image-preview {
    width: 68px;
    height: 68px;
    background: var(--art-gray-100);
    border: 1px solid var(--art-border-color);
    border-radius: 6px;
  }

  .filters {
    margin-bottom: 8px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }

  .product-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 16px;
  }

  .product-editor {
    min-height: 180px;
    padding: 16px 20px;
    background: var(--default-bg-color);
  }

  .product-editor-grid {
    display: grid;
    grid-template-columns: minmax(0, 2.25fr) minmax(260px, 1fr);
    gap: 16px;
  }

  .product-editor-column {
    display: grid;
    min-width: 0;
    align-content: start;
    gap: 16px;
  }

  .product-editor-section {
    min-width: 0;
    padding: 16px;
    border: 1px solid var(--default-border);
    border-radius: 8px;
    background: var(--default-box-color);
  }

  .product-editor-section h2 {
    margin: 0 0 14px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--default-border);
    color: var(--art-gray-900);
    font-size: 15px;
    font-weight: 650;
  }

  .product-editor-column:nth-child(2) .product-form,
  .product-form-scope {
    grid-template-columns: minmax(0, 1fr);
  }

  .product-form :deep(.el-form-item) {
    min-width: 0;
    margin-bottom: 0;
  }

  .product-form :deep(.el-form-item__label) {
    height: auto !important;
    margin-bottom: 5px;
    line-height: 1.4 !important;
  }

  .product-form :deep(.el-input-number) {
    width: 100%;
  }

  .product-form :deep(.editor-wrapper) {
    min-width: 0;
    width: 100%;
  }

  .product-form :deep(.form-item-wide) {
    grid-column: 1 / -1;
  }

  .scope-limits {
    padding: 10px 0;
    border-block: 1px solid var(--default-border);
  }

  .scope-limits summary {
    cursor: pointer;
    color: var(--art-gray-800);
    font-weight: 600;
  }

  .scope-limits :deep(.el-form-item) {
    margin-top: 12px;
  }

  .bulk-content-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
  }

  .bulk-content-form :deep(.el-form-item:first-child) {
    grid-column: 1 / -1;
  }

  .bulk-content-form :deep(.el-alert) {
    grid-column: 1 / -1;
  }

  .relation-toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
  }

  .relation-import-file {
    display: flex;
    gap: 12px;
    align-items: center;
    margin: 16px 0;
  }

  .drawer-actions {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 12px;
  }

  .type-filter {
    flex: 1;
  }

  @media (width <= 820px) {
    .product-editor-grid {
      grid-template-columns: minmax(0, 1fr);
    }

    .product-editor {
      padding: 12px;
    }
  }

  @media (width <= 640px) {
    .page-head {
      flex-direction: column;
      align-items: flex-start;
    }

    .product-form {
      grid-template-columns: 1fr;
    }

    .product-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .bulk-content-form {
      grid-template-columns: 1fr;
    }

    .bulk-content-form :deep(.el-form-item) {
      grid-column: 1 / -1;
    }

    .drawer-actions {
      flex-direction: column;
    }
  }
</style>
