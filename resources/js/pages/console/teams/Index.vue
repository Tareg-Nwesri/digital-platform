<script setup lang="ts">
import FormOption from '@/components/forms/FormOption.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import ImageUpload from '@/components/forms/ImageUpload.vue';
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { Download, Images, Plus } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { h, ref } from 'vue';
import TeamStatusBadge from '@/components/app/TeamStatusBadge.vue';
import DataTable from '@/components/data-table/DataTable.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatNumber, isolateLtr } from '@/lib/i18n';
import { dashboard } from '@/routes/console';
import {
    exportMethod,
    index,
    logos,
    show,
    store,
} from '@/routes/console/teams';
import type { ListColumn, TableResult } from '@/types/table';

type TeamRow = {
    id: number;
    slug: string;
    name: string;
    logo: string | null;
    status: string;
    tier: string;
    department: string | null;
    members: number;
    membersLimit: number;
    createdAt: string | null;
};

type Option = { id: number; slug: string; name: string };

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Organisation console', href: dashboard() },
            { title: 'Teams', href: index() },
        ],
    },
});

defineProps<{
    teams: TableResult<TeamRow>;
    filters: { statuses: string[]; tiers: Option[]; departments: Option[] };
    editableDepartments: Option[];
    can: { create: boolean; unsupervised: boolean };
}>();

const creating = ref(false);

const page = usePage();

/** The export keeps the list's current search, filters and sort. */
function listParams(): URLSearchParams {
    const params = new URLSearchParams(page.url.split('?')[1] ?? '');
    params.delete('page');
    params.delete('per_page');

    return params;
}

function exportUrl(format: 'csv' | 'xlsx'): string {
    const params = listParams();
    params.set('format', format);

    return `${exportMethod().url}?${params.toString()}`;
}

function logosUrl(): string {
    return `${logos().url}?${listParams().toString()}`;
}

const columns: ListColumn<TeamRow>[] = [
    {
        id: 'name',
        header: () => trans('Name'),
        meta: { sortable: true },
        cell: ({ row }) =>
            h(
                Link,
                {
                    href: show(row.original.slug).url,
                    class: 'flex items-center gap-3 font-medium text-foreground hover:underline',
                },
                () => [
                    h(
                        'span',
                        {
                            class: 'flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted text-xs font-semibold text-muted-foreground',
                            'aria-hidden': 'true',
                            'data-test': 'team-logo',
                        },
                        row.original.logo
                            ? h('img', {
                                  src: row.original.logo,
                                  alt: '',
                                  loading: 'lazy',
                                  decoding: 'async',
                                  class: 'size-full object-contain',
                              })
                            : row.original.name.charAt(0).toUpperCase(),
                    ),
                    h('span', row.original.name),
                ],
            ),
    },
    {
        id: 'status',
        header: () => trans('Status'),
        cell: ({ row }) => h(TeamStatusBadge, { status: row.original.status }),
    },
    {
        id: 'tier',
        header: () => trans('Tier'),
        cell: ({ row }) => row.original.tier,
    },
    {
        id: 'department',
        header: () => trans('Supervised by'),
        cell: ({ row }) =>
            row.original.department ??
            h(
                'span',
                { class: 'text-muted-foreground' },
                trans('No department'),
            ),
    },
    {
        id: 'members_count',
        header: () => trans('Members'),
        meta: { sortable: true, align: 'end' },
        cell: ({ row }) =>
            h(
                'span',
                {
                    class: [
                        'tabular-nums',
                        row.original.members >= row.original.membersLimit &&
                            'font-semibold text-destructive',
                    ],
                },
                isolateLtr(
                    `${formatNumber(row.original.members)} / ${formatNumber(row.original.membersLimit)}`,
                ),
            ),
    },
    {
        id: 'created_at',
        header: () => trans('Created'),
        meta: { sortable: true },
        cell: ({ row }) =>
            h(
                'span',
                { class: 'text-muted-foreground tabular-nums' },
                formatDate(row.original.createdAt),
            ),
    },
];
</script>

