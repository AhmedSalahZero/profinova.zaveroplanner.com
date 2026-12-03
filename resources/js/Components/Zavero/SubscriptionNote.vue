<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useSubscriptionStore } from '@/stores/subscription'
import { tx } from '@/i18n/tx'

const page = usePage()
const store = useSubscriptionStore()
const user = computed(() => page.props.auth?.user ?? null)

const visible = computed(() =>
  !!user.value &&
  !user.value.is_super_admin &&
  (store.isExpired || store.isExpiringSoon),
)

const message = computed(() => {
  if (store.isExpired) return store.message || tx('Subscription expired. Please contact support.')
  return `Your subscription will expire in ${store.remainingDays} day${store.remainingDays === 1 ? '' : 's'}.`
})

let interval
onMounted(() => {
  if (!user.value || user.value.is_super_admin) return
  store.fetchStatus()
  interval = window.setInterval(() => store.fetchStatus(), 24 * 60 * 60 * 1000)
})
onBeforeUnmount(() => interval && window.clearInterval(interval))
</script>

<template>
  <div v-if="visible" class="wrap subscription-note">
    <div class="note" :class="{ bad: store.isExpired, warn: !store.isExpired }">{{ message }}</div>
  </div>
</template>
