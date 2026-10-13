<template>
  <Head title="Sign In — ProFinova NBFS" />

  <div class="fv-root">

    <!-- ═══════════════════════════════════════════════════════════
         LEFT SIDE — ProFinova Branding Panel #050F1D
    ════════════════════════════════════════════════════════════ -->
    <div class="fv-left hidden lg:flex">

      <!-- Background: Grid pattern -->
    <!-- Background layers -->
      <div class="fv-grid-bg"></div>
      <div class="fv-glow-teal"></div>
      <div class="fv-glow-gold"></div>
      <div class="fv-diag"></div>

     
      <!-- TOP: Brand mark -->
      <div class="fv-brand">
        <div class="fv-logo-mark">
          <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/>
            <polyline points="16 7 22 7 22 13"/>
          </svg>
        </div>
        <div>
          <div class="fv-brand-name">ProFinova</div>
          <div class="fv-brand-sub">NBFS</div>
        </div>
      </div>

      <!-- MIDDLE: Headline + Features -->
     <div class="fv-mid">
        <p class="fv-eyebrow">Tell Your Money What To Do Or It Will Leave</p>
        <h1 class="fv-headline">
         Non-Banking Financial Services<br/>
          <span class="fv-headline-accent"> Financial Planning & Performance Intelligence</span>
        </h1>
        <p class="fv-tagline">
          The complete management platform for NBFS companies<br/>
          Plan, Analyze, Monitor, and Grow.
        </p>

        <!-- NBFS Product Types -->
       <p class="fv-modules-label">12 Modules</p>
        <div class="fv-modules-grid">
          <div v-for="mod in modules" :key="mod.name"
            class="fv-mod"
            :class="{ 'fv-mod-gold': mod.gold }">
            <span class="fv-mod-dot" :class="{ 'fv-mod-dot-gold': mod.gold }"></span>
            {{ mod.name }}
          </div>
        </div>
      </div>

      <!-- BOTTOM: Stats + Footer -->
      <div class="fv-bottom">
        <div class="fv-stats">
          <div v-for="stat in stats" :key="stat.label">
            <div class="fv-stat-num" :class="{ 'fv-stat-gold': stat.gold }">{{ stat.value }}</div>
            <div class="fv-stat-label">{{ stat.label }}</div>
          </div>
        </div>
        <p class="fv-footer-left">
          © {{ year }} ZAVERO Service Pro · Built by
          <span class="fv-footer-squad">SQUAD Business Consulting</span>
          · Cairo, Egypt
        </p>
      </div>

    </div>

    <!-- ═══════════════════════════════════════════════════════════
         RIGHT PANEL — Login Form
    ════════════════════════════════════════════════════════════ -->
    <div class="fv-right">

      <!-- Logo — pinned to top -->
      <div class="fv-logo-area">
        <img
          src="/images/finvero-logo12.png"
          alt="ProFinova"
          class="fv-logo-img"
        />
      </div>

      <!-- Form card — vertically centered in remaining space -->
      <div class="fv-form-wrap">
        <div class="fv-form-inner">

          <!-- Mobile logo -->
          <div class="flex justify-center mb-8 lg:hidden">
            <img src="/images/finvero-logo12.png" alt="ZAVERO Service Pro" class="h-12 w-auto" />
          </div>

          <!-- Header -->
          <div class="fv-form-header">
            <h2 class="fv-welcome">Welcome back</h2>
            <div class="fv-welcome-line"></div>
            <p class="fv-welcome-sub">Sign in to your workspace to continue</p>
          </div>

          <!-- Form -->
          <form @submit.prevent="submit" class="fv-form">

            <!-- Email -->
            <div class="fv-field">
              <label class="fv-label">Email Address</label>
              <input
                v-model="form.email"
                type="email"
                placeholder="your@email.com"
                autocomplete="username"
                class="fv-input"
              />
              <p v-if="form.errors.email" class="fv-error">{{ form.errors.email }}</p>
            </div>

            <!-- Password -->
            <div class="fv-field">
              <div class="fv-pw-label-row">
                <label class="fv-label">Password</label>
                <Link
                  v-if="canResetPassword"
                  :href="route('password.request')"
                  class="fv-forgot"
                >
                  Forgot password?
                </Link>
              </div>
              <div class="fv-input-wrap">
                <input
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  placeholder="••••••••"
                  autocomplete="current-password"
                  class="fv-input pr-11"
                />
                <button
                  type="button"
                  @click="showPassword = !showPassword"
                  class="fv-eye-btn"
                  tabindex="-1"
                >
                  <svg v-if="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                  </svg>
                  <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/>
                    <line x1="1" y1="1" x2="23" y2="23"/>
                  </svg>
                </button>
              </div>
              <p v-if="form.errors.password" class="fv-error">{{ form.errors.password }}</p>
            </div>

            <!-- Remember me -->
            <div class="fv-remember">
              <button
                type="button"
                @click="form.remember = !form.remember"
                class="fv-checkbox"
                :class="{ 'fv-checkbox-checked': form.remember }"
              >
                <svg v-if="form.remember" class="w-2.5 h-2.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="20 6 9 17 4 12"/>
                </svg>
              </button>
              <span class="fv-remember-text">Remember me for 30 days</span>
            </div>

            <!-- Status message -->
            <div v-if="status" class="fv-status">
              {{ status }}
            </div>

            <!-- Submit -->
            <button
              type="submit"
              :disabled="form.processing"
              class="fv-btn-submit"
            >
              <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              {{ form.processing ? 'Signing in...' : 'Sign In to ProFinova' }}
            </button>

          </form>

 
          <!-- Footer note -->
          <div class="fv-access-note">
            <div class="fv-access-divider">
              <span class="fv-access-line"></span>
              <span class="fv-access-text">invitation only</span>
              <span class="fv-access-line"></span>
            </div>
            <p class="fv-access-copy">
              Access is by invitation only.<br/>
              Contact your administrator if you need access.
            </p>
          </div>

        </div>
      </div>

    </div>

  </div>
