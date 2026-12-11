<!-- 系统设置页面 -->
<template>
  <div class="art-full-height">
    <ElCard class="art-table-card">
      <div class="settings-toolbar">
        <ElButton :loading="loading" @click="loadSettings" v-ripple>
          <ArtSvgIcon icon="ri:refresh-line" class="mr-1" />
          刷新
        </ElButton>
        <ElButton type="primary" :loading="saving" v-auth="'update'" @click="saveSettings" v-ripple>
          <ArtSvgIcon icon="ri:save-3-line" class="mr-1" />
          提交保存
        </ElButton>
      </div>

      <ElSkeleton :loading="loading" animated>
        <ElTabs v-model="activeTab" class="settings-tabs">
          <ElTabPane label="基本设置" name="basic">
            <ElForm label-position="top" :model="form" class="settings-form">
              <div class="logo-row">
                <ElFormItem label="公司 LOGO">
                  <div class="logo-controls">
                    <ElInput v-model="form.logo" placeholder="请输入 LOGO 图片地址" clearable />
                    <ArtMaterialUpload
                      accept=".jpg,.jpeg,.png,.gif,.webp"
                      :auto-upload="false"
                      :show-file-list="false"
                      :on-change="selectLogo"
                    >
                      <ElButton>
                        <ArtSvgIcon icon="ri:upload-2-line" class="mr-1" />
                        选择 LOGO
                      </ElButton>
                    </ArtMaterialUpload>
                  </div>
                </ElFormItem>
                <img
                  v-if="logoPreview && !logoPreviewFailed"
                  class="logo-preview"
                  :src="logoPreview"
                  alt="logo"
                  @error="logoPreviewFailed = true"
                />
              </div>

              <div class="basic-grid">
                <ElFormItem
                  v-for="field in basicFields"
                  :key="field.key"
                  :label="field.label"
                  :class="{ 'basic-grid-full': field.type === 'textarea' }"
                >
                  <ElInput
                    v-if="field.type === 'textarea'"
                    v-model="form[field.key]"
                    type="textarea"
                    :rows="4"
                    clearable
                  />
                  <ElInput v-else v-model="form[field.key]" clearable />
                </ElFormItem>
              </div>
            </ElForm>
          </ElTabPane>

          <ElTabPane label="售后服务" name="after-sales">
            <ElForm label-position="top" :model="form" class="settings-form">
              <ElFormItem label="允许新增售后申请">
                <div>
                  <ElSwitch
                    v-model="form.dealer_after_sales_enabled"
                    active-value="1"
                    inactive-value="0"
                    aria-label="允许新增售后申请"
                  />
                  <p class="text-sm"
                    >关闭后，经销商与员工无法提交新申请，已有售后可继续查询和处理。</p
                  >
                </div>
              </ElFormItem>
            </ElForm>
          </ElTabPane>
          <ElTabPane label="经销商订货" name="dealer">
            <ElForm label-position="top" :model="form" class="settings-form">
              <ElFormItem label="厂家账套收款账户">
                <ElSelect
                  v-model="form.dealer_receipt_account_id"
                  clearable
                  :value-on-clear="''"
                  placeholder="从人民币结算账户中选择"
                >
                  <ElOption
                    v-for="account in receiptAccounts"
                    :key="account.id"
                    :label="`${account.account_name} · ${account.bank_name} · ${account.account_no}`"
                    :value="String(account.id)"
                  />
                </ElSelect>
                <p class="text-sm">适用于厂家直营及共享厂家账套的门店。</p>
              </ElFormItem>
              <ElFormItem label="订货端首页公告">
                <ElInput
                  v-model="form.dealer_announcement"
                  type="textarea"
                  :rows="3"
                  :maxlength="300"
                  show-word-limit
                  placeholder="留空后隐藏公告"
                />
              </ElFormItem>
              <ElFormItem label="经销商报价默认有效期（天）">
                <ElInput
                  v-model.trim="form.dealer_quote_valid_days"
                  inputmode="numeric"
                  maxlength="3"
                  clearable
                  placeholder="留空由报价人选择，最多 365 天"
                />
              </ElFormItem>
              <ElFormItem label="自主订货免审金额上限（元）">
                <ElInput
                  v-model.trim="form.dealer_auto_confirm_limit"
                  inputmode="decimal"
                  clearable
                  placeholder="留空关闭免审"
                />
              </ElFormItem>
              <ElFormItem label="厂家账套免审出库仓库">
                <ElSelect
                  v-model="form.dealer_auto_confirm_warehouse"
                  clearable
                  placeholder="未选择时，厂家账套订单走人工审核"
                >
                  <ElOption
                    v-for="warehouse in warehouses"
                    :key="warehouse.value"
                    :label="warehouse.label"
                    :value="String(warehouse.value)"
                  />
                </ElSelect>
              </ElFormItem>
              <p class="text-sm"
                >免审用于金额在上限内、库存可预占的自主订货。正式报价转单、代客订单及库存不足订单进入人工审核。</p
              >
              <ElFormItem label="经销商采购价计税方式">
                <ElSelect v-model="dealerTax.mode">
                  <ElOption label="暂未启用计税" value="DISABLED" />
                  <ElOption label="采购价已含税" value="INCLUSIVE" />
                  <ElOption label="采购价未含税" value="EXCLUSIVE" />
                </ElSelect>
              </ElFormItem>
              <template v-if="dealerTax.mode !== 'DISABLED'">
                <ElFormItem label="税率（%）" required>
                  <ElInput
                    v-model.trim="dealerTax.rate"
                    inputmode="decimal"
                    placeholder="填写实际适用税率"
                  />
                </ElFormItem>
                <ElFormItem label="税额舍入">
                  <ElSelect v-model="dealerTax.scale">
                    <ElOption :value="2" label="四舍五入到分" />
                    <ElOption :value="4" label="四舍五入到小数点后四位" />
                  </ElSelect>
                </ElFormItem>
                <ElFormItem label="运费及杂费参与计税">
                  <ElSwitch v-model="dealerTax.tax_fees" />
                </ElFormItem>
                <p class="text-sm"
                  >按折扣后的货款计税。正式报价和订单沿用签发或下单时采用的计税口径。</p
                >
              </template>
            </ElForm>
          </ElTabPane>
          <ElTabPane label="编号设置" name="number">
            <ElForm label-position="top" :model="form" class="number-form">
              <div class="number-grid">
                <div v-for="group in numberGroups" :key="group.prefix" class="number-row">
                  <div class="number-title">{{ group.label }}</div>
                  <ElFormItem label="文本前缀">
                    <ElInput v-model="form[`${group.prefix}_wenben`]" clearable />
                  </ElFormItem>
                  <ElFormItem label="日期规则">
                    <ElSelect v-model="form[`${group.prefix}_wenben1`]">
                      <ElOption
                        v-for="mode in numberModes"
                        :key="mode"
                        :label="mode"
                        :value="mode"
                      />
                    </ElSelect>
                  </ElFormItem>
                  <ElFormItem label="编号宽度">
                    <ElInput
                      v-model="form[`${group.prefix}_width`]"
                      inputmode="numeric"
                      clearable
                    />
                  </ElFormItem>
                </div>
              </div>
            </ElForm>
          </ElTabPane>
        </ElTabs>
      </ElSkeleton>
    </ElCard>
  </div>
