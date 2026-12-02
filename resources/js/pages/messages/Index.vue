<script setup lang="ts">
import { Head, Link, router, useForm, usePoll } from '@inertiajs/vue3';
import { Building2, MessageSquarePlus, Users, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import SearchSelect from '@/components/forms/SearchSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatNumber } from '@/lib/i18n';
import { index, reply, show, store } from '@/routes/messages';

/**
 * Internal messaging (LLD 12 §3): the conversation list, including the
 * department and team channels, beside the open thread. New messages
 * arrive by polling, since the shared host has no websockets.
 */
type ConversationRow = {
    id: number;
    type: 'direct' | 'group' | 'department' | 'team';
    title: string;
    preview: string | null;
    lastMessageAt: string | null;
    unread: number;
};

type Thread = {
    id: number;
    type: ConversationRow['type'];
    title: string;
    members: string[];
    messages: {
        id: number;
        body: string;
        author: string | null;
        mine: boolean;
        sentAt: string | null;
    }[];
};

const props = defineProps<{
    conversations: ConversationRow[];
    thread: Thread | null;
    contacts?: { id: number; name: string; email: string | null }[];
}>();

usePoll(10000, { only: ['conversations', 'thread', 'inbox'] });

const channels = computed(() =>
    props.conversations.filter((row) =>
        ['department', 'team'].includes(row.type),
    ),
);
const direct = computed(() =>
    props.conversations.filter((row) => ['direct', 'group'].includes(row.type)),
);

/* Thread: keep the newest message in view. */
const scroller = ref<HTMLElement | null>(null);

watch(
    () => props.thread?.messages.length,
    async () => {
        await nextTick();
        scroller.value?.scrollTo({ top: scroller.value.scrollHeight });
    },
    { immediate: true },
);

const replyForm = useForm({ body: '' });

function sendReply(): void {
    if (!props.thread || replyForm.body.trim() === '') {
        return;
    }

    replyForm.post(reply(props.thread.id).url, {
        preserveScroll: true,
        onSuccess: () => replyForm.reset(),
    });
}

function onReplyKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendReply();
    }
}

/* New conversation dialog. */
const composeOpen = ref(false);
const picked = ref<number | null>(null);
const recipients = ref<number[]>([]);
const startForm = useForm<{
    recipients: number[];
    title: string;
    body: string;
}>({ recipients: [], title: '', body: '' });

const contactOptions = computed(() =>
    (props.contacts ?? [])
        .filter((contact) => !recipients.value.includes(contact.id))
        .map((contact) => ({
            value: contact.id,
            label: contact.name,
            hint: contact.email,
        })),
);

const recipientNames = computed(() =>
    recipients.value.map(
        (id) =>
            props.contacts?.find((contact) => contact.id === id)?.name ?? '',
    ),
);

watch(composeOpen, (isOpen) => {
    if (isOpen && props.contacts === undefined) {
        router.reload({ only: ['contacts'] });
    }

    if (!isOpen) {
        recipients.value = [];
        startForm.reset();
        startForm.clearErrors();
    }
});

watch(picked, (id) => {
    if (id !== null) {
        recipients.value.push(id);
        picked.value = null;
    }
});

function startConversation(): void {
    startForm
        .transform((data) => ({
            ...data,
            recipients: recipients.value,
            title: recipients.value.length > 1 ? data.title || null : null,
        }))
        .post(store().url, { onSuccess: () => (composeOpen.value = false) });
}
</script>

