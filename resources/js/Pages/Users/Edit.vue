<template>
  <Head :title="`${t('users.editUser')} ${user.name} — FinVero NBFS`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════════════ -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center gap-4">
            <Link :href="route('users.index')" class="fv-back-btn">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
              </svg>
            </Link>
            <div class="min-w-0">
              <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-0.5">
                {{ t('users.title') }} · {{ t('common.edit') }}
              </p>
              <h1 class="text-2xl font-bold fv-text-primary truncate">{{ user.name }}</h1>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ FORM ══════════════════════════════════════════════════════════════ -->
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <UserForm
          :form="form"
          :errors="form.errors"
          :companies="companies"
          :roles="roles"
          :auth-role="authRole"
          :is-edit="true"
          :submit-label="t('common.saveChanges')"
          :processing="form.processing"
          :admin-count="adminCount"
          @submit="submit"
        />
      </div>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import UserForm from './UserForm.vue'

const { t } = useI18n()

const props = defineProps({
  user:        Object,
  companies:   Array,
  roles:       Array,
  authRole:    String,
  myCompanyId: Number,
})

const form = useForm({
  name:                  props.user.name ?? '',
  email:                 props.user.email ?? '',
  password:              '',
  password_confirmation: '',
  company_id:            props.user.company_id ?? null,
  role:                  props.user.role ?? null,
  job_title:             props.user.job_title ?? '',
  phone:                 props.user.phone ?? '',
  is_active:             props.user.is_active ?? true,
  max_users:             props.user.max_users ?? null,   // ← seeded from formatUser()
})

const adminCount = computed(() => 0)

function submit() {
  form.put(route('users.update', props.user.id))
}
</script>

<style scoped>
.fv-bg          { background-color: var(--bg); }
.fv-header-bg   { background-color: var(--surface-2); }
.fv-border      { border-color: var(--line); }
.fv-text-primary { color: var(--ink); }

.fv-back-btn {
  width: 2.25rem; height: 2.25rem;
  display: flex; align-items: center; justify-content: center;
  background-color: var(--card); border: 1px solid var(--line);
  border-radius: 0.5rem; color: var(--mute);
  transition: all 0.15s; flex-shrink: 0; text-decoration: none;
}
.fv-back-btn:hover { border-color: #3B82F6; color: var(--blue-ink); }
</style>