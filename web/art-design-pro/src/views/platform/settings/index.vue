<template>
  <div class="platform-page">
    <el-card shadow="never">
      <template #header>系统设置</template>
      <el-form label-width="140px" style="max-width: 720px">
        <el-form-item label="默认体验套餐ID">
          <el-select
            v-model="form.default_trial_package_id"
            filterable
            placeholder="请选择体验套餐"
          >
            <el-option
              v-for="item in packageOptions"
              :key="item.id"
              :label="item.name"
              :value="String(item.id)"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="默认体验天数">
          <el-input v-model="form.default_trial_days" />
        </el-form-item>
        <el-form-item label="开放注册">
          <el-switch v-model="registerEnabled" />
        </el-form-item>
        <el-form-item label="销售联系方式">
          <el-input v-model="form.sales_contact" />
        </el-form-item>
        <el-form-item label="运维公告">
          <el-input v-model="form.maintenance_notice" type="textarea" />
        </el-form-item>
        <el-form-item>
          <el-button :disabled="loading" :loading="saving" type="primary" @click="save"
            >保存</el-button
          >
          <el-button :loading="loading" @click="loadData">刷新</el-button>
        </el-form-item>
      </el-form>
    </el-card>
  </div>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue'
  import { ElMessage } from 'element-plus'
  import {
    fetchPlatformPackages,
    fetchPlatformSettings,
    fetchSavePlatformSettings
  } from '@/api/platform'

  defineOptions({ name: 'PlatformSettings' })

  const loading = ref(false)
  const saving = ref(false)
  const packageOptions = ref<any[]>([])
  const form = reactive<Record<string, string>>({
    default_trial_package_id: '',
    default_trial_days: '14',
    register_enabled: '1',
    sales_contact: '',
    maintenance_notice: ''
  })

  const registerEnabled = computed({
    get: () => form.register_enabled === '1',
    set: (value: boolean) => {
      form.register_enabled = value ? '1' : '0'
    }
  })

  const loadData = async () => {
    loading.value = true
    try {
      const [settings, packages] = await Promise.all([
        fetchPlatformSettings(),
        fetchPlatformPackages({ page: 1, limit: 200 })
      ])
      Object.assign(form, settings)
      packageOptions.value = packages.options || packages.records || []
    } finally {
      loading.value = false
    }
  }

  const save = async () => {
    if (loading.value) {
      ElMessage.warning('设置加载完成后再保存')
      return
    }
    if (!form.default_trial_package_id) {
      ElMessage.warning('请选择默认体验套餐')
      return
    }
    saving.value = true
    try {
      await fetchSavePlatformSettings(form)
      ElMessage.success('设置已保存')
    } finally {
      saving.value = false
    }
  }

  onMounted(loadData)
</script>

<style scoped>
  .platform-page {
    padding: 16px;
  }
</style>
