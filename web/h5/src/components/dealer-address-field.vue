<script setup lang="ts">
import regions from '@/data/china-regions.json'

const props = defineProps<{ disabled?: boolean }>()
const address = defineModel<string>({ required: true })
const provinces = regions as Record<string, Record<string, string[]>>
const province = ref('')
const city = ref('')
const district = ref('')
const detail = ref('')
const manual = ref(false)
const cities = computed(() => provinces[province.value] ?? {})
const districts = computed(() => cities.value[city.value] ?? [])
const region = computed(() => [province.value, city.value, district.value].filter(Boolean))
const prefix = computed(() => region.value.filter((name, index, names) => names.indexOf(name) === index).join(' '))
const limit = computed(() => 255 - (manual.value || !prefix.value ? 0 : prefix.value.length + 1))
const browserInput = 'input'
let localAddress: string | undefined

watch(address, (value) => {
  if (value === localAddress)
    return
  const [first, second, third, ...rest] = value.split(' ')
  const isMunicipality = !!provinces[first]?.[first]
  const valid = isMunicipality ? provinces[first][first].includes(second) : provinces[first]?.[second]?.includes(third)
  province.value = valid ? first : ''
  city.value = valid ? (isMunicipality ? first : second) : ''
  district.value = valid ? (isMunicipality ? second : third) : ''
  detail.value = valid ? (isMunicipality ? [third, ...rest] : rest).join(' ').trim() : value
  manual.value = !!value && !valid
}, { immediate: true })

function sync() {
  localAddress = detail.value.trim() && (manual.value || district.value)
    ? [manual.value ? '' : prefix.value, detail.value.trim()].filter(Boolean).join(' ')
    : ''
  address.value = localAddress
}

function selectProvince(value: string) {
  province.value = value
  const names = Object.keys(cities.value)
  city.value = names.length === 1 ? names[0] : ''
  district.value = ''
  sync()
}
</script>

<template>
  <fieldset class="shipping-address" :disabled="props.disabled">
    <view class="shipping-address-head">
      <legend>收货地址</legend>
      <button class="dealer-button dealer-button--plain shipping-address-mode" :disabled="props.disabled" @click="manual = !manual; sync()">
        {{ manual ? '选择省市区' : '手动填写地址' }}
      </button>
    </view>
    <view v-if="!manual" class="shipping-address-region">
      <select class="dealer-control" aria-label="省份" :value="province" @change="selectProvince(($event.target as HTMLSelectElement).value)">
        <option value="" disabled>
          省份
        </option>
        <option v-for="(_, name) in provinces" :key="name" :value="name">
          {{ name }}
        </option>
      </select>
      <select class="dealer-control" aria-label="城市" :value="city" :disabled="!province" @change="city = ($event.target as HTMLSelectElement).value; district = ''; sync()">
        <option value="" disabled>
          城市
        </option>
        <option v-for="(_, name) in cities" :key="name" :value="name">
          {{ name }}
        </option>
      </select>
      <select class="dealer-control" aria-label="区县" :value="district" :disabled="!city" @change="district = ($event.target as HTMLSelectElement).value; sync()">
        <option value="" disabled>
          区县
        </option>
        <option v-for="name in districts" :key="name" :value="name">
          {{ name }}
        </option>
      </select>
    </view>
    <label class="dealer-field">
      <text>{{ manual ? '完整地址' : '详细地址' }}</text>
      <!-- #ifdef H5 -->
      <component :is="browserInput" class="dealer-input" autocomplete="street-address" :aria-label="manual ? '完整地址' : '详细地址'" :value="detail" :maxlength="limit" :disabled="props.disabled" :placeholder="manual ? '省市区、街道及门牌号' : '街道、小区、楼栋及门牌号'" @input="detail = ($event.target as HTMLInputElement).value; sync()" />
      <!-- #endif -->
      <!-- #ifndef H5 -->
      <input v-model="detail" class="dealer-input" :aria-label="manual ? '完整地址' : '详细地址'" :maxlength="limit" :disabled="props.disabled" @input="sync()">
      <!-- #endif -->
    </label>
  </fieldset>
</template>

<style scoped>
.shipping-address {
  min-width: 0;
  margin: 14px 0 0;
  padding: 0;
  border: 0;
}

.shipping-address-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.shipping-address legend {
  padding: 0;
  font-size: 14px;
  font-weight: 650;
}

.shipping-address-mode {
  min-height: 36px;
  padding-inline: 6px;
  color: var(--dealer-accent);
  font-size: 13px;
}

.shipping-address-region {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 6px;
}

.shipping-address-region .dealer-control {
  min-width: 0;
  padding: 0 26px 0 8px;
  background-position:
    calc(100% - 14px) 50%,
    calc(100% - 9px) 50%;
  text-overflow: ellipsis;
}

@media (max-width: 400px) {
  .shipping-address-region {
    grid-template-columns: minmax(0, 1fr);
    gap: 8px;
  }
}

.shipping-address .dealer-field {
  margin-top: 10px;
}
</style>
