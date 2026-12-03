<template>
    <section>
        <h3 class="mb0">{{ tx('Profile Information') }}</h3>
        <p class="small mute mb0">{{ tx('Update your account\'s profile information and email address.') }}</p>
        <form class="pf-form" @submit.prevent="form.patch(route('profile.update'))">
            <div class="fld">
                <label class="fld-label" for="name">{{ tx('Name') }}</label>
                <input id="name" v-model="form.name" type="text" required autofocus v-focus autocomplete="name" class="inp" :aria-invalid="form.errors.name ? 'true' : null" :aria-describedby="form.errors.name ? 'name-error' : null" />
                <p v-if="form.errors.name" id="name-error" class="small neg mb0">{{ form.errors.name }}</p>
            </div>
            <div class="fld">
                <label class="fld-label" for="email">{{ tx('Email') }}</label>
                <input id="email" v-model="form.email" type="email" required autocomplete="username" class="inp" :aria-invalid="form.errors.email ? 'true' : null" :aria-describedby="form.errors.email ? 'email-error' : null" />
                <p v-if="form.errors.email" id="email-error" class="small neg mb0">{{ form.errors.email }}</p>
            </div>
            <div v-if="mustVerifyEmail && user.email_verified_at === null" class="note warn small mb0">
                {{ tx('Your email address is unverified.') }}
                <Link :href="route('verification.send')" method="post" as="button" class="pf-link">{{ tx('Click here to re-send the verification email.') }}</Link>
                <p v-show="status === 'verification-link-sent'" class="pos mb0">{{ tx('A new verification link has been sent to your email address.') }}</p>
            </div>
            <div class="row gap3 pf-actions">
                <button type="submit" class="btn" :disabled="form.processing">{{ tx('Save') }}</button>
                <span v-if="form.recentlySuccessful" class="small pos" role="status">{{ tx('Saved.') }}</span>
            </div>
        </form>
    </section>
</template>

<script setup>
import { vFocus } from '@/Utils/focusOnOpen.js';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { tx } from '@/i18n/tx'

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
});
</script>

<style scoped>
.pf-form {
  display: grid;
  gap: var(--s3);
  max-width: 560px;
  margin-top: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.pf-actions {
  align-items: center;
}

.pf-link {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}
</style>