<template>
    <Head :title="$t('Teams')" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('Teams')"
            :description="
                $t(
                    'Every team on the platform, its tier and who supervises it.',
                )
            "
        />

        <DataTable
            tour="teams"
            :columns="columns"
            :rows="teams"
            :search-placeholder="$t('Search teams')"
            :empty-text="$t('No teams match.')"
            :only="['teams']"
        >
            <template #filters="{ filter }">
                <FormSelect
                    v-model="filter.status"
                    :aria-label="$t('Status')"
                    data-test="filter-status"
                >
                    <FormOption :value="undefined">{{
                        $t('All statuses')
                    }}</FormOption>
                    <FormOption
                        v-for="status in filters.statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ $t(`team.status.${status}`) }}
                    </FormOption>
                </FormSelect>
                <FormSelect v-model="filter.tier" :aria-label="$t('Tier')">
                    <FormOption :value="undefined">{{
                        $t('All tiers')
                    }}</FormOption>
                    <FormOption
                        v-for="tier in filters.tiers"
                        :key="tier.slug"
                        :value="tier.slug"
                    >
                        {{ tier.name }}
                    </FormOption>
                </FormSelect>
                <FormSelect
                    v-if="filters.departments.length > 1"
                    v-model="filter.department"
                    :aria-label="$t('Supervised by')"
                >
                    <FormOption :value="undefined">
                        {{ $t('All departments') }}
                    </FormOption>
                    <FormOption
                        v-for="department in filters.departments"
                        :key="department.slug"
                        :value="department.slug"
                    >
                        {{ department.name }}
                    </FormOption>
                </FormSelect>
            </template>

            <template #actions>
                <Button
                    as="a"
                    :href="exportUrl('csv')"
                    variant="outline"
                    data-test="export-csv"
                >
                    <Download class="size-4" />
                    {{ $t('CSV') }}
                </Button>
                <Button
                    as="a"
                    :href="exportUrl('xlsx')"
                    variant="outline"
                    data-test="export-xlsx"
                >
                    <Download class="size-4" />
                    {{ $t('Excel') }}
                </Button>
                <Button
                    as="a"
                    :href="logosUrl()"
                    variant="outline"
                    data-test="download-logos"
                >
                    <Images class="size-4" />
                    {{ $t('Logos') }}
                </Button>
                <Dialog v-if="can.create" v-model:open="creating">
                    <DialogTrigger as-child>
                        <Button data-test="new-team">
                            <Plus class="size-4" />
                            {{ $t('New team') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent class="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>{{ $t('New team') }}</DialogTitle>
                            <DialogDescription>
                                {{
                                    $t(
                                        'Optionally invite the captain now; they will set up the rest of the team.',
                                    )
                                }}
                            </DialogDescription>
                        </DialogHeader>

                        <Form
                            v-bind="store.form()"
                            v-slot="{ errors, processing }"
                            class="grid gap-4"
                            @success="creating = false"
                        >
                            <div class="grid gap-2">
                                <Label for="team-name">{{
                                    $t('Team name')
                                }}</Label>
                                <Input
                                    id="team-name"
                                    name="name"
                                    required
                                    maxlength="120"
                                />
                                <InputError :message="errors.name" />
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="team-tier">{{
                                        $t('Tier')
                                    }}</Label>
                                    <FormSelect id="team-tier" name="tier_id">
                                        <FormOption
                                            v-for="tier in filters.tiers"
                                            :key="tier.id"
                                            :value="tier.id"
                                        >
                                            {{ tier.name }}
                                        </FormOption>
                                    </FormSelect>
                                    <InputError :message="errors.tier_id" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="team-department">{{
                                        $t('Supervised by')
                                    }}</Label>
                                    <FormSelect
                                        id="team-department"
                                        name="department_id"
                                    >
                                        <FormOption
                                            v-if="can.unsupervised"
                                            value=""
                                        >
                                            {{ $t('No department') }}
                                        </FormOption>
                                        <FormOption
                                            v-for="department in editableDepartments"
                                            :key="department.id"
                                            :value="department.id"
                                        >
                                            {{ department.name }}
                                        </FormOption>
                                    </FormSelect>
                                    <InputError
                                        :message="errors.department_id"
                                    />
                                </div>
                            </div>
                            <div class="grid gap-2">
                                <Label for="team-location">{{
                                    $t('Location')
                                }}</Label>
                                <Input
                                    id="team-location"
                                    name="location"
                                    maxlength="120"
                                />
                                <InputError :message="errors.location" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="team-logo">{{
                                    $t('Logo (optional)')
                                }}</Label>
                                <ImageUpload
                                    id="team-logo"
                                    name="logo"
                                    :error="errors.logo"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="team-captain">{{
                                    $t('Captain’s email (optional)')
                                }}</Label>
                                <Input
                                    id="team-captain"
                                    name="captain_email"
                                    type="email"
                                    dir="ltr"
                                />
                                <InputError :message="errors.captain_email" />
                            </div>

                            <DialogFooter>
                                <Button type="submit" :disabled="processing">
                                    {{ $t('Create team') }}
                                </Button>
                            </DialogFooter>
                        </Form>
                    </DialogContent>
                </Dialog>
            </template>
        </DataTable>
    </div>
</template>
