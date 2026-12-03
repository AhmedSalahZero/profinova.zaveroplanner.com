<template>
  <Head :title="tx('Sign In')" />

  <div class="fv-root">

    <!-- ═══════════════════════════════════════════════════════════
         LEFT SIDE — ProFinova Branding Panel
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
          <div class="fv-brand-name">{{ tx('ProFinova') }}</div>
          <div class="fv-brand-sub">{{ tx('NBFS') }}</div>
        </div>
      </div>

      <!-- MIDDLE: Headline + Features -->
     <div class="fv-mid">
        <p class="fv-eyebrow">{{ tx('Tell Your Money What To Do Or It Will Leave') }}</p>
        <h1 class="fv-headline">
         {{ tx('Non-Banking Financial Services') }}<br/>
          <span class="fv-headline-accent">{{ ' ' }}{{ tx('Financial Planning & Performance Intelligence') }}</span>
        </h1>
        <p class="fv-tagline">
          {{ tx('The complete management platform for NBFS companies') }}<br/>
          {{ tx('Plan, Analyze, Monitor, and Grow.') }}
        </p>

        <!-- NBFS Product Types -->
       <p class="fv-modules-label">{{ tx('12 Modules') }}</p>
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
            <div class="fv-stat-label">{{ tx(stat.label) }}</div>
          </div>
        </div>
        <p class="fv-footer-left">
          {{ tx('© {year} ProFinova · Built by', { year: year }) }}
          <span class="fv-footer-squad">{{ tx('SQUAD Business Consulting') }}</span>
          {{ tx('· Cairo, Egypt') }}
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
          :alt="tx('ProFinova')"
          class="fv-logo-img"
        />
      </div>

      <!-- Form card — vertically centered in remaining space -->
      <div class="fv-form-wrap">
        <div class="fv-form-inner">

          <!-- Mobile logo -->
          <div class="flex justify-center mb-4 lg:hidden">
            <img src="/images/finvero-logo12.png" :alt="tx('ProFinova')" class="h-36 w-auto" />
          </div>

          <!-- Header -->
          <div class="fv-form-header">
            <h2 class="fv-welcome">{{ tx('Welcome back') }}</h2>
            <div class="fv-welcome-line"></div>
            <p class="fv-welcome-sub">{{ tx('Sign in to your workspace to continue') }}</p>
          </div>

          <!-- Form -->
          <form @submit.prevent="submit" class="fv-form">

            <!-- Why the user was signed out -->
            <div v-if="signedOutReason" class="fv-alert" role="alert">{{ signedOutReason }}</div>

            <!-- Email -->
            <div class="fv-field">
              <label class="fv-label" for="email">{{ tx('Email Address') }}</label>
              <input
                id="email"
                v-model="form.email"
                type="email"
                :placeholder="tx('your@email.com')"
                autocomplete="username"
                class="fv-input"
                :aria-invalid="form.errors.email ? 'true' : null"
                :aria-describedby="form.errors.email ? 'email-error' : null"
              />
              <p v-if="form.errors.email" id="email-error" class="fv-error">{{ form.errors.email }}</p>
            </div>

            <!-- Password -->
            <div class="fv-field">
              <div class="fv-pw-label-row">
                <label class="fv-label" for="password">{{ tx('Password') }}</label>
                <Link
                  v-if="canResetPassword"
                  :href="route('password.request')"
                  class="fv-forgot"
                >
                  {{ tx('Forgot password?') }}
                </Link>
              </div>
              <div class="fv-input-wrap">
                <input
                  id="password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  placeholder="••••••••"
                  autocomplete="current-password"
                  class="fv-input fv-input-pw"
                  :aria-invalid="form.errors.password ? 'true' : null"
                  :aria-describedby="form.errors.password ? 'password-error' : null"
                />
                <button
                  type="button"
                  @click="showPassword = !showPassword"
                  class="fv-eye-btn"
                  :aria-label="showPassword ? tx('Hide password') : tx('Show password')"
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
              <p v-if="form.errors.password" id="password-error" class="fv-error">{{ form.errors.password }}</p>
            </div>

            <!-- Remember me -->
            <div class="fv-remember">
              <button
                id="remember"
                type="button"
                role="checkbox"
                :aria-checked="String(form.remember)"
                @click="form.remember = !form.remember"
                class="fv-checkbox"
                :class="{ 'fv-checkbox-checked': form.remember }"
              >
                <svg v-if="form.remember" class="w-2.5 h-2.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="20 6 9 17 4 12"/>
                </svg>
              </button>
              <label for="remember" class="fv-remember-text">{{ tx('Remember me') }}</label>
            </div>

            <!-- Status message -->
            <div v-if="status" class="fv-status" role="status">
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
              {{ form.processing ? tx('Signing in...') : tx('Sign In to ProFinova') }}
            </button>

          </form>

 
          <!-- Footer note -->
          <div class="fv-access-note">
            <div class="fv-access-divider">
              <span class="fv-access-line"></span>
              <span class="fv-access-text">{{ tx('invitation only') }}</span>
              <span class="fv-access-line"></span>
            </div>
            <p class="fv-access-copy">
              {{ tx('Access is by invitation only.') }}<br/>
              {{ tx('Contact your administrator if you need access.') }}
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
import { tx } from '@/i18n/tx'

