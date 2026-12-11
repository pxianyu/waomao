export const manualSurfaceKeys = {
  auditDelete: 'src/views/waimao/inventory/audits/index.vue:messagebox:deleteAudit',
  auditDetail: 'src/views/waimao/inventory/audits/index.vue:dialog:detailVisible',
  commissionDelete: 'src/views/waimao/finance/order-profits/index.vue:messagebox:deleteCommission',
  outboundDelete: 'src/views/waimao/inventory/out-orders/index.vue:messagebox:deleteOrder',
  outboundDetail:
    'src/views/waimao/inventory/components/InventoryOrderDetailDialog.vue:dialog:modelValue',
  productImport: 'src/views/waimao/product/list/index.vue:dialog:importVisible',
  productQuickQuote: 'src/views/waimao/product/list/index.vue:dialog:quickQuoteVisible',
  scheduleDelete: 'src/views/waimao/workbench/dashboard/index.vue:messagebox:deleteSchedule',
  scheduleOpen: 'src/views/waimao/workbench/dashboard/index.vue:dialog:scheduleDialogVisible'
} as const

export const manuallyExercisedDeclarationKeys = new Set(Object.values(manualSurfaceKeys))
