<template>
    <GuestLayout title="Confirm Password" subtitle="This is a secure area of the application. Please confirm your password before continuing.">
        <Head title="Confirm Password" />
        <form @submit.prevent="submit">
            <label for="password">Password</label>
            <input id="password" v-model="form.password" type="password" required autocomplete="current-password" autofocus v-focus class="inp" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'password-error' : null" />
            <p v-if="form.errors.password" id="password-error" class="lg-err">{{ form.errors.password }}</p>
            <button type="submit" class="btn lg-btn" :disabled="form.processing">Confirm</button>
        </form>
    </GuestLayout>
</template>

<script setup>
import { vFocus } from '@/Utils/focusOnOpen.js';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>
