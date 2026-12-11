<template>
  <ElDialog
    v-model="visible"
    :title="dialogType === 'add' ? '新增组织机构' : '编辑组织机构'"
    width="560px"
    align-center
    @close="handleClose"
  >
    <ElForm ref="formRef" :model="form" :rules="rules" label-width="110px">
      <ElFormItem label="组织机构名称" prop="name">
        <ElInput v-model="form.name" placeholder="请输入组织机构名称" />
      </ElFormItem>
      <ElFormItem label="上级机构">
        <ElSelect v-model="form.sid" clearable filterable placeholder="请选择上级机构">
          <ElOption label="无上级机构" :value="0" />
          <ElOption
            v-for="item in parentOptions"
            :key="item.id"
            :label="item.name"
            :value="item.id"
          />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="机构类型">
        <ElSelect v-model="form.type" placeholder="请选择机构类型">
          <ElOption label="公司" value="公司" />
          <ElOption label="部门" value="部门" />
          <ElOption label="岗位" value="岗位" />
        </ElSelect>
      </ElFormItem>
      <ElFormItem label="负责人">
        <ElInput v-model="form.fuzerenname" placeholder="请输入负责人" />
      </ElFormItem>
      <ElFormItem label="电话">
        <ElInput v-model="form.tel" placeholder="请输入联系电话" />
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
  import type { FormInstance, FormRules } from 'element-plus'
  import { fetchGetDepartmentOptions, fetchSaveDepartment } from '@/api/system-manage'

  interface Props {
    modelValue: boolean
    dialogType: 'add' | 'edit'
    departmentData?: Api.SystemManage.DepartmentForm
  }

  interface Emits {
    (e: 'update:modelValue', value: boolean): void
    (e: 'success'): void
  }

  const props = withDefaults(defineProps<Props>(), {
    modelValue: false,
    dialogType: 'add',
    departmentData: undefined
  })
  const emit = defineEmits<Emits>()

  const visible = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value)
  })

  const formRef = ref<FormInstance>()
  const submitting = ref(false)
  const options = ref<Api.SystemManage.DepartmentOptions>({
    departments: []
  })

  const form = reactive<Api.SystemManage.SaveDepartmentParams>({
    id: 0,
    name: '',
    sid: 0,
    type: '部门',
    fuzerenname: '',
    tel: '',
    beizhu: ''
  })

  const parentOptions = computed(() =>
    options.value.departments.filter((item) => item.id !== form.id && item.name !== '')
  )

  const rules: FormRules = {
    name: [
      { required: true, message: '请输入组织机构名称', trigger: 'blur' },
      { min: 2, max: 50, message: '长度在 2 到 50 个字符', trigger: 'blur' }
    ]
  }

  const initFormData = () => {
    const row = props.dialogType === 'edit' ? props.departmentData : undefined
    Object.assign(form, {
      id: row?.id || 0,
      name: row?.name || '',
      sid: Number(row?.sid || 0),
      type: row?.type || '部门',
      fuzerenname: row?.fuzerenname || '',
      tel: row?.tel || '',
      beizhu: row?.beizhu || ''
    })
  }

  const loadOptions = async () => {
    options.value = await fetchGetDepartmentOptions()
  }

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
    () => props.departmentData,
    () => {
      if (props.modelValue) initFormData()
    },
    { deep: true }
  )

  const handleClose = () => {
    visible.value = false
    formRef.value?.resetFields()
  }

  const handleSubmit = async () => {
    if (!formRef.value || submitting.value) return

    try {
      await formRef.value.validate()
      if (form.id > 0 && form.sid === form.id) {
        ElMessage.warning('上级机构不能选择自身')
        return
      }
      submitting.value = true
      await fetchSaveDepartment({ ...form })
      ElMessage.success(props.dialogType === 'add' ? '新增成功' : '修改成功')
      emit('success')
      handleClose()
    } catch {
      // 表单校验或接口错误由 Element Plus 与全局请求层提示。
    } finally {
      submitting.value = false
    }
  }
</script>
