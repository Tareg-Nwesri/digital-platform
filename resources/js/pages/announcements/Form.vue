<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormOption from '@/components/forms/FormOption.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import SearchSelect from '@/components/forms/SearchSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store, update } from '@/routes/announcements';

/**
 * Post or edit an announcement (LLD 12 §4). The audience list holds only
 * what the author may post to; the server checks it again.
 */
type Option = { id: number; name: string };

const props = defineProps<{
    announcement: {
        id: number;
        audience: 'everyone' | 'department' | 'team';
        department_id: number | null;
        team_id: number | null;
        title_en: string;
        title_ar: string | null;
        body_en: string;
        body_ar: string | null;
        is_pinned: boolean;
    } | null;
    audiences: { everyone: boolean; departments: Option[]; teams: Option[] };
}>();

const audienceChoices = computed(() =>
    (
        [
            ['everyone', 'Everyone', props.audiences.everyone],
            [
                'department',
                'A department',
                props.audiences.departments.length > 0,
            ],
            ['team', 'A team', props.audiences.teams.length > 0],
        ] as const
    ).filter(([, , allowed]) => allowed),
);

const form = useForm({
    audience:
        props.announcement?.audience ?? audienceChoices.value[0]?.[0] ?? 'team',
    department_id:
        props.announcement?.department_id ??
        props.audiences.departments[0]?.id ??
        null,
    team_id: props.announcement?.team_id ?? null,
    title_en: props.announcement?.title_en ?? '',
    title_ar: props.announcement?.title_ar ?? '',
    body_en: props.announcement?.body_en ?? '',
    body_ar: props.announcement?.body_ar ?? '',
    is_pinned: props.announcement?.is_pinned ?? false,
    send_email: false,
});

const teamOptions = computed(() =>
    props.audiences.teams.map((team) => ({ value: team.id, label: team.name })),
);

function submit(): void {
    form.transform((data) => ({
        ...data,
        department_id:
            data.audience === 'department' ? data.department_id : null,
        team_id: data.audience === 'team' ? data.team_id : null,
        title_ar: data.title_ar || null,
        body_ar: data.body_ar || null,
    }));

    if (props.announcement) {
        form.put(update(props.announcement.id).url);
    } else {
        form.post(store().url);
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Head
            :title="
                announcement ? $t('Edit announcement') : $t('New announcement')
            "
        />

        <Heading
            :title="
                announcement ? $t('Edit announcement') : $t('New announcement')
            "
            :description="
                $t(
                    'Write it in English; Arabic is optional and shown to Arabic readers.',
                )
            "
        />

        <form
            class="grid gap-5 rounded-xl border bg-card p-5"
            @submit.prevent="submit"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="announcement-audience">{{
                        $t('Audience')
                    }}</Label>
                    <FormSelect
                        id="announcement-audience"
                        v-model="form.audience"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                    >
                        <FormOption
                            v-for="[value, label] in audienceChoices"
                            :key="value"
                            :value="value"
                        >
                            {{ $t(label) }}
                        </FormOption>
                    </FormSelect>
                    <InputError :message="form.errors.audience" />
                </div>

                <div v-if="form.audience === 'department'" class="grid gap-2">
                    <Label for="announcement-department">{{
                        $t('Department')
                    }}</Label>
                    <FormSelect
                        id="announcement-department"
                        v-model="form.department_id"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                    >
                        <FormOption
                            v-for="department in audiences.departments"
                            :key="department.id"
                            :value="department.id"
                        >
                            {{ department.name }}
                        </FormOption>
                    </FormSelect>
                    <InputError :message="form.errors.department_id" />
                </div>

                <div v-if="form.audience === 'team'" class="grid gap-2">
                    <Label for="announcement-team">{{ $t('Team') }}</Label>
                    <SearchSelect
                        id="announcement-team"
                        v-model="form.team_id"
                        :options="teamOptions"
                        :placeholder="$t('Choose a team')"
                        :invalid="Boolean(form.errors.team_id)"
                    />
                    <InputError :message="form.errors.team_id" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="announcement-title-en">{{
                        $t('Title (English)')
                    }}</Label>
                    <Input
                        id="announcement-title-en"
                        v-model="form.title_en"
                        dir="ltr"
                        maxlength="160"
                        required
                    />
                    <InputError :message="form.errors.title_en" />
                </div>
                <div class="grid gap-2">
                    <Label for="announcement-title-ar">{{
                        $t('Title (Arabic)')
                    }}</Label>
                    <Input
                        id="announcement-title-ar"
                        v-model="form.title_ar"
                        dir="rtl"
                        maxlength="160"
                    />
                    <InputError :message="form.errors.title_ar" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="announcement-body-en">{{
                        $t('Text (English)')
                    }}</Label>
                    <textarea
                        id="announcement-body-en"
                        v-model="form.body_en"
                        rows="6"
                        maxlength="5000"
                        dir="ltr"
                        required
                        class="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                    />
                    <InputError :message="form.errors.body_en" />
                </div>
                <div class="grid gap-2">
                    <Label for="announcement-body-ar">{{
                        $t('Text (Arabic)')
                    }}</Label>
                    <textarea
                        id="announcement-body-ar"
                        v-model="form.body_ar"
                        rows="6"
                        maxlength="5000"
                        dir="rtl"
                        class="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                    />
                    <InputError :message="form.errors.body_ar" />
                </div>
            </div>

            <div class="grid gap-3">
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox
                        :model-value="form.is_pinned"
                        @update:model-value="
                            (value) => (form.is_pinned = value === true)
                        "
                    />
                    {{
                        $t(
                            'Pin it: show it as a banner until each person dismisses it',
                        )
                    }}
                </Label>
                <Label
                    v-if="!announcement"
                    class="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        :model-value="form.send_email"
                        data-test="send-email"
                        @update:model-value="
                            (value) => (form.send_email = value === true)
                        "
                    />
                    {{
                        $t('Also send it by e-mail to everyone in the audience')
                    }}
                </Label>
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    {{ announcement ? $t('Save') : $t('Publish') }}
                </Button>
                <Button variant="ghost" as-child>
                    <Link :href="index()">{{ $t('Cancel') }}</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
