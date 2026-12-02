<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { ChevronLeft, ChevronRight, X } from "@lucide/vue";
import { onBeforeUnmount, ref, watch } from "vue";
import EventDocuments from "@/components/public/EventDocuments.vue";
import MediaFigure from "@/components/public/MediaFigure.vue";
import PageHero from "@/components/public/PageHero.vue";
import PublicHead from "@/components/public/PublicHead.vue";
import type { PublicMetaTags } from "@/composables/usePublicSite";
import { usePublicSite } from "@/composables/usePublicSite";
import { formatDate, formatNumber } from "@/lib/i18n";

const props = defineProps<{
    meta: PublicMetaTags;
    post: {
        slug: string;
        title: string;
        excerpt: string | null;
        body: string | null;
        publishedAt: string | null;
        cover: string | null;
        photos: {
            id: number;
            caption: string | null;
            thumb: string;
            full: string;
        }[];
        documents: {
            id: number;
            name: string;
            extension: string;
            size: number;
            url: string;
        }[];
    };
}>();

const { url } = usePublicSite();

/** The photo open in the viewer, by its place in the gallery. */
const viewing = ref<number | null>(null);

function step(by: number): void {
    if (viewing.value === null) {
        return;
    }

    const count = props.post.photos.length;
    viewing.value = (viewing.value + by + count) % count;
}

function onKey(event: KeyboardEvent): void {
    const rtl = document.documentElement.dir === "rtl";

    if (event.key === "Escape") {
        viewing.value = null;
    } else if (event.key === "ArrowRight") {
        step(rtl ? -1 : 1);
    } else if (event.key === "ArrowLeft") {
        step(rtl ? 1 : -1);
    }
}

watch(viewing, (index, previous) => {
    if (index !== null && previous === null) {
        window.addEventListener("keydown", onKey);
        document.body.style.overflow = "hidden";
    } else if (index === null) {
        window.removeEventListener("keydown", onKey);
        document.body.style.overflow = "";
    }
});

onBeforeUnmount(() => {
    window.removeEventListener("keydown", onKey);
    document.body.style.overflow = "";
});
</script>

<template>
    <PublicHead :meta="meta" />

    <PageHero
        :back="url('/news')"
        :back-label="$t('public_site.all_news')"
        :title="post.title"
        :lead="post.excerpt"
    >
        <template #meta>
            <time
                class="chip chip--brand"
                :datetime="post.publishedAt ?? undefined"
                >{{
                    formatDate(post.publishedAt, {
                        day: "2-digit",
                        month: "short",
                        year: "numeric",
                    })
                }}</time
            >
        </template>
    </PageHero>

    <section class="section">
        <div class="public-shell">
            <div v-if="post.cover" class="detail-banner">
                <MediaFigure
                    ratio="wide"
                    :src="post.cover"
                    :alt="post.title"
                    eager
                />
            </div>

            <article class="prose article-body">
                <div
                    v-if="post.body"
                    class="event-text"
                    data-test="post-body"
                    v-html="post.body"
                />

                <section
                    v-if="post.photos.length"
                    class="article-gallery"
                    aria-labelledby="article-photos"
                >
                    <h2 id="article-photos">{{ $t("Photos") }}</h2>
                    <ul class="gallery-grid">
                        <li
                            v-for="(photo, index) in post.photos"
                            :key="photo.id"
                        >
                            <button
                                type="button"
                                class="gallery-thumb"
                                :aria-label="
                                    $t('Open photo :number of :total', {
                                        number: formatNumber(index + 1),
                                        total: formatNumber(post.photos.length),
                                    })
                                "
                                @click="viewing = index"
                            >
                                <img
                                    :src="photo.thumb"
                                    :alt="photo.caption ?? ''"
                                    loading="lazy"
                                    decoding="async"
                                />
                            </button>
                        </li>
                    </ul>
                </section>

                <EventDocuments :documents="post.documents" />

                <Link class="back-link" :href="url('/news')">{{
                    $t("public_site.all_news")
                }}</Link>
            </article>
        </div>
    </section>

    <Teleport to="body">
        <div
            v-if="viewing !== null"
            class="photo-viewer"
            role="dialog"
            aria-modal="true"
            :aria-label="post.title"
            @click.self="viewing = null"
        >
            <button
                type="button"
                class="photo-viewer__close"
                :aria-label="$t('Close')"
                @click="viewing = null"
            >
                <X />
            </button>
            <button
                v-if="post.photos.length > 1"
                type="button"
                class="photo-viewer__nav photo-viewer__nav--prev"
                :aria-label="$t('Previous')"
                @click="step(-1)"
            >
                <ChevronLeft />
            </button>
            <img
                :src="post.photos[viewing].full"
                :alt="post.photos[viewing].caption ?? ''"
            />
            <button
                v-if="post.photos.length > 1"
                type="button"
                class="photo-viewer__nav photo-viewer__nav--next"
                :aria-label="$t('Next')"
                @click="step(1)"
            >
                <ChevronRight />
            </button>
            <p class="photo-viewer__count" dir="ltr">
                {{ formatNumber(viewing + 1) }} /
                {{ formatNumber(post.photos.length) }}
            </p>
        </div>
    </Teleport>
</template>
