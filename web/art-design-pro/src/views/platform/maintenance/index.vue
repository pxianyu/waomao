<template>
  <div class="platform-page">
    <el-card shadow="never">
      <template #header>运维工具</template>
      <div class="actions">
        <el-button :loading="dbLoading" @click="loadDatabaseStatus">检查数据库</el-button>
        <el-button :loading="dbUpdateLoading" type="warning" @click="runDatabase">
          初始化数据表
        </el-button>
        <el-button :loading="menuLoading" type="primary" @click="runMenu">更新菜单</el-button>
      </div>
      <el-input v-model="resultText" class="result" readonly :rows="18" type="textarea" />
    </el-card>
  </div>
</template>

<script setup lang="ts">
  import { ref } from 'vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchPlatformDatabaseStatus,
    fetchUpdatePlatformDatabase,
    fetchUpdatePlatformMenu
  } from '@/api/platform'

  defineOptions({ name: 'PlatformMaintenance' })

  const dbLoading = ref(false)
  const dbUpdateLoading = ref(false)
  const menuLoading = ref(false)
  const resultText = ref('')

  const formatResult = (result: unknown) => {
    resultText.value = JSON.stringify(result, null, 2)
  }

  const runMenu = async () => {
    menuLoading.value = true
    try {
      formatResult(await fetchUpdatePlatformMenu())
      ElMessage.success('菜单更新完成')
    } finally {
      menuLoading.value = false
    }
  }

  const runDatabase = async () => {
    await ElMessageBox.confirm('将安装缺失的数据表并发布后台菜单，是否继续？', '初始化数据表', {
      type: 'warning'
    })
    dbUpdateLoading.value = true
    try {
      formatResult(await fetchUpdatePlatformDatabase())
      ElMessage.success('数据表初始化完成')
    } finally {
      dbUpdateLoading.value = false
    }
  }

  const loadDatabaseStatus = async () => {
    dbLoading.value = true
    try {
      formatResult(await fetchPlatformDatabaseStatus())
      ElMessage.success('数据库状态检查完成')
    } finally {
      dbLoading.value = false
    }
  }
</script>

<style scoped>
  .platform-page {
    padding: 16px;
  }

  .actions {
    display: flex;
    gap: 12px;
  }

  .result {
    margin-top: 16px;
  }
</style>
