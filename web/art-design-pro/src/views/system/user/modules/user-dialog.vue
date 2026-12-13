<template>
  <ElDialog
    v-model="visible"
    :title="dialogType === 'add' ? '新增用户' : '编辑用户'"
    width="560px"
    align-center
    @close="handleClose"
  >
    <ElForm ref="formRef" :model="form" :rules="rules" label-width="96px">
      <ElFormItem label="头像">
        <div class="avatar-field">
          <ElAvatar :size="64" shape="square" :src="avatarPreview">
            {{ form.name.slice(0, 1) || form.username.slice(0, 1) }}
          </ElAvatar>
          <div class="avatar-actions">
            <ArtMaterialUpload
              accept=".jpg,.jpeg,.png,.gif,.webp"
              :auto-upload="false"
              :show-file-list="false"
              :on-change="selectAvatar"
            >
              <ElButton>选择头像</ElButton>
            </ArtMaterialUpload>
            <ElButton v-if="avatarPreview" link type="danger" @click="clearAvatar">移除</ElButton>
          </div>
        </div>
      </ElFormItem>
      <ElFormItem label="用户名" prop="username">
        <ElInput v-model="form.username" placeholder="请输入登录账号" />
      </ElFormItem>
      <ElFormItem label="登录密码" prop="password">
        <ElInput
          v-model="form.password"
          type="password"
          show-password
          :placeholder="dialogType === 'add' ? '请输入登录密码' : '留空则不修改密码'"
        />
      </ElFormItem>
      <ElFormItem label="确认密码" prop="qpassword">
        <ElInput
          v-model="form.qpassword"
          type="password"
          show-password
          :placeholder="dialogType === 'add' ? '请再次输入登录密码' : '修改密码时再次输入'"
        />
      </ElFormItem>
      <ElFormItem label="姓名" prop="name">
        <ElInput v-model="form.name" placeholder="请输入姓名" />
      </ElFormItem>
      <ElFormItem label="手机号" prop="tel">
        <ElInput v-model="form.tel" placeholder="请输入手机号" />
      </ElFormItem>
      <ElFormItem label="邮箱" prop="email">
        <ElInput v-model="form.email" placeholder="请输入邮箱" />
      </ElFormItem>
      <ElFormItem label="部门">
        <ElSelect
          :model-value="form.bumen_id || undefined"
          clearable
          filterable
          placeholder="请选择部门"
          @update:model-value="form.bumen_id = $event || 0"
        >
          <ElOption
            v-for="item in options.departments"
            :key="item.id"
            :label="item.name"
            :value="item.id"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="角色">
        <ElSelect
          :model-value="form.juese_id || undefined"
          clearable
          filterable
          placeholder="请选择角色"
          @update:model-value="form.juese_id = $event || 0"
        >
          <ElOption
            v-for="role in options.roles"
            :key="role.id"
            :value="role.id"
            :label="role.name"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="启用">
        <ElSwitch v-model="form.enabled" :disabled="Boolean(userData?.protectedUser)" />
        <span v-if="userData?.protectedUser" class="protected-tip">当前登录用户不能禁用</span>
      </ElFormItem>
      <ElFormItem label="备注">
        <ElInput v-model="form.beizhu" type="textarea" :rows="3" placeholder="请输入备注" />
      </ElFormItem>
    </ElForm>
    <template #footer>
      <ElButton @click="handleClose">取消</ElButton>
      <ElButton type="primary" :loading="submitting" @click="handleSubmit">提交</ElButton>
    </template>
  </ElDialog>
</template>

