<template>
  <RecycleTable :config="config" />
</template>

<script setup lang="ts">
  import type { RecycleTableConfig } from '@/api/waimao/recycle'
  import RecycleTable from '../components/recycle-table.vue'

  defineOptions({ name: 'WaimaoRecycleProducts' })

  const config: RecycleTableConfig = {
    title: '产品回收站',
    entityType: 'product',
    endpoint: 'products',
    labelKeys: ['product_no', 'name_zh', 'name_en'],
    filters: [
      { key: 'product_no', label: '编号' },
      { key: 'sku_no', label: '产品货号' },
      { key: 'name_zh', label: '产品名称(中文)' },
      { key: 'name_en', label: '产品名称(英文)' },
      { key: 'spec_en', label: '规格描述(英文)' },
      { key: 'hs_code', label: '海关编码' },
      { key: 'attr1', label: '属性1(可自定义)' }
    ],
    columns: [
      { key: 'product_no', label: '编号', minWidth: 130 },
      { key: 'pic', label: '产品图片', minWidth: 110, type: 'image' },
      { key: 'sku_no', label: '产品货号', minWidth: 140 },
      { key: 'name_zh', label: '产品名称(中文)', minWidth: 180 },
      { key: 'name_en', label: '产品名称(英文)', minWidth: 180 },
      { key: 'category_id', label: '产品类型', minWidth: 110 },
      { key: 'unit_code', label: '单位', minWidth: 100 },
      { key: 'spec_en', label: '规格描述(英文)', minWidth: 180 },
      { key: 'hs_code', label: '海关编码', minWidth: 130 },
      { key: 'purchase_price', label: '采购指导价(RMB)', minWidth: 150 },
      { key: 'sales_price', label: '销售指导价(USD)', minWidth: 150 },
      { key: 'attr1', label: '属性1(可自定义)', minWidth: 150 },
      { key: 'package_unit', label: '包装单位', minWidth: 120 },
      { key: 'inner_qty', label: '内装数量', minWidth: 120 },
      { key: 'volume_m3', label: '体积(m3)', minWidth: 110 },
      { key: 'gross_weight', label: '毛重(kg)', minWidth: 110 },
      { key: 'net_weight', label: '净重(kg)', minWidth: 110 },
      { key: 'updated_by', label: '更新人', minWidth: 110 },
      { key: 'updated_at', label: '更新时间', minWidth: 160 },
      { key: 'deleted_by_at', label: '删除人-时间', minWidth: 200 }
    ]
  }
</script>
