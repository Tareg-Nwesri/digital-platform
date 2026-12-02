<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Megaphone, X } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { index, read } from '@/routes/announcements';

/**
 * The latest unread pinned announcement (LLD 12 §4). Dismissing it marks it read.
 */
const page = usePage();

const banner = computed(() => page.props.inbox?.banner ?? null);

function dismiss(): void {
    if (!banner.value) {
        return;
    }

    router.post(
        read(banner.value.id).url,
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <div
        v-if="banner"
        class="flex items-start gap-3 border-b bg-primary/10 px-4 py-2 text-sm"
        role="status"
        data-test="announcement-banner"
    >
        <Megaphone class="mt-0.5 size-4 shrink-0 text-primary" />
        <p class="min-w-0 flex-1" dir="auto">
            <Link :href="index()" class="font-semibold hover:underline">{{
                banner.title
            }}</Link>
            <span class="text-muted-foreground"> · {{ banner.body }}</span>
        </p>
        <Button
            variant="ghost"
            size="icon"
            class="size-6 shrink-0"
            :aria-label="$t('Dismiss')"
            @click="dismiss"
        >
            <X class="size-4" />
        </Button>
    </div>
</template>