<script setup lang="ts">
  import type { FormInstance, FormRules, UploadFile } from 'element-plus'
  import { fetchGetUserOptions, fetchSaveUser } from '@/api/system-manage'

  interface Props {
    modelValue: boolean
    dialogType: 'add' | 'edit'
    userData?: Api.SystemManage.UserForm
  }

  interface Emits {
    (e: 'update:modelValue', value: boolean): void
    (e: 'success'): void
  }

  const props = withDefaults(defineProps<Props>(), {
    modelValue: false,
    dialogType: 'add',
    userData: undefined
  })
  const emit = defineEmits<Emits>()

  const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value)
  })

  const formRef = ref<FormInstance>()
  const submitting = ref(false)
  const selectedAvatarFile = ref<File | null>(null)
  const selectedAvatarPreview = ref('')
  const options = ref<Api.SystemManage.UserOptions>({
    departments: [],
    roles: []
  })

  const form = reactive<Api.SystemManage.SaveUserParams>({
    id: 0,
    head: '',
    username: '',
    password: '',
    qpassword: '',
    name: '',
    tel: '',
    email: '',
    bumen_id: 0,
    juese_id: 0,
    beizhu: '',
    enabled: true
  })

  const rules: FormRules = {
    username: [
      { required: true, message: '请输入用户名', trigger: 'blur' },
      { min: 2, max: 20, message: '长度在 2 到 20 个字符', trigger: 'blur' }
    ],
    password: [
      {
        validator: (_rule, value, callback) => {
          if (props.dialogType === 'add' && !value) {
            callback(new Error('请输入登录密码'))
            return
          }
          callback()
        },
        trigger: 'blur'
      }
    ],
    qpassword: [
      {
        validator: (_rule, value, callback) => {
          if (form.password && value !== form.password) {
            callback(new Error('两次输入的密码不一致'))
            return
          }
          if (props.dialogType === 'add' && !value) {
            callback(new Error('请确认登录密码'))
            return
          }
          callback()
        },
        trigger: 'blur'
      }
    ],
    name: [{ required: true, message: '请输入姓名', trigger: 'blur' }]
  }

  const avatarPreview = computed(() => selectedAvatarPreview.value || form.head)

  /**
   * 初始化用户表单数据。
   */
  const initFormData = () => {
    const row = props.dialogType === 'edit' ? props.userData : undefined
    Object.assign(form, {
      id: row?.id || 0,
      head: row?.head || '',
      username: row?.username || '',
      password: '',
      qpassword: '',
      name: row?.name || '',
      tel: row?.tel || '',
      email: row?.email || '',
      bumen_id: Number(row?.bumen_id || 0),
      juese_id: Number(row?.juese_id || 0),
      beizhu: row?.beizhu || '',
      enabled: (row?.flg || '是') === '是'
    })
    clearSelectedAvatar()
  }

  const loadOptions = async () => {
    options.value = await fetchGetUserOptions()
  }

  /**
   * 监听弹窗状态变化并刷新选项。
   */
  watch(
    () => props.modelValue,
    async (opened) => {
      if (opened) {
        await loadOptions()
        initFormData()
        nextTick(() => {
          formRef.value?.clearValidate()
        })
      }
    }
  )

  watch(
    () => props.userData,
    () => {
      if (props.modelValue) initFormData()
    },
    { deep: true }
  )

  const handleClose = () => {
    clearSelectedAvatar()
    visible.value = false
    formRef.value?.resetFields()
  }

  /**
   * 提交用户表单。
   */
  const handleSubmit = async () => {
    if (!formRef.value || submitting.value) return

    try {
      await formRef.value.validate()
      submitting.value = true
      const payload = new FormData()
      Object.entries(form).forEach(([key, value]) => {
        payload.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value ?? ''))
      })
      if (selectedAvatarFile.value) {
        payload.append('avatar_file', selectedAvatarFile.value)
      }
      await fetchSaveUser(payload)
      ElMessage.success(props.dialogType === 'add' ? '新增成功' : '修改成功')
      emit('success')
      handleClose()
    } catch {
      // 表单校验或接口错误由 Element Plus 与全局请求层提示。
    } finally {
      submitting.value = false
    }
  }

  const selectAvatar = (uploadFile: UploadFile) => {
    const file = uploadFile.raw
    if (!file) return
    if (!['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(file.type)) {
      ElMessage.error('头像仅支持 jpg/jpeg/png/gif/webp')
      return
    }
    if (file.size > 5 * 1024 * 1024) {
      ElMessage.error('用户头像不能超过 5 MB')
      return
    }

    clearSelectedAvatar()
    selectedAvatarFile.value = file
    selectedAvatarPreview.value = URL.createObjectURL(file)
  }

  const clearAvatar = () => {
    clearSelectedAvatar()
    form.head = ''
  }

  const clearSelectedAvatar = () => {
    if (selectedAvatarPreview.value) URL.revokeObjectURL(selectedAvatarPreview.value)
    selectedAvatarFile.value = null
    selectedAvatarPreview.value = ''
  }

  onBeforeUnmount(clearSelectedAvatar)
</script>

<style scoped>
  .avatar-field {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .avatar-actions {
    display: flex;
    align-items: center;
    gap: 8px;
  }

  .protected-tip {
    margin-left: 10px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
  }
</style>
