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
const filter = ref<'ALL' | 'PENDING' | 'DONE'>('ALL')
const loading = ref(true)
const loadingMore = ref(false)
const saving = ref(0)
const error = ref('')
const allowed = ref(false)
const canComplete = ref(false)
const filteredRows = computed(() => {
  if (filter.value === 'PENDING')
    return rowList.value.filter(task => task.sfwc_text !== '是')
  if (filter.value === 'DONE')
    return rowList.value.filter(task => task.sfwc_text === '是')
  return rowList.value
})

function goBack() {
  if (getCurrentPages().length > 1)
    uni.navigateBack()
  else
    uni.reLaunch({ url: '/pages/staff/index' })
}

/** PC 和 H5 读取同一任务列表及归属范围。 */
async function load(next = 1) {
  if (next === 1)
    loading.value = true
  else
    loadingMore.value = true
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
    loadingMore.value = false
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
  if (!(await uni.showModal({ title: '标记完成', content: '确认将此项工作任务标记为已完成？' })).confirm)
    return
  saving.value = task.id
  error.value = ''
  try {
    await staffRequest(`${endpoint}/save`, {
      method: 'POST',
      data: { id: task.id, action: 'complete' },
    })
    task.sfwc_text = '是'
    uni.showToast({ title: '已标记完成', icon: 'success' })
  }
  catch (failure) {
    error.value = (failure as Error).message
    uni.showToast({ title: error.value, icon: 'none' })
  }
  finally {
    saving.value = 0
  }
}

onShow(open)
</script>

<template>
  <view class="dealer-screen">
    <view class="dealer-shell task-shell">
      <header class="dealer-nav-head">
        <button class="dealer-nav-back" @click="goBack">
          <text class="dealer-icon i-carbon-chevron-left" aria-hidden="true" />工作台
        </button>
        <h1 class="dealer-title">
          工作任务
        </h1>
      </header>
      <view v-if="error" class="dealer-banner dealer-banner--error dealer-block" role="alert">
        <text>{{ error }}</text>
        <button class="dealer-button" @click="allowed ? load() : open()">
          重试
        </button>
      </view>
      <view v-if="loading && !rowList.length" class="dealer-paper dealer-block dealer-skeleton-card" role="status" aria-label="正在读取工作任务">
        <view class="dealer-skeleton-line dealer-skeleton-line--title" />
        <view class="dealer-skeleton-line dealer-skeleton-line--short" />
      </view>
      <view v-else-if="!allowed && !error" class="dealer-empty">
        当前账号未获授权查看工作任务。
      </view>
      <template v-if="allowed && (!loading || rowList.length)">
        <view class="task-filters dealer-block" role="group" aria-label="任务状态">
          <button v-for="item in [{ id: 'ALL', label: '全部' }, { id: 'PENDING', label: '待完成' }, { id: 'DONE', label: '已完成' }] as const" :key="item.id" class="dealer-button" :class="{ 'dealer-button--primary': filter === item.id }" :aria-pressed="filter === item.id" @click="filter = item.id">
            {{ item.label }}
          </button>
        </view>
        <view v-if="!filteredRows.length && !error" class="dealer-empty">
          {{ filter === 'ALL' ? '暂无工作任务' : '当前筛选下暂无工作任务' }}
        </view>
        <article v-for="task in filteredRows" :key="task.id" class="dealer-paper dealer-block">
          <view class="dealer-summary-line">
            <text class="dealer-micro">{{ task.riqi }} · {{ task.user_id }}</text>
            <text class="dealer-pill" :class="task.sfwc_text === '是' ? 'dealer-pill--success' : 'dealer-pill--transfer'">
              {{ task.sfwc_text === '是' ? '已完成' : task.sfwc_text === '否' ? '待完成' : task.sfwc_text }}
            </text>
          </view>
          <view class="task-content dealer-rule-row">
            {{ task.rwnr }}
          </view>
          <button v-if="canComplete && task.sfwc_text !== '是'" class="dealer-button dealer-button--primary" :disabled="!!saving" @click="complete(task)">
            标记完成
          </button>
        </article>
        <button v-if="rowList.length < total" class="dealer-button dealer-block" :disabled="loadingMore || !!saving" @click="load(page + 1)">
          {{ loadingMore ? '加载中…' : '加载更多' }}
        </button>
      </template>
    </view>
  </view>
</template>

<style scoped>
.task-shell {
  max-width: var(--staff-measure);
}

.task-filters {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.task-content {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
</style>
