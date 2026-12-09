<script setup lang="ts">
import FormOption from '@/components/forms/FormOption.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    ArchiveRestore,
    ArrowUp,
    Download,
    Images,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AddTeamDialog from '@/components/events/AddTeamDialog.vue';
import EditEntryDialog from '@/components/events/EditEntryDialog.vue';
import type { EntryEdit } from '@/components/events/EditEntryDialog.vue';
import EventStatusBadge from '@/components/events/EventStatusBadge.vue';
import InputError from '@/components/InputError.vue';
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
import { formatNumber } from '@/lib/i18n';
import { exportMethod, logos } from '@/routes/console/events/registrations';
import { promote } from '@/routes/console/events/waitlist';
import {
    approve,
    destroy,
    reject,
    restore,
    waitlist,
    withdraw,
} from '@/routes/console/registrations';

export type Registration = {
    id: number;
    status: string;
    source: string;
    team: { id: number; name: string; slug: string };
    city: string | null;
    contact: {
        name: string;
        email: string | null;
        phone: string | null;
    } | null;
    edit: EntryEdit | null;
    robots: string[];
    category: { id: number; name: string };
    members: {
        user_id: number;
        name: string;
        age: number | null;
        role: string | null;
    }[];
    waitlistPosition: number | null;
    decisionNote: string | null;
    overrideReason: string | null;
    overrideViolations: string[];
    reviewedBy: string | null;
};

const props = defineProps<{
    eventSlug: string;
    registrations: Registration[];
    categories: {
        id: number;
        name: string;
        membersMin?: number;
        membersMax?: number;
    }[];
    teams: { id: number; name: string }[];
    teamMembers?: {
        id: number;
        name: string;
        role: string | null;
        birthdate: string | null;
    }[];
    can: { edit: boolean; review: boolean; deleteEntries?: boolean };
    acceptsEntries: boolean;
}>();

const page = usePage();
const registrationError = computed(
    () =>
        (page.props.errors as Record<string, string | undefined>).registration,
);

/** Rejected and withdrawn entries live in the archive, out of the main list. */
const archivedStatuses = ['rejected', 'withdrawn'];
const isArchived = (registration: Registration) =>
    archivedStatuses.includes(registration.status);

const view = ref<'active' | 'archived'>('active');
const statusFilter = ref<string>('');
const categoryFilter = ref<number | ''>('');
const adding = ref(false);
const editing = ref<Registration | null>(null);
const editOpen = computed({
    get: () => editing.value !== null,
    set: (value: boolean) => {
        if (!value) {
            editing.value = null;
        }
    },
});

const counts = computed(() =>
    props.registrations.reduce<Record<string, number>>((all, registration) => {
        all[registration.status] = (all[registration.status] ?? 0) + 1;

        return all;
    }, {}),
);

const archivedCount = computed(
    () => props.registrations.filter(isArchived).length,
);
const activeCount = computed(
    () => props.registrations.length - archivedCount.value,
);

function switchView(next: 'active' | 'archived'): void {
    view.value = next;
    statusFilter.value = '';
}

const visible = computed(() =>
    props.registrations.filter(
        (registration) =>
            isArchived(registration) === (view.value === 'archived') &&
            (statusFilter.value === '' ||
                registration.status === statusFilter.value) &&
            (categoryFilter.value === '' ||
                registration.category.id === categoryFilter.value),
    ),
);

const hasWaitlist = computed(() => (counts.value.waitlisted ?? 0) > 0);

/* Decisions */
const deciding = ref<{
    registration: Registration;
    action: 'approve' | 'reject';
} | null>(null);
const decisionText = ref('');
const processing = ref(false);

function openDecision(
    registration: Registration,
    action: 'approve' | 'reject',
): void {
    deciding.value = { registration, action };
    decisionText.value = '';
}

const options = {
    preserveScroll: true,
    onStart: () => (processing.value = true),
    onFinish: () => (processing.value = false),
};

function confirmDecision(): void {
    if (!deciding.value) {
        return;
    }

    const { registration, action } = deciding.value;

    if (action === 'approve') {
        router.post(
            approve(registration.id).url,
            { override_reason: decisionText.value || null },
            { ...options, onSuccess: () => (deciding.value = null) },
        );
    } else {
        router.post(
            reject(registration.id).url,
            { reason: decisionText.value },
            { ...options, onSuccess: () => (deciding.value = null) },
        );
    }
}

