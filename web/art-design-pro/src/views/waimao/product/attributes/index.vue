<template>
  <div class="art-full-height">
    <ElCard shadow="never">
      <template #header>
        <div class="attribute-toolbar">
          <h2>商品自定义属性</h2>
          <ElButton v-if="hasAuth('update')" type="primary" :icon="Plus" @click="open()"
            >新增属性</ElButton
          >
        </div>
      </template>
      <ElInput
        v-model="keyword"
        class="attribute-query"
        placeholder="搜索名称或字段代码"
        clearable
        :prefix-icon="Search"
      />
      <ElTable v-loading="loading" :data="filtered" row-key="id" empty-text="暂无商品自定义属性">
        <ElTableColumn prop="name" label="属性名称" min-width="145" />
        <ElTableColumn prop="code" label="字段编码" min-width="140" />
        <ElTableColumn label="字段类型" width="100">
          <template #default="{ row }">{{
            typeLabels[row.type as ProductAttribute['type']]
          }}</template>
        </ElTableColumn>
        <ElTableColumn label="适用分类" min-width="120">
          <template #default="{ row }">{{
            row.category_id ? (categoryLabels.get(row.category_id) ?? '已删除分类') : '全部分类'
          }}</template>
        </ElTableColumn>
        <ElTableColumn label="必填" width="76">
          <template #default="{ row }">{{ row.required ? '是' : '否' }}</template>
        </ElTableColumn>
        <ElTableColumn label="经销商可见" width="115">
          <template #default="{ row }">{{ row.dealer_visible ? '是' : '否' }}</template>
        </ElTableColumn>
        <ElTableColumn label="状态" width="90">
          <template #default="{ row }">
            <ElTag :type="row.enabled ? 'success' : 'info'" effect="light">{{
              row.enabled ? '启用' : '停用'
            }}</ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn v-if="hasAuth('update')" label="操作" width="90" fixed="right">
          <template #default="{ row }"
            ><ElButton link type="primary" @click="open(row)">编辑</ElButton></template
          >
        </ElTableColumn>
      </ElTable>
    </ElCard>

    <ElDialog
      v-model="visible"
      :title="form.id ? '编辑属性' : '新增属性'"
      width="min(520px, calc(100vw - 32px))"
    >
      <ElForm label-position="top" @submit.prevent="save">
        <ElFormItem label="属性名称" required
          ><ElInput v-model="form.name" maxlength="80"
        /></ElFormItem>
        <ElFormItem label="字段代码" required>
          <ElInput
            v-model="form.code"
            :disabled="form.id > 0"
            maxlength="40"
            placeholder="如 material_grade"
          />
        </ElFormItem>
        <ElFormItem label="字段类型" required>
          <ElSelect v-model="form.type" :disabled="form.id > 0">
            <ElOption
              v-for="(label, value) in typeLabels"
              :key="value"
              :label="label"
              :value="value"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem v-if="form.type === 'enum'" label="单选选项" required>
          <ElInput
            v-model="optionsText"
            type="textarea"
            :rows="3"
            placeholder="每行一个选项，已保存的选项只可追加"
          />
        </ElFormItem>
        <ElFormItem label="适用分类">
          <ElSelect v-model="form.category_id" filterable>
            <ElOption label="全部分类" :value="0" />
            <ElOption
              v-for="category in categories"
              :key="category.value"
              :label="category.label"
              :value="Number(category.value)"
            />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="排序"
          ><ElInputNumber v-model="form.sort" :min="0" :max="999999" :precision="0"
        /></ElFormItem>
        <div class="attribute-switches">
          <ElFormItem label="必填"><ElSwitch v-model="form.required" /></ElFormItem>
          <ElFormItem label="经销商可见"><ElSwitch v-model="form.dealer_visible" /></ElFormItem>
          <ElFormItem label="启用"><ElSwitch v-model="form.enabled" /></ElFormItem>
        </div>
      </ElForm>
      <template #footer>
        <ElButton @click="visible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" @click="save">保存属性</ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { Plus, Search } from '@element-plus/icons-vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchProductAttributes,
    saveProductAttribute,
    type ProductAttribute,
    type ProductOption
  } from '@/api/waimao/product'
  import { useAuth } from '@/hooks/core/useAuth'

  const { hasAuth } = useAuth()
  const typeLabels = { text: '文本', number: '数字', enum: '单选' }
  const defaults: ProductAttribute = {
    id: 0,
    name: '',
    code: '',
    type: 'text',
    options: [],
    category_id: 0,
    required: false,
    dealer_visible: false,
    enabled: true,
    sort: 100
  }
  const form = ref({ ...defaults })
  const rows = ref<ProductAttribute[]>([])
  const categories = ref<ProductOption[]>([])
  const categoryLabels = computed(
    () => new Map(categories.value.map(({ value, label }) => [Number(value), label]))
  )
  const optionsText = ref('')
  const keyword = ref('')
  const visible = ref(false)
  const loading = ref(false)
  const saving = ref(false)
  const filtered = computed(() => {
    const term = keyword.value.trim().toLowerCase()
    return rows.value.filter(
      (row) => row.name.toLowerCase().includes(term) || row.code.includes(term)
    )
  })

  async function load() {
    loading.value = true
    try {
      const result = await fetchProductAttributes()
      rows.value = result.items
      categories.value = result.categories
    } finally {
      loading.value = false
    }
  }

  function open(row = defaults) {
    form.value = { ...row }
    optionsText.value = row.options.join('\n')
    visible.value = true
  }

  async function save() {
    saving.value = true
    try {
      await saveProductAttribute({
        ...form.value,
        name: form.value.name.trim(),
        code: form.value.code.trim(),
        options:
          form.value.type === 'enum'
            ? optionsText.value
                .split('\n')
                .map((option) => option.trim())
                .filter(Boolean)
            : []
      })
      ElMessage.success('商品属性已保存')
      visible.value = false
      await load()
    } finally {
      saving.value = false
    }
  }

  onMounted(load)
</script>

<style scoped>
  .attribute-toolbar,
  .attribute-switches {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 20px;
  }
  .attribute-toolbar {
    justify-content: space-between;
  }
  .attribute-toolbar h2 {
    margin: 0;
    font-size: 18px;
  }
  .attribute-query {
    width: min(280px, 100%);
    margin-bottom: 14px;
  }
</style>
