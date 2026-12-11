<template>
  <div v-if="isPlatformIdentity()" class="platform-page">
    <el-card shadow="never">
      <template #header>
        <div class="card-header">
          <span>选择商户</span>
          <el-button type="primary" @click="router.push('/platform/dashboard')">平台管理</el-button>
        </div>
      </template>

      <div class="toolbar">
        <el-input
          v-model="query.keyword"
          clearable
          placeholder="搜索商户名称/编码/联系人"
          @keyup.enter="loadData"
        />
        <el-button :loading="loading" type="primary" @click="loadData">搜索</el-button>
      </div>

      <el-table v-loading="loading" :data="items" height="560">
        <el-table-column label="ID" prop="id" width="80" />
        <el-table-column label="商户名称" min-width="180" prop="name" />
        <el-table-column label="编码" min-width="140" prop="code" />
        <el-table-column label="套餐" min-width="140" prop="packageName" />
        <el-table-column label="状态" prop="status" width="100">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'info'">
              {{ row.status === 1 ? '正常' : '禁用' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column fixed="right" label="操作" width="140">
          <template #default="{ row }">
            <el-button
              :loading="enteringId === row.id"
              link
              type="primary"
              @click="enterTenant(row)"
            >
              进入商户
            </el-button>
          </template>
        </el-table-column>
      </el-table>

      <el-pagination
        v-model:current-page="query.page"
        v-model:page-size="query.limit"
        class="pagination"
        layout="total, sizes, prev, pager, next"
        :total="total"
        @current-change="loadData"
        @size-change="loadData"
      />
    </el-card>
  </div>
</template>

<script setup lang="ts">
  import { nextTick, onMounted, reactive, ref } from 'vue'
  import { useRouter } from 'vue-router'
  import { ElMessage } from 'element-plus'
  import { fetchImpersonatePlatformTenant, fetchPlatformTenants } from '@/api/platform'
  import { useUserStore } from '@/store/modules/user'

  defineOptions({ name: 'PlatformSelector' })

  const router = useRouter()
  const userStore = useUserStore()
  const loading = ref(false)
  const enteringId = ref<number | null>(null)
  const items = ref<any[]>([])
  const total = ref(0)
  const query = reactive({ page: 1, limit: 20, keyword: '' })
  const isPlatformIdentity = () => userStore.identityType === 'platform_admin'

  const loadData = async () => {
    if (!isPlatformIdentity()) return
    loading.value = true
    try {
      const data = await fetchPlatformTenants(query)
      if (!isPlatformIdentity()) return
      items.value = data.records || []
      total.value = data.total || 0
    } finally {
      loading.value = false
    }
  }

  const enterTenant = async (row: any) => {
    if (!isPlatformIdentity()) return
    enteringId.value = row.id
    try {
      const session = await fetchImpersonatePlatformTenant(row.id)
      if (!isPlatformIdentity()) return
      userStore.switchToMerchantImpersonation(session)
      await nextTick()
      ElMessage.success('已进入商户系统')
      await router.replace(session.defaultRoute)
    } finally {
      enteringId.value = null
    }
  }

  onMounted(loadData)
</script>

<style scoped>
  .platform-page {
    padding: 16px;
  }

  .card-header,
  .toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
  }

  .toolbar {
    justify-content: flex-start;
    margin-bottom: 12px;
  }

  .toolbar .el-input {
    width: 320px;
  }

  .pagination {
    justify-content: flex-end;
    margin-top: 12px;
  }
</style>
