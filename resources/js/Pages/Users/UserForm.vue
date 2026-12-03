<template>
  <div class="ufm">
    <section class="card">
      <h3>{{ t('users.basicInfo') }}</h3>
      <div class="ufm-grid">
        <div class="fld">
          <label class="fld-label" for="ufm-name">{{ t('users.fullName') }} <span class="neg">*</span></label>
          <input id="ufm-name" v-model="form.name" type="text" class="inp" :aria-invalid="errors.name ? 'true' : null" :aria-describedby="errors.name ? 'ufm-name-error' : null" :placeholder="t('users.phName')" />
          <p v-if="errors.name" id="ufm-name-error" class="small neg mb0">{{ errors.name }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="ufm-email">{{ t('users.emailAddress') }} <span class="neg">*</span></label>
          <input id="ufm-email" v-model="form.email" type="email" class="inp" :aria-invalid="errors.email ? 'true' : null" :aria-describedby="errors.email ? 'ufm-email-error' : null" :placeholder="tx('ahmed@company.com')" />
          <p v-if="errors.email" id="ufm-email-error" class="small neg mb0">{{ errors.email }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="ufm-job">{{ t('users.jobTitle') }}</label>
          <input id="ufm-job" v-model="form.job_title" type="text" class="inp" :placeholder="t('users.phJob')" />
        </div>
        <div class="fld">
          <label class="fld-label" for="ufm-phone">{{ t('common.phone') }}</label>
          <input id="ufm-phone" v-model="form.phone" type="text" class="inp" :placeholder="tx('+20 10 xxxx xxxx')" />
        </div>
      </div>
    </section>

    <section class="card">
      <h3>{{ t('users.companyAndRole') }}</h3>
      <div class="ufm-grid">
        <div class="fld">
          <label class="fld-label" for="ufm-company">{{ t('users.company') }} <span class="neg">*</span></label>
          <select id="ufm-company" v-model="form.company_id" class="sel" :aria-invalid="errors.company_id ? 'true' : null" :aria-describedby="errors.company_id ? 'ufm-company-error' : null" :disabled="authRole !== 'super_admin' || companyLocked">
            <option :value="null">{{ t('users.selectCompany') }}</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
          <p v-if="errors.company_id" id="ufm-company-error" class="small neg mb0">{{ errors.company_id }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="ufm-role">{{ t('users.role') }} <span class="neg">*</span></label>
          <select id="ufm-role" v-model="form.role" class="sel" :aria-invalid="errors.role ? 'true' : null" :aria-describedby="errors.role ? 'ufm-role-error' : null">
            <option :value="null">{{ t('users.selectRole') }}</option>
            <option v-for="r in roles" :key="r.value" :value="r.value">{{ roleLabel(r) }}</option>
          </select>
          <p v-if="errors.role" id="ufm-role-error" class="small neg mb0">{{ errors.role }}</p>
        </div>
      </div>

      <p v-if="form.role" class="note info small mb0 ufm-note"><strong>{{ roleLabel(selectedRole) }}:</strong> {{ roleDescription(selectedRole) }}</p>
      <p v-if="form.role === 'company_admin' && adminCount >= 2" class="note warn small mb0 ufm-note">⚠ {{ t('users.adminLimitWarn', { n: adminCount }) }}</p>

      <div v-if="authRole === 'super_admin' && form.role === 'company_admin'" class="ufm-limit">
        <p class="eyebrow mb0">{{ t('users.creationLimit') }}</p>
        <p class="small mute">{{ t('users.creationLimitHelp') }}</p>
        <div class="row gap3">
          <div class="fld ufm-max">
            <label for="ufm-max" class="vh">{{ t('users.creationLimit') }}</label>
            <input id="ufm-max" v-model.number="form.max_users" type="number" min="1" max="9999" class="inp" :aria-invalid="errors.max_users ? 'true' : null" :aria-describedby="errors.max_users ? 'ufm-max-error' : null" :placeholder="t('users.noLimit')" />
          </div>
          <span class="small mute">{{ t('users.usersMaximum') }}</span>
        </div>
        <p v-if="errors.max_users" id="ufm-max-error" class="small neg mb0">{{ errors.max_users }}</p>
      </div>
    </section>

    <section v-if="authRole === 'company_admin' && userLimit !== null && userLimit !== undefined" class="card">
      <h3>{{ t('users.userQuota') }}</h3>
      <div class="row ufm-quota-head">
        <span class="small mute">{{ t('users.usersInCompany') }}</span>
        <b class="num" :class="isAtLimit ? 'neg' : ''">{{ userCount }} / {{ userLimit }}</b>
      </div>
      <div class="ufm-meter" role="progressbar" :aria-valuenow="userCount" aria-valuemin="0" :aria-valuemax="userLimit" :aria-label="t('users.userQuota')"><span :class="barColor" :style="{ width: barWidth }"></span></div>
      <p class="small mb0" :class="isAtLimit ? 'neg' : 'mute'">
        <template v-if="isAtLimit">{{ t('users.limitReached', { n: userLimit }) }}</template>
        <template v-else>{{ t('users.slotsRemaining', { n: userLimit - userCount }, userLimit - userCount) }}</template>
      </p>
    </section>

    <section class="card">
      <h3>{{ isEdit ? t('users.resetPassword') : t('users.password') }}</h3>
      <p v-if="isEdit" class="small mute">{{ t('users.keepPassword') }}</p>
      <div class="ufm-grid">
        <div class="fld">
          <label class="fld-label" for="ufm-password">{{ isEdit ? t('users.newPassword') : t('users.password') }} {{ !isEdit ? '*' : '' }}</label>
          <div class="ufm-pw">
            <input id="ufm-password" v-model="form.password" :type="showPw ? 'text' : 'password'" class="inp" :aria-invalid="errors.password ? 'true' : null" :aria-describedby="errors.password ? 'ufm-password-error' : null" :placeholder="t('users.minChars')" />
            <button type="button" class="ufm-eye" :aria-label="showPw ? tx('Hide password') : tx('Show password')" :aria-pressed="String(showPw)" @click="showPw = !showPw">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path v-if="!showPw" d="M15 12a3 3 0 11-6 0 3 3 0 016 0zm-3-9C6.477 3 2 12 2 12s4.477 9 10 9 10-9 10-9S17.523 3 12 3z" />
                <path v-else d="M13.875 18.825A10.05 10.05 0 0112 19c-5.523 0-10-9-10-9a18.66 18.66 0 015.23-6.268M9.879 9.879A3 3 0 0114.12 14.12M3 3l18 18" />
              </svg>
            </button>
          </div>
          <p v-if="errors.password" id="ufm-password-error" class="small neg mb0">{{ errors.password }}</p>
        </div>
        <div class="fld">
          <label class="fld-label" for="ufm-confirm">{{ t('users.confirmPassword') }} {{ !isEdit ? '*' : '' }}</label>
          <input id="ufm-confirm" v-model="form.password_confirmation" :type="showPw ? 'text' : 'password'" class="inp" :placeholder="t('users.repeatPassword')" />
        </div>
      </div>
    </section>

    <section class="card">
      <h3>{{ t('common.status') }}</h3>
      <div class="row gap2">
        <input id="ufm-active" v-model="form.is_active" type="checkbox" role="switch" class="ufm-switch" />
        <label for="ufm-active">{{ form.is_active ? t('users.activeCanLogin') : t('users.inactiveBlocked') }}</label>
      </div>
    </section>

    <div class="row gap2 ufm-actions">
      <Link :href="cancelHref || route('users.index')" class="btn btn-line">{{ t('common.cancel') }}</Link>
      <button type="button" class="btn" :disabled="processing || isAtLimit" :title="isAtLimit ? t('users.limitTooltip') : ''" @click="$emit('submit')">{{ submitLabel || t('common.save') }}</button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { tx } from '@/i18n/tx'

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
  companyLocked: { type: Boolean, default: false },   // super admin adding a user from a company page: company is fixed
  cancelHref:  { type: String, default: null },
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

// the tone of the quota bar: red when full, amber from 80%, blue below
const barColor = computed(() => {
  if (barPercent.value >= 100) return 'tone-red'
  if (barPercent.value >= 80)  return 'tone-amber'
  return 'tone-blue'
})
</script>

<style scoped>
.ufm {
  display: grid;
  gap: var(--s4);
  max-width: 980px;
}

.ufm .card {
  margin-bottom: 0;
}

.ufm-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: var(--s3) var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.ufm-note {
  margin-top: var(--s3);
}

.ufm-limit {
  margin-top: var(--s4);
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--k4) 25%, var(--line));
  border-radius: var(--r-sm);
  background: color-mix(in srgb, var(--k4) 5%, var(--card));
}

.ufm-max {
  width: 144px;
}

.ufm-max .inp {
  text-align: center;
}

.ufm-quota-head {
  justify-content: space-between;
  margin-bottom: 6px;
}

/* the quota bar in the tone of how full it is */
.ufm-meter {
  overflow: hidden;
  height: 8px;
  margin-bottom: 6px;
  border-radius: 999px;
  background: var(--surface-3);
}

.ufm-meter > span {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: var(--tone, var(--blue));
  transition: width 0.3s;
}

.ufm-pw {
  position: relative;
}

.ufm-pw .inp {
  width: 100%;
  padding-inline-end: 40px;
}

.ufm-eye {
  position: absolute;
  top: 50%;
  inset-inline-end: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 26px;
  height: 26px;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--mute);
  cursor: pointer;
  transform: translateY(-50%);
}

.ufm-eye:hover {
  color: var(--ink);
}

.ufm-eye svg {
  width: 16px;
  height: 16px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

.ufm-switch {
  position: relative;
  flex-shrink: 0;
  width: 40px;
  height: 22px;
  margin: 0;
  border-radius: 999px;
  background: var(--line-2);
  cursor: pointer;
  appearance: none;
}

.ufm-switch::after {
  position: absolute;
  top: 3px;
  inset-inline-start: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  content: "";
  transition: inset-inline-start 0.15s;
}

.ufm-switch:checked {
  background: var(--blue);
}

.ufm-switch:checked::after {
  inset-inline-start: 21px;
}

.ufm-switch:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}

.ufm-actions {
  justify-content: flex-end;
}
</style>
