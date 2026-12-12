<script setup lang="ts">
import { activateDealer, requestDealerApplication } from '@/api/dealer'
import { signInStaff } from '@/api/staff'
import type { HttpError } from '@/http/types'
import { useTokenStore } from '@/store/token'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '经销商登录' } })

const username = ref('')
const password = ref('')
const invitation = ref('')
const opening = ref(false)
const saving = ref(false)
const applying = ref(false)
const staff = ref(false)
const application = ref<Awaited<ReturnType<typeof requestDealerApplication>>>()
const applicationForm = reactive({ code: '', name: '', username: '', phone: '' })
const error = ref('')
// #ifdef H5
const field = 'input'
const fieldForm = 'form'

function updateApplicationField(key: keyof typeof applicationForm, event: Event) {
  applicationForm[key] = (event.target as HTMLInputElement).value.trim()
  if (key === 'code') {
    application.value = undefined
    error.value = ''
  }
}
// #endif
onLoad((options) => {
  staff.value = options?.staff === '1'
})

function changeMode(mode: 'login' | 'open' | 'apply') {
  applying.value = mode === 'apply'
  opening.value = mode === 'open'
  password.value = ''
  error.value = ''
}

async function apply(action: 'status' | 'submit') {
  if (saving.value)
    return
  saving.value = true
  error.value = ''
  try {
    application.value = await requestDealerApplication(action === 'status'
      ? { action, code: applicationForm.code }
      : { action, ...applicationForm })
  }
  catch (failure) {
    error.value = (failure as HttpError).message
  }
  finally {
    saving.value = false
  }
}

