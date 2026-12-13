<script setup lang="ts">
import { staffRequest, staffSession } from '@/api/staff'

definePage({ style: { navigationStyle: 'custom', navigationBarTitleText: '工作任务' } })

interface Task {
  id: number
  riqi: string
  rwnr: string
  sfwc_text: string
  user_id: string
}

const endpoint = '/api/workbench/tasks'
const rowList = ref<Task[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(true)
const saving = ref(0)
const error = ref('')
const allowed = ref(false)
const canComplete = ref(false)

/** PC 和 H5 读取同一任务列表及归属范围。 */
async function load(next = 1) {
  loading.value = true
  error.value = ''
  try {
    const result = await staffRequest<{ records: Task[], total: number }>(endpoint, { query: { page: next } })
    rowList.value = next === 1 ? result.records : [...rowList.value, ...result.records]
    total.value = result.total
    page.value = next
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

async function open() {
  if (!staffSession()) {
    uni.redirectTo({ url: '/pages/login/index?staff=1' })
    return
  }
  try {
    const { permissions } = await staffRequest<{ permissions: string[] }>('/api/user/info')
    const has = (mark: string) => permissions.includes(mark) || permissions.includes('*')
    allowed.value = has('waimao.menu.DmsTasks') && has('waimao.page.gongzuorenwu_list.view')
    canComplete.value = has('waimao.page.gongzuorenwu_list.update')
    if (allowed.value)
      await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    loading.value = false
  }
}

/** 完成操作沿用工作任务保存接口。 */
async function complete(task: Task) {
  saving.value = task.id
  error.value = ''
  try {
    await staffRequest(`${endpoint}/save`, {
      method: 'POST',
      data: { id: task.id, action: 'complete' },
    })
    await load()
  }
  catch (failure) {
    error.value = (failure as Error).message
  }
  finally {
    saving.value = 0
  }
}

onShow(open)
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell">
      <header class="dealer-nav-head">
        <navigator class="dealer-nav-back" url="/pages/staff/index" open-type="redirect">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />工作台
        </navigator>
        <h1 class="dealer-title">
          工作任务
        </h1>
      </header>
      <view v-if="error" class="dealer-error dealer-block" role="alert">
        {{ error }}
        <button class="dealer-button" @click="allowed ? load() : open()">
          重试
        </button>
      </view>
      <view v-if="loading" class="dealer-micro dealer-block" role="status">
        正在读取工作任务…
      </view>
      <view v-else-if="!allowed && !error" class="dealer-empty">
        当前账号未获授权查看工作任务。
      </view>
      <template v-if="allowed && !loading">
        <view v-if="!rowList.length && !error" class="dealer-empty">
          暂无工作任务。
        </view>
        <article v-for="task in rowList" :key="task.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <text class="dealer-micro">{{ task.riqi }} · {{ task.user_id }}</text>
            <text class="dealer-pill">{{ task.sfwc_text === '是' ? '已完成' : task.sfwc_text === '否' ? '待完成' : task.sfwc_text }}</text>
          </view>
          <view class="task-content dealer-rule-row">
            {{ task.rwnr }}
          </view>
          <button v-if="canComplete && task.sfwc_text !== '是'" class="dealer-button dealer-button--primary" :disabled="!!saving" @click="complete(task)">
            标记完成
          </button>
        </article>
        <button v-if="rowList.length < total" class="dealer-button" :disabled="!!saving" @click="load(page + 1)">
          加载更多
        </button>
      </template>
    </view>
  </view>
</template>

<style scoped>
.task-content {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
</style>
