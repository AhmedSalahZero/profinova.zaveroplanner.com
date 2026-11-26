<template>
  <div class="space-y-6">

    <!-- ══ SECTION 1: Basic Info ══════════════════════════════════════════════ -->
    <div class="fv-section">
      <h2 class="fv-section-title">
        <span class="fv-section-icon">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
          </svg>
        </span>
        {{ t('users.basicInfo') }}
      </h2>

      <div class="fv-grid-2">
        <!-- Full Name -->
        <div class="fv-field">
          <label class="fv-label">{{ t('users.fullName') }} <span class="text-red-400">*</span></label>
          <input v-model="form.name" type="text" class="fv-input" :class="{ 'fv-input-error': errors.name }" :placeholder="t('users.phName')" />
          <p v-if="errors.name" class="fv-error">{{ errors.name }}</p>
        </div>

        <!-- Email -->
        <div class="fv-field">
          <label class="fv-label">{{ t('users.emailAddress') }} <span class="text-red-400">*</span></label>
          <input v-model="form.email" type="email" class="fv-input" :class="{ 'fv-input-error': errors.email }" placeholder="ahmed@company.com" />
          <p v-if="errors.email" class="fv-error">{{ errors.email }}</p>
        </div>

        <!-- Job Title -->
        <div class="fv-field">
          <label class="fv-label">{{ t('users.jobTitle') }}</label>
          <input v-model="form.job_title" type="text" class="fv-input" :placeholder="t('users.phJob')" />
        </div>

        <!-- Phone -->
        <div class="fv-field">
          <label class="fv-label">{{ t('common.phone') }}</label>
          <input v-model="form.phone" type="text" class="fv-input" placeholder="+20 10 xxxx xxxx" />
        </div>
      </div>
    </div>

    <!-- ══ SECTION 2: Company & Role ══════════════════════════════════════════ -->
    <div class="fv-section">
      <h2 class="fv-section-title">
        <span class="fv-section-icon">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
          </svg>
        </span>
        {{ t('users.companyAndRole') }}
      </h2>

      <div class="fv-grid-2">
        <!-- Company -->
        <div class="fv-field">
          <label class="fv-label">{{ t('users.company') }} <span class="text-red-400">*</span></label>
          <select
            v-model="form.company_id"
            class="fv-input"
            :class="{ 'fv-input-error': errors.company_id }"
            :disabled="authRole !== 'super_admin'"
          >
            <option :value="null">{{ t('users.selectCompany') }}</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
          <p v-if="errors.company_id" class="fv-error">{{ errors.company_id }}</p>
        </div>

        <!-- Role -->
        <div class="fv-field">
          <label class="fv-label">{{ t('users.role') }} <span class="text-red-400">*</span></label>
          <select v-model="form.role" class="fv-input" :class="{ 'fv-input-error': errors.role }">
            <option :value="null">{{ t('users.selectRole') }}</option>
            <option v-for="r in roles" :key="r.value" :value="r.value">{{ roleLabel(r) }}</option>
          </select>
          <p v-if="errors.role" class="fv-error">{{ errors.role }}</p>
        </div>
      </div>

      <!-- Role description -->
      <div v-if="form.role" class="mt-3 p-3 rounded-lg bg-blue-500/5 border border-blue-500/15">
        <p class="text-xs text-blue-300">
          <strong>{{ roleLabel(selectedRole) }}:</strong> {{ roleDescription(selectedRole) }}
        </p>
      </div>

      <!-- Admin limit warning -->
      <div v-if="form.role === 'company_admin' && adminCount >= 2" class="mt-3 p-3 rounded-lg bg-amber-500/5 border border-amber-500/20">
        <p class="text-xs text-amber-300 flex items-center gap-1.5">
          <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
          </svg>
          {{ t('users.adminLimitWarn', { n: adminCount }) }}
        </p>
      </div>

      <!-- ══ MAX USERS — Super Admin only, shown when role = company_admin ══════ -->
      <div
        v-if="authRole === 'super_admin' && form.role === 'company_admin'"
        class="mt-4 p-4 rounded-lg border border-indigo-500/20 bg-indigo-500/5"
      >
        <div class="flex items-start gap-3">
          <div class="w-7 h-7 rounded-md bg-indigo-500/15 border border-indigo-500/25 flex items-center justify-center flex-shrink-0 mt-0.5">
            <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
          </div>
          <div class="flex-1 min-w-0">
            <p class="text-xs font-semibold text-indigo-300 uppercase tracking-wide mb-1">{{ t('users.creationLimit') }}</p>
            <p class="text-xs text-slate-400 mb-3">
              {{ t('users.creationLimitHelp') }}
            </p>
            <div class="flex items-center gap-3">
              <div class="fv-field w-36">
                <input
                  v-model.number="form.max_users"
                  type="number"
                  min="1"
                  max="9999"
                  class="fv-input text-center"
                  :class="{ 'fv-input-error': errors.max_users }"
                  :placeholder="t('users.noLimit')"
                />
                <p v-if="errors.max_users" class="fv-error">{{ errors.max_users }}</p>
              </div>
              <span class="text-xs text-slate-500">{{ t('users.usersMaximum') }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ USER QUOTA — Company Admin view (read-only usage indicator) ═════════ -->
    <div
      v-if="authRole === 'company_admin' && userLimit !== null && userLimit !== undefined"
      class="fv-section"
    >
      <h2 class="fv-section-title">
        <span class="fv-section-icon">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
          </svg>
        </span>
        {{ t('users.userQuota') }}
      </h2>

      <!-- Usage bar -->
      <div class="space-y-2">
        <div class="flex items-center justify-between text-xs">
          <span class="text-slate-400">{{ t('users.usersInCompany') }}</span>
          <span :class="isAtLimit ? 'text-red-400 font-semibold' : 'text-slate-300'">
            {{ userCount }} / {{ userLimit }}
          </span>
        </div>
        <div class="h-2 rounded-full bg-slate-800 overflow-hidden">
          <div
            class="h-full rounded-full transition-all duration-300"
            :class="barColor"
            :style="{ width: barWidth }"
          />
        </div>
        <p class="text-xs" :class="isAtLimit ? 'text-red-400' : 'text-slate-500'">
          <template v-if="isAtLimit">
            {{ t('users.limitReached', { n: userLimit }) }}
          </template>
          <template v-else>
            {{ t('users.slotsRemaining', { n: userLimit - userCount }, userLimit - userCount) }}
          </template>
        </p>
      </div>
    </div>

    <!-- ══ SECTION 3: Password ════════════════════════════════════════════════ -->
    <div class="fv-section">
      <h2 class="fv-section-title">
        <span class="fv-section-icon">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
          </svg>
        </span>
        {{ isEdit ? t('users.resetPassword') : t('users.password') }}
      </h2>

      <p v-if="isEdit" class="text-xs text-slate-500 mb-4">
        {{ t('users.keepPassword') }}
      </p>

      <div class="fv-grid-2">
        <div class="fv-field">
          <label class="fv-label">{{ isEdit ? t('users.newPassword') : t('users.password') }} {{ !isEdit ? '*' : '' }}</label>
          <div class="relative">
            <input
              v-model="form.password"
              :type="showPw ? 'text' : 'password'"
              class="fv-input pe-10 w-full"
              :class="{ 'fv-input-error': errors.password }"
              :placeholder="t('users.minChars')"
            />
            <button type="button" @click="showPw = !showPw" class="absolute end-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300 transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path v-if="!showPw" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0zm-3-9C6.477 3 2 12 2 12s4.477 9 10 9 10-9 10-9S17.523 3 12 3z"/>
                <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M13.875 18.825A10.05 10.05 0 0112 19c-5.523 0-10-9-10-9a18.66 18.66 0 015.23-6.268M9.879 9.879A3 3 0 0114.12 14.12M3 3l18 18"/>
              </svg>
            </button>
          </div>
          <p v-if="errors.password" class="fv-error">{{ errors.password }}</p>
        </div>

        <div class="fv-field">
          <label class="fv-label">{{ t('users.confirmPassword') }} {{ !isEdit ? '*' : '' }}</label>
          <input
            v-model="form.password_confirmation"
            :type="showPw ? 'text' : 'password'"
            class="fv-input w-full"
            :placeholder="t('users.repeatPassword')"
          />
        </div>
      </div>
    </div>

    <!-- ══ SECTION 4: Status ═════════════════════════════════════════════════ -->
    <div class="fv-section">
      <h2 class="fv-section-title">
        <span class="fv-section-icon">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
        </span>
        {{ t('common.status') }}
      </h2>

      <label class="flex items-center gap-3 cursor-pointer w-fit">
        <div class="relative">
          <input type="checkbox" v-model="form.is_active" class="sr-only" />
          <div :class="['w-10 h-5 rounded-full transition-colors', form.is_active ? 'bg-blue-600' : 'bg-slate-700']">
            <div :class="['absolute top-0.5 left-0.5 w-4 h-4 rounded-full bg-white shadow transition-transform', form.is_active ? 'translate-x-5' : 'translate-x-0']"/>
          </div>
        </div>
        <span class="text-sm fv-text-primary">
          {{ form.is_active ? t('users.activeCanLogin') : t('users.inactiveBlocked') }}
        </span>
      </label>
    </div>

    <!-- ══ SUBMIT ═════════════════════════════════════════════════════════════ -->
    <div class="flex justify-end gap-3 pt-2">
      <Link :href="route('users.index')" class="fv-btn-ghost">{{ t('common.cancel') }}</Link>
      <button
        type="button"
        @click="$emit('submit')"
        :disabled="processing || isAtLimit"
        class="fv-btn-primary"
        :title="isAtLimit ? t('users.limitTooltip') : ''"
      >
        <svg v-if="processing" class="animate-spin w-4 h-4" viewBox="0 0 24 24" fill="none">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
        </svg>
        {{ submitLabel || t('common.save') }}
      </button>
    </div>

  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

const { t, te, locale } = useI18n()

const props = defineProps({
  form:        Object,
  errors:      Object,
  companies:   Array,
  roles:       Array,
  authRole:    String,
  isEdit:      { type: Boolean, default: false },
  submitLabel: { type: String, default: '' },
  processing:  Boolean,
  adminCount:  { type: Number, default: 0 },
  // Quota props — only populated for company_admin auth users
  userLimit:   { type: Number, default: null },   // null = unlimited
  userCount:   { type: Number, default: 0 },
})

defineEmits(['submit'])

const showPw = ref(false)

// Role names/descriptions come from the server in English; in Arabic they are shown from the dictionary.
function roleLabel(r) {
  if (!r) return ''
  return locale.value === 'ar' && te('roles.' + r.value) ? t('roles.' + r.value) : r.label
}
function roleDescription(r) {
  if (!r) return ''
  return locale.value === 'ar' && te('roleDesc.' + r.value) ? t('roleDesc.' + r.value) : r.description
}

const selectedRole = computed(() =>
  props.roles?.find(r => r.value === props.form.role)
)

// Quota helpers
const isAtLimit = computed(() =>
  props.authRole === 'company_admin' &&
  props.userLimit !== null &&
  props.userLimit !== undefined &&
  props.userCount >= props.userLimit
)

const barPercent = computed(() => {
  if (!props.userLimit) return 0
  return Math.min(100, Math.round((props.userCount / props.userLimit) * 100))
})

const barWidth = computed(() => barPercent.value + '%')

const barColor = computed(() => {
  if (barPercent.value >= 100) return 'bg-red-500'
  if (barPercent.value >= 80)  return 'bg-amber-500'
  return 'bg-blue-500'
})
</script>

<style scoped>
.fv-section {
  background-color: var(--card);
  border: 1px solid var(--line);
  border-radius: 0.75rem;
  padding: 1.5rem;
}

.fv-section-title {
  display: flex; align-items: center; gap: 0.625rem;
  font-size: 0.8125rem; font-weight: 700; text-transform: uppercase;
  letter-spacing: 0.08em; color: var(--ink); margin-bottom: 1.25rem;
}

.fv-section-icon {
  width: 1.75rem; height: 1.75rem;
  background: var(--card); border: 1px solid var(--line);
  border-radius: 0.375rem; display: flex; align-items: center; justify-content: center;
  color: var(--blue-ink); flex-shrink: 0;
}

.fv-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; }
.fv-field  { display: flex; flex-direction: column; gap: 0.375rem; }