</template>

<script setup lang="ts">
  import { fetchGetSystemSettings, fetchSaveSystemSettings } from '@/api/system-manage'
  import ArtSvgIcon from '@/components/core/base/art-svg-icon/index.vue'
  import type { UploadFile } from 'element-plus'
  import request from '@/utils/http'

  defineOptions({ name: 'SystemSettings' })

  type BasicField = {
    key: string
    label: string
    type?: 'text' | 'textarea'
  }

  type NumberGroup = {
    prefix: string
    label: string
    defaultPrefix: string
  }

  const basicFields: BasicField[] = [
    { key: 'company_name', label: '公司(工厂)名称' },
    { key: 'system_name', label: '系统名称' },
    { key: 'fuzerenname', label: '公司(工厂)负责人' },
    { key: 'bumentel', label: '负责人电话' },
    { key: 'ename', label: '英文名称' },
    { key: 'lianxiren', label: '联系人' },
    { key: 'tel', label: '公司电话' },
    { key: 'fax', label: '公司传真' },
    { key: 'email', label: '公司邮箱' },
    { key: 'address', label: '中文地址' },
    { key: 'eaddress', label: '英文地址' },
    { key: 'website', label: '公司网站' },
    { key: 'beizhu', label: '备注', type: 'textarea' }
  ]

  const numberGroups: NumberGroup[] = [
    { prefix: 'custom', label: '客户编号', defaultPrefix: 'CN' },
    { prefix: 'product', label: '产品编号', defaultPrefix: 'PN' },
    { prefix: 'gongyingshang', label: '供应商编号', defaultPrefix: 'GYS' },
    { prefix: 'baojiadan', label: '报价单编号', defaultPrefix: 'BJ' },
    { prefix: 'yangpindan', label: '样品单编号', defaultPrefix: 'YP' },
    { prefix: 'xiaoshoudingdan', label: '销售订单编号', defaultPrefix: 'XS' },
    { prefix: 'caigoudingdan', label: '采购订单编号', defaultPrefix: 'CG' },
    { prefix: 'chuyundan', label: '出运单编号', defaultPrefix: 'CY' },
    { prefix: 'pandiandan', label: '盘点单编号', defaultPrefix: 'PD' },
    { prefix: 'chukudan', label: '出库单编号', defaultPrefix: 'CK' },
    { prefix: 'rukudan', label: '入库单编号', defaultPrefix: 'RK' }
  ]

  const numberModes = ['年月日+ID', '年月+ID', '年+ID']
  const settingKeys: string[] = [
    'logo',
    'dealer_auto_confirm_limit',
    'dealer_auto_confirm_warehouse',
    'dealer_announcement',
    'dealer_receipt_account_id',
    'dealer_quote_valid_days',
    ...basicFields.map((field) => field.key),
    ...numberGroups.flatMap((group) => [
      `${group.prefix}_wenben`,
      `${group.prefix}_wenben1`,
      `${group.prefix}_width`
    ])
  ]

  const route = useRoute()
  const router = useRouter()
  const activeTab = ref(route.query.tab === 'after-sales' ? 'after-sales' : 'basic')
  const warehouses = ref<Array<{ label: string; value: number }>>([])
  const receiptAccounts = ref<
    Array<{ id: number; account_name: string; bank_name: string; account_no: string }>
  >([])
  const loading = ref(false)
  const saving = ref(false)
  const form = reactive<Api.SystemManage.SystemSettings>(createDefaultSettings())
  const defaultDealerTax = { mode: 'DISABLED', rate: '', tax_fees: false, scale: 2 }
  const dealerTax = reactive({ ...defaultDealerTax })
  const logoPreviewFailed = ref(false)
  const selectedLogoFile = shallowRef<File | null>(null)
  const selectedLogoPreview = ref('')

  const logoPreview = computed(() => {
    if (selectedLogoPreview.value !== '') {
      return selectedLogoPreview.value
    }

    const value = form.logo.trim()
    if (value === '') {
      return ''
    }
    if (value.startsWith('http://') || value.startsWith('https://') || value.startsWith('/')) {
      return value
    }
    if (/^\d{8}\//.test(value)) {
      return `/data/imgs/${value.replace(/^\/+/, '')}`
    }
    return `/${value.replace(/^\/+/, '')}`
  })

  watch(logoPreview, () => {
    logoPreviewFailed.value = false
  })

  watch(
    activeTab,
    async (tab) => {
      if (tab === 'dealer') {
        const [warehouseOptions, accounts] = await Promise.all([
          request.get<{ items: typeof warehouses.value }>({
            url: '/api/system/settings',
            params: { kind: 'dealer_warehouses' }
          }),
          request.get<{ items: typeof receiptAccounts.value }>({
            url: '/api/system/settings',
            params: { kind: 'dealer_receipt_accounts' }
          })
        ])
        warehouses.value = warehouseOptions.items
        receiptAccounts.value = accounts.items
      }
    },
    { immediate: true }
  )

  onMounted(() => {
    loadSettings()
  })

  onBeforeUnmount(clearSelectedLogo)

  async function loadSettings() {
    loading.value = true
    try {
      applySettings(await fetchGetSystemSettings())
    } finally {
      loading.value = false
    }
  }

  async function saveSettings() {
    saving.value = true
    try {
      if (activeTab.value === 'after-sales') {
        await request.post({
          url: '/api/system/settings/after-sales',
          data: { dealer_after_sales_enabled: form.dealer_after_sales_enabled }
        })
        await router.replace({ query: { ...route.query, tab: 'after-sales' } })
        window.location.reload()
        return
      }
      const payload = buildPayload()
      if (selectedLogoFile.value) {
        const data = new FormData()
        Object.entries(payload).forEach(([key, value]) => data.append(key, value ?? ''))
        data.append('logo_file', selectedLogoFile.value)
        await fetchSaveSystemSettings(data)
      } else {
        await fetchSaveSystemSettings(payload)
      }
      applySettings(await fetchGetSystemSettings())
      clearSelectedLogo()
      ElMessage.success('系统设置已保存')
    } finally {
      saving.value = false
    }
  }

  function createDefaultSettings(): Api.SystemManage.SystemSettings {
    const settings = {} as Api.SystemManage.SystemSettings
    settingKeys.forEach((key) => {
      settings[key] = ''
    })
    numberGroups.forEach((group) => {
      settings[`${group.prefix}_wenben`] = group.defaultPrefix
      settings[`${group.prefix}_wenben1`] = '年+ID'
      settings[`${group.prefix}_width`] = '100'
    })

    return settings
  }

  function applySettings(settings: Api.SystemManage.SystemSettings) {
    form.dealer_after_sales_enabled = settings.dealer_after_sales_enabled
    const defaults = createDefaultSettings()
    settingKeys.forEach((key) => {
      const value = String(settings[key] ?? '').trim()
      form[key] = value !== '' ? value : (defaults[key] ?? '')
    })
    Object.assign(
      dealerTax,
      settings.dealer_tax ? JSON.parse(settings.dealer_tax) : defaultDealerTax
    )
  }

  function buildPayload(): Api.SystemManage.SaveSystemSettingsParams {
    const payload: Record<string, string> = {}
    settingKeys.forEach((key) => {
      payload[key] = form[key] ?? ''
    })
    payload.dealer_tax = dealerTax.mode === 'DISABLED' ? '' : JSON.stringify(dealerTax)

    return payload
  }

  function selectLogo(uploadFile: UploadFile) {
    const file = uploadFile.raw
    if (!file) {
      return
    }
    if (!['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(file.type)) {
      ElMessage.error('仅支持 jpg/jpeg/png/gif/webp')
      return
    }
    if (file.size > 5 * 1024 * 1024) {
      ElMessage.error('公司 LOGO 不能超过 5 MB')
      return
    }

    clearSelectedLogo()
    selectedLogoFile.value = file
    selectedLogoPreview.value = URL.createObjectURL(file)
  }

  function clearSelectedLogo() {
    if (selectedLogoPreview.value !== '') {
      URL.revokeObjectURL(selectedLogoPreview.value)
    }
    selectedLogoFile.value = null
    selectedLogoPreview.value = ''
  }
</script>

<style scoped lang="scss">
  .settings-toolbar {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-bottom: 16px;
  }

  .settings-tabs {
    min-height: 520px;
  }

  .settings-form,
  .number-form {
    padding-top: 8px;
  }

  .logo-row {
    display: grid;
    grid-template-columns: minmax(240px, 420px) 88px;
    gap: 16px;
    align-items: end;
    margin-bottom: 12px;
  }

  .logo-preview {
    width: 88px;
    height: 88px;
    object-fit: contain;
    background: var(--el-fill-color-lighter);
    border: 1px solid var(--el-border-color-light);
    border-radius: 6px;
  }

  .logo-controls {
    display: flex;
    gap: 8px;
    width: 100%;
  }

  .basic-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 4px 18px;
  }

  .basic-grid-full {
    grid-column: 1 / -1;
  }

  .number-grid {
    display: grid;
    gap: 14px;
  }

  .number-row {
    display: grid;
    grid-template-columns: 150px minmax(160px, 1fr) minmax(150px, 220px) minmax(120px, 180px);
    gap: 16px;
    align-items: center;
    padding-bottom: 2px;
  }

  .number-title {
    font-weight: 600;
    color: var(--art-text-gray-800);
  }

  @media (max-width: 900px) {
    .settings-toolbar,
    .logo-row,
    .basic-grid,
    .number-row {
      display: flex;
      flex-direction: column;
      align-items: stretch;
    }

    .settings-toolbar {
      gap: 8px;
    }
  }
</style>
