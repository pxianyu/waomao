<template>
  <div class="material-upload">
    <ElUpload
      ref="uploader"
      v-bind="$attrs"
      class="material-upload-input"
      :accept="accept"
      :disabled="disabled"
      :multiple="multiple"
      :on-change="onChange"
    >
      <template v-if="$slots.tip" #tip><slot name="tip" /></template>
    </ElUpload>
    <ElButton :icon="FolderOpened" :disabled="disabled" @click="visible = true">素材库</ElButton>
    <ElDialog
      v-model="visible"
      title="选择素材"
      width="min(960px, calc(100vw - 32px))"
      append-to-body
      destroy-on-close
    >
      <ArtMaterialLibrary
        :accept="accept"
        :multiple="multiple"
        :using="using"
        picker
        @select="select"
      />
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
  import { FolderOpened } from '@element-plus/icons-vue'
  import {
    genFileId,
    type UploadFile,
    type UploadInstance,
    type UploadProps,
    type UploadRawFile
  } from 'element-plus'
  import { downloadMaterial, type Material } from '@/api/waimao/materials'
  import ArtMaterialLibrary from '../art-material-library/index.vue'

  defineOptions({ inheritAttrs: false })
  const props = defineProps<{
    accept?: string
    disabled?: boolean
    multiple?: boolean
    onChange?: UploadProps['onChange']
  }>()
  const emit = defineEmits<{
    change: [uploadFile: UploadFile, uploadFiles: UploadFile[]]
  }>()
  const uploader = ref<UploadInstance>()
  const visible = ref(false)
  const using = ref(false)

  async function select(items: Material[]) {
    using.value = true
    try {
      const files = await Promise.all(
        items.map(async (item) => {
          const { blob } = await downloadMaterial(item)
          const raw = new File([blob], item.name, { type: blob.type }) as UploadRawFile
          raw.uid = genFileId()
          return raw
        })
      )
      for (const raw of files) {
        uploader.value?.handleStart(raw)
        const uploadFile = {
          name: raw.name,
          percentage: 0,
          status: 'ready',
          size: raw.size,
          raw,
          uid: raw.uid
        } as UploadFile
        props.onChange?.(uploadFile, [])
        emit('change', uploadFile, [])
      }
      visible.value = false
    } finally {
      using.value = false
    }
  }
</script>

<style scoped>
  .material-upload {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 8px;
  }

  .material-upload-input {
    display: none;
  }
</style>
