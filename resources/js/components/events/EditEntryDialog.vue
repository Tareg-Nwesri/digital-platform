<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Lock, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DatePicker from '@/components/forms/DatePicker.vue';
import FormOption from '@/components/forms/FormOption.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import ImageUpload from '@/components/forms/ImageUpload.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/console/registrations';

export type EntryEdit = {
    teamName: string;
    city: string | null;
    logo: string | null;
    robotName: string | null;
    categoryLocked: boolean;
    contact: {
        name: string | null;
        email: string | null;
        phone: string | null;
        editable: boolean;
    };
    members: {
        id: number;
        name: string;
        birthdate: string | null;
        editable: boolean;
    }[];
};

type Category = {
    id: number;
    name: string;
    membersMin?: number;
    membersMax?: number;
};

/**
 * Organisers correct a team's entry from the public registration form:
 * team, category, contact person, robot and members.
 */
const props = defineProps<{
    registrationId: number;
    categoryId: number;
    entry: EntryEdit;
    categories: Category[];
}>();

const open = defineModel<boolean>('open', { required: true });

type Row = {
    key: number;
    id: number | null;
    name: string;
    birthdate: string;
    editable: boolean;
};

let nextKey = 0;
const rows = ref<Row[]>([]);
const categoryId = ref(props.categoryId);

function reset(): void {
    categoryId.value = props.categoryId;
    rows.value = props.entry.members.map((member) => ({
        key: nextKey++,
        id: member.id,
        name: member.name,
        birthdate: member.birthdate ?? '',
        editable: member.editable,
    }));
}

watch(open, (isOpen) => isOpen && reset(), { immediate: true });

const category = computed(
    () => props.categories.find((item) => item.id === categoryId.value) ?? null,
);
const minMembers = computed(() => category.value?.membersMin ?? 1);
const maxMembers = computed(() => category.value?.membersMax ?? 10);

function addMember(): void {
    if (rows.value.length < maxMembers.value) {
        rows.value.push({
            key: nextKey++,
            id: null,
            name: '',
            birthdate: '',
            editable: true,
        });
    }
}

