<!-- 导出任务通知组件 -->
<template>
  <div
    class="art-notification-panel art-card-sm !shadow-xl"
    :style="{
      transform: show ? 'scaleY(1)' : 'scaleY(0.9)',
      opacity: show ? 1 : 0
    }"
    v-show="visible"
    @click.stop
  >
    <div class="flex-cb px-3.5 mt-3.5">
      <span class="text-base font-medium text-g-800">导出通知</span>
      <span class="text-xs text-g-500"> {{ summary.total }} 条 </span>
    </div>

    <ul class="box-border flex items-end w-full h-12.5 px-3.5 border-b-d">
      <li
        v-for="(item, index) in barList"
        :key="item.status"
        class="h-12 leading-12 mr-5 overflow-hidden text-[13px] text-g-700 c-p select-none"
        :class="{ 'bar-active': barActiveIndex === index }"
        @click="changeBar(index)"
      >
        {{ item.name }} ({{ item.num }})
      </li>
    </ul>

    <div class="w-full h-[calc(100%-95px)]">
      <div class="h-[calc(100%-60px)] overflow-y-scroll scrollbar-thin">
        <div v-if="loading" class="flex-cc h-full text-xs text-g-500">加载中...</div>
        <div v-else-if="errorMessage" class="flex-col flex-cc h-full px-5 text-center">
          <ArtSvgIcon icon="ri:error-warning-line" class="text-5xl text-danger" />
          <p class="mt-3.5 text-xs text-g-500">{{ errorMessage }}</p>
          <ElButton class="mt-3" size="small" @click="loadNotifications">重试</ElButton>
        </div>
        <ul v-else-if="filteredList.length > 0">
          <li
            v-for="item in filteredList"
            :key="item.id"
            class="box-border flex-c px-3.5 py-3.5 c-p last:border-b-0 hover:bg-g-200/60"
            @click="handleViewAll"
          >
            <div
              class="size-9 leading-9 text-center rounded-lg flex-cc"
              :class="[getNoticeStyle(item.status).iconClass]"
            >
              <ArtSvgIcon
                class="text-lg !bg-transparent"
                :icon="getNoticeStyle(item.status).icon"
              />
            </div>
            <div class="w-[calc(100%-45px)] ml-3.5">
              <h4 class="text-sm font-normal leading-5.5 text-g-900">
                {{ datasetText(item.dataset) }} · {{ statusText(item.status) }}
              </h4>
              <p class="mt-1.5 text-xs text-g-500">
                {{ item.file_name || item.error_message || `任务 #${item.id}` }}
              </p>
              <p class="mt-1 text-xs text-g-500">
                {{ item.finished_at || item.created_at || '-' }}
              </p>
            </div>
          </li>
        </ul>
        <div v-else class="relative top-25 h-full text-g-500 text-center !bg-transparent">
          <ArtSvgIcon icon="system-uicons:inbox" class="text-5xl" />
          <p class="mt-3.5 text-xs !bg-transparent">暂无{{ barList[barActiveIndex].name }}</p>
        </div>
      </div>

      <div class="relative box-border w-full px-3.5">
        <ElButton class="w-full mt-3" @click="handleViewAll" v-ripple> 查看全部导出任务 </ElButton>
      </div>
    </div>

    <div class="h-25"></div>
  </div>
</template>

