<template>
    <section>
        <h3 class="mb0">{{ tx('Delete Account') }}</h3>
        <p class="small mute">{{ tx('Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.') }}</p>
        <button type="button" class="btn btn-red" @click="confirmUserDeletion">{{ tx('Delete Account') }}</button>

        <ZvModal :open="confirmingUserDeletion" :title="tx('Are you sure you want to delete your account?')" @close="closeModal">
            <p class="small mute">{{ tx('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}</p>
            <div class="fld">
                <label class="vh" for="delete-password">{{ tx('Password') }}</label>
                <input id="delete-password" ref="passwordInput" v-model="form.password" type="password" class="inp" :placeholder="tx('Password')" :aria-invalid="form.errors.password ? 'true' : null" :aria-describedby="form.errors.password ? 'delete-password-error' : null" @keyup.enter="deleteUser" />
                <p v-if="form.errors.password" id="delete-password-error" class="small neg mb0">{{ form.errors.password }}</p>
            </div>
            <template #footer>
                <button type="button" class="btn btn-line" @click="closeModal">{{ tx('Cancel') }}</button>
                <button type="button" class="btn btn-red" :disabled="form.processing" @click="deleteUser">{{ tx('Delete Account') }}</button>
            </template>
        </ZvModal>
    </section>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
import ZvModal from '@/Components/Zavero/ZvModal.vue';
import { nextTick, ref } from 'vue';
import { tx } from '@/i18n/tx'

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>
