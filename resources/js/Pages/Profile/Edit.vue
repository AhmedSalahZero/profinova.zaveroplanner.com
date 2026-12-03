<script setup>
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';
import { tx } from '@/i18n/tx'

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});
</script>

<template>
    <Head :title="tx('Profile')" />

    <ZaveroLayout accent="blue">
        <div class="pagehead">
            <div>
                <p class="eyebrow">{{ tx('Account') }}</p>
                <h2 class="mb0">{{ tx('Profile') }}</h2>
            </div>
        </div>

        <div class="pf-page">
            <section class="card">
                <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" />
            </section>
            <section class="card">
                <UpdatePasswordForm />
            </section>
            <section class="card pf-danger">
                <DeleteUserForm />
            </section>
        </div>
    </ZaveroLayout>
</template>

<style scoped>
.pf-page {
  display: grid;
  gap: var(--s4);
  max-width: 880px;
}

.pf-page .card {
  margin-bottom: 0;
}

.pf-danger {
  border-color: color-mix(in srgb, var(--red) 35%, var(--line));
}
</style>
