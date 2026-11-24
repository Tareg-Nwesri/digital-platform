<script setup lang="ts">
import { Check, ImageUp, RefreshCw, X } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { formatNumber, isolateLtr } from '@/lib/i18n';

/**
 * An image picker for plain forms: drag and drop or click to choose, with a
 * live preview. The file stays in a real named <input type="file">, so the
 * Inertia <Form> component sends it with the rest of the form.
 */
const props = withDefaults(
    defineProps<{
        id: string;
        name: string;
        error?: string;
        accept?: string[];
        maxSizeMb?: number;
        /** URL of the image already saved, shown until it is replaced. */
        current?: string | null;
        /** Field sent as "1" when the saved image is removed. */
        removeName?: string;
    }>(),
    {
        error: undefined,
        current: null,
        removeName: undefined,
        accept: () => ['image/png', 'image/jpeg', 'image/webp'],
        maxSizeMb: 4,
    },
);

const emit = defineEmits<{ change: [file: File | null] }>();

const input = ref<HTMLInputElement | null>(null);
const file = ref<File | null>(null);
const preview = ref<string | null>(null);
const dragging = ref(false);
const localError = ref<string | null>(null);
const removedCurrent = ref(false);

const showingCurrent = computed(
    () => !file.value && !!props.current && !removedCurrent.value,
);
const shownImage = computed(() => preview.value ?? props.current);

const formats = computed(() =>
    props.accept
        .map((type) => type.replace('image/', '').toUpperCase())
        .map((label) => (label === 'JPEG' ? 'JPG' : label)),
);
const message = computed(() => localError.value ?? props.error);

