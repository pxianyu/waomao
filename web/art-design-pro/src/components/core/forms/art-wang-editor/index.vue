<!-- 将业务图片选择注册为 WangEditor 工具栏菜单。 -->
<template>
  <div class="editor-wrapper">
    <Toolbar
      v-if="editorRef"
      class="editor-toolbar"
      :editor="editorRef"
      :defaultConfig="toolbarConfig"
    />
    <Editor
      v-model="modelValue"
      :style="{ height, overflowY: 'hidden' }"
      :defaultConfig="editorConfig"
      @on-created="onCreateEditor"
    />
    <ElDialog
      v-model="visible"
      title="从素材库插入图片"
      width="min(960px, calc(100vw - 32px))"
      append-to-body
      destroy-on-close
      :close-on-click-modal="!uploading"
      :close-on-press-escape="!uploading"
      :show-close="!uploading"
    >
      <ArtMaterialLibrary
        accept=".jpg,.jpeg,.png,.gif,.webp"
        picker
        multiple
        :using="uploading"
        @select="insertImages"
      />
    </ElDialog>
  </div>
</template>

<script lang="ts">
  import { Boot, type IButtonMenu, type IDomEditor } from '@wangeditor/editor'

  // 工具只注册一次，选择器的打开动作由各编辑器实例提供。
  const hotData = import.meta.hot?.data
  const imageMenuKey = 'waimaoMaterialImage'
  const formattingKeys = [
    'headerSelect',
    '|',
    'bold',
    'italic',
    'underline',
    'through',
    'color',
    'bgColor',
    'clearStyle',
    '|',
    'bulletedList',
    'numberedList',
    'justifyLeft',
    'justifyCenter',
    'justifyRight',
    'blockquote'
  ]
  if (!hotData?.materialMenuRegistered) {
    if (hotData) hotData.materialMenuRegistered = true
    Boot.registerMenu({
      key: imageMenuKey,
      factory(): IButtonMenu {
        return {
          title: '素材库插图',
          tag: 'button',
          alwaysEnable: true,
          getValue: () => '',
          isActive: () => false,
          isDisabled: (editor) => editor.isDisabled(),
          exec: (editor) => {
            if (!editor.isDisabled()) editor.getMenuConfig(imageMenuKey).open(editor)
          }
        }
      }
    })
  }
</script>

<script setup lang="ts">
  import '@wangeditor/editor/dist/css/style.css'
  import { Editor, Toolbar } from '@wangeditor/editor-for-vue'
  import {
    SlateTransforms,
    type IToolbarConfig,
    type IEditorConfig,
    type SlateRange
  } from '@wangeditor/editor'
  import { downloadMaterial, type Material } from '@/api/waimao/materials'
  import ArtMaterialLibrary from '../art-material-library/index.vue'

  defineOptions({ name: 'ArtWangEditor' })

  const props = withDefaults(
    defineProps<{
      height?: string
      placeholder?: string
      uploadImage?: (file: File) => Promise<{ url: string }>
    }>(),
    {
      height: '500px',
      placeholder: '请输入内容...'
    }
  )

  const modelValue = defineModel<string>({ required: true })
  const emit = defineEmits<{ imageBusy: [busy: boolean] }>()
  const editorRef = shallowRef<IDomEditor>()
  const visible = ref(false)
  const uploading = ref(false)
  let imageSelection: SlateRange | null = null

  const toolbarConfig: Partial<IToolbarConfig> = {
    toolbarKeys: [
      ...formattingKeys,
      '|',
      'insertLink',
      'insertTable',
      ...(props.uploadImage ? [imageMenuKey] : []),
      '|',
      'undo',
      'redo'
    ]
  }
  const editorConfig: Partial<IEditorConfig> = {
    placeholder: props.placeholder,
    MENU_CONF: {
      [imageMenuKey]: {
        open(editor: IDomEditor) {
          editor.restoreSelection()
          imageSelection = editor.selection
          visible.value = true
        }
      }
    }
  }

  function onCreateEditor(editor: IDomEditor) {
    editorRef.value = editor
  }

  /** 素材保存为业务图片后，在打开选择器前的光标处插入正文。 */
  async function insertImages(items: Material[]) {
    const editor = editorRef.value
    const upload = props.uploadImage
    if (!editor || !upload) return
    uploading.value = true
    emit('imageBusy', true)
    try {
      const images = []
      for (const item of items) {
        const { blob } = await downloadMaterial(item)
        const { url } = await upload(new File([blob], item.name, { type: blob.type }))
        images.push({ type: 'image', src: url, alt: item.name, href: '', children: [{ text: '' }] })
      }
      if (editor !== editorRef.value) return
      visible.value = false
      await nextTick()
      if (imageSelection) SlateTransforms.select(editor, imageSelection)
      else editor.focus(true)
      for (const image of images) editor.insertNode(image)
    } finally {
      uploading.value = false
      emit('imageBusy', false)
    }
  }

  onBeforeUnmount(() => {
    const editor = editorRef.value
    editorRef.value = undefined
    editor?.destroy()
  })
</script>

<style lang="scss">
  @use './style';
</style>
