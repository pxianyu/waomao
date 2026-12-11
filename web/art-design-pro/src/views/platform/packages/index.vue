<template>
  <div class="platform-page">
    <el-card shadow="never">
      <template #header>
        <div class="card-header">
          <h1 class="text-xl font-semibold">套餐管理</h1>
          <el-button type="primary" @click="openForm()">新增套餐</el-button>
        </div>
      </template>

      <div class="toolbar">
        <el-input
          v-model="query.keyword"
          clearable
          placeholder="搜索套餐名称/编码"
          @keyup.enter="loadData"
        />
        <el-button :loading="loading" type="primary" @click="loadData">搜索</el-button>
      </div>

      <el-table v-loading="loading" :data="items" height="560">
        <el-table-column label="ID" prop="id" width="80" />
        <el-table-column label="套餐名称" min-width="160" prop="name" />
        <el-table-column label="编码" min-width="130" prop="code" />
        <el-table-column label="天数" prop="durationDays" width="90" />
        <el-table-column label="价格" prop="price" width="100" />
        <el-table-column label="菜单数" prop="permissionCount" width="100" />
        <el-table-column label="状态" prop="status" width="100">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'info'">
              {{ row.status === 1 ? '启用' : '禁用' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column fixed="right" label="操作" width="220">
          <template #default="{ row }">
            <el-button link type="primary" @click="openForm(row)">编辑</el-button>
            <el-button link type="primary" @click="openPermission(row)">菜单授权</el-button>
            <el-button
              :loading="deletingId === row.id"
              link
              type="danger"
              @click="deletePackage(row)"
            >
              删除
            </el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="formVisible" :title="form.id ? '编辑套餐' : '新增套餐'" width="560px">
      <el-form label-width="96px">
        <el-form-item label="套餐名称">
          <el-input v-model="form.name" />
        </el-form-item>
        <el-form-item label="编码">
          <el-input v-model="form.code" />
        </el-form-item>
        <el-form-item label="使用天数">
          <el-input-number v-model="form.durationDays" :min="0" />
        </el-form-item>
        <el-form-item label="体验套餐">
          <el-switch v-model="isTrial" />
        </el-form-item>
        <el-form-item label="启用状态">
          <el-switch v-model="isEnabled" />
        </el-form-item>
        <el-form-item label="价格">
          <el-input-number v-model="form.price" :min="0" :precision="2" />
        </el-form-item>
        <el-form-item label="排序">
          <el-input-number v-model="form.sort" :min="0" />
        </el-form-item>
        <el-form-item label="说明">
          <el-input v-model="form.description" type="textarea" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="formVisible = false">取消</el-button>
        <el-button :loading="saving" type="primary" @click="savePackage">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog
      v-model="permissionVisible"
      :title="`菜单授权 · ${currentPackageName}`"
      class="package-permission-dialog"
      width="min(1120px, calc(100vw - 24px))"
      top="3dvh"
      :close-on-click-modal="false"
      :close-on-press-escape="!permissionSaving"
      :show-close="!permissionSaving"
      destroy-on-close
    >
      <div class="permission-toolbar">
        <ElInput
          v-model="permissionKeyword"
          aria-label="搜索权限"
          placeholder="搜索分组、菜单或操作"
          :disabled="permissionSaving"
          clearable
        />
        <span aria-live="polite">已选 {{ selectedMenus.length }} / {{ menuCount }} 个菜单</span>
      </div>
      <div class="permission-layout" :aria-busy="permissionSaving">
        <nav v-if="!searching" class="permission-navigation" aria-label="菜单分组">
          <button
            v-for="group in permissionGroups"
            :key="group.name"
            type="button"
            :aria-pressed="activeGroup === group.name"
            :disabled="permissionSaving"
            @click="activeGroup = group.name"
          >
            <ArtSvgIcon :icon="group.meta.icon" aria-hidden="true" />
            <span>{{ group.meta.title }}</span>
            <span class="permission-count">
              {{
                group.children.filter((menu) => checkedMenus.includes(menu.meta.authMark)).length
              }}/{{ group.children.length }}
            </span>
          </button>
        </nav>
        <div :key="activeGroup" class="permission-groups">
          <fieldset v-for="group in visibleGroups" :key="group.name">
            <legend>
              <ElCheckbox
                :disabled="permissionSaving"
                :model-value="
                  group.children.every((menu) => checkedMenus.includes(menu.meta.authMark))
                "
                :indeterminate="
                  group.children.some((menu) => checkedMenus.includes(menu.meta.authMark)) &&
                  !group.children.every((menu) => checkedMenus.includes(menu.meta.authMark))
                "
                @change="toggleGroup(group, Boolean($event))"
              >
                {{
                  searching ? `${group.meta.title} · 匹配菜单` : `${group.meta.title} · 全组选菜单`
                }}
              </ElCheckbox>
            </legend>
            <div v-for="menu in group.children" :key="menu.name" class="permission-row">
              <ElCheckbox
                :disabled="permissionSaving"
                :model-value="checkedMenus.includes(menu.meta.authMark)"
                @change="toggleMenu(menu.meta.authMark, Boolean($event))"
              >
                {{ menu.meta.title }}
              </ElCheckbox>
              <div class="permission-buttons" :aria-label="`${menu.meta.title}操作`" role="group">
                <ElCheckbox
                  v-for="action in menu.actions"
                  :key="action.authMark"
                  :model-value="
                    checkedMenus.includes(menu.meta.authMark) &&
                    (requiredActions.has(action.authMark) ||
                      checkedActions.includes(action.authMark))
                  "
                  :disabled="
                    permissionSaving ||
                    !checkedMenus.includes(menu.meta.authMark) ||
                    requiredActions.has(action.authMark)
                  "
                  @change="toggleAction(action.authMark, Boolean($event))"
                >
                  {{ action.title }}
                  <small
                    v-if="action.required || requiredActions.has(action.authMark)"
                    class="permission-required"
                  >
                    必需
                  </small>
                </ElCheckbox>
              </div>
            </div>
          </fieldset>
          <ElEmpty
            v-if="visibleGroups.length === 0"
            description="没有找到匹配的权限"
            :image-size="64"
          />
        </div>
      </div>
      <template #footer>
        <ElButton :disabled="permissionSaving" @click="permissionVisible = false">取消</ElButton>
        <ElButton :loading="permissionSaving" type="primary" @click="savePermissions">
          保存授权
        </ElButton>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDeletePlatformPackage,
    fetchPlatformPackagePermissions,
    fetchPlatformPackages,
    fetchSavePlatformPackage,
    fetchSavePlatformPackagePermissions,
    type PlatformPermissionCatalog,
    type PlatformPackageForm
  } from '@/api/platform'

  defineOptions({ name: 'PlatformPackages' })

  const loading = ref(false)
  const saving = ref(false)
  const permissionSaving = ref(false)
  const deletingId = ref<number | null>(null)
  const items = ref<any[]>([])
  const query = reactive({ page: 1, limit: 100, keyword: '' })
  const formVisible = ref(false)
  const permissionVisible = ref(false)
  const currentPackageId = ref(0)
  const currentPackageName = ref('')
  const permissionGroups = ref<PlatformPermissionCatalog['menus']>([])
  const activeGroup = ref('')
  const checkedMenus = ref<string[]>([])
  const checkedActions = ref<string[]>([])
  const menuCount = computed(() =>
    permissionGroups.value.reduce((count, group) => count + group.children.length, 0)
  )
  const selectedMenus = computed(() =>
    permissionGroups.value
      .flatMap((group) => group.children)
      .filter((menu) => checkedMenus.value.includes(menu.meta.authMark))
  )
  const requiredActions = computed(
    () =>
      new Set(
        selectedMenus.value.flatMap((menu) =>
          menu.actions.filter((action) => action.required).map((action) => action.authMark)
        )
      )
  )
  const permissionKeyword = ref('')
  const searching = computed(() => Boolean(permissionKeyword.value.trim()))
  const visibleGroups = computed(() => {
    const keyword = permissionKeyword.value.trim().toLowerCase()
    if (!keyword) return permissionGroups.value.filter((group) => group.name === activeGroup.value)
    return permissionGroups.value
      .map((group) => ({
        ...group,
        children: group.children.filter((menu) =>
          [group.meta.title, menu.meta.title, ...menu.actions.map((action) => action.title)].some(
            (value) => value.toLowerCase().includes(keyword)
          )
        )
      }))
      .filter((group) => group.children.length)
  })
  const form = reactive<PlatformPackageForm>({
    name: '',
    code: '',
    durationDays: 30,
    price: 0,
    status: 1,
    sort: 100
  })

  const isTrial = computed({
    get: () => form.isTrial === 1,
    set: (value: boolean) => {
      form.isTrial = value ? 1 : 0
    }
  })

  const isEnabled = computed({
    get: () => form.status !== 0,
    set: (value: boolean) => {
      form.status = value ? 1 : 0
    }
  })

  const loadData = async () => {
    loading.value = true
    try {
      const data = await fetchPlatformPackages(query)
      items.value = data.records || []
    } finally {
      loading.value = false
    }
  }

  const openForm = (row?: any) => {
    Object.assign(form, {
      id: row?.id,
      name: row?.name || '',
      code: row?.code || '',
      description: row?.description || '',
      durationDays: row?.durationDays ?? 30,
      isTrial: row?.isTrial ?? 0,
      price: Number(row?.price ?? 0),
      status: row?.status ?? 1,
      sort: row?.sort ?? 100
    })
    formVisible.value = true
  }

  const savePackage = async () => {
    saving.value = true
    try {
      await fetchSavePlatformPackage(form)
      formVisible.value = false
      ElMessage.success('套餐已保存')
      await loadData()
    } finally {
      saving.value = false
    }
  }

  const deletePackage = async (row: any) => {
    await ElMessageBox.confirm('确认删除或停用该套餐？', '提示')
    deletingId.value = row.id
    try {
      await fetchDeletePlatformPackage(row.id)
      ElMessage.success('套餐已处理')
      await loadData()
    } finally {
      deletingId.value = null
    }
  }

  const openPermission = async (row: { id: number; name: string }) => {
    const data = await fetchPlatformPackagePermissions(row.id)
    currentPackageId.value = row.id
    currentPackageName.value = row.name
    permissionGroups.value = data.catalog.menus
    activeGroup.value = permissionGroups.value[0]?.name ?? ''
    checkedMenus.value = data.checked
    checkedActions.value = data.checkedActions
    permissionKeyword.value = ''
    permissionVisible.value = true
  }

  function toggleAction(mark: string, checked: boolean) {
    checkedActions.value = checked
      ? [...checkedActions.value, mark]
      : checkedActions.value.filter((action) => action !== mark)
  }

  function toggleMenu(mark: string, checked: boolean) {
    checkedMenus.value = checked
      ? [...checkedMenus.value, mark]
      : checkedMenus.value.filter((menu) => menu !== mark)
  }

  function toggleGroup(group: PlatformPermissionCatalog['menus'][number], checked: boolean) {
    const marks = group.children.map((menu) => menu.meta.authMark)
    checkedMenus.value = checked
      ? [...new Set([...checkedMenus.value, ...marks])]
      : checkedMenus.value.filter((mark) => !marks.includes(mark))
  }

  const savePermissions = async () => {
    const availableActions = new Set(
      selectedMenus.value.flatMap((menu) => menu.actions.map((action) => action.authMark))
    )
    permissionSaving.value = true
    try {
      await fetchSavePlatformPackagePermissions(
        currentPackageId.value,
        checkedMenus.value,
        checkedActions.value.filter((mark) => availableActions.has(mark))
      )
      permissionVisible.value = false
      ElMessage.success('套餐授权已保存')
      await loadData()
    } finally {
      permissionSaving.value = false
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
    width: 280px;
  }

  .permission-toolbar {
    display: flex;
    flex-shrink: 0;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    color: var(--art-gray-700);
  }

  .permission-toolbar .el-input {
    width: min(320px, 100%);
  }

  .permission-layout {
    display: grid;
    grid-template-columns: 192px minmax(0, 1fr);
    min-height: 0;
    height: min(64dvh, 590px);
    overflow: hidden;
    border: 1px solid var(--default-border);
    border-radius: 8px;
  }

  .permission-layout:not(:has(.permission-navigation)) {
    grid-template-columns: minmax(0, 1fr);
  }

  .permission-navigation {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-height: 0;
    overflow: auto;
    padding: 8px;
    background: var(--art-gray-100);
    border-inline-end: 1px solid var(--default-border);
  }

  .permission-navigation button {
    display: grid;
    grid-template-columns: 16px 1fr auto;
    flex: none;
    align-items: center;
    gap: 8px;
    min-height: 36px;
    padding-inline: 8px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--art-gray-800);
    text-align: start;
    cursor: pointer;
  }

  .permission-navigation button:hover {
    background: var(--art-gray-200);
  }

  .permission-navigation button[aria-pressed='true'] {
    background: var(--el-color-primary-light-9);
    color: var(--admin-link);
    font-weight: 650;
  }

  .permission-navigation button:focus-visible {
    outline: 2px solid var(--admin-link);
    outline-offset: -2px;
  }

  .permission-navigation :deep(.art-svg-icon) {
    width: 16px;
    height: 16px;
  }

  .permission-count {
    color: var(--art-gray-700);
    font-size: 13px;
    font-variant-numeric: tabular-nums;
  }

  .permission-groups {
    min-width: 0;
    min-height: 0;
    padding: 12px 16px;
    overflow: auto;
  }

  .permission-groups fieldset {
    min-width: 0;
    margin: 0 0 12px;
    padding: 0 12px 6px;
    border: 1px solid var(--default-border);
    border-radius: 6px;
  }

  .permission-groups legend {
    padding: 0 6px;
    font-weight: 650;
    color: var(--art-gray-900);
  }

  .permission-required {
    display: inline-block;
    margin-inline-start: 3px;
    padding-inline: 4px;
    border-radius: 4px;
    background: var(--art-gray-200);
    color: var(--art-gray-700);
    font-size: 11px;
  }

  .permission-row {
    display: grid;
    grid-template-columns: minmax(140px, 24%) minmax(0, 1fr);
    gap: 4px 12px;
    padding-block: 4px;
  }

  .permission-row + .permission-row {
    border-top: 1px solid var(--default-border);
  }

  .permission-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 0 14px;
  }

  .permission-buttons :deep(.el-checkbox) {
    margin-right: 0;
  }

  .permission-buttons :deep(.el-checkbox.is-checked .el-checkbox__label),
  .permission-row > :deep(.el-checkbox.is-checked .el-checkbox__label) {
    color: var(--art-gray-900);
  }

  :global(.el-dialog.package-permission-dialog) {
    display: flex;
    flex-direction: column;
    max-height: 94dvh;
    margin-bottom: 0;
  }

  :global(.package-permission-dialog .el-dialog__header),
  :global(.package-permission-dialog .el-dialog__footer) {
    flex-shrink: 0;
  }

  :global(.package-permission-dialog .el-dialog__body) {
    display: flex;
    flex-direction: column;
    min-height: 0;
    padding-block: 8px 12px !important;
  }

  @media (width <= 740px) {
    .permission-layout {
      grid-template-columns: minmax(0, 1fr);
      grid-template-rows: auto minmax(0, 1fr);
      height: min(60dvh, 480px);
    }

    .permission-layout:not(:has(.permission-navigation)) {
      grid-template-rows: minmax(0, 1fr);
    }

    .permission-navigation {
      flex-direction: row;
      border-inline-end: 0;
      border-bottom: 1px solid var(--default-border);
    }

    .permission-navigation button {
      white-space: nowrap;
    }

    .permission-row {
      grid-template-columns: minmax(0, 1fr);
    }
  }
</style>
