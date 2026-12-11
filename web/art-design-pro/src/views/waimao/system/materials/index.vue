<template>
  <section class="page-content">
    <h1 class="mb-4 text-xl font-semibold">素材管理</h1>
    <ArtMaterialLibrary :can-delete="hasAuth('delete')" :can-update="hasAuth('update')" />
  </section>
</template>

<script setup lang="ts">
  import ArtMaterialLibrary from '@/components/core/forms/art-material-library/index.vue'
  import { useAuth } from '@/hooks/core/useAuth'

  const { hasAuth } = useAuth()
</script>
