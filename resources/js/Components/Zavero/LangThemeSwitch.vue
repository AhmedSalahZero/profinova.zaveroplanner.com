<script setup>
import { useI18n } from 'vue-i18n'
import { setLocale } from '@/i18n/index.js'
import ZvIcon from './ZvIcon.vue'

defineProps({
  dark: { type: Boolean, default: false },
})

defineEmits(['toggle-theme'])

const { locale, t } = useI18n()

function chooseLocale(value) {
  if (locale.value !== value) {
    setLocale(value)
    // reload so every page, chart and table is drawn again in the chosen language
    window.location.reload()
  }
}
</script>

<template>
  <div class="seg top-lang" role="group" :aria-label="t('shell.language')">
    <!-- the button not in use says where it leads, in the language the user reads now -->
    <button type="button" class="btn" :class="{ 'btn-line': locale !== 'en' }" :aria-pressed="locale === 'en'" :title="locale === 'en' ? null : 'التبديل إلى الإنجليزية'" @click="chooseLocale('en')">EN</button>
    <button type="button" class="btn" :class="{ 'btn-line': locale !== 'ar' }" :aria-pressed="locale === 'ar'" :title="locale === 'ar' ? null : 'Switch to Arabic'" @click="chooseLocale('ar')">ع</button>
  </div>
  <button
    type="button"
    class="btn btn-line sm theme-btn"
    :aria-label="dark ? t('shell.lightMode') : t('shell.darkMode')"
    :title="dark ? t('shell.lightMode') : t('shell.darkMode')"
    @click="$emit('toggle-theme')"
  >
    <ZvIcon :name="dark ? 'sun' : 'moon'" :size="15" />
  </button>
</template>
