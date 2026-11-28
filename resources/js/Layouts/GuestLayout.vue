<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { enterZaveroScope } from '@/Utils/zvScope.js';

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
});

// the sign-in screens use the ZAVERO styles too (resources/css/zavero/auth.css), which apply under html.zv
let leaveScope = () => {};
onMounted(() => {
    leaveScope = enterZaveroScope('blue');
    // The sign-in form is light only. The app shell leaves the user's theme on <html> after Log Out or when
    // it asks to confirm the password, and it sets that theme again on its next page.
    document.documentElement.setAttribute('data-theme', 'light');
});
onBeforeUnmount(() => leaveScope());
</script>

<template>
    <div class="lg-split">
        <div class="lg-art">
            <div class="lg-copy">
                <slot name="art">
                    <p class="lg-eyebrow">PROFINOVA NBFS</p>
                    <h2>Financial Planning &amp; Performance Intelligence</h2>
                    <p class="lg-lead">The complete management platform for NBFS companies. Plan, Analyze, Monitor, and Grow.</p>
                </slot>
            </div>
        </div>
        <main class="lg-side">
            <div class="lg-wrap lg-form">
                <Link href="/" class="gl-logo" aria-label="ProFinova home"><img src="/images/finvero-logo12.png" alt="ProFinova" class="lg-logoimg" /></Link>
                <h1 v-if="title">{{ title }}</h1>
                <p v-if="subtitle" class="lg-sub">{{ subtitle }}</p>
                <slot />
            </div>
        </main>
    </div>
</template>

<style scoped>
.gl-logo {
    display: flex;
    justify-content: center;
}
</style>