defineProps({
  canResetPassword: Boolean,
  status: String,
  signedOutReason: String,
})

const year = new Date().getFullYear()
const showPassword = ref(false)

const modules = [
  { name: tx('Leasing') },
  { name: tx('Direct Factoring') },
  { name: tx('Reverse Factoring') },
  { name: tx('Ijara Mortgage') },
  { name: tx('Portfolio Mortgage') },
  { name: tx('Micro Finance')},
  { name: tx('Consumer Finance') },
  { name: tx('Sukuk') },
  { name: tx('Securitization') },
  { name: tx('Statistica') },
  { name: tx('Loan Calculator') },
  { name: tx('Best Product Mix') },
]

const stats = [
  { value: '12',   label: tx('Modules') },
  { value: '5',    label: tx('User Roles') },
  { value: '100%', label: tx('Secure & Private'), gold: true },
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
  background-color: #FFFFFF;
}

/* ── LEFT PANEL ────────────────────────────────────────────── */
.fv-left {
  width: 52%;
  background: linear-gradient(135deg, #1747C9 0%, #1D56DB 55%, #2563EB 100%);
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
    linear-gradient(rgba(255, 255, 255, 0.07) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.07) 1px, transparent 1px);
  background-size: 38px 38px;
}

/* Radial glows */
.fv-glow-teal {
  position: absolute;
  top: -80px; right: -80px;
  width: 340px; height: 340px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(125, 211, 252, 0.28) 0%, transparent 70%);
  pointer-events: none;
}
.fv-glow-gold {
  position: absolute;
  bottom: -100px; left: -60px;
  width: 300px; height: 300px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(125,211,252,0.22) 0%, transparent 70%);
  pointer-events: none;
}

