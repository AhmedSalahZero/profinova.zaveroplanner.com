<template>
    <GuestLayout title="Register">
        <Head title="Register" />
        <form @submit.prevent="submit">
            <label for="name">Name</label>
            <input id="name" v-model="form.name" type="text" required autofocus v-focus autocomplete="name" class="inp" :aria-invalid="form.errors.name ? 'true' : null" :aria-describedby="form.errors.name ? 'name-error' : null" />
            <p v-if="form.errors.name" id="name-error" class="lg-err">{{ form.errors.name }}</p>
            <label for="email">Email</label>
            <input id="email" v-model="form.email" type="email" required autocomplete="username" class="inp" :aria-invalid="form.errors.email ? 'true' : null" :aria-describedby="form.errors.email ? 'email-error' : null" />
            <p v-if="form.errors.email" id="email-error" class="lg-err">{{ form.errors.email }}</p>
            <label for="password">Password</label>
            <input id="password" v-model="form.password" type="password" required autocomplete="new-password" class="inp" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'password-error' : null" />
            <p v-if="form.errors.password" id="password-error" class="lg-err">{{ form.errors.password }}</p>
            <label for="password_confirmation">Confirm Password</label>
            <input id="password_confirmation" v-model="form.password_confirmation" type="password" required autocomplete="new-password" class="inp" :aria-invalid="form.errors.password_confirmation ? 'true' : null" :aria-describedby="form.errors.password_confirmation ? 'password_confirmation-error' : null" />
            <p v-if="form.errors.password_confirmation" id="password_confirmation-error" class="lg-err">{{ form.errors.password_confirmation }}</p>
            <button type="submit" class="btn lg-btn" :disabled="form.processing">Register</button>
        </form>
        <p class="lg-hint"><Link :href="route('login')" class="lg-link">Already registered?</Link></p>
    </GuestLayout>
</template>

<script setup>
import { vFocus } from '@/Utils/focusOnOpen.js';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>