</template>


<script setup>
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
/* ── Root layout ───────────────────────────────────────────── */
.fv-root {
  min-height: 100vh;
  display: flex;
  background-color: #0C1829;
}

/* ── LEFT PANEL ────────────────────────────────────────────── */
.fv-left {
  width: 52%;
  background-color: #0c203d;
  padding: 1.25rem 3rem 1.5rem;
  flex-direction: column;
  justify-content: flex-start;
  gap: 1.25rem;
  position: relative;
  overflow: hidden;
}

/* Background grid */
.fv-grid-bg {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(36, 173, 201, 0.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(49, 185, 212, 0.055) 1px, transparent 1px);
  background-size: 38px 38px;
}

/* Radial glows */
.fv-glow-teal {
  position: absolute;
  top: -80px; right: -80px;
  width: 340px; height: 340px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(239, 240, 197, 0.16) 0%, transparent 70%);
  pointer-events: none;
}
.fv-glow-gold {
  position: absolute;
  bottom: -100px; left: -60px;
  width: 300px; height: 300px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(186,117,23,0.13) 0%, transparent 70%);
  pointer-events: none;
}

/* Diagonal gold accent line */
.fv-diag {
  position: absolute;
  top: 0; right: 140px;
  width: 2px;
  height: 100%;
  background: linear-gradient(to bottom, transparent, rgba(5, 184, 238, 0.212), transparent);
  transform: rotate(16deg) translateX(40px);
  pointer-events: none;
}

