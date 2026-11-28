<script setup lang="ts">
import DirectionProvider from '@/components/app/DirectionProvider.vue';
import ImpersonationBanner from '@/components/app/ImpersonationBanner.vue';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <DirectionProvider>
        <ImpersonationBanner />
        <AuthLayout :title="title" :description="description">
            <slot />
        </AuthLayout>
    </DirectionProvider>
</template>
