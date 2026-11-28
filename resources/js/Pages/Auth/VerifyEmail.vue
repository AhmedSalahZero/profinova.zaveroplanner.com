<template>
    <GuestLayout title="Email Verification" subtitle="Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn't receive the email, we will gladly send you another.">
        <Head title="Email Verification" />
        <p v-if="verificationLinkSent" class="note ok small mb0" role="status">A new verification link has been sent to the email address you provided during registration.</p>
        <form @submit.prevent="submit">
            <button type="submit" class="btn lg-btn" :disabled="form.processing">Resend Verification Email</button>
        </form>
        <p class="lg-hint"><Link :href="route('logout')" method="post" as="button" class="lg-link ve-logout">Log Out</Link></p>
    </GuestLayout>
</template>

<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<style scoped>
.ve-logout {
    padding: 0;
    border: 0;
    background: none;
    cursor: pointer;
}
</style>
