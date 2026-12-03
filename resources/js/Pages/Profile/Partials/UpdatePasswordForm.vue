<template>
    <section>
        <h3 class="mb0">{{ tx('Update Password') }}</h3>
        <p class="small mute mb0">{{ tx('Ensure your account is using a long, random password to stay secure.') }}</p>
        <form class="pf-form" @submit.prevent="updatePassword">
            <div class="fld">
                <label class="fld-label" for="current_password">{{ tx('Current Password') }}</label>
                <input id="current_password" ref="currentPasswordInput" v-model="form.current_password" type="password" autocomplete="current-password" class="inp" :aria-invalid="form.errors.current_password ? 'true' : null" :aria-describedby="form.errors.current_password ? 'current_password-error' : null" />
                <p v-if="form.errors.current_password" id="current_password-error" class="small neg mb0">{{ form.errors.current_password }}</p>
            </div>
            <div class="fld">
                <label class="fld-label" for="password">{{ tx('New Password') }}</label>
                <input id="password" ref="passwordInput" v-model="form.password" type="password" autocomplete="new-password" class="inp" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'password-error' : null" />
                <p v-if="form.errors.password" id="password-error" class="small neg mb0">{{ form.errors.password }}</p>
            </div>
            <div class="fld">
                <label class="fld-label" for="password_confirmation">{{ tx('Confirm Password') }}</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" class="inp" :aria-invalid="form.errors.password_confirmation ? 'true' : null" :aria-describedby="form.errors.password_confirmation ? 'password_confirmation-error' : null" />
                <p v-if="form.errors.password_confirmation" id="password_confirmation-error" class="small neg mb0">{{ form.errors.password_confirmation }}</p>
            </div>
            <div class="row gap3 pf-actions">
                <button type="submit" class="btn" :disabled="form.processing">{{ tx('Save') }}</button>
                <span v-if="form.recentlySuccessful" class="small pos" role="status">{{ tx('Saved.') }}</span>
            </div>
        </form>
    </section>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { tx } from '@/i18n/tx'

const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value.focus();
            }
        },
    });
};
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
</style>
