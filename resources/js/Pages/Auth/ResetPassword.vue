<template>
    <GuestLayout title="Reset Password">
        <Head title="Reset Password" />
        <form @submit.prevent="submit">
            <label for="email">Email</label>
            <input id="email" v-model="form.email" type="email" required autofocus v-focus autocomplete="username" class="inp" :aria-invalid="form.errors.email ? 'true' : null" :aria-describedby="form.errors.email ? 'email-error' : null" />
            <p v-if="form.errors.email" id="email-error" class="lg-err">{{ form.errors.email }}</p>
            <label for="password">Password</label>
            <input id="password" v-model="form.password" type="password" required autocomplete="new-password" class="inp" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'password-error' : null" />
            <p v-if="form.errors.password" id="password-error" class="lg-err">{{ form.errors.password }}</p>
            <label for="password_confirmation">Confirm Password</label>
            <input id="password_confirmation" v-model="form.password_confirmation" type="password" required autocomplete="new-password" class="inp" :aria-invalid="form.errors.password_confirmation ? 'true' : null" :aria-describedby="form.errors.password_confirmation ? 'password_confirmation-error' : null" />
            <p v-if="form.errors.password_confirmation" id="password_confirmation-error" class="lg-err">{{ form.errors.password_confirmation }}</p>
            <button type="submit" class="btn lg-btn" :disabled="form.processing">Reset Password</button>
        </form>
    </GuestLayout>
</template>

<script setup>
import { vFocus } from '@/Utils/focusOnOpen.js';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>
