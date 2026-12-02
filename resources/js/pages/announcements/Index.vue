<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Pin, Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatNumber } from '@/lib/i18n';
import { create, destroy, edit } from '@/routes/announcements';

/**
 * The announcement feed (LLD 12 §4): pinned first, then newest. Opening the
 * page marks what it shows as read; "New" marks what was unread before.
 */
type AnnouncementRow = {
    id: number;
    title: string;
    body: string;
    audience: string;
    author: string | null;
    isPinned: boolean;
    publishedAt: string | null;
    isNew: boolean;
    canEdit: boolean;
};

defineProps<{
    announcements: {
        data: AnnouncementRow[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    canCreate: boolean;
}>();

function remove(row: AnnouncementRow): void {
    if (
        !window.confirm(
            trans('Delete the announcement ":title"?', { title: row.title }),
        )
    ) {
        return;
    }

    router.delete(destroy(row.id).url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="$t('Announcements')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center gap-3">
            <Heading
                :title="$t('Announcements')"
                :description="
                    $t(
                        'News for you from the foundation, your department and your team.',
                    )
                "
            />
            <Button v-if="canCreate" as-child class="ms-auto">
                <Link :href="create()" data-test="new-announcement">
                    <Plus class="size-4" />
                    {{ $t('New announcement') }}
                </Link>
            </Button>
        </div>

        <p
            v-if="!announcements.data.length"
            class="rounded-xl border bg-card p-8 text-center text-sm text-muted-foreground"
        >
            {{ $t('No announcements yet.') }}
        </p>

        <article
            v-for="row in announcements.data"
            :key="row.id"
            class="grid gap-3 rounded-xl border bg-card p-5"
            :class="{ 'border-primary/50': row.isPinned }"
            :data-test="`announcement-${row.id}`"
        >
            <header class="flex flex-wrap items-center gap-2">
                <Pin
                    v-if="row.isPinned"
                    class="size-4 text-primary"
                    :aria-label="$t('Pinned')"
                />
                <h2 class="font-semibold" dir="auto">{{ row.title }}</h2>
                <Badge v-if="row.isNew">{{ $t('New') }}</Badge>
                <Badge variant="outline">{{ row.audience }}</Badge>
            </header>
            <p class="text-sm whitespace-pre-line" dir="auto">{{ row.body }}</p>
            <footer
                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
            >
                <span
                    >{{ row.author ?? '—' }} ·
                    {{ formatDate(row.publishedAt) }}</span
                >
                <template v-if="row.canEdit">
                    <Link
                        :href="edit(row.id)"
                        class="ms-auto font-medium text-primary hover:underline"
                        >{{ $t('Edit') }}</Link
                    >
                    <button
                        type="button"
                        class="font-medium text-destructive hover:underline"
                        @click="remove(row)"
                    >
                        {{ $t('Delete') }}
                    </button>
                </template>
            </footer>
        </article>

        <nav
            v-if="announcements.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Link
                v-if="announcements.prev_page_url"
                :href="announcements.prev_page_url"
                class="text-primary hover:underline"
                >{{ $t('Newer') }}</Link
            >
            <span v-else />
            <span class="text-muted-foreground">
                {{ formatNumber(announcements.current_page) }} /
                {{ formatNumber(announcements.last_page) }}
            </span>
            <Link
                v-if="announcements.next_page_url"
                :href="announcements.next_page_url"
                class="text-primary hover:underline"
                >{{ $t('Older') }}</Link
            >
            <span v-else />
        </nav>
    </div>
</template>
