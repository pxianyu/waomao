<template>
  <div class="material-library">
    <aside class="material-groups" aria-label="素材分组">
      <div class="material-group-title">
        <strong>素材分组</strong>
        <ElButton v-if="canUpdate" text :icon="Plus" aria-label="新增分组" @click="editGroup()" />
      </div>
      <button
        v-for="group in [{ id: -1, name: '全部素材' }, { id: 0, name: '未分组' }, ...groups]"
        :key="group.id"
        type="button"
        :aria-pressed="groupId === group.id"
        @click="chooseGroup(group.id)"
        >{{ group.name }}</button
      >
      <ElButton v-if="canUpdate && groupId > 0" link type="primary" @click="editGroup(groupId)">
        重命名分组
      </ElButton>
    </aside>

    <section class="material-content">
      <div class="material-tools">
        <ElInput
          v-model="keyword"
          aria-label="搜索素材"
          placeholder="搜索文件名"
          clearable
          :prefix-icon="Search"
          @keyup.enter="search"
          @clear="search"
        />
        <ElButton @click="search">搜索</ElButton>
        <ElButton type="primary" :icon="Upload" :loading="uploading" @click="fileInput?.click()">
          上传素材
        </ElButton>
        <input ref="fileInput" type="file" hidden :accept="accept" multiple @change="upload" />
      </div>
      <div v-loading="loading" class="material-results">
        <ElEmpty v-if="!rows.length" description="暂无素材" :image-size="76" />
        <div v-else class="material-grid">
          <article
            v-for="row in rows"
            :key="row.id"
            class="material-card"
            :class="{ selected: selection.has(row.id) }"
          >
            <button
              class="material-thumbnail"
              type="button"
              :aria-label="picker ? row.name : (isImage(row) ? '预览 ' : '下载 ') + row.name"
              :aria-pressed="picker ? selection.has(row.id) : undefined"
              @click="picker ? toggle(row) : isImage(row) ? preview(row) : download(row)"
            >
              <img v-if="thumbnails[row.id]" :src="thumbnails[row.id]" alt="" />
              <ElIcon v-else :size="30"><Picture v-if="isImage(row)" /><Document v-else /></ElIcon>
              <ElIcon v-if="selection.has(row.id)" class="material-selected" :size="18"
                ><CircleCheckFilled
              /></ElIcon>
            </button>
            <div class="material-file" :title="row.name">{{ row.name }}</div>
            <div class="material-card-footer">
              <small
                >{{ row.extension.toUpperCase() }} ·
                {{ Math.max(1, Math.ceil(row.size / 1024)) }} KB</small
              >
              <ElDropdown trigger="click" @command="runAction(row, $event)">
                <ElButton text :icon="MoreFilled" :aria-label="`${row.name}的操作`" />
                <template #dropdown>
                  <ElDropdownMenu>
                    <ElDropdownItem v-if="isImage(row)" command="preview">预览</ElDropdownItem>
                    <ElDropdownItem command="download">下载</ElDropdownItem>
                    <ElDropdownItem v-if="canUpdate" command="rename">重命名</ElDropdownItem>
                    <ElDropdownItem v-if="canUpdate" command="move">移动分组</ElDropdownItem>
                    <ElDropdownItem v-if="canDelete" command="delete" divided>删除</ElDropdownItem>
                  </ElDropdownMenu>
                </template>
              </ElDropdown>
            </div>
          </article>
        </div>
      </div>
      <div class="material-footer">
        <ElPagination
          v-if="total > 20"
          v-model:current-page="page"
          :page-size="20"
          :total="total"
          layout="prev, pager, next"
          @current-change="load"
        />
        <div v-if="picker" class="material-confirm">
          <ElButton v-if="selection.size" link @click="selection.clear()">清除选择</ElButton>
          <ElButton
            type="primary"
            :disabled="!selection.size || uploading"
            :loading="using"
            @click="emit('select', [...selection.values()])"
          >
            确认选择{{ selection.size ? `（${selection.size}）` : '' }}
          </ElButton>
        </div>
      </div>
    </section>

    <ElDialog
      v-model="previewVisible"
      :title="previewName"
      width="min(720px, calc(100vw - 32px))"
      append-to-body
      @closed="clearPreview"
    >
      <img v-if="previewUrl" class="material-preview" :src="previewUrl" :alt="previewName" />
    </ElDialog>
    <ElDialog v-model="moveVisible" title="移动素材" width="400px" append-to-body>
      <ElFormItem label="目标分组">
        <ElSelect v-model="moveGroup" aria-label="目标分组">
          <ElOption
            v-for="group in [{ id: 0, name: '未分组' }, ...groups]"
            :key="group.id"
            :value="group.id"
            :label="group.name"
          />
        </ElSelect>
      </ElFormItem>
      <template #footer>
        <ElButton @click="moveVisible = false">取消</ElButton>
        <ElButton type="primary" :loading="moving" @click="move">确认移动</ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import {
    CircleCheckFilled,
    Document,
    MoreFilled,
    Picture,
    Plus,
    Search,
    Upload
  } from '@element-plus/icons-vue'
  import { ElMessage, ElMessageBox } from 'element-plus'
  import { saveAs } from 'file-saver'
  import {
    deleteMaterial,
    downloadMaterial,
    fetchMaterials,
    saveMaterialGroup,
    updateMaterial,
    uploadMaterial,
    type Material,
    type MaterialGroup
  } from '@/api/waimao/materials'

  const props = defineProps<{
    accept?: string
    picker?: boolean
    multiple?: boolean
    using?: boolean
    canDelete?: boolean
    canUpdate?: boolean
  }>()
  const emit = defineEmits<{ select: [items: Material[]] }>()
  const keyword = ref('')
  const page = ref(1)
  const total = ref(0)
  const rows = ref<Material[]>([])
  const groups = ref<MaterialGroup[]>([])
  const groupId = ref(-1)
  const selection = reactive(new Map<number, Material>())
  const thumbnails = reactive<Record<number, string>>({})
  const loading = ref(false)
  const uploading = ref(false)
  const fileInput = ref<HTMLInputElement>()
  const previewVisible = ref(false)
  const previewName = ref('')
  const previewUrl = ref('')
  const moveVisible = ref(false)
  const moveId = ref(0)
  const moveGroup = ref(0)
  const moving = ref(false)
  let requestId = 0
  let active = true

  const isImage = (row: Material) => row.mime.startsWith('image/')

  function clearThumbnails() {
    for (const id of Object.keys(thumbnails).map(Number)) {
      URL.revokeObjectURL(thumbnails[id])
      delete thumbnails[id]
    }
  }

  async function load() {
    const id = ++requestId
    loading.value = true
    try {
      const result = await fetchMaterials({
        page: page.value,
        keyword: keyword.value,
        group_id: groupId.value,
        extensions:
          props.accept
            ?.split(',')
            .map((value) => value.trim().slice(1))
            .join(',') ?? ''
      })
      if (id !== requestId) return
      clearThumbnails()
      rows.value = result.records
      groups.value = result.groups
      total.value = result.total
      for (const row of rows.value.filter(isImage)) {
        void downloadMaterial(row, true)
          .then(({ blob }) => {
            if (id === requestId) thumbnails[row.id] = URL.createObjectURL(blob)
          })
          .catch(() => {}) // 图片加载失败时保留文件图标和下载入口。
      }
    } finally {
      if (id === requestId) loading.value = false
    }
  }

  function search() {
    page.value = 1
    return load()
  }

  function chooseGroup(id: number) {
    groupId.value = id
    return search()
  }

  async function upload(event: Event) {
    const input = event.target as HTMLInputElement
    const files = Array.from(input.files ?? [])
    input.value = ''
    if (!files.length || uploading.value) return
    const targetGroup = Math.max(0, groupId.value)
    uploading.value = true
    let uploaded = 0
    try {
      for (const file of files) {
        await uploadMaterial(file, targetGroup)
        uploaded++
      }
      ElMessage.success(`已上传 ${uploaded} 个素材`)
    } finally {
      uploading.value = false
      if (uploaded && active) {
        keyword.value = ''
        await search()
      }
    }
  }

  function toggle(row: Material) {
    if (selection.delete(row.id)) return
    if (!props.multiple) selection.clear()
    selection.set(row.id, row)
  }

  async function download(row: Material) {
    const { blob, filename } = await downloadMaterial(row)
    saveAs(blob, filename)
  }

  async function preview(row: Material) {
    const { blob } = await downloadMaterial(row)
    if (!active) return
    clearPreview()
    previewName.value = row.name
    previewUrl.value = URL.createObjectURL(blob)
    previewVisible.value = true
  }

  function clearPreview() {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }

  async function editGroup(id = 0) {
    const answer = await ElMessageBox.prompt('输入分组名称', id ? '重命名分组' : '新增分组', {
      inputValue: groups.value.find((group) => group.id === id)?.name,
      inputValidator: (value) => !!value?.trim() || '请输入分组名称'
    }).catch(() => null)
    if (!answer) return
    const group = await saveMaterialGroup(id, answer.value.trim())
    groupId.value = group.id
    await search()
  }

  async function move() {
    moving.value = true
    try {
      await updateMaterial({ id: moveId.value, group_id: moveGroup.value })
      moveVisible.value = false
      await search()
    } finally {
      moving.value = false
    }
  }

  async function runAction(row: Material, command: string) {
    if (command === 'preview') return preview(row)
    if (command === 'download') return download(row)
    if (command === 'move') {
      moveId.value = row.id
      moveGroup.value = row.group_id
      moveVisible.value = true
    }
    if (command === 'rename') {
      const answer = await ElMessageBox.prompt('扩展名将保留', '重命名素材', {
        inputValue: row.name.slice(0, row.name.lastIndexOf('.')),
        inputValidator: (value) => !!value?.trim() || '请输入文件名称'
      }).catch(() => null)
      if (!answer) return
      await updateMaterial({ id: row.id, name: answer.value.trim() })
      await load()
    }
    if (command === 'delete') {
      const confirmed = await ElMessageBox.confirm(`删除「${row.name}」？`, '删除素材', {
        type: 'warning'
      })
        .then(() => true)
        .catch(() => false)
      if (!confirmed) return
      await deleteMaterial(row.id)
      if (rows.value.length === 1 && page.value > 1) page.value--
      await load()
    }
  }

  onMounted(load)
  onBeforeUnmount(() => {
    active = false
    requestId++
    clearThumbnails()
    clearPreview()
  })