.fv-label {
  font-size: 0.9rem; font-weight: 500; color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
}

.fv-input {
  background-color: var(--card); border: 1px solid #4d8ef0;
  border-radius: 0.5rem; padding: 0.5rem 0.75rem;
  font-size: 0.875rem; color: var(--ink);
  transition: border-color 0.15s; outline: none; width: 100%;
}
.fv-input:focus       { border-color: #3B82F6; }
.fv-input-error       { border-color: #ef4444 !important; }
.fv-input:disabled    { opacity: 0.5; cursor: not-allowed; }
.fv-input option      { background-color: var(--surface-2); }

/* Hide browser number input spinners */
.fv-input[type=number]::-webkit-inner-spin-button,
.fv-input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
.fv-input[type=number] { -moz-appearance: textfield; }

.fv-error { font-size: 0.75rem; color: var(--red-ink); margin-top: 0.125rem; }

.fv-btn-primary {
  display: inline-flex; align-items: center; gap: 0.5rem;
  padding: 0.5rem 1.25rem; border-radius: 0.5rem; font-size: 0.875rem; font-weight: 600;
  background-color: #2563eb; color: white; border: none; cursor: pointer;
  transition: background-color 0.15s;
}
.fv-btn-primary:hover    { background-color: #1d4ed8; }
.fv-btn-primary:disabled { opacity: 0.6; cursor: not-allowed; }

.fv-btn-ghost {
  display: inline-flex; align-items: center;
  padding: 0.5rem 1.25rem; border-radius: 0.5rem; font-size: 0.875rem; font-weight: 500;
  background-color: transparent; border: 1px solid var(--line); color: var(--mute);
  text-decoration: none; cursor: pointer; transition: all 0.15s;
}
.fv-btn-ghost:hover { border-color: var(--line); color: var(--ink); }

.fv-text-primary { color: var(--ink); }
</style>