function quickApprove(registration: Registration): void {
    router.post(approve(registration.id).url, {}, options);
}

function moveToWaitlist(registration: Registration): void {
    router.post(waitlist(registration.id).url, {}, options);
}

function withdrawEntry(registration: Registration): void {
    if (window.confirm(trans('Withdraw this entry?'))) {
        router.post(withdraw(registration.id).url, {}, options);
    }
}

function restoreEntry(registration: Registration): void {
    router.post(restore(registration.id).url, {}, options);
}

function deleteEntry(registration: Registration): void {
    const question = trans(
        'Delete this entry from the archive? It can be recovered from the database.',
    );

    if (window.confirm(question)) {
        router.delete(destroy(registration.id).url, options);
    }
}

/** The export follows the list on screen: the view and both filters. */
function listQuery(): Record<string, string | number> {
    const query: Record<string, string | number> = { view: view.value };

    if (statusFilter.value !== '') {
        query.status = statusFilter.value;
    }

    if (categoryFilter.value !== '') {
        query.category = categoryFilter.value;
    }

    return query;
}

function exportUrl(format: 'csv' | 'xlsx'): string {
    return exportMethod(props.eventSlug, { query: { ...listQuery(), format } })
        .url;
}

const logosUrl = computed(
    () => logos(props.eventSlug, { query: listQuery() }).url,
);

function promoteNext(): void {
    router.post(promote(props.eventSlug).url, {}, options);
}

const canDecide = (registration: Registration) =>
    props.can.review &&
    ['pending', 'invited', 'waitlisted'].includes(registration.status);

const canWithdraw = (registration: Registration) =>
    props.can.edit &&
    ['pending', 'invited', 'approved', 'waitlisted'].includes(
        registration.status,
    );

const statuses = computed(() =>
    view.value === 'archived'
        ? archivedStatuses
        : ['pending', 'invited', 'approved', 'waitlisted'],
);
</script>

