<script setup>
import { Link } from '@inertiajs/vue3';
import { tx } from '@/i18n/tx'
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center bg-gray-100 pt-6 sm:justify-center sm:pt-0 dark:bg-[#0E1E34]"
    >
        <div>
            <Link href="/">
                <img src="/images/finvero-logo12.png" :alt="tx('ProFinova')" class="h-20 w-auto" />
            </Link>
        </div>

        <div
            class="mt-6 w-full overflow-hidden bg-white px-6 py-4 shadow-md sm:max-w-md sm:rounded-lg dark:bg-[#0C1829]"
        >
            <slot />
        </div>
    </div>
</template>
