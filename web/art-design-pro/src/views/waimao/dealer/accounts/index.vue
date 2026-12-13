<template>
  <ElCard class="m-4">
    <template #header><h1 class="text-lg font-semibold">经销商账号</h1></template>
    <ElRadioGroup v-model="applicationView" class="mb-4" @change="search">
      <ElRadioButton :value="false">已启用经销商</ElRadioButton>
      <ElRadioButton :value="true">经销商申请</ElRadioButton>
    </ElRadioGroup>
    <div class="mb-4 flex gap-2">
      <ElInput
        v-model="keyword"
        clearable
        placeholder="经销商名称或编号"
        class="!w-64"
        @keyup.enter="search"
      />
      <ElButton @click="search">查询</ElButton>
    </div>
    <ElTable v-loading="loading" :data="rows" row-key="id">
      <ElTableColumn prop="customer_no" label="经销商编号" />
      <ElTableColumn prop="name_zh" label="经销商名称" />
      <ElTableColumn prop="account.username" label="主账号" />
      <ElTableColumn label="状态">
        <template #default="{ row }">
          {{
            applicationView
              ? row.dealer_status === 'PENDING'
                ? '申请处理中'
                : '待发申请口令'
              : !row.account
                ? '未建账号'
                : !row.account.enabled
                  ? '停用'
                  : row.account.invitation_expires_at
                    ? '待开通'
                    : '启用'
          }}
        </template>
      </ElTableColumn>
      <ElTableColumn label="操作" width="260">
        <template #default="{ row }">
          <ElButton link type="primary" @click="openApplications(row)">申请记录</ElButton>
          <ElButton
            v-if="!applicationView && hasAuth('update') && !row.account"
            link
            type="primary"
            @click="openInvite(row)"
            >邀请主账号</ElButton
          >
          <template v-else-if="!applicationView && hasAuth('update') && row.account">
            <ElButton link type="primary" :disabled="saving" @click="updateAccount(row, 'reset')"
              >重置凭据</ElButton
            >
            <ElButton
              link
              :type="row.account.enabled ? 'danger' : 'primary'"
              :disabled="saving"
              @click="updateAccount(row, row.account.enabled ? 'disable' : 'enable')"
            >
              {{ row.account.enabled ? '停用' : '启用' }}
            </ElButton>
          </template>
        </template>
      </ElTableColumn>
    </ElTable>
    <ElPagination
      v-model:current-page="page"
      class="mt-4 justify-end"
      layout="total, prev, pager, next"
      :page-size="20"
      :total="total"
      @current-change="load"
    />

    <ElDialog
      :model-value="!!applicant"
      title="经销商申请记录"
      width="min(850px, 96vw)"
      @close="closeApplications"
    >
      <p class="mb-3">{{ applicant?.name_zh }}</p>
      <ElButton :disabled="saving" @click="applicant && openApplications(applicant)"
        >刷新申请记录</ElButton
      >
      <ElButton
        v-if="
          hasAuth('update') &&
          !applicant?.account &&
          !applications.some((item) => item.status === 'PENDING')
        "
        type="primary"
        :loading="saving"
        @click="runApplication('issue')"
      >
        生成申请口令
      </ElButton>
      <div v-if="applicationCode" class="mt-3 flex gap-2">
        <ElInput :model-value="applicationCode" readonly aria-label="经销商申请口令" />
        <ElButton type="primary" @click="copyCode(applicationCode)">复制口令</ElButton>
      </div>
      <p v-if="applicationCode" class="mt-2 text-sm"
        >请交给经销商在登录页提交申请，口令 7 天内有效。</p
      >
      <ElTable :data="applications" row-key="id" class="mt-3">
        <ElTableColumn prop="name" label="姓名" />
        <ElTableColumn prop="username" label="登录名" />
        <ElTableColumn prop="phone" label="联系电话" />
        <ElTableColumn label="状态">
          <template #default="{ row }">{{ applicationStates[row.status] }}</template>
        </ElTableColumn>
        <ElTableColumn prop="review_reason" label="审核说明" show-overflow-tooltip />
        <ElTableColumn v-if="hasAuth('update')" label="操作" width="140">
          <template #default="{ row }">
            <template v-if="row.status === 'PENDING'">
              <ElButton
                link
                type="primary"
                :disabled="saving"
                @click="runApplication('approve', row.id)"
                >通过</ElButton
              >
              <ElButton
                link
                type="danger"
                :disabled="saving"
                @click="runApplication('reject', row.id)"
                >拒绝</ElButton
              >
            </template>
          </template>
        </ElTableColumn>
      </ElTable>
    </ElDialog>
    <ElDialog v-model="inviteVisible" title="邀请经销商主账号" width="440px">
      <ElForm label-width="90px" @submit.prevent="submitInvite">
        <ElFormItem label="经销商">{{ inviting?.name_zh }}</ElFormItem>
        <ElFormItem label="姓名" required
          ><ElInput v-model.trim="name" maxlength="80"
        /></ElFormItem>
        <ElFormItem label="登录名" required
          ><ElInput v-model.trim="username" maxlength="64" autocomplete="off"
        /></ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="inviteVisible = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="saving"
          :disabled="!name || !username"
          @click="submitInvite"
          >生成邀请</ElButton
        >
      </template>
    </ElDialog>
    <ElDialog
      :model-value="!!invitation"
      title="经销商开通口令"
      width="470px"
      @close="invitation = ''"
    >
      <p class="mb-3">请把口令交给经销商。对方可在经销商登录页开通账号，口令 24 小时内有效。</p>
      <div class="flex gap-2">
        <ElInput :model-value="invitation" readonly aria-label="经销商开通口令" />
        <ElButton type="primary" @click="copyCode(invitation)">复制口令</ElButton>
      </div>
    </ElDialog>
  </ElCard>