function removeMember(key: number): void {
    if (rows.value.length > minMembers.value) {
        rows.value = rows.value.filter((row) => row.key !== key);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>{{
                    $t('Edit :team', { team: entry.teamName })
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        $t(
                            'Correct the details the team sent with the registration form.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>

            <Form
                :action="update(registrationId).url"
                method="post"
                v-slot="{ errors, processing }"
                class="grid gap-6"
                :options="{ preserveScroll: true }"
                data-test="edit-entry-form"
                @success="open = false"
            >
                <section class="grid gap-4">
                    <h3 class="text-sm font-semibold">{{ $t('Team') }}</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="edit-team-name">{{
                                $t('Team name')
                            }}</Label>
                            <Input
                                id="edit-team-name"
                                name="team_name"
                                :default-value="entry.teamName"
                                maxlength="120"
                                required
                            />
                            <InputError :message="errors.team_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-city">{{ $t('City') }}</Label>
                            <Input
                                id="edit-city"
                                name="city"
                                :default-value="entry.city ?? ''"
                                maxlength="120"
                                required
                            />
                            <InputError :message="errors.city" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="edit-category">{{
                                $t('Category')
                            }}</Label>
                            <FormSelect
                                id="edit-category"
                                v-model="categoryId"
                                :name="
                                    entry.categoryLocked
                                        ? undefined
                                        : 'category_id'
                                "
                                :disabled="entry.categoryLocked"
                            >
                                <FormOption
                                    v-for="option in categories"
                                    :key="option.id"
                                    :value="option.id"
                                >
                                    {{ option.name }}
                                </FormOption>
                            </FormSelect>
                            <input
                                v-if="entry.categoryLocked"
                                type="hidden"
                                name="category_id"
                                :value="categoryId"
                            />
                            <p
                                v-if="entry.categoryLocked"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    $t(
                                        'The category is fixed once the entry is approved.',
                                    )
                                }}
                            </p>
                            <InputError :message="errors.category_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-robot"
                                >{{ $t('Robot name') }}
                                <span class="text-muted-foreground">{{
                                    $t('(optional)')
                                }}</span></Label
                            >
                            <Input
                                id="edit-robot"
                                name="robot_name"
                                :default-value="entry.robotName ?? ''"
                                maxlength="120"
                            />
                            <InputError :message="errors.robot_name" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="edit-logo">{{ $t('Team logo') }}</Label>
                        <ImageUpload
                            id="edit-logo"
                            name="logo"
                            remove-name="remove_logo"
                            :current="entry.logo"
                            :error="errors.logo"
                        />
                    </div>
                </section>

                <section class="grid gap-4 border-t pt-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-semibold">
                            {{ $t('Coach or contact person') }}
                        </h3>
                        <span
                            v-if="!entry.contact.editable"
                            class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                        >
                            <Lock class="size-3" />
                            {{ $t('Has their own account') }}
                        </span>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="edit-contact-name">{{
                                $t('Full name')
                            }}</Label>
                            <Input
                                id="edit-contact-name"
                                name="contact_name"
                                :default-value="entry.contact.name ?? ''"
                                :readonly="!entry.contact.editable"
                                maxlength="120"
                                required
                            />
                            <InputError :message="errors.contact_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-contact-phone">{{
                                $t('Phone')
                            }}</Label>
                            <Input
                                id="edit-contact-phone"
                                name="contact_phone"
                                type="tel"
                                dir="ltr"
                                :default-value="entry.contact.phone ?? ''"
                                :readonly="!entry.contact.editable"
                                maxlength="32"
                                required
                            />
                            <InputError :message="errors.contact_phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-contact-email">{{
                                $t('Email address')
                            }}</Label>
                            <Input
                                id="edit-contact-email"
                                name="contact_email"
                                type="email"
                                dir="ltr"
                                :default-value="entry.contact.email ?? ''"
                                :readonly="!entry.contact.editable"
                                maxlength="190"
                                required
                            />
                            <InputError :message="errors.contact_email" />
                        </div>
                    </div>
                </section>

                <section class="grid gap-3 border-t pt-5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3 class="text-sm font-semibold">
                            {{ $t('Team members') }}
                        </h3>
                        <span class="text-xs text-muted-foreground">{{
                            $t(':min–:max members per team', {
                                min: String(minMembers),
                                max: String(maxMembers),
                            })
                        }}</span>
                    </div>
                    <InputError :message="errors.members" />

                    <fieldset
                        v-for="(row, index) in rows"
                        :key="row.key"
                        class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_12rem_auto] sm:items-end"
                        :data-test="`edit-member-${index}`"
                    >
                        <legend class="sr-only">
                            {{
                                $t('Member :number', {
                                    number: String(index + 1),
                                })
                            }}
                        </legend>
                        <input
                            v-if="row.id !== null"
                            type="hidden"
                            :name="`members[${index}][id]`"
                            :value="row.id"
                        />
                        <div class="grid gap-2">
                            <Label :for="`edit-member-${row.key}-name`">{{
                                $t('Member :number', {
                                    number: String(index + 1),
                                })
                            }}</Label>
                            <Input
                                :id="`edit-member-${row.key}-name`"
                                v-model="row.name"
                                :name="`members[${index}][name]`"
                                :readonly="!row.editable"
                                maxlength="120"
                                required
                                :placeholder="$t('Full name')"
                            />
                            <InputError
                                :message="errors[`members.${index}.name`]"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="`edit-member-${row.key}-birthdate`">{{
                                $t('Birthdate')
                            }}</Label>
                            <DatePicker
                                :id="`edit-member-${row.key}-birthdate`"
                                v-model="row.birthdate"
                                :name="`members[${index}][birthdate]`"
                                :disabled="!row.editable"
                                :required="row.editable"
                                no-future
                            />
                            <InputError
                                :message="errors[`members.${index}.birthdate`]"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="text-muted-foreground hover:text-destructive"
                            :disabled="rows.length <= minMembers"
                            :aria-label="$t('Remove member')"
                            @click="removeMember(row.key)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </fieldset>

                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="rows.length >= maxMembers"
                            @click="addMember"
                        >
                            <Plus class="size-4" />
                            {{ $t('Add member') }}
                        </Button>
                    </div>
                </section>

                <InputError :message="errors.registration" />

                <DialogFooter class="border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        {{ $t('Cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="save-entry"
                    >
                        <Spinner v-if="processing" />
                        {{ $t('Save changes') }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
