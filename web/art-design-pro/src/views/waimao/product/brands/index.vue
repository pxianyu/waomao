<template>
  <div class="art-full-height">
    <ElCard shadow="never">
      <template #header>
        <div class="brand-toolbar">
          <h2>商品品牌</h2>
          <ElButton v-if="hasAuth('create')" type="primary" :icon="Plus" @click="edit()">
            新增品牌
          </ElButton>
        </div>
      </template>
      <ElForm inline @submit.prevent="search">
        <ElFormItem label="品牌名称">
          <ElInput v-model="keyword" clearable placeholder="搜索品牌名称" @clear="search" />
        </ElFormItem>
        <ElFormItem>
          <ElButton native-type="submit" :icon="Search">查询</ElButton>
          <ElButton @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>
      <ElTable v-loading="loading" :data="rows" row-key="id" empty-text="暂无商品品牌">
        <ElTableColumn prop="name" label="品牌名称" min-width="180" />
        <ElTableColumn label="关联商品数" min-width="120">
          <template #default="{ row }">
            <ElButton
              v-if="canViewProducts && row.product_count > 0"
              type="primary"
              link
              @click="router.push({ name: 'DmsProducts', query: { brand_id: row.id } })"
            >
              {{ row.product_count }}
            </ElButton>
            <span v-else>{{ row.product_count }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="sku_count" label="关联 SKU 数" min-width="120" />
        <ElTableColumn v-if="hasAuth('update') || hasAuth('delete')" label="操作" width="130">
          <template #default="{ row }">
            <ElButton v-if="hasAuth('update')" type="primary" link @click="edit(row)"
              >编辑</ElButton
            >
            <ElButton
              v-if="hasAuth('delete')"
              type="danger"
              link
              :disabled="row.sku_count > 0"
              @click="remove(row)"
            >
              删除
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>
      <ElPagination
        v-model:current-page="page"
        class="brand-pagination"
        layout="total, prev, pager, next"
        :total="total"
        :page-size="20"
        @current-change="load"
      />
    </ElCard>
    <ElDialog v-model="visible" :title="editingId ? '编辑品牌' : '新增品牌'" width="420px">
      <ElForm label-position="top" @submit.prevent="save">
        <ElFormItem label="品牌名称" required>
          <ElInput v-model="name" maxlength="120" />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="visible = false">取消</ElButton>
        <ElButton type="primary" :loading="saving" :disabled="!name.trim()" @click="save">
          保存品牌
        </ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { Plus, Search } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    deleteProductBrand,
    fetchProductBrands,
    saveProductBrand,
    type ProductBrand
  } from '@/api/waimao/product'
  import { useAuth } from '@/hooks/core/useAuth'
  import { useUserStore } from '@/store/modules/user'

  const { hasAuth } = useAuth()
  const router = useRouter()
  const user = useUserStore()
  const canViewProducts = computed(() => user.info.permissions?.includes('waimao.menu.DmsProducts'))
  const rows = ref<ProductBrand[]>([])
  const page = ref(1)
  const total = ref(0)
  const keyword = ref('')
  const submittedKeyword = ref('')
  const loading = ref(false)
  const saving = ref(false)
  const visible = ref(false)
  const editingId = ref<number>()
  const name = ref('')

  async function load() {
    loading.value = true
    try {
      const result = await fetchProductBrands(page.value, 20, submittedKeyword.value)
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function search() {
    submittedKeyword.value = keyword.value.trim()
    page.value = 1
    void load()
  }

  function reset() {
    keyword.value = ''
    search()
  }

  function edit(row?: ProductBrand) {
    editingId.value = row?.id
    name.value = row?.name ?? ''
    visible.value = true
  }

  async function save() {
    if (!name.value.trim() || saving.value) return
    saving.value = true
    try {
      await saveProductBrand(name.value.trim(), editingId.value)
      visible.value = false
      ElMessage.success('商品品牌已保存')
      await load()
    } finally {
      saving.value = false
    }
  }

  async function remove(row: ProductBrand) {
    const confirmed = await ElMessageBox.confirm(`删除品牌「${row.name}」？`, '删除品牌', {
      type: 'warning'
    }).then(
      () => true,
      () => false
    )
    if (!confirmed) return
    await deleteProductBrand(row.id)
    if (rows.value.length === 1 && page.value > 1) page.value -= 1
    ElMessage.success('商品品牌已删除')
    await load()
  }

  onMounted(load)
</script>

<style scoped>
  .brand-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }

  .brand-pagination {
    justify-content: flex-end;
    margin-top: 16px;
  }
</style>