<script setup lang="ts">
  import { computed, ref, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import { useMenuStore } from '@/store/modules/menu'
  import { findMenuPathByAuthMark } from '@/utils/menu-tree'
  import {
    fetchExportTaskNotifications,
    type ExportTaskNotificationSummary,
    type ExportTaskStatus
  } from '@/api/waimao/export-task'

  defineOptions({ name: 'ArtNotification' })

  interface BarItem {
    name: string
    status: ExportTaskStatus | 'ALL'
    num: number
  }

  interface NoticeStyle {
    /** 图标 */
    icon: string
    /** icon 样式 */
    iconClass: string
  }

  const props = defineProps<{
    value: boolean
  }>()

  const emit = defineEmits<{
    'update:value': [value: boolean]
  }>()

  const router = useRouter()
  const menuStore = useMenuStore()
  const show = ref(false)
  const visible = ref(false)
  const barActiveIndex = ref(0)
  const loading = ref(false)
  const errorMessage = ref('')
  const summary = ref<ExportTaskNotificationSummary>({
    items: [],
    total: 0,
    status_counts: {
      PENDING: 0,
      RUNNING: 0,
      SUCCESS: 0,
      FAILED: 0
    },
    active_count: 0
  })

  const statusOptions: Array<{ label: string; value: ExportTaskStatus }> = [
    { label: '等待中', value: 'PENDING' },
    { label: '执行中', value: 'RUNNING' },
    { label: '已完成', value: 'SUCCESS' },
    { label: '失败', value: 'FAILED' }
  ]

  const datasetOptions = [
    { label: '采购明细统计', value: 'purchase_stats' },
    { label: '报价单', value: 'quotation' },
    { label: '报价明细统计', value: 'quotation_stats' },
    { label: '销售订单', value: 'sales' },
    { label: '销售明细统计', value: 'sales_stats' },
    { label: '出运明细统计', value: 'shipping_stats' },
    { label: '员工业绩统计', value: 'employee_stats' }
  ]

  const barList = computed<BarItem[]>(() => [
    {
      name: '全部',
      status: 'ALL',
      num: summary.value.total
    },
    {
      name: '进行中',
      status: 'RUNNING',
      num: summary.value.status_counts.PENDING + summary.value.status_counts.RUNNING
    },
    {
      name: '失败',
      status: 'FAILED',
      num: summary.value.status_counts.FAILED
    }
  ])

  const filteredList = computed(() => {
    const current = barList.value[barActiveIndex.value]
    if (!current || current.status === 'ALL') {
      return summary.value.items
    }
    if (current.status === 'RUNNING') {
      return summary.value.items.filter(
        (item) => item.status === 'PENDING' || item.status === 'RUNNING'
      )
    }

    return summary.value.items.filter((item) => item.status === current.status)
  })

  const datasetText = (dataset?: string) => {
    return datasetOptions.find((item) => item.value === dataset)?.label || dataset || '导出任务'
  }

  const statusText = (status?: string) => {
    return statusOptions.find((item) => item.value === status)?.label || status || '-'
  }

  // 样式管理
  const useNotificationStyles = () => {
    const noticeStyleMap: Record<ExportTaskStatus, NoticeStyle> = {
      PENDING: {
        icon: 'ri:notification-3-line',
        iconClass: 'bg-theme/12 text-theme'
      },
      RUNNING: {
        icon: 'ri:loader-2-line',
        iconClass: 'bg-warning/12 text-warning'
      },
      SUCCESS: {
        icon: 'ri:checkbox-circle-line',
        iconClass: 'bg-success/12 text-success'
      },
      FAILED: {
        icon: 'ri:error-warning-line',
        iconClass: 'bg-danger/12 text-danger'
      }
    }

    const getNoticeStyle = (type?: string): NoticeStyle => {
      const defaultStyle: NoticeStyle = {
        icon: 'ri:arrow-right-circle-line',
        iconClass: 'bg-theme/12 text-theme'
      }

      return noticeStyleMap[type as ExportTaskStatus] || defaultStyle
    }

    return {
      getNoticeStyle
    }
  }

  // 动画管理
  const useNotificationAnimation = () => {
    const showNotice = (open: boolean) => {
      if (open) {
        visible.value = true
        setTimeout(() => {
          show.value = true
        }, 5)
      } else {
        show.value = false
        setTimeout(() => {
          visible.value = false
        }, 350)
      }
    }

    return {
      showNotice
    }
  }

  const loadNotifications = async () => {
    loading.value = true
    errorMessage.value = ''
    try {
      summary.value = await fetchExportTaskNotifications()
    } catch {
      errorMessage.value = '导出通知加载失败'
    } finally {
      loading.value = false
    }
  }

  const changeBar = (index: number) => {
    barActiveIndex.value = index
  }

  const handleViewAll = () => {
    emit('update:value', false)
    const exportTaskPath = findMenuPathByAuthMark(
      menuStore.menuList,
      'waimao.page.export_task_center'
    )
    router.push(exportTaskPath || '/waimao/system/export-tasks')
  }

  const { getNoticeStyle } = useNotificationStyles()
  const { showNotice } = useNotificationAnimation()

  // 监听属性变化
  watch(
    () => props.value,
    (newValue) => {
      showNotice(newValue)
      if (newValue) {
        loadNotifications()
      }
    }
  )
</script>

<style scoped>
  @reference '@styles/core/tailwind.css';

  .art-notification-panel {
    @apply absolute 
    top-14.5 
    right-5 
    w-90 
    h-125 
    overflow-hidden 
    transition-all 
    duration-300
    origin-top 
    will-change-[top,left] 
    max-[640px]:top-[65px]
    max-[640px]:right-0
    max-[640px]:w-full 
    max-[640px]:h-[80vh];
  }

  .bar-active {
    color: var(--theme-color) !important;
    border-bottom: 2px solid var(--theme-color);
  }

  .scrollbar-thin::-webkit-scrollbar {
    width: 5px !important;
  }

  .dark .scrollbar-thin::-webkit-scrollbar-track {
    background-color: var(--default-box-color);
  }

  .dark .scrollbar-thin::-webkit-scrollbar-thumb {
    background-color: #222 !important;
  }
</style>
