<template>
  <section class="waimao-operation-log-page">
    <div class="page-panel">
      <div class="page-head">
        <div>
          <h1>操作记录</h1>
          <p>{{ total }} 条记录</p>
        </div>
        <ElButton :icon="Refresh" :loading="loading" @click="loadRows">刷新</ElButton>
      </div>

      <ElForm class="filters" :inline="true" :model="filters">
        <ElFormItem label="关键词">
          <ElInput
            v-model="filters.keyword"
            clearable
            placeholder="操作人、动作或对象"
            @keyup.enter="reload"
          />
        </ElFormItem>
        <ElFormItem>
          <ElButton type="primary" :icon="Search" @click="reload">查询</ElButton>
          <ElButton :icon="Refresh" @click="reset">重置</ElButton>
        </ElFormItem>
      </ElForm>

      <ElTable v-loading="loading" :data="rows" row-key="id" height="590">
        <template #empty>
          <WaimaoPageState
            :type="errorMessage ? 'error' : 'empty'"
            :description="errorMessage"
            @retry="loadRows"
          />
        </template>
        <ElTableColumn prop="created_at" label="时间" width="180" />
        <ElTableColumn prop="operator" label="操作人" width="150" show-overflow-tooltip />
        <ElTableColumn prop="action" label="动作" min-width="220" show-overflow-tooltip />
        <ElTableColumn prop="content" label="内容" min-width="220" show-overflow-tooltip />
        <ElTableColumn prop="result" label="结果" width="100">
          <template #default="{ row }">
            <ElTag :type="row.result === 'SUCCESS' ? 'success' : 'danger'">
              {{ row.result === 'SUCCESS' ? '成功' : '失败' }}
            </ElTag>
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
  </section>
</template>

<script setup lang="ts">
  import { Refresh, Search } from '@element-plus/icons-vue'
  import { fetchOperationLogs, type OperationLogItem } from '@/api/waimao/operation-log'
  import WaimaoPageState from '@/components/waimao/WaimaoPageState.vue'
  import { useWaimaoPage } from '@/hooks/waimao/useWaimaoPage'

  defineOptions({ name: 'WaimaoOperationLogs' })

  const filters = reactive<Record<string, string>>({ keyword: '' })
  const { page, rows, total, loading, errorMessage, loadRows, reload, reset } = useWaimaoPage<
    OperationLogItem,
    Record<string, string>
  >({
    filters,
    fetcher: fetchOperationLogs,
    resetFilters: () => {
      filters.keyword = ''
    }
  })

  onMounted(loadRows)
</script>

<style lang="scss" scoped>
  .waimao-operation-log-page {
    padding: 18px;
  }

  .page-panel {
    padding: 18px;
    background: var(--art-main-bg-color);
    border: 1px solid var(--art-border-color);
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
    color: var(--art-text-gray-900);
  }

  .page-head p {
    margin: 6px 0 0;
    font-size: 13px;
    color: var(--art-gray-500);
  }

  .filters {
    margin-bottom: 14px;
  }

  .pager {
    display: flex;
    justify-content: flex-end;
    margin-top: 14px;
  }
</style>