<template>
    <div class="grid gap-4">
        <nav class="section-tabs" role="tablist">
            <button
                type="button"
                role="tab"
                class="section-tab"
                :aria-selected="view === 'active'"
                data-test="entries-active"
                @click="switchView('active')"
            >
                {{ $t('Entries') }} ({{ formatNumber(activeCount) }})
            </button>
            <button
                type="button"
                role="tab"
                class="section-tab"
                :aria-selected="view === 'archived'"
                data-test="entries-archived"
                @click="switchView('archived')"
            >
                {{ $t('Archived entries') }} ({{ formatNumber(archivedCount) }})
            </button>
        </nav>

        <div class="flex flex-wrap items-center gap-2">
            <FormSelect v-model="statusFilter" :aria-label="$t('Status')">
                <FormOption value="">
                    {{ $t('All entries') }} ({{
                        formatNumber(
                            view === 'archived' ? archivedCount : activeCount,
                        )
                    }})
                </FormOption>
                <FormOption
                    v-for="status in statuses"
                    :key="status"
                    :value="status"
                >
                    {{ $t(`events.registration_status.${status}`) }}
                    ({{ formatNumber(counts[status] ?? 0) }})
                </FormOption>
            </FormSelect>
            <FormSelect
                v-if="categories.length > 1"
                v-model="categoryFilter"
                :aria-label="$t('Category')"
            >
                <FormOption value="">{{ $t('All categories') }}</FormOption>
                <FormOption
                    v-for="category in categories"
                    :key="category.id"
                    :value="category.id"
                >
                    {{ category.name }}
                </FormOption>
            </FormSelect>

            <div class="ms-auto flex flex-wrap gap-2">
                <Button
                    as="a"
                    :href="exportUrl('csv')"
                    variant="outline"
                    data-test="export-entries-csv"
                >
                    <Download class="size-4" />
                    {{ $t('CSV') }}
                </Button>
                <Button
                    as="a"
                    :href="exportUrl('xlsx')"
                    variant="outline"
                    data-test="export-entries-xlsx"
                >
                    <Download class="size-4" />
                    {{ $t('Excel') }}
                </Button>
                <Button
                    as="a"
                    :href="logosUrl"
                    variant="outline"
                    data-test="download-entry-logos"
                >
                    <Images class="size-4" />
                    {{ $t('Logos') }}
                </Button>
                <Button
                    v-if="view === 'active' && can.review && hasWaitlist"
                    variant="outline"
                    :disabled="processing"
                    data-test="promote-waitlist"
                    @click="promoteNext"
                >
                    <ArrowUp class="size-4" />
                    {{ $t('Promote from waitlist') }}
                </Button>
                <Button
                    v-if="
                        view === 'active' &&
                        can.edit &&
                        acceptsEntries &&
                        categories.length > 0
                    "
                    data-test="add-team"
                    @click="adding = true"
                >
                    <Plus class="size-4" />
                    {{ $t('Add a team') }}
                </Button>
            </div>
        </div>

        <InputError :message="registrationError" />

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="border-b text-start text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-4 py-2 text-start font-medium">
                            {{ $t('Team') }}
                        </th>
                        <th class="px-4 py-2 text-start font-medium">
                            {{ $t('Category') }}
                        </th>
                        <th class="px-4 py-2 text-start font-medium">
                            {{ $t('Status') }}
                        </th>
                        <th class="px-4 py-2 text-start font-medium">
                            {{ $t('Members') }}
                        </th>
                        <th class="px-4 py-2">
                            <span class="sr-only">{{ $t('Actions') }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="visible.length === 0">
                        <td
                            colspan="5"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            {{
                                view === 'archived'
                                    ? $t('No archived entries.')
                                    : $t('No entries yet.')
                            }}
                        </td>
                    </tr>
                    <tr
                        v-for="registration in visible"
                        :key="registration.id"
                        class="border-b align-top last:border-0"
                        :data-test="`registration-${registration.id}`"
                    >
                        <td class="px-4 py-3">
                            <div class="font-medium">
                                {{ registration.team.name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{
                                    registration.source === 'organiser'
                                        ? $t('Added by organisers')
                                        : registration.source === 'public'
                                          ? $t('Registered on the website')
                                          : $t('Applied')
                                }}
                                <template v-if="registration.city">
                                    · {{ registration.city }}</template
                                >
                            </div>
                            <div
                                v-if="registration.contact"
                                class="mt-1 grid text-xs"
                                data-test="registration-contact"
                            >
                                <span>{{ registration.contact.name }}</span>
                                <a
                                    v-if="registration.contact.phone"
                                    :href="`tel:${registration.contact.phone}`"
                                    dir="ltr"
                                    class="text-start hover:underline"
                                    >{{ registration.contact.phone }}</a
                                >
                                <a
                                    v-if="registration.contact.email"
                                    :href="`mailto:${registration.contact.email}`"
                                    dir="ltr"
                                    class="text-start hover:underline"
                                    >{{ registration.contact.email }}</a
                                >
                            </div>
                            <div
                                v-if="registration.robots.length"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ $t('Robot') }}:
                                {{ registration.robots.join(', ') }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            {{ registration.category.name }}
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <EventStatusBadge
                                    :status="registration.status"
                                    kind="registration"
                                />
                                <span
                                    v-if="registration.waitlistPosition"
                                    class="text-xs text-muted-foreground tabular-nums"
                                    >#{{
                                        formatNumber(
                                            registration.waitlistPosition,
                                        )
                                    }}</span
                                >
                            </div>
                            <p
                                v-if="registration.decisionNote"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ registration.decisionNote }}
                            </p>
                            <p
                                v-if="registration.overrideReason"
                                class="mt-1 text-xs text-amber-700 dark:text-amber-400"
                            >
                                {{
                                    $t('Rules overridden: :reason', {
                                        reason: registration.overrideReason,
                                    })
                                }}
                            </p>
                        </td>
                        <td class="px-4 py-3">
                            <ul class="grid gap-0.5">
                                <li
                                    v-for="member in registration.members"
                                    :key="member.user_id"
                                >
                                    {{ member.name }}
                                    <span
                                        v-if="member.age !== null"
                                        class="text-xs text-muted-foreground tabular-nums"
                                        >({{ formatNumber(member.age) }})</span
                                    >
                                </li>
                            </ul>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-1">
                                <Button
                                    v-if="can.edit && registration.edit"
                                    size="sm"
                                    variant="ghost"
                                    :data-test="`edit-${registration.id}`"
                                    @click="editing = registration"
                                >
                                    <Pencil class="size-3.5" />
                                    {{ $t('Edit') }}
                                </Button>
                                <template v-if="canDecide(registration)">
                                    <Button
                                        size="sm"
                                        :disabled="processing"
                                        :data-test="`approve-${registration.id}`"
                                        @click="quickApprove(registration)"
                                    >
                                        {{ $t('Approve') }}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        :disabled="processing"
                                        @click="
                                            openDecision(
                                                registration,
                                                'approve',
                                            )
                                        "
                                    >
                                        {{ $t('Override…') }}
                                    </Button>
                                    <Button
                                        v-if="registration.status === 'pending'"
                                        size="sm"
                                        variant="ghost"
                                        :disabled="processing"
                                        @click="moveToWaitlist(registration)"
                                    >
                                        {{ $t('Waitlist') }}
                                    </Button>
                                    <Button
                                        v-if="registration.status === 'pending'"
                                        size="sm"
                                        variant="ghost"
                                        class="text-destructive"
                                        :disabled="processing"
                                        @click="
                                            openDecision(registration, 'reject')
                                        "
                                    >
                                        {{ $t('Reject') }}
                                    </Button>
                                </template>
                                <Button
                                    v-if="canWithdraw(registration)"
                                    size="sm"
                                    variant="ghost"
                                    :disabled="processing"
                                    @click="withdrawEntry(registration)"
                                >
                                    {{ $t('Withdraw') }}
                                </Button>
                                <Button
                                    v-if="can.review && isArchived(registration)"
                                    size="sm"
                                    variant="outline"
                                    :disabled="processing"
                                    :data-test="`restore-${registration.id}`"
                                    @click="restoreEntry(registration)"
                                >
                                    <ArchiveRestore class="size-3.5" />
                                    {{ $t('Restore') }}
                                </Button>
                                <Button
                                    v-if="
                                        can.deleteEntries &&
                                        isArchived(registration)
                                    "
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    :disabled="processing"
                                    :data-test="`delete-${registration.id}`"
                                    @click="deleteEntry(registration)"
                                >
                                    <Trash2 class="size-3.5" />
                                    {{ $t('Delete') }}
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <EditEntryDialog
            v-if="editing?.edit"
            v-model:open="editOpen"
            :registration-id="editing.id"
            :category-id="editing.category.id"
            :entry="editing.edit"
            :categories="categories"
        />

        <AddTeamDialog
            v-if="can.edit"
            v-model:open="adding"
            :event-slug="eventSlug"
            :categories="categories"
            :teams="teams"
            :team-members="teamMembers"
            :can-override="can.review"
        />

        <Dialog
            :open="deciding !== null"
            @update:open="(open) => !open && (deciding = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            deciding?.action === 'reject'
                                ? $t('Reject :team?', {
                                      team:
                                          deciding?.registration.team.name ??
                                          '',
                                  })
                                : $t('Approve :team despite broken rules?', {
                                      team:
                                          deciding?.registration.team.name ??
                                          '',
                                  })
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            deciding?.action === 'reject'
                                ? $t('The team sees this reason.')
                                : $t(
                                      'The reason and the rules it overrides are recorded.',
                                  )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="decision-text">{{ $t('Reason') }}</Label>
                    <Input
                        id="decision-text"
                        v-model="decisionText"
                        maxlength="1000"
                        required
                    />
                    <InputError
                        :message="
                            (
                                page.props.errors as Record<
                                    string,
                                    string | undefined
                                >
                            ).reason ?? registrationError
                        "
                    />
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="deciding = null">
                        {{ $t('Cancel') }}
                    </Button>
                    <Button
                        :variant="
                            deciding?.action === 'reject'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="processing || decisionText.trim() === ''"
                        data-test="confirm-decision"
                        @click="confirmDecision"
                    >
                        {{
                            deciding?.action === 'reject'
                                ? $t('Reject')
                                : $t('Approve')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
