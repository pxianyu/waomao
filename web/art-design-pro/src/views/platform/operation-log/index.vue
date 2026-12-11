<template>
  <div class="platform-page">
    <el-card shadow="never">
      <template #header>
        <div class="card-header">
          <span>操作日志</span>
          <el-button :loading="loading" @click="loadData">刷新</el-button>
        </div>
      </template>
      <div class="toolbar">
        <el-input
          v-model="query.keyword"
          clearable
          placeholder="搜索动作/对象"
          @keyup.enter="search"
        />
        <el-input-number
          v-model="query.tenantId"
          :min="0"
          controls-position="right"
          placeholder="租户ID"
        />
        <el-button :loading="loading" type="primary" @click="search">搜索</el-button>
        <el-button @click="resetSearch">重置</el-button>
      </div>
      <el-table v-loading="loading" :data="items" height="620">
        <el-table-column label="ID" prop="id" width="90" />
        <el-table-column label="管理员ID" prop="adminId" width="110" />
        <el-table-column label="租户ID" prop="tenantId" width="100" />
        <el-table-column label="动作" min-width="180" prop="action" />
        <el-table-column label="对象" min-width="120" prop="targetType" />
        <el-table-column label="对象ID" prop="targetId" width="100" />
        <el-table-column label="IP" min-width="130" prop="ip" />
        <el-table-column label="时间" min-width="180" prop="createdAt" />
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
  import { onMounted, reactive, ref } from 'vue'
  import { fetchPlatformOperationLogs } from '@/api/platform'

  defineOptions({ name: 'PlatformOperationLog' })

  const loading = ref(false)
  const items = ref<any[]>([])
  const total = ref(0)
  const query = reactive({
    page: 1,
    limit: 20,
    keyword: '',
    tenantId: undefined as number | undefined
  })

  const loadData = async () => {
    loading.value = true
    try {
      const data = await fetchPlatformOperationLogs(query)
      items.value = data.records || []
      total.value = data.total || 0
    } finally {
      loading.value = false
    }
  }

  const search = () => {
    query.page = 1
    loadData()
  }

  const resetSearch = () => {
    query.keyword = ''
    query.tenantId = undefined
    search()
  }

  onMounted(loadData)
</script>

<style scoped>
  .platform-page {
    padding: 16px;
  }

  .card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .toolbar {
    display: flex;
    gap: 12px;
    align-items: center;
    margin-bottom: 12px;
  }

  .toolbar .el-input {
    width: 260px;
  }

  .pagination {
    justify-content: flex-end;
    margin-top: 12px;
  }
</style>
