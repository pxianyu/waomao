<template>
  <div class="flex w-full h-screen">
    <LoginLeftView />

    <div class="relative flex-1">
      <AuthTopBar />

      <div class="auth-right-wrap register-wrap">
        <div class="form">
          <h3 class="title">注册体验账号</h3>
          <p class="sub-title">创建企业租户后默认开通体验套餐</p>

          <ElForm
            ref="formRef"
            :model="formData"
            :rules="rules"
            @keyup.enter="handleSubmit"
            style="margin-top: 25px"
          >
            <ElFormItem prop="tenantName">
              <ElInput
                v-model.trim="formData.tenantName"
                class="custom-height"
                placeholder="企业名称"
                autocomplete="organization"
              />
            </ElFormItem>
            <ElFormItem prop="username">
              <ElInput
                v-model.trim="formData.username"
                class="custom-height"
                placeholder="登录账号"
                autocomplete="username"
              />
            </ElFormItem>
            <ElFormItem prop="password">
              <ElInput
                v-model.trim="formData.password"
                class="custom-height"
                placeholder="登录密码"
                type="password"
                autocomplete="new-password"
                show-password
              />
            </ElFormItem>
            <ElFormItem prop="contactName">
              <ElInput
                v-model.trim="formData.contactName"
                class="custom-height"
                placeholder="联系人"
              />
            </ElFormItem>
            <ElFormItem prop="contactMobile">
              <ElInput
                v-model.trim="formData.contactMobile"
                class="custom-height"
                placeholder="联系电话"
              />
            </ElFormItem>
            <ElFormItem prop="contactEmail">
              <ElInput
                v-model.trim="formData.contactEmail"
                class="custom-height"
                placeholder="联系邮箱"
              />
            </ElFormItem>

            <div style="margin-top: 24px">
              <ElButton
                class="w-full custom-height"
                type="primary"
                :loading="loading"
                @click="handleSubmit"
                v-ripple
              >
                注册体验账号
              </ElButton>
            </div>
            <ElButton class="w-full custom-height mt-3" text @click="router.push('/auth/login')">
              已有账号，返回登录
            </ElButton>
          </ElForm>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
  import { fetchRegister } from '@/api/auth'
  import { ElMessage, type FormInstance, type FormRules } from 'element-plus'

  defineOptions({ name: 'Register' })

  const router = useRouter()
  const formRef = ref<FormInstance>()
  const loading = ref(false)

  const formData = reactive<Api.Auth.RegisterParams>({
    tenantName: '',
    username: '',
    password: '',
    contactName: '',
    contactMobile: '',
    contactEmail: ''
  })

  const rules: FormRules = {
    tenantName: [{ required: true, message: '请输入企业名称', trigger: 'blur' }],
    username: [
      { required: true, message: '请输入登录账号', trigger: 'blur' },
      {
        pattern: /^[A-Za-z0-9_]{4,32}$/,
        message: '账号只能包含 4-32 位字母、数字或下划线',
        trigger: 'blur'
      }
    ],
    password: [
      { required: true, message: '请输入登录密码', trigger: 'blur' },
      { min: 8, message: '密码至少 8 位', trigger: 'blur' }
    ],
    contactEmail: [{ type: 'email', message: '请输入正确的邮箱', trigger: 'blur' }]
  }

  const handleSubmit = async () => {
    if (!formRef.value) return
    const valid = await formRef.value.validate()
    if (!valid) return

    loading.value = true
    try {
      await fetchRegister(formData)
      ElMessage.success('注册成功，请登录')
      router.replace('/auth/login')
    } finally {
      loading.value = false
    }
  }
</script>

<style scoped>
  @import '../login/style.css';

  .register-wrap {
    height: 720px;
  }
</style>