/* Brand mark */
.fv-brand {
  position: relative; z-index: 2;
  display: flex; align-items: center; gap: 0.75rem;
}
.fv-logo-mark {
  width: 38px; height: 38px;
  background: linear-gradient(135deg, #0C447C, #1490A8);
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.fv-brand-name {
  font-size: 1.75rem;
  font-weight: 800;
  color: #F1F5F9;
  letter-spacing: 0.06em;
  line-height: 1.1;
}
.fv-brand-sub {
  font-size: 0.85rem;
  font-weight: 500;
  color: #58d2eb;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  margin-top: 1px;
}

/* Middle content */
.fv-mid {
  position: relative; z-index: 2;
  margin-top: 0;
}
.fv-eyebrow {
  font-size: 1.25rem;
  font-weight: 600;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #e0ac62;
  margin-bottom: 0.6rem;
}
.fv-headline {
  font-size: 2rem;
  font-weight: 800;
  color: #F1F5F9;
  line-height: 1.75;
  margin-bottom: 0.9rem;
  letter-spacing: 0.08em;
}
.fv-headline-accent { color: #6bd0e4; }
.fv-tagline {
  font-size: 1rem;
  color: #ffffff;
  line-height: 1.7;
  margin-bottom: 1.5rem;
}
.fv-modules-label {
  font-size: 0.9rem;
  font-weight: 600;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #d2d9e2;
  margin-bottom: 0.6rem;
}
.fv-modules-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}
.fv-mod {
  background: rgba(17,34,64,0.75);
  border: 1px solid #325d91;
  border-radius: 7px;
  padding: 7px 10px;
  font-size: 0.8rem;
  color: #ffffff;
  font-weight: 0;
  transition: border-color 0.18s ease, color 0.18s ease, background 0.18s ease;
  display: flex; align-items: center; gap: 6px;
  cursor: default;
}
.fv-mod:hover {
  border-color: rgba(20,144,168,0.45);
  color: #48C4D8;
  background: rgba(20,144,168,0.05);
}
.fv-mod-gold:hover {
  border-color: rgba(186,117,23,0.45);
  color: #FAC775;
  background: rgba(186,117,23,0.05);
}
.fv-mod-dot {
  width: 5px; height: 5px;
  border-radius: 50%;
  background: #1490A8;
  opacity: 0.7;
  flex-shrink: 0;
}
.fv-mod-dot-gold { background: #e4b068; }

/* Bottom stats */
.fv-bottom {
  position: relative; z-index: 2;
}
.fv-stats {
  display: flex;
  gap: 2rem;
  padding-top: 1.1rem;
  border-top: 1px solid #1B3558;
  margin-bottom: 0.75rem;
}
.fv-stat-num {
  font-size: 1.5rem;
  font-weight: 800;
  color: #67cbdf;
  line-height: 1.1;
}
.fv-stat-gold { color: #BA7517; }
.fv-stat-label {
  font-size: 0.75rem;
  color: #40ce6f;
  margin-top: 2px;
}
.fv-footer-left {
  font-size: 0.85rem;
  color: #88d3e2;
}
.fv-footer-squad { color: #ffffff; }

/* ── RIGHT PANEL ───────────────────────────────────────────── */
.fv-right {
  width: 48%;
  background-color: #0E1E34;
  border-left: 1px solid #1B3558;
  display: flex;
  flex-direction: column;
  /* Logo at top, form centered in remaining space */
}

/* Logo — top of panel */
.fv-logo-area {
  padding: 30px 2rem 0;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  margin-bottom: -40px;
}
.fv-logo-img {
  height: 300px;
  width: auto;
  max-width: 320px;
  object-fit: contain;
}

/* Form — sits directly below logo, no centering gap */
.fv-form-wrap {
  flex: 1;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: 0 2.5rem 1.5rem;
}
.fv-form-inner {
  width: 100%;
  max-width: 360px;
}

/* Form header */
.fv-form-header { margin-bottom: 0.75rem; }
.fv-welcome {
  font-size: 1.4rem;
  font-weight: 800;
  color: #F1F5F9;
  letter-spacing: -0.01em;
  line-height: 1.2;
}
.fv-welcome-line {
  height: 3px;
  width: 350px;
  background: linear-gradient(90deg, #5dd0e7, transparent);
  border-radius: 2px;
  margin: 5px 0 6px;
}
.fv-welcome-sub {
  font-size: 0.78rem;
  color: #92bada;
}

/* Form fields */
.fv-form { display: flex; flex-direction: column; gap: 0; }
.fv-field { margin-bottom: 1rem; }
.fv-label {
  display: block;
  font-size: 1.0rem;
  font-weight: 600;
  letter-spacing: 0.13em;
  text-transform: uppercase;
  color: #46d9f0;
  margin-bottom: 0.45rem;
}
.fv-input {
  width: 100%;
  background-color: #112240;
  border: 1px solid #1B3558;
  border-radius: 8px;
  padding: 0.65rem 0.9rem;
  font-size: 0.85rem;
  color: #F1F5F9;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
  outline: none;
}
.fv-input::placeholder { color: #1B3558; }
.fv-input:focus {
  border-color: #1490A8;
  box-shadow: 0 0 0 3px rgba(20,144,168,0.12);
}
.fv-error {
  font-size: 0.7rem;
  color: #f87171;
  margin-top: 4px;
}

/* Password row */
.fv-pw-label-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 0.45rem;
}
.fv-forgot {
  font-size: 0.9rem;
  color: #ffffff;
  transition: color 0.15s ease;
  text-decoration: none;
}
.fv-forgot:hover { color: #1490A8; }
.fv-input-wrap { position: relative; }
.fv-eye-btn {
  position: absolute;
  right: 0.75rem;
  top: 50%;
  transform: translateY(-50%);
  background: transparent;
  border: none;
  cursor: pointer;
  color: #1B3558;
  transition: color 0.15s ease;
  padding: 0;
  display: flex; align-items: center;
}
.fv-eye-btn:hover { color: #6B96B8; }

/* Remember me */
.fv-remember {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin-bottom: 1.2rem;
}
.fv-checkbox {
  width: 18px; height: 18px;
  border-radius: 4px;
  background: transparent;
  border: 1.5px solid #1B3558;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease;
  flex-shrink: 0;
  padding: 0;
}
.fv-checkbox-checked {
  background: #1490A8;
  border-color: #1490A8;
}
.fv-remember-text {
  font-size: 0.78rem;
  color: #6B96B8;
}

/* Status message */
.fv-status {
  padding: 0.75rem 1rem;
  border-radius: 8px;
  font-size: 0.78rem;
  background: rgba(16,185,129,0.08);
  border: 1px solid rgba(16,185,129,0.25);
  color: #6ee7b7;
  margin-bottom: 1rem;
}

/* Gold submit button */
.fv-btn-submit {
  width: 100%;
  background: linear-gradient(135deg, #d19034, #ce8f3e);
  border: 1px solid rgba(186,117,23,0.4);
  border-radius: 8px;
  padding: 0.75rem;
  font-size: 0.88rem;
  font-weight: 700;
  color: #000000;
  letter-spacing: 0.03em;
  cursor: pointer;
  box-shadow: 0 4px 18px rgba(186,117,23,0.22);
  transition: all 0.2s ease;
  display: flex; align-items: center; justify-content: center; gap: 0.5rem;
}
.fv-btn-submit:hover:not(:disabled) {
  background: linear-gradient(135deg, #CA8520, #AA7018);
  box-shadow: 0 6px 26px rgba(186,117,23,0.38);
  transform: translateY(-1px);
}
.fv-btn-submit:active:not(:disabled) {
  transform: translateY(0);
  box-shadow: 0 2px 10px rgba(186,117,23,0.22);
}
.fv-btn-submit:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* Footer / access note */
.fv-access-note { margin-top: 1.25rem; }
.fv-access-divider {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin-bottom: 0.75rem;
}
.fv-access-line {
  flex: 1;
  height: 1px;
  background: #376db4;
}
.fv-access-text {
  font-size: 0.62rem;
  color: #25c3c9;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  white-space: nowrap;
}
.fv-access-copy {
  text-align: center;
  font-size: 0.7rem;
  color: #25c3c9;
  line-height: 1.7;
}
</style>