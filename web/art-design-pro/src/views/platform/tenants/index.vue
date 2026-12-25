<template>
  <div v-if="isPlatformIdentity()" class="platform-page">
    <el-card shadow="never">
      <template #header>
        <div class="card-header">
          <span>租户管理</span>
          <el-button type="primary" @click="openForm()">新增租户</el-button>
        </div>
      </template>

      <div class="toolbar">
        <el-input
          v-model="query.keyword"
          clearable
          placeholder="搜索名称/编码/联系人"
          @keyup.enter="loadData"
        />
        <el-select v-model="query.status" clearable placeholder="状态" style="width: 130px">
          <el-option label="正常" :value="1" />
          <el-option label="禁用" :value="0" />
        </el-select>
        <el-button :loading="loading" type="primary" @click="loadData">搜索</el-button>
      </div>

      <el-table v-loading="loading" :data="items" height="560">
        <el-table-column label="ID" prop="id" width="80" />
        <el-table-column label="商户名称" min-width="180" prop="name" />
        <el-table-column label="编码" min-width="130" prop="code" />
        <el-table-column label="联系人" min-width="120" prop="contactName" />
        <el-table-column label="手机号" min-width="140" prop="contactMobile" />
        <el-table-column label="套餐" min-width="140" prop="packageName" />
        <el-table-column label="到期时间" min-width="195">
          <template #default="{ row }"
            >{{ row.packageExpiredAt || '—' }}
            <el-tag v-if="expiry(row.packageExpiredAt)" type="warning">{{
              expiry(row.packageExpiredAt)
            }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="状态" prop="status" width="100">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'info'">
              {{ row.status === 1 ? '正常' : '禁用' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column fixed="right" label="操作" width="280">
          <template #default="{ row }">
            <el-button link type="primary" @click="openForm(row)">编辑</el-button>
            <el-button link type="primary" @click="openPackage(row)">续费 / 改套餐</el-button>
            <el-button link type="primary" @click="openPassword(row)">重置密码</el-button>
            <el-button
              :loading="enteringId === row.id"
              link
              type="primary"
              @click="enterTenant(row)"
            >
              进入
            </el-button>
            <el-button
              :loading="statusChangingId === row.id"
              link
              type="danger"
              @click="toggleStatus(row)"
            >
              {{ row.status === 1 ? '禁用' : '启用' }}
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

    <el-dialog v-model="formVisible" :title="form.id ? '编辑租户' : '新增租户'" width="560px">
      <el-form label-width="96px">
        <el-form-item label="商户名称"><el-input v-model="form.name" /></el-form-item>
        <el-form-item label="编码"><el-input v-model="form.code" /></el-form-item>
        <el-form-item label="联系人"><el-input v-model="form.contactName" /></el-form-item>
        <el-form-item label="手机号"><el-input v-model="form.contactMobile" /></el-form-item>
        <el-form-item label="邮箱"><el-input v-model="form.contactEmail" /></el-form-item>
        <template v-if="!form.id">
          <el-form-item label="开通套餐">
            <el-select
              v-model="form.packageId"
              clearable
              filterable
              placeholder="留空使用平台默认体验套餐"
            >
              <el-option
                v-for="item in packageOptions"
                :key="item.id"
                :label="item.name"
                :value="item.id"
                :disabled="item.status !== 1"
              >
                {{ item.name }} · {{ item.durationDays > 0 ? item.durationDays + ' 天' : '长期' }}
                {{ item.status !== 1 ? '（停用）' : '' }}
              </el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="管理员账号">
            <el-input v-model="form.adminUsername" placeholder="不填则按商户编码自动生成" />
          </el-form-item>
          <el-form-item label="初始密码">
            <el-input
              v-model="form.adminPassword"
              placeholder="不填则使用 Tenant@123456"
              show-password
              type="password"
            />
          </el-form-item>
        </template>
      </el-form>
      <template #footer>
        <el-button @click="formVisible = false">取消</el-button>
        <el-button :loading="saving" type="primary" @click="saveTenant">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="packageVisible" title="续费 / 改套餐" width="min(520px, 95%)">
      <el-alert v-if="impact" :title="impact" :closable="false" type="warning" class="mb-4" />
      <el-form label-width="96px">
        <el-form-item label="套餐">
          <el-select
            v-model="packageForm.packageId"
            filterable
            placeholder="请选择套餐"
            @change="packageForm.packageExpiredAt = ''"
          >
            <el-option
              v-for="item in packageOptions"
              :key="item.id"
              :label="item.name"
              :value="item.id"
              :disabled="item.status !== 1"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="到期时间">
          <el-date-picker
            v-model="packageForm.packageExpiredAt"
            type="datetime"
            value-format="YYYY-MM-DD HH:mm:ss"
            placeholder="留空按套餐天数自动计算"
            style="width: 100%"
          />
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="packageForm.remark" type="textarea" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="packageVisible = false">取消</el-button>
        <el-button
          :disabled="checkingImpact"
          :loading="packageSaving"
          type="primary"
          @click="savePackage"
          >保存</el-button
        >
      </template>
    </el-dialog>

    <el-dialog v-model="passwordVisible" title="重置管理员密码" width="420px">
      <el-form label-width="96px">
        <el-form-item label="商户">
          <el-input :model-value="passwordForm.tenantName" disabled />
        </el-form-item>
        <el-form-item label="新密码">
          <el-input v-model="passwordForm.password" show-password type="password" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="passwordVisible = false">取消</el-button>
        <el-button :loading="passwordSaving" type="primary" @click="savePassword">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
  import { computed, nextTick, watch, onMounted, reactive, ref } from 'vue'
  import { useRouter } from 'vue-router'
  import { ElMessage } from 'element-plus'
  import {
    fetchChangePlatformTenantPackage,
    fetchImpersonatePlatformTenant,
    fetchPlatformPackages,
    fetchPlatformPackagePermissions,
    fetchPlatformTenants,
    fetchResetPlatformTenantPassword,
    fetchSavePlatformTenant,
    fetchUpdatePlatformTenantStatus,
    type PlatformTenantForm
  } from '@/api/platform'
  import { useUserStore } from '@/store/modules/user'

  defineOptions({ name: 'PlatformTenants' })

  const router = useRouter()
  const userStore = useUserStore()
  const loading = ref(false)
  const saving = ref(false)
  const packageSaving = ref(false)
  const passwordSaving = ref(false)
  const enteringId = ref<number | null>(null)
  const statusChangingId = ref<number | null>(null)
  const items = ref<any[]>([])
  const packageOptions = ref<any[]>([])
  const total = ref(0)
  const query = reactive({ page: 1, limit: 20, keyword: '', status: '' as string | number })
  const formVisible = ref(false)
  const packageVisible = ref(false)
  const passwordVisible = ref(false)
  const form = reactive<PlatformTenantForm>({ name: '' })
  const packageForm = reactive({ id: 0, packageId: 0, packageExpiredAt: '', remark: '' })
  const passwordForm = reactive({ id: 0, tenantName: '', password: '' })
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

  const loadPackageOptions = async () => {
    if (!isPlatformIdentity()) return
    const data = await fetchPlatformPackages({ page: 1, limit: 200 })
    if (!isPlatformIdentity()) return
    packageOptions.value = data.options || data.records || []
  }

  const openForm = (row?: any) => {
    Object.keys(form).forEach((key) => Reflect.deleteProperty(form, key))
    Object.assign(form, {
      id: row?.id,
      name: row?.name || '',
      code: row?.code || '',
      contactName: row?.contactName || '',
      contactMobile: row?.contactMobile || '',
      contactEmail: row?.contactEmail || '',
      adminUsername: '',
      adminPassword: ''
    })
    formVisible.value = true
  }

  const saveTenant = async () => {
    saving.value = true
    try {
      await fetchSavePlatformTenant(form)
      formVisible.value = false
      ElMessage.success(form.id ? '租户已保存' : '租户已保存，默认管理员已创建')
      await loadData()
    } finally {
      saving.value = false
    }
  }

  const originalPackage = ref(0)
  const checkingImpact = ref(false)
  const impact = ref('')
  function expiry(value?: string) {
    if (!value) return ''
    const days = (Date.parse(value.replace(' ', 'T')) - Date.now()) / 86400000
    return days <= 0 ? '已到期' : days <= 7 ? '7 天内到期' : ''
  }
  const targetPackage = computed(() => (packageVisible.value ? packageForm.packageId : 0))
  watch(targetPackage, async (target, _, cleanup) => {
    let active = true
    cleanup(() => {
      active = false
    })
    impact.value = ''
    checkingImpact.value = false
    if (!originalPackage.value || !target || target === originalPackage.value) return
    checkingImpact.value = true
    try {
      const [before, after] = await Promise.all(
        [originalPackage.value, target].map((id) => fetchPlatformPackagePermissions(id))
      )
      if (!active) return
      const removed: string[] = []
      for (const menu of before.catalog.menus.flatMap((group) => group.children)) {
        if (!before.checked.includes(menu.meta.authMark)) continue
        if (!after.checked.includes(menu.meta.authMark)) {
          removed.push(menu.meta.title)
          continue
        }
        for (const action of menu.actions) {
          if (
            before.checkedActions.includes(action.authMark) &&
            !after.checkedActions.includes(action.authMark)
          )
            removed.push(menu.meta.title + ' · ' + action.title)
        }
      }
      impact.value = removed.length
        ? '新套餐将移除以下权限：' + removed.join('、')
        : '新套餐未减少已选菜单及操作权限'
    } catch {
      if (active) impact.value = '暂时无法比对套餐权限，请先核对套餐配置'
    } finally {
      if (active) checkingImpact.value = false
    }
  })
  const openPackage = async (row: any) => {
    if (packageOptions.value.length === 0) {
      await loadPackageOptions()
    }
    originalPackage.value = row.packageId || 0
    Object.assign(packageForm, {
      id: row.id,
      packageId: row.packageId || undefined,
      packageExpiredAt: row.packageExpiredAt || '',
      remark: ''
    })
    packageVisible.value = true
  }

  const savePackage = async () => {
    packageSaving.value = true
    try {
      await fetchChangePlatformTenantPackage(packageForm)
      packageVisible.value = false
      ElMessage.success('套餐已更新')
      await loadData()
    } finally {
      packageSaving.value = false
    }
  }

  const openPassword = (row: any) => {
    Object.assign(passwordForm, {
      id: row.id,
      tenantName: row.name || '',
      password: ''
    })
    passwordVisible.value = true
  }

  const savePassword = async () => {
    const password = passwordForm.password.trim()
    if (password.length < 8) {
      ElMessage.warning('管理员密码至少 8 位')
      return
    }
    passwordSaving.value = true
    try {
      const result = await fetchResetPlatformTenantPassword(passwordForm.id, password)
      passwordVisible.value = false
      ElMessage.success(`管理员 ${result.username || ''} 密码已重置`)
    } finally {
      passwordSaving.value = false
    }
  }

  const toggleStatus = async (row: any) => {
    statusChangingId.value = row.id
    try {
      await fetchUpdatePlatformTenantStatus(row.id, row.status === 1 ? 0 : 1)
      ElMessage.success('状态已更新')
      await loadData()
    } finally {
      statusChangingId.value = null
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

  onMounted(() => {
    loadData()
    loadPackageOptions()
  })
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
    width: 280px;
  }

  .pagination {
    justify-content: flex-end;
    margin-top: 12px;
  }
</style>