function readableSize(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${formatNumber(Math.max(1, Math.round(bytes / 1024)))} KB`
        : `${formatNumber(bytes / 1024 / 1024, { maximumFractionDigits: 1 })} MB`;
}

function setPreview(next: File | null): void {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = next ? URL.createObjectURL(next) : null;
}

function clearInput(): void {
    if (input.value) {
        input.value.value = '';
    }
}

function choose(next: File | null): void {
    localError.value = null;

    if (next && !props.accept.includes(next.type)) {
        localError.value = trans('Choose a :formats image.', {
            formats: formats.value.join(', '),
        });
        next = null;
    } else if (next && next.size > props.maxSizeMb * 1024 * 1024) {
        localError.value = trans('The image must be :size MB or smaller.', {
            size: formatNumber(props.maxSizeMb),
        });
        next = null;
    }

    if (!next) {
        clearInput();
    }

    file.value = next;
    setPreview(next);
    emit('change', next);
}

function onPick(event: Event): void {
    choose((event.target as HTMLInputElement).files?.[0] ?? null);
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    const dropped = event.dataTransfer?.files?.[0];

    if (!dropped || !input.value) {
        return;
    }

    const transfer = new DataTransfer();
    transfer.items.add(dropped);
    input.value.files = transfer.files;
    choose(dropped);
}

function remove(): void {
    if (!file.value && props.current) {
        removedCurrent.value = true;
    }

    clearInput();
    choose(null);
}

onBeforeUnmount(() => setPreview(null));
</script>

<template>
    <div class="grid gap-2">
        <input
            :id="id"
            ref="input"
            type="file"
            :name="name"
            :accept="accept.join(',')"
            class="peer sr-only"
            :aria-invalid="message ? true : undefined"
            data-test="image-upload-input"
            @change="onPick"
        />
        <input
            v-if="removeName && removedCurrent && !file"
            type="hidden"
            :name="removeName"
            value="1"
        />

        <!-- Empty: a drop zone -->
        <label
            v-if="!file && !showingCurrent"
            :for="id"
            class="group relative flex cursor-pointer flex-col items-center gap-3 overflow-hidden rounded-xl border-2 border-dashed px-6 py-8 text-center transition-all duration-200 peer-focus-visible:border-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/15"
            :class="[
                dragging
                    ? 'scale-[1.01] border-primary bg-primary/[0.07] shadow-lg shadow-primary/10'
                    : message
                      ? 'border-destructive/50 bg-destructive/[0.03]'
                      : 'border-border bg-gradient-to-b from-muted/30 to-muted/60 hover:border-primary/60 hover:bg-primary/[0.04]',
            ]"
            data-test="image-upload-dropzone"
            @dragenter.prevent="dragging = true"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <span
                class="pointer-events-none absolute inset-x-0 -top-24 mx-auto size-48 rounded-full bg-primary/10 opacity-0 blur-3xl transition-opacity duration-300 group-hover:opacity-100"
                :class="{ 'opacity-100': dragging }"
                aria-hidden="true"
            />
            <span
                class="relative grid size-14 place-items-center rounded-2xl border bg-background text-primary shadow-sm ring-4 ring-primary/10 transition-transform duration-200 group-hover:-translate-y-0.5"
                :class="{ '-translate-y-1 scale-110': dragging }"
            >
                <ImageUp class="size-6" />
            </span>
            <span class="relative grid gap-1">
                <span class="text-sm font-medium">
                    <template v-if="dragging">{{
                        $t('Drop the image here')
                    }}</template>
                    <template v-else>
                        <span
                            class="text-primary underline-offset-4 group-hover:underline"
                            >{{ $t('Choose an image') }}</span
                        >
                        {{ $t('or drag it here') }}
                    </template>
                </span>
                <span class="text-xs text-muted-foreground">{{
                    $t('A square logo on a transparent background looks best.')
                }}</span>
            </span>
            <span class="relative flex flex-wrap justify-center gap-1.5">
                <span
                    v-for="format in formats"
                    :key="format"
                    class="rounded-full border bg-background px-2 py-0.5 text-[0.7rem] font-medium tracking-wide text-muted-foreground"
                    dir="ltr"
                    >{{ format }}</span
                >
                <span
                    class="rounded-full border bg-background px-2 py-0.5 text-[0.7rem] font-medium text-muted-foreground"
                    >{{
                        $t('Up to :count', {
                            count: isolateLtr(`${formatNumber(maxSizeMb)} MB`),
                        })
                    }}</span
                >
            </span>
        </label>

        <!-- Chosen: preview card -->
        <div
            v-else
            class="flex items-center gap-4 rounded-xl border bg-card p-3 shadow-sm transition-colors peer-focus-visible:border-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/15"
            data-test="image-upload-preview"
            @dragover.prevent
            @drop.prevent="onDrop"
        >
            <div
                class="checkerboard relative size-20 shrink-0 overflow-hidden rounded-lg border"
            >
                <img
                    v-if="shownImage"
                    :src="shownImage"
                    alt=""
                    class="size-full object-contain p-1.5"
                />
            </div>
            <div class="grid min-w-0 flex-1 gap-1">
                <span class="truncate text-sm font-medium" dir="auto">{{
                    file ? file.name : $t('Current image')
                }}</span>
                <span v-if="!file" class="text-xs text-muted-foreground">{{
                    $t('Choose a new image to replace it.')
                }}</span>
                <span
                    v-else
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <span
                        class="grid size-4 place-items-center rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400"
                    >
                        <Check class="size-3" stroke-width="3" />
                    </span>
                    <span dir="ltr" class="tabular-nums">{{
                        readableSize(file.size)
                    }}</span>
                    <span aria-hidden="true">·</span>
                    {{ $t('Ready to upload') }}
                </span>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <label
                    :for="id"
                    class="grid size-9 cursor-pointer place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    :title="$t('Replace image')"
                >
                    <RefreshCw class="size-4" />
                    <span class="sr-only">{{ $t('Replace image') }}</span>
                </label>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                    :title="$t('Remove')"
                    data-test="image-upload-remove"
                    @click="remove"
                >
                    <X class="size-4" />
                    <span class="sr-only">{{ $t('Remove') }}</span>
                </button>
            </div>
        </div>

        <InputError :message="message" />
    </div>
</template>

<style scoped>
.checkerboard {
    background-color: var(--background);
    background-image:
        linear-gradient(45deg, var(--muted) 25%, transparent 25%),
        linear-gradient(-45deg, var(--muted) 25%, transparent 25%),
        linear-gradient(45deg, transparent 75%, var(--muted) 75%),
        linear-gradient(-45deg, transparent 75%, var(--muted) 75%);
    background-size: 12px 12px;
    background-position:
        0 0,
        0 6px,
        6px -6px,
        -6px 0;
}
</style>