</script>

<style scoped>
  .material-library {
    display: grid;
    grid-template-columns: 160px minmax(0, 1fr);
    gap: 18px;
  }
  .material-groups {
    padding-right: 14px;
    border-right: 1px solid var(--el-border-color-lighter);
  }
  .material-group-title,
  .material-tools,
  .material-card-footer,
  .material-footer,
  .material-confirm {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .material-group-title,
  .material-card-footer {
    justify-content: space-between;
  }
  .material-groups > button:not(.el-button) {
    display: block;
    width: 100%;
    margin: 2px 0;
    padding: 8px 10px;
    border: 0;
    border-radius: 6px;
    text-align: left;
    overflow-wrap: anywhere;
    color: var(--el-text-color-regular);
    background: transparent;
    cursor: pointer;
  }
  .material-groups > button[aria-pressed='true'] {
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
  }
  .material-content {
    min-width: 0;
  }
  .material-tools {
    flex-wrap: wrap;
    margin-bottom: 14px;
  }
  .material-tools > .el-input {
    width: min(240px, 100%);
  }
  .material-results {
    min-height: 220px;
    max-height: min(56dvh, 580px);
    overflow: auto;
    padding: 1px;
  }
  .material-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(132px, 1fr));
    gap: 12px;
  }
  .material-card {
    overflow: hidden;
    border: 1px solid var(--el-border-color);
    border-radius: 9px;
  }
  .material-card.selected {
    border-color: var(--el-color-primary);
    box-shadow: 0 0 0 1px var(--el-color-primary);
  }
  .material-thumbnail {
    position: relative;
    display: grid;
    width: 100%;
    aspect-ratio: 4 / 3;
    place-items: center;
    padding: 6px;
    border: 0;
    color: var(--el-text-color-secondary);
    background: var(--el-fill-color-light);
    cursor: pointer;
  }
  .material-thumbnail img {
    position: absolute;
    width: 100%;
    height: 100%;
    object-fit: contain;
  }
  .material-selected {
    position: absolute;
    top: 6px;
    right: 6px;
    border-radius: 50%;
    color: var(--el-color-primary);
    background: white;
  }
  .material-file {
    padding: 8px 8px 0;
    overflow: hidden;
    font-weight: 500;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .material-card-footer {
    min-height: 30px;
    padding-left: 8px;
    color: var(--el-text-color-secondary);
  }
  .material-card-footer :deep(.el-button) {
    padding-inline: 8px;
  }
  .material-footer {
    flex-wrap: wrap;
    margin-top: 12px;
  }
  .material-confirm {
    margin-left: auto;
  }
  .material-preview {
    display: block;
    max-width: 100%;
    max-height: 65dvh;
    margin: auto;
  }
  @media (max-width: 640px) {
    .material-library {
      grid-template-columns: minmax(0, 1fr);
      gap: 10px;
    }
    .material-groups {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
      padding: 0;
      border: 0;
    }
    .material-groups > button:not(.el-button) {
      width: auto;
    }
  }
</style>