/* Diagonal accent line */
.fv-diag {
  position: absolute;
  top: 0; right: 140px;
  width: 2px;
  height: 100%;
  background: linear-gradient(to bottom, transparent, rgba(255, 255, 255, 0.35), transparent);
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
  background: linear-gradient(135deg, #0EA5E9, #38BDF8);
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.fv-brand-name {
  font-size: 1.75rem;
  font-weight: 800;
  color: #FFFFFF;
  letter-spacing: 0.06em;
  line-height: 1.1;
}
.fv-brand-sub {
  font-size: 0.85rem;
  font-weight: 500;
  color: #BAE6FD;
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
  color: #FFDD94;
  margin-bottom: 0.6rem;
}
.fv-headline {
  font-size: 2rem;
  font-weight: 800;
  color: #FFFFFF;
  line-height: 1.75;
  margin-bottom: 0.9rem;
  letter-spacing: 0.08em;
}
.fv-headline-accent { color: #BAE6FD; }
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
  color: #E0EBFF;
  margin-bottom: 0.6rem;
}
.fv-modules-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}
.fv-mod {
  background: rgba(255,255,255,0.12);
  border: 1px solid rgba(255,255,255,0.35);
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
  border-color: #FFFFFF;
  color: #FFFFFF;
  background: rgba(255,255,255,0.2);
}
.fv-mod-gold:hover {
  border-color: rgba(186,117,23,0.45);
  color: #FAC775;
  background: rgba(186,117,23,0.05);
}
.fv-mod-dot {
  width: 5px; height: 5px;
  border-radius: 50%;
  background: #7DD3FC;
  opacity: 1;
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
  border-top: 1px solid rgba(255,255,255,0.3);
  margin-bottom: 0.75rem;
}
.fv-stat-num {
  font-size: 1.5rem;
  font-weight: 800;
  color: #FFFFFF;
  line-height: 1.1;
}
.fv-stat-gold { color: #FFDD94; }
.fv-stat-label {
  font-size: 0.75rem;
  color: #E0EBFF;
  margin-top: 2px;
}
.fv-footer-left {
  font-size: 0.85rem;
  color: #E0EBFF;
}
.fv-footer-squad { color: #ffffff; }

/* ── RIGHT PANEL ───────────────────────────────────────────── */
.fv-right {
  width: 48%;
  background-color: #FFFFFF;
  border-left: 1px solid #E3E8F0;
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
  color: #101B2E;
  letter-spacing: -0.01em;
  line-height: 1.2;
}
.fv-welcome-line {
  height: 3px;
  width: 350px;
  background: linear-gradient(90deg, #2563EB, transparent);
  border-radius: 2px;
  margin: 5px 0 6px;
}
.fv-welcome-sub {
  font-size: 0.78rem;
  color: #556178;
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
  color: #1747C9;
  margin-bottom: 0.45rem;
}
.fv-input {
  width: 100%;
  background-color: #F7F9FC;
  border: 1px solid #CED6E2;
  border-radius: 8px;
  padding: 0.65rem 0.9rem;
  font-size: 0.85rem;
  color: #101B2E;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
  outline: none;
}
.fv-input-pw { padding-right: 2.6rem; }
.fv-input::placeholder { color: #7A8599; }
.fv-input:focus {
  border-color: #2563EB;
  box-shadow: 0 0 0 3px rgba(37,99,235,0.15);
}
.fv-error {
  font-size: 0.7rem;
  color: #B42318;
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
  color: #1747C9;
  transition: color 0.15s ease;
  text-decoration: none;
}
.fv-forgot:hover { color: #0B2A78; }
.fv-input-wrap { position: relative; }
.fv-eye-btn {
  position: absolute;
  right: 0.75rem;
  top: 50%;
  transform: translateY(-50%);
  background: transparent;
  border: none;
  cursor: pointer;
  color: #556178;
  transition: color 0.15s ease;
  padding: 0;
  display: flex; align-items: center;
}
.fv-eye-btn:hover { color: #1747C9; }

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
  border: 1.5px solid #8A97AC;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease;
  flex-shrink: 0;
  padding: 0;
}
.fv-checkbox-checked {
  background: #2563EB;
  border-color: #2563EB;
}
.fv-remember-text {
  font-size: 0.78rem;
  color: #556178;
  cursor: pointer;
}

/* Status message */
.fv-status {
  padding: 0.75rem 1rem;
  border-radius: 8px;
  font-size: 0.78rem;
  background: #E3F5EA;
  border: 1px solid #9AD8B2;
  color: #0E6A38;
  margin-bottom: 1rem;
}

.fv-alert {
  padding: 0.75rem 1rem;
  border-radius: 8px;
  font-size: 0.78rem;
  background: #FDECEA;
  border: 1px solid #F3B8B2;
  color: #B42318;
  margin-bottom: 1rem;
}

/* Submit button */
.fv-btn-submit {
  width: 100%;
  background: linear-gradient(135deg, #1747C9, #2563EB);
  border: 1px solid #1747C9;
  border-radius: 8px;
  padding: 0.75rem;
  font-size: 0.88rem;
  font-weight: 700;
  color: #FFFFFF;
  letter-spacing: 0.03em;
  cursor: pointer;
  box-shadow: 0 4px 18px rgba(23,71,201,0.22);
  transition: all 0.2s ease;
  display: flex; align-items: center; justify-content: center; gap: 0.5rem;
}
.fv-btn-submit:hover:not(:disabled) {
  background: linear-gradient(135deg, #0B2A78, #1747C9);
  box-shadow: 0 6px 26px rgba(23,71,201,0.35);
  transform: translateY(-1px);
}
.fv-btn-submit:active:not(:disabled) {
  transform: translateY(0);
  box-shadow: 0 2px 10px rgba(23,71,201,0.22);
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
  background: #CED6E2;
}
.fv-access-text {
  font-size: 0.62rem;
  color: #556178;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  white-space: nowrap;
}
.fv-access-copy {
  text-align: center;
  font-size: 0.7rem;
  color: #556178;
  line-height: 1.7;
}

/* ── Phone and tablet: the picture side is hidden (lg), the form takes the whole width ── */
@media (max-width: 1023px) {
  .fv-right { width: 100%; border-left: 0; }
  .fv-logo-area { display: none; }
  .fv-form-wrap { padding: 1.5rem 1.25rem; }
  .fv-form-inner { max-width: 420px; }
  .fv-welcome-line { width: 100%; }
  .fv-pw-label-row { flex-wrap: wrap; gap: 0 0.75rem; }
  .fv-input { font-size: 1rem; }   /* below 16px, an iPhone zooms in when the field is tapped */
}

/* ── Laptop and up: the sizes follow the screen, so the picture side fills its height and the form its width ── */
@media (min-width: 1024px) {
  .fv-root { min-height: max(100vh, 620px); }
  .fv-left { flex: 1; min-width: 0; justify-content: space-between; gap: clamp(0.75rem, 2vh, 2rem); padding: clamp(1.25rem, 3.5vh, 3.5rem) clamp(2rem, 3.6vw, 6rem); }
  .fv-right { width: clamp(400px, 31vw, 760px); flex-shrink: 0; }
  .fv-brand { gap: clamp(0.75rem, 0.9vw, 1.25rem); }
  .fv-logo-mark { width: clamp(38px, min(2.6vw, 5vh), 64px); height: clamp(38px, min(2.6vw, 5vh), 64px); }
  .fv-brand-name { font-size: clamp(1.5rem, min(1.9vw, 3.6vh), 3rem); }
  .fv-brand-sub { font-size: clamp(0.8rem, min(0.9vw, 1.7vh), 1.35rem); }
  .fv-mid { flex: 1; min-height: 0; display: flex; flex-direction: column; justify-content: center; }
  .fv-eyebrow { font-size: clamp(0.95rem, min(1.25vw, 2.4vh), 2rem); margin-bottom: clamp(0.4rem, 1.2vh, 1.2rem); }
  .fv-headline { font-size: clamp(1.5rem, min(2.35vw, 4.5vh), 3.9rem); line-height: 1.4; letter-spacing: 0.05em; margin-bottom: clamp(0.5rem, 1.8vh, 1.75rem); }
  .fv-tagline { font-size: clamp(0.9rem, min(1.05vw, 2vh), 1.7rem); margin-bottom: clamp(0.75rem, 3.2vh, 3rem); }
  .fv-modules-label { font-size: clamp(0.8rem, min(0.9vw, 1.7vh), 1.4rem); margin-bottom: clamp(0.4rem, 1.2vh, 1.1rem); }
  .fv-modules-grid { gap: clamp(6px, min(0.7vw, 1.3vh), 18px); }
  .fv-mod { font-size: clamp(0.8rem, min(0.95vw, 1.8vh), 1.5rem); padding: clamp(6px, 1.75vh, 28px) clamp(10px, 1.1vw, 26px); border-radius: clamp(7px, 0.6vw, 14px); gap: clamp(6px, 0.6vw, 14px); }
  .fv-mod-dot { width: clamp(5px, 0.4vw, 10px); height: clamp(5px, 0.4vw, 10px); }
  .fv-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: clamp(6px, min(0.7vw, 1.3vh), 18px); padding-top: clamp(0.75rem, 2.2vh, 2rem); margin-bottom: clamp(0.5rem, 1.6vh, 1.5rem); }
  .fv-stat-num { font-size: clamp(1.4rem, min(1.8vw, 3.5vh), 3rem); }
  .fv-stat-label { font-size: clamp(0.75rem, min(0.8vw, 1.55vh), 1.25rem); }
  .fv-footer-left { font-size: clamp(0.8rem, min(0.8vw, 1.55vh), 1.25rem); }

  .fv-right { justify-content: safe center; padding-block: clamp(0.75rem, 3vh, 3rem); }
  .fv-logo-area { padding: 0 2rem; margin-bottom: clamp(-60px, -2.6vh, -12px); }
  .fv-logo-img { height: clamp(150px, 30vh, 440px); max-width: 90%; }
  .fv-form-wrap { flex: none; padding: 0 clamp(2rem, 3vw, 4.5rem); }
  .fv-form-inner { max-width: 560px; }
  .fv-welcome { font-size: clamp(1.3rem, min(1.5vw, 2.9vh), 2.4rem); }
  .fv-welcome-line { width: 100%; }
  .fv-welcome-sub { font-size: clamp(0.78rem, min(0.85vw, 1.6vh), 1.2rem); }
  .fv-form-header { margin-bottom: clamp(0.6rem, 1.8vh, 1.75rem); }
  .fv-field { margin-bottom: clamp(0.7rem, 1.7vh, 1.6rem); }
  .fv-label { font-size: clamp(0.85rem, min(0.85vw, 1.65vh), 1.3rem); }
  .fv-input { font-size: clamp(0.85rem, min(0.85vw, 1.65vh), 1.3rem); padding-block: clamp(0.5rem, 1.25vh, 1.15rem); }
  .fv-forgot { font-size: clamp(0.82rem, min(0.8vw, 1.5vh), 1.15rem); }
  .fv-remember { margin-bottom: clamp(0.8rem, 2vh, 1.8rem); }
  .fv-checkbox { width: clamp(18px, 1.9vh, 26px); height: clamp(18px, 1.9vh, 26px); }
  .fv-remember-text { font-size: clamp(0.78rem, min(0.75vw, 1.45vh), 1.1rem); }
  .fv-btn-submit { font-size: clamp(0.88rem, min(0.88vw, 1.7vh), 1.35rem); padding: clamp(0.65rem, 1.45vh, 1.3rem); }
  .fv-access-note { margin-top: clamp(0.8rem, 2.2vh, 2rem); }
  .fv-access-text { font-size: clamp(0.62rem, min(0.62vw, 1.2vh), 0.9rem); }
  .fv-access-copy { font-size: clamp(0.7rem, min(0.72vw, 1.4vh), 1.05rem); }
}
</style>