</template>

<script setup lang="ts">
  import { ElMessage, ElMessageBox } from 'element-plus'
  import {
    fetchDealerAccounts,
    fetchDealerApplications,
    processDealerApplication,
    saveDealerAccount,
    type DealerAccountRow,
    type DealerApplication
  } from '@/api/waimao/dealer-accounts'
  import { useAuth } from '@/hooks/core/useAuth'

  defineOptions({ name: 'WaimaoDealerAccounts' })
  const { hasAuth } = useAuth()
  const rows = ref<DealerAccountRow[]>([])
  const keyword = ref('')
  const page = ref(1)
  const total = ref(0)
  const loading = ref(false)
  const saving = ref(false)
  const inviteVisible = ref(false)
  const invitation = ref('')
  const inviting = ref<DealerAccountRow>()
  const name = ref('')
  const username = ref('')
  const applicationView = ref(false)
  const applicant = ref<DealerAccountRow>()
  const applicationCode = ref('')
  const applications = ref<DealerApplication[]>([])
  const applicationStates: Record<string, string> = {
    INVITED: '待提交',
    PENDING: '待审核',
    APPROVED: '已通过',
    REJECTED: '已拒绝',
    EXPIRED: '已失效'
  }

  async function copyCode(value: string) {
    if (!value) return
    try {
      await navigator.clipboard.writeText(value)
      ElMessage.success('口令已复制')
    } catch {
      ElMessage.warning('请手动复制输入框中的口令')
    }
  }

  async function load() {
    loading.value = true
    try {
      const result = await fetchDealerAccounts({
        page: page.value,
        limit: 20,
        keyword: keyword.value.trim(),
        applications: applicationView.value ? 1 : undefined
      })
      rows.value = result.records
      total.value = result.total
    } finally {
      loading.value = false
    }
  }

  function search() {
    page.value = 1
    return load()
  }

  function openInvite(row: DealerAccountRow) {
    inviting.value = row
    name.value = ''
    username.value = ''
    inviteVisible.value = true
  }

  async function openApplications(row: DealerAccountRow) {
    applications.value = (await fetchDealerApplications(row.id)).records
    applicant.value = row
  }

  function closeApplications() {
    applicant.value = undefined
    applicationCode.value = ''
  }

  async function runApplication(action: 'issue' | 'approve' | 'reject', id?: number) {
    const row = applicant.value
    if (!row || saving.value) return
    const review =
      action === 'issue'
        ? undefined
        : await ElMessageBox.prompt('请填写审核说明', '经销商申请', {
            inputValidator: (value) => (value?.trim() ? true : '请输入说明')
          }).catch(() => undefined)
    if (action !== 'issue' && !review) return
    saving.value = true
    try {
      const result = await processDealerApplication({
        customer_id: row.id,
        action,
        id,
        reason: review?.value
      })
      applicationCode.value = result.code ?? ''
      if (result.invitation) {
        applicant.value = undefined
        invitation.value = result.invitation
      } else {
        await openApplications(row)
      }
      await load()
    } finally {
      saving.value = false
    }
  }

  async function submitInvite() {
    if (!inviting.value || saving.value) return
    await updateAccount(inviting.value, 'invite')
    inviteVisible.value = false
  }

  async function updateAccount(
    row: DealerAccountRow,
    action: Parameters<typeof saveDealerAccount>[0]['action']
  ) {
    const label = { invite: '邀请', reset: '重置凭据', disable: '停用', enable: '启用' }[action]
    if (action === 'reset' || action === 'disable') {
      const confirmed = await ElMessageBox.confirm(
        `确认${label}“${row.name_zh}”的主账号？现有会话将失效。`,
        label
      ).then(
        () => true,
        () => false
      )
      if (!confirmed) return
    }
    saving.value = true
    try {
      const result = await saveDealerAccount({
        id: row.account?.id ?? 0,
        customer_id: row.id,
        action,
        ...(action === 'invite' ? { name: name.value, username: username.value } : {})
      })
      invitation.value = result.invitation ?? ''
      ElMessage.success(`${label}成功`)
      await load()
    } finally {
      saving.value = false
    }
  }

  onMounted(load)
</script>
