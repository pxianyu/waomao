<template>
  <div class="art-full-height">
    <ElCard shadow="never">
      <template #header>
        <div class="flex items-center justify-between gap-3">
          <h2>规格模板</h2>
          <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="edit()">
            新增模板
          </ElButton>
        </div>
      </template>
      <ElTable v-loading="loading" :data="rows" row-key="id" empty-text="暂无规格模板">
        <ElTableColumn prop="name" label="模板名称" min-width="180" />
        <ElTableColumn label="规格属性与候选值" min-width="360">
          <template #default="{ row }">
            <div v-for="axis in row.axes" :key="axis.name">
              {{ axis.name }}：{{ axis.values.join('、') }}
            </div>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="hasAuth('update')" label="操作" width="100">
          <template #default="{ row }">
            <ElButton type="primary" link @click="edit(row)">编辑</ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        v-model:page-size="limit"
        class="mt-4 justify-end"
        layout="total, sizes, prev, pager, next"
        :total="total"
        :page-sizes="[10, 20, 50]"
        @change="load"
      />
    </ElCard>
    <ElDialog v-model="visible" :title="editingId ? '编辑模板' : '新增模板'" width="480px">
      <ElForm label-position="top" @submit.prevent="save">
        <ElFormItem label="模板名称" required>
          <ElInput v-model="name" aria-label="模板名称" maxlength="120" />
        </ElFormItem>
        <ElFormItem label="规格维度（每行一项）" required>
          <ElInput
            v-model="axes"
            type="textarea"
            aria-label="规格维度"
            :rows="5"
            maxlength="3000"
            placeholder="口味=原味,海盐&#10;净含量=250g,500g"
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton :disabled="saving" @click="visible = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="!name.trim() || !axes.trim()"
          @click="save"
        >
          保存模板
        </ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { Plus } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchProductSpecTemplates,
    saveProductSpecTemplate,
    type ProductSpecTemplate
  } from '@/api/waimao/product'
  import { useAuth } from '@/hooks/core/useAuth'

  const { hasAuth } = useAuth()
  const rows = ref<ProductSpecTemplate[]>([])
  const page = ref(1)
  const limit = ref(20)
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const visible = ref(false)
  const editingId = ref<number>()
  const name = ref('')
  const axes = ref('')

  async function load() {
    loading.value = true
    try {
      const result = await fetchProductSpecTemplates(page.value, limit.value)
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function edit(row?: ProductSpecTemplate) {
    editingId.value = row?.id
    name.value = row?.name ?? ''
    axes.value = row?.axes.map((axis) => axis.name + '=' + axis.values.join(',')).join('\n') ?? ''
    visible.value = true
  }

  async function save() {
    if (!name.value.trim() || !axes.value.trim() || saving.value) return
    saving.value = true
    try {
      await saveProductSpecTemplate(name.value.trim(), axes.value, editingId.value)
      visible.value = false
      ElMessage.success('规格模板已保存')
      await load()
    } finally {
      saving.value = false
    }
  }

  onMounted(load)
</script>