async function submit() {
  if (saving.value || !password.value || !(opening.value ? invitation.value : username.value))
    return
  error.value = ''
  saving.value = true
  try {
    if (opening.value) {
      await activateDealer(invitation.value.trim(), password.value)
      invitation.value = ''
      changeMode('login')
      uni.showToast({ title: '账号已开通，请登录', icon: 'none' })
      return
    }
    if (staff.value) {
      await signInStaff(username.value.trim(), password.value)
      uni.reLaunch({ url: '/pages/staff/index' })
    }
    else {
      await useTokenStore().login({ username: username.value.trim(), password: password.value })
      uni.reLaunch({ url: '/pages/index/index' })
    }
  }
  catch (failure) {
    error.value = (failure as HttpError).message
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell login-shell">
      <view class="dealer-paper login-form">
        <view class="login-header">
          <h1 class="dealer-title">
            {{ staff ? '厂家工作台' : applying ? '申请经销商账号' : opening ? '开通经销商账号' : '经销商登录' }}
          </h1>
          <view class="login-mark" aria-hidden="true">
            <text class="dealer-icon" :class="staff ? 'i-carbon-dashboard' : 'i-carbon-shopping-bag'" />
          </view>
        </view>
        <template v-if="applying">
          <label class="dealer-field">
            <text>厂家提供的申请口令</text>
            <!-- #ifdef H5 -->
            <component :is="field" :value="applicationForm.code" class="dealer-input" aria-label="申请口令" maxlength="48" autocomplete="off" :disabled="saving" @input="updateApplicationField('code', $event)" @keydown.enter.prevent="apply('status')" />
            <!-- #endif -->
            <!-- #ifndef H5 -->
            <input v-model.trim="applicationForm.code" class="dealer-input" aria-label="申请口令" :maxlength="48" :disabled="saving" @input="application = undefined; error = ''">
            <!-- #endif -->
          </label>
          <template v-if="application?.status === 'INVITED'">
            <label class="dealer-field">
              <text>姓名</text>
              <!-- #ifdef H5 -->
              <component :is="field" :value="applicationForm.name" class="dealer-input" aria-label="姓名" maxlength="80" autocomplete="name" :disabled="saving" @input="updateApplicationField('name', $event)" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input v-model.trim="applicationForm.name" class="dealer-input" :maxlength="80" :disabled="saving">
              <!-- #endif -->
            </label>
            <label class="dealer-field">
              <text>登录名</text>
              <!-- #ifdef H5 -->
              <component :is="field" :value="applicationForm.username" class="dealer-input" aria-label="申请登录名" maxlength="64" autocomplete="username" :disabled="saving" @input="updateApplicationField('username', $event)" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input v-model.trim="applicationForm.username" class="dealer-input" :maxlength="64" :disabled="saving">
              <!-- #endif -->
            </label>
            <label class="dealer-field">
              <text>联系电话</text>
              <!-- #ifdef H5 -->
              <component :is="field" :value="applicationForm.phone" class="dealer-input" aria-label="申请联系电话" type="tel" maxlength="24" autocomplete="tel" :disabled="saving" @input="updateApplicationField('phone', $event)" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input v-model.trim="applicationForm.phone" class="dealer-input" :maxlength="24" :disabled="saving">
              <!-- #endif -->
            </label>
            <button class="dealer-button dealer-button--primary dealer-block login-action" :disabled="saving || !applicationForm.name || !applicationForm.username || !applicationForm.phone" @click="apply('submit')">
              提交申请
            </button>
          </template>
          <view v-else-if="application" class="dealer-block" role="status">
            {{ { PENDING: '等待厂家审核', APPROVED: '审核通过，请向厂家获取开通口令。', REJECTED: '申请未通过' }[application.status] }}
            <view v-if="application.review_reason" class="dealer-micro">
              {{ application.review_reason }}
            </view>
          </view>
          <button v-if="application?.status !== 'INVITED'" class="dealer-button dealer-button--primary dealer-block login-action" :disabled="saving || !applicationForm.code" @click="apply('status')">
            {{ application ? '刷新进度' : '查询申请' }}
          </button>
          <button class="dealer-button dealer-button--plain dealer-block login-action" :disabled="saving" @click="changeMode('login')">
            返回登录
          </button>
        </template>
        <template v-else>
          <component :is="fieldForm" @submit.prevent="submit">
            <label class="dealer-field">
              <text>{{ opening ? '邀请口令' : '登录名' }}</text>
              <!-- #ifdef H5 -->
              <component :is="field" v-if="opening" id="invitation" name="invitation" :value="invitation" class="dealer-input" aria-label="邀请口令" maxlength="48" autocomplete="off" :disabled="saving" @input="invitation = ($event.target as HTMLInputElement).value.trim()" />
              <component :is="field" v-else id="username" name="username" :value="username" class="dealer-input" aria-label="登录名" maxlength="64" autocomplete="username" :disabled="saving" @input="username = ($event.target as HTMLInputElement).value.trim()" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input v-if="opening" id="invitation" v-model="invitation" name="invitation" class="dealer-input" aria-label="邀请口令" :maxlength="48">
              <input v-else id="username" v-model="username" name="username" class="dealer-input" aria-label="登录名" :maxlength="64">
              <!-- #endif -->
            </label>
            <label class="dealer-field">
              <text>{{ opening ? '密码（至少 10 个字符）' : '密码' }}</text>
              <!-- #ifdef H5 -->
              <component :is="field" id="password" name="password" :value="password" class="dealer-input" type="password" aria-label="密码" maxlength="72" :autocomplete="opening ? 'new-password' : 'current-password'" :disabled="saving" @input="password = ($event.target as HTMLInputElement).value" @keydown.enter.prevent="submit" />
              <!-- #endif -->
              <!-- #ifndef H5 -->
              <input id="password" v-model="password" password name="password" class="dealer-input" aria-label="密码" :maxlength="72" @confirm="submit">
              <!-- #endif -->
            </label>
            <button class="dealer-button dealer-button--primary dealer-block login-action" :loading="saving" :disabled="saving || !password || !(opening ? invitation : username)" @click.prevent="submit">
              {{ opening ? '开通账号' : '登录' }}
            </button>
            <button v-if="!staff" class="dealer-button dealer-button--plain dealer-block login-action" :disabled="saving" @click="changeMode(opening ? 'login' : 'open')">
              {{ opening ? '返回登录' : '使用邀请口令开通' }}
            </button>
            <button v-if="!opening && !staff" class="dealer-button dealer-button--plain login-action" :disabled="saving" @click="changeMode('apply')">
              申请账号或查看进度
            </button>
          </component>
        </template>
        <navigator v-if="!applying && !opening" class="dealer-button dealer-button--plain dealer-block login-action" open-type="redirect" :url="staff ? '/pages/login/index' : '/pages/staff/index'">
          {{ staff ? '切换经销商登录' : '厂家员工入口' }}
        </navigator>
        <view v-if="error" class="dealer-error dealer-block" role="alert">
          {{ error }}
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
.login-shell {
  max-width: 480px;
  min-height: 100dvh;
  display: flex;
  align-items: center;
  padding-top: max(24px, env(safe-area-inset-top));
  padding-bottom: max(24px, env(safe-area-inset-bottom));
}

.login-form {
  width: 100%;
  box-sizing: border-box;
  padding: 32px 24px 24px;
  border-radius: 24px;
}

.login-header {
  display: flex;
  flex-direction: column-reverse;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 28px;
}

.login-header .dealer-title {
  font-size: 26px;
  letter-spacing: -0.02em;
}

.login-mark {
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 16px;
  background: var(--dealer-accent);
  color: var(--dealer-on-accent);
}

.login-header .dealer-icon {
  width: 26px;
  height: 26px;
}

.login-form .dealer-field {
  font-size: 14px;
}

.login-form :deep(.dealer-input) {
  min-height: 48px;
  margin-top: 8px;
  font-size: 16px;
}

.login-form .dealer-button--primary {
  min-height: 48px;
  margin-top: 24px;
  font-size: 16px;
}

.login-form > .login-action {
  border-top: 1px solid var(--dealer-rule);
  border-radius: 0;
  padding-top: 12px;
  color: var(--dealer-muted);
}

.login-action {
  display: flex;
  width: 100%;
}
</style>
