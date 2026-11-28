<template>
  <Head :title="`${t('users.editUser')} ${user.name} — FinVero NBFS`" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="route('users.index')" class="small uf-back">← {{ t('users.title') }}</Link>
        <p class="eyebrow">{{ t('users.title') }} · {{ t('common.edit') }}</p>
        <h2>{{ user.name }}</h2>
      </div>
    </div>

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
.uf-back {
  display: inline-block;
  margin-bottom: 2px;
  color: var(--mute);
}

.uf-back:hover {
  color: var(--ink);
}
</style>
