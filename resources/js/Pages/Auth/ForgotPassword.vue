<template>
    <GuestLayout title="Forgot Password" subtitle="Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.">
        <Head title="Forgot Password" />
        <p v-if="status" class="note ok small mb0" role="status">{{ status }}</p>
        <form @submit.prevent="submit">
            <label for="email">Email</label>
            <input id="email" v-model="form.email" type="email" required autofocus v-focus autocomplete="username" class="inp" :aria-invalid="form.errors.email ? 'true' : null" :aria-describedby="form.errors.email ? 'email-error' : null" />
            <p v-if="form.errors.email" id="email-error" class="lg-err">{{ form.errors.email }}</p>
            <button type="submit" class="btn lg-btn" :disabled="form.processing">Email Password Reset Link</button>
        </form>
    </GuestLayout>
</template>

<script setup>
import { vFocus } from '@/Utils/focusOnOpen.js';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>
