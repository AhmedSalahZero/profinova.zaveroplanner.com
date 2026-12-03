<template>
  <Head :title="t('users.newUser')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="backHref" class="small uf-back">← {{ lockedCompanyId ? companies[0]?.name : t('users.title') }}</Link>
        <p class="eyebrow">{{ t('users.title') }} · {{ t('common.new') }}</p>
        <h2>{{ t('users.addUser') }}</h2>
      </div>
    </div>

    <UserForm
      :form="form"
      :errors="form.errors"
      :companies="companies"
      :roles="roles"
      :auth-role="authRole"
      :company-locked="!!lockedCompanyId"
      :cancel-href="backHref"
      :is-edit="false"
      :submit-label="t('users.createUser')"
      :processing="form.processing"
      :admin-count="adminCount"
      :user-limit="userLimit"
      :user-count="userCount"
      @submit="submit"
    />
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
  lockedCompanyId: { type: Number, default: null },   // set when the super admin adds a user from a company page
  userLimit:   { type: Number, default: null },   // ← from controller
  userCount:   { type: Number, default: 0 },      // ← from controller
})

const form = useForm({
  name:                  '',
  email:                 '',
  password:              '',
  password_confirmation: '',
  company_id:            props.myCompanyId ?? props.lockedCompanyId ?? null,
  return_to_company:     props.lockedCompanyId,
  role:                  null,
  job_title:             '',
  phone:                 '',
  is_active:             true,
  max_users:             null,   // ← super admin sets this for company_admin role
})

const adminCount = computed(() => 0)

// back / Cancel: to the company page when the user is being added from there
const backHref = computed(() =>
  props.lockedCompanyId ? route('companies.show', props.lockedCompanyId) : route('users.index'),
)

function submit() {
  form.post(route('users.store'))
}
</script>

<style scoped>
.uf-back {
  display: inline-block;
  margin-bottom: 2px;
  color: var(--mute);
}

.uf-back:hover {
  color: var(--ink);
}
</style>
