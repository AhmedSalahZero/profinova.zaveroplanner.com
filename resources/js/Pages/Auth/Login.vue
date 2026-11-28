<template>
  <Head title="Sign In — ProFinova NBFS" />
  <GuestLayout title="Welcome back" subtitle="Sign in to your workspace to continue">
    <template #art>
      <p class="lg-eyebrow">TELL YOUR MONEY WHAT TO DO OR IT WILL LEAVE</p>
      <h2>Non-Banking Financial Services Financial Planning &amp; Performance Intelligence</h2>
      <p class="lg-lead">The complete management platform for NBFS companies. Plan, Analyze, Monitor, and Grow.</p>
      <p class="lg-tag">12 Modules</p>
      <ul class="lg-feats">
        <li v-for="mod in modules" :key="mod.name"><b>{{ mod.name }}</b></li>
      </ul>
      <ul class="lg-feats">
        <li v-for="stat in stats" :key="stat.label"><b>{{ stat.value }}</b><span>{{ stat.label }}</span></li>
      </ul>
      <p class="lg-lead">© {{ year }} ZAVERO Service Pro · Built by SQUAD Business Consulting · Cairo, Egypt</p>
    </template>

    <form @submit.prevent="submit">
            <label for="email">Email Address</label>
            <input id="email" v-model="form.email" type="email" placeholder="your@email.com" autocomplete="username" class="inp" :aria-invalid="form.errors.email ? 'true' : null" :aria-describedby="form.errors.email ? 'email-error' : null" />
            <p v-if="form.errors.email" id="email-error" class="lg-err">{{ form.errors.email }}</p>
            <div class="lg-row">
              <label for="password">Password</label>
              <Link v-if="canResetPassword" :href="route('password.request')" class="lg-link">Forgot password?</Link>
            </div>
            <div class="lo-pw">
              <input id="password" v-model="form.password" :type="showPassword ? 'text' : 'password'" placeholder="••••••••" autocomplete="current-password" class="inp" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'password-error' : null" />
              <button type="button" class="lo-eye" :aria-label="showPassword ? 'Hide password' : 'Show password'" :aria-pressed="String(showPassword)" @click="showPassword = !showPassword">{{ showPassword ? '🙈' : '👁' }}</button>
            </div>
            <p v-if="form.errors.password" id="password-error" class="lg-err">{{ form.errors.password }}</p>
            <label class="lg-check"><input v-model="form.remember" type="checkbox" /> Remember me for 30 days</label>
            <p v-if="status" class="note ok small mb0" role="status">{{ status }}</p>
            <button type="submit" class="btn lg-btn" :disabled="form.processing">{{ form.processing ? 'Signing in...' : 'Sign In to ProFinova' }}</button>
    </form>
    <p class="lg-hint">Access is by invitation only. Contact your administrator if you need access.</p>
  </GuestLayout>
</template>

<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

defineProps({
  canResetPassword: Boolean,
  status: String,
})

const year = new Date().getFullYear()
const showPassword = ref(false)

const modules = [
  { name: 'Leasing' },
  { name: 'Direct Factoring' },
  { name: 'Reverse Factoring' },
  { name: 'Ijara Mortgage' },
  { name: 'Portfolio Mortgage' },
  { name: 'Micro Finance'},
  { name: 'Consumer Finance' },
  { name: 'Sukuk' },
  { name: 'Securitization' },
  { name: 'Statistica' },
  { name: 'Loan Calculator' },
  { name: 'Best Product Mix' },
]

const stats = [
  { value: '12',   label: 'Modules' },
  { value: '5',    label: 'User Roles' },
  { value: '100%', label: 'Secure & Private', gold: true },
]

const form = useForm({
  email:    '',
  password: '',
  remember: false,
})

function submit() {
  form.post(route('login'), {
    onFinish: () => form.reset('password'),
  })
}
</script>

<style scoped>
.lo-pw {
  position: relative;
}

.lo-pw .inp {
  padding-inline-end: 40px;
}

.lo-eye {
  position: absolute;
  top: 50%;
  inset-inline-end: 6px;
  width: 30px;
  height: 30px;
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
  transform: translateY(-50%);
}
</style>
