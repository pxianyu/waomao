import type { DealerProfile } from '@/api/dealer'
import type { IUserInfoRes } from '@/api/types/login'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import {
  getUserInfo,
} from '@/api/login'

// 初始化状态
const userInfoState: IUserInfoRes = {
  userId: -1,
  username: '',
  nickname: '',
  avatar: '/static/images/default-avatar.png',
}

export const useUserStore = defineStore(
  'user',
  () => {
    // 定义用户信息
    const userInfo = ref<IUserInfoRes>({ ...userInfoState })
    const dealerStoreId = ref<number>()
    const dealerChannel = computed(() => {
      const channels = (userInfo.value as DealerProfile).channels
      if (dealerStoreId.value !== undefined) {
        const selected = channels?.find(channel => channel.id === dealerStoreId.value)
        if (selected)
          return selected
      }
      return channels?.find(channel => channel.id === 0) ?? channels?.[0]
    })
    // 设置用户信息
    const setUserInfo = (val: IUserInfoRes) => {
      // 若头像为空 则使用默认头像
      if (!val.avatar) {
        val.avatar = userInfoState.avatar
      }
      userInfo.value = val
    }
    const setUserAvatar = (avatar: string) => {
      userInfo.value.avatar = avatar
    }
    // 删除用户信息
    const clearUserInfo = () => {
      userInfo.value = { ...userInfoState }
      dealerStoreId.value = undefined
      uni.removeStorageSync('user')
    }

    /**
     * 获取用户信息
     */
    const fetchUserInfo = async () => {
      const res = await getUserInfo()
      setUserInfo(res)
      return res
    }

    return {
      userInfo,
      dealerStoreId,
      dealerChannel,
      clearUserInfo,
      fetchUserInfo,
      setUserInfo,
      setUserAvatar,
    }
  },
  {
    persist: true,
  },
)
