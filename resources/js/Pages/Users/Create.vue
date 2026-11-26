<template>
  <Head :title="`${t('users.newUser')} — FinVero NBFS`" />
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
            <div>
              <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-0.5">
                {{ t('users.title') }} · {{ t('common.new') }}
              </p>
              <h1 class="text-2xl font-bold fv-text-primary">{{ t('users.addUser') }}</h1>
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
          :is-edit="false"
          :submit-label="t('users.createUser')"
          :processing="form.processing"
          :admin-count="adminCount"
          :user-limit="userLimit"
          :user-count="userCount"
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
  companies:   Array,
  roles:       Array,
  authRole:    String,
  myCompanyId: Number,
  userLimit:   { type: Number, default: null },   // ← from controller
  userCount:   { type: Number, default: 0 },      // ← from controller
})

const form = useForm({
  name:                  '',
  email:                 '',
  password:              '',
  password_confirmation: '',
  company_id:            props.myCompanyId ?? null,
  role:                  null,
  job_title:             '',
  phone:                 '',
  is_active:             true,
  max_users:             null,   // ← super admin sets this for company_admin role
})

const adminCount = computed(() => 0)

function submit() {
  form.post(route('users.store'))
}
</script>

<style scoped>
.fv-bg          { background-color: var(--card); }
.fv-header-bg   { background-color: var(--card); }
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