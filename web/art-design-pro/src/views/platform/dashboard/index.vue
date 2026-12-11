<template>
  <div class="platform-page">
    <el-row :gutter="12">
      <el-col v-for="item in statItems" :key="item.key" :xs="12" :sm="8" :md="6">
        <el-card class="stat-card" shadow="never">
          <div class="stat-label">{{ item.label }}</div>
          <div class="stat-value">{{ item.value }}</div>
        </el-card>
      </el-col>
    </el-row>

    <el-card class="mt-4" shadow="never">
      <template #header>
        <div class="card-header">
          <span>最近商户</span>
          <div class="header-actions">
            <el-button :loading="menuLoading" type="primary" @click="runMenu">更新菜单</el-button>
            <el-button :loading="loading" @click="loadData">刷新</el-button>
          </div>
        </div>
      </template>

      <el-table v-loading="loading" :data="dashboard.recentTenants || []" height="360">
        <el-table-column label="ID" prop="id" width="80" />
        <el-table-column label="商户名称" min-width="180" prop="name" />
        <el-table-column label="状态" prop="status" width="100">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'info'">
              {{ row.status === 1 ? '正常' : '禁用' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="套餐到期" min-width="180" prop="packageExpiredAt" />
        <el-table-column label="创建时间" min-width="180" prop="createdAt" />
      </el-table>
    </el-card>
  </div>
</template>

<script setup lang="ts">
  import { computed, onMounted, ref } from 'vue'
  import { ElMessage } from 'element-plus'
  import { fetchPlatformDashboard, fetchUpdatePlatformMenu } from '@/api/platform'

  defineOptions({ name: 'PlatformDashboard' })

  const loading = ref(false)
  const menuLoading = ref(false)
  const dashboard = ref<Record<string, any>>({})

  const statItems = computed(() => [
    { key: 'tenantCount', label: '商户总数', value: dashboard.value.tenantCount || 0 },
    { key: 'activeTenantCount', label: '正常商户', value: dashboard.value.activeTenantCount || 0 },
    { key: 'userCount', label: '用户人数', value: dashboard.value.userCount || 0 },
    { key: 'customerCount', label: '客户数量', value: dashboard.value.customerCount || 0 },
    { key: 'quotationCount', label: '报价数量', value: dashboard.value.quotationCount || 0 },
    { key: 'salesOrderCount', label: '销售订单', value: dashboard.value.salesOrderCount || 0 },
    {
      key: 'purchaseOrderCount',
      label: '采购订单',
      value: dashboard.value.purchaseOrderCount || 0
    },
    { key: 'shippingOrderCount', label: '出运单数', value: dashboard.value.shippingOrderCount || 0 }
  ])

  const loadData = async () => {
    loading.value = true
    try {
      dashboard.value = await fetchPlatformDashboard()
    } finally {
      loading.value = false
    }
  }

  const runMenu = async () => {
    menuLoading.value = true
    try {
      await fetchUpdatePlatformMenu()
      ElMessage.success('菜单更新完成')
    } finally {
      menuLoading.value = false
    }
  }

  onMounted(loadData)
</script>

<style scoped>
  .platform-page {
    padding: 16px;
  }

  .stat-card {
    margin-bottom: 12px;
  }

  .stat-label {
    color: var(--el-text-color-secondary);
    font-size: 13px;
  }

  .stat-value {
    margin-top: 8px;
    font-size: 26px;
    font-weight: 700;
  }

  .card-header,
  .header-actions {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
  }
</style>