<template>
    <Head :title="$t('Messages')" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-center gap-3">
            <Heading
                :title="$t('Messages')"
                :description="
                    $t('Talk with your department, your team and colleagues.')
                "
            />
            <Button
                class="ms-auto"
                data-test="new-message"
                @click="composeOpen = true"
            >
                <MessageSquarePlus class="size-4" />
                {{ $t('New message') }}
            </Button>
        </div>

        <div
            class="grid min-h-[32rem] overflow-hidden rounded-xl border bg-card md:grid-cols-[18rem_minmax(0,1fr)]"
        >
            <!-- Conversation list -->
            <aside
                class="border-b md:border-e md:border-b-0"
                :class="{ 'hidden md:block': thread }"
            >
                <nav class="grid gap-4 p-3">
                    <section v-if="channels.length" class="grid gap-1">
                        <h3
                            class="px-2 text-xs font-semibold text-muted-foreground uppercase"
                        >
                            {{ $t('Group chats') }}
                        </h3>
                        <Link
                            v-for="row in channels"
                            :key="row.id"
                            :href="show(row.id)"
                            class="flex items-center gap-2 rounded-md px-2 py-2 text-sm hover:bg-muted"
                            :class="{
                                'bg-muted font-semibold': thread?.id === row.id,
                            }"
                            :data-test="`conversation-${row.id}`"
                        >
                            <Building2
                                v-if="row.type === 'department'"
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <Users
                                v-else
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <span class="min-w-0 flex-1 truncate">{{
                                row.title
                            }}</span>
                            <Badge v-if="row.unread" class="shrink-0">{{
                                formatNumber(row.unread)
                            }}</Badge>
                        </Link>
                    </section>

                    <section class="grid gap-1">
                        <h3
                            class="px-2 text-xs font-semibold text-muted-foreground uppercase"
                        >
                            {{ $t('Conversations') }}
                        </h3>
                        <Link
                            v-for="row in direct"
                            :key="row.id"
                            :href="show(row.id)"
                            class="grid gap-0.5 rounded-md px-2 py-2 text-sm hover:bg-muted"
                            :class="{ 'bg-muted': thread?.id === row.id }"
                            :data-test="`conversation-${row.id}`"
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    class="min-w-0 flex-1 truncate"
                                    :class="{ 'font-semibold': row.unread }"
                                    >{{ row.title }}</span
                                >
                                <Badge v-if="row.unread" class="shrink-0">{{
                                    formatNumber(row.unread)
                                }}</Badge>
                            </span>
                            <span
                                v-if="row.preview"
                                class="truncate text-xs text-muted-foreground"
                                dir="auto"
                                >{{ row.preview }}</span
                            >
                        </Link>
                        <p
                            v-if="!direct.length"
                            class="px-2 py-2 text-sm text-muted-foreground"
                        >
                            {{ $t('No conversations yet.') }}
                        </p>
                    </section>
                </nav>
            </aside>

            <!-- Thread -->
            <section
                v-if="thread"
                class="flex min-h-[32rem] flex-col"
                data-test="thread"
            >
                <header class="flex items-center gap-2 border-b px-4 py-3">
                    <Link
                        :href="index()"
                        class="text-sm text-primary md:hidden"
                        >{{ $t('Back') }}</Link
                    >
                    <div class="min-w-0">
                        <h2 class="truncate font-semibold">
                            {{ thread.title }}
                        </h2>
                        <p
                            v-if="thread.members.length > 2"
                            class="truncate text-xs text-muted-foreground"
                        >
                            {{ thread.members.join(', ') }}
                        </p>
                    </div>
                </header>

                <div
                    ref="scroller"
                    class="flex max-h-[60vh] flex-1 flex-col gap-3 overflow-y-auto p-4"
                >
                    <p
                        v-if="!thread.messages.length"
                        class="m-auto text-sm text-muted-foreground"
                    >
                        {{ $t('No messages yet. Say hello!') }}
                    </p>
                    <article
                        v-for="message in thread.messages"
                        :key="message.id"
                        class="max-w-[80%] rounded-xl px-3 py-2 text-sm"
                        :class="
                            message.mine
                                ? 'ms-auto bg-primary text-primary-foreground'
                                : 'me-auto bg-muted'
                        "
                    >
                        <p
                            v-if="!message.mine"
                            class="mb-0.5 text-xs font-semibold"
                        >
                            {{ message.author ?? $t('Former member') }}
                        </p>
                        <p class="break-words whitespace-pre-line" dir="auto">
                            {{ message.body }}
                        </p>
                        <p class="mt-1 text-end text-[0.7rem] opacity-70">
                            {{
                                formatDate(message.sentAt, {
                                    day: 'numeric',
                                    month: 'short',
                                    hour: '2-digit',
                                    minute: '2-digit',
                                })
                            }}
                        </p>
                    </article>
                </div>

                <form
                    class="grid gap-2 border-t p-3"
                    @submit.prevent="sendReply"
                >
                    <Label for="reply-body" class="sr-only">{{
                        $t('Message')
                    }}</Label>
                    <div class="flex items-end gap-2">
                        <textarea
                            id="reply-body"
                            v-model="replyForm.body"
                            rows="2"
                            maxlength="5000"
                            dir="auto"
                            :placeholder="$t('Write a message…')"
                            class="min-h-10 flex-1 resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                            data-test="reply-body"
                            @keydown="onReplyKeydown"
                        />
                        <Button
                            type="submit"
                            :disabled="
                                replyForm.processing ||
                                replyForm.body.trim() === ''
                            "
                        >
                            {{ $t('Send') }}
                        </Button>
                    </div>
                    <InputError :message="replyForm.errors.body" />
                </form>
            </section>

            <section
                v-else
                class="hidden items-center justify-center p-8 text-sm text-muted-foreground md:flex"
            >
                {{ $t('Choose a conversation or start a new one.') }}
            </section>
        </div>

        <Dialog v-model:open="composeOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ $t('New message') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            $t(
                                'You can only choose people you are allowed to contact.',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="startConversation">
                    <div class="grid gap-2">
                        <Label for="message-recipient">{{ $t('To') }}</Label>
                        <ul
                            v-if="recipients.length"
                            class="flex flex-wrap gap-2"
                        >
                            <li
                                v-for="(id, position) in recipients"
                                :key="id"
                                class="flex items-center gap-1 rounded-full border bg-muted px-2 py-0.5 text-sm"
                            >
                                {{ recipientNames[position] }}
                                <button
                                    type="button"
                                    :aria-label="$t('Remove')"
                                    @click="recipients.splice(position, 1)"
                                >
                                    <X class="size-3" />
                                </button>
                            </li>
                        </ul>
                        <SearchSelect
                            id="message-recipient"
                            v-model="picked"
                            :options="contactOptions"
                            :placeholder="
                                contacts === undefined
                                    ? $t('Loading…')
                                    : $t('Search people')
                            "
                            :disabled="contacts === undefined"
                            :invalid="Boolean(startForm.errors.recipients)"
                        />
                        <InputError :message="startForm.errors.recipients" />
                    </div>

                    <div v-if="recipients.length > 1" class="grid gap-2">
                        <Label for="message-title">{{
                            $t('Group name (optional)')
                        }}</Label>
                        <Input
                            id="message-title"
                            v-model="startForm.title"
                            maxlength="120"
                            dir="auto"
                        />
                        <InputError :message="startForm.errors.title" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="message-body">{{ $t('Message') }}</Label>
                        <textarea
                            id="message-body"
                            v-model="startForm.body"
                            rows="4"
                            maxlength="5000"
                            dir="auto"
                            required
                            class="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                        />
                        <InputError :message="startForm.errors.body" />
                    </div>

                    <DialogFooter>
                        <Button
                            type="submit"
                            :disabled="
                                startForm.processing ||
                                !recipients.length ||
                                startForm.body.trim() === ''
                            "
                        >
                            {{ $t('Send') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
