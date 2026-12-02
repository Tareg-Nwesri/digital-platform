<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FormOption from '@/components/forms/FormOption.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import SearchSelect from '@/components/forms/SearchSelect.vue';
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
import { store } from '@/routes/console/departments/members';

/**
 * "Add participant" (LLD 02 §6a): pick someone who already has an account,
 * or enter a new person's name and e-mail. A new person gets an account
 * and an e-mail to choose their password.
 */
const props = defineProps<{
    departmentSlug: string;
    roles: string[];
    candidates?: { id: number; name: string; email: string | null }[];
}>();

const open = defineModel<boolean>('open', { required: true });
const mode = ref<'existing' | 'new'>('existing');

const form = useForm<{
    user_id: number | null;
    name_en: string;
    name_ar: string;
    email: string;
    role: string;
}>({
    user_id: null,
    name_en: '',
    name_ar: '',
    email: '',
    role: props.roles[0] ?? 'department-member',
});

/** "Already in the department" comes back under the "user" key. */
const userError = computed(
    () => (form.errors as Record<string, string | undefined>).user,
);

const options = computed(() =>
    (props.candidates ?? []).map((candidate) => ({
        value: candidate.id,
        label: candidate.name,
        hint: candidate.email,
    })),
);

watch(open, (isOpen) => {
    if (isOpen && props.candidates === undefined) {
        router.reload({ only: ['candidates'] });
    }

    if (!isOpen) {
        mode.value = 'existing';
        form.reset();
        form.clearErrors();
    }
});

function submit(): void {
    form.transform((data) =>
        mode.value === 'existing'
            ? { user_id: data.user_id, role: data.role }
            : {
                  name_en: data.name_en,
                  name_ar: data.name_ar || null,
                  email: data.email,
                  role: data.role,
              },
    ).post(store(props.departmentSlug).url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ $t('Add participant') }}</DialogTitle>
                <DialogDescription>
                    {{
                        $t(
                            'Add someone who already has an account, or create an account for a new person.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>

            <form class="grid gap-4" @submit.prevent="submit">
                <nav class="section-tabs" role="tablist">
                    <button
                        type="button"
                        role="tab"
                        class="section-tab"
                        :aria-selected="mode === 'existing'"
                        data-test="participant-existing"
                        @click="mode = 'existing'"
                    >
                        {{ $t('Existing account') }}
                    </button>
                    <button
                        type="button"
                        role="tab"
                        class="section-tab"
                        :aria-selected="mode === 'new'"
                        data-test="participant-new"
                        @click="mode = 'new'"
                    >
                        {{ $t('New person') }}
                    </button>
                </nav>

                <div v-if="mode === 'existing'" class="grid gap-2">
                    <Label for="participant-user">{{ $t('Person') }}</Label>
                    <SearchSelect
                        id="participant-user"
                        v-model="form.user_id"
                        :options="options"
                        :placeholder="
                            candidates === undefined
                                ? $t('Loading…')
                                : $t('Search by name or e-mail')
                        "
                        :disabled="candidates === undefined"
                        :invalid="Boolean(form.errors.user_id || userError)"
                    />
                    <InputError :message="form.errors.user_id ?? userError" />
                </div>

                <template v-else>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="participant-name-en">{{
                                $t('Name (English)')
                            }}</Label>
                            <Input
                                id="participant-name-en"
                                v-model="form.name_en"
                                dir="ltr"
                                maxlength="120"
                                required
                            />
                            <InputError :message="form.errors.name_en" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="participant-name-ar">{{
                                $t('Name (Arabic)')
                            }}</Label>
                            <Input
                                id="participant-name-ar"
                                v-model="form.name_ar"
                                dir="rtl"
                                maxlength="120"
                            />
                            <InputError :message="form.errors.name_ar" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="participant-email">{{ $t('Email') }}</Label>
                        <Input
                            id="participant-email"
                            v-model="form.email"
                            type="email"
                            dir="ltr"
                            maxlength="190"
                            required
                        />
                        <p class="text-xs text-muted-foreground">
                            {{
                                $t(
                                    'If this e-mail already has an account, that account is added. Otherwise one is created and they get an e-mail to choose a password.',
                                )
                            }}
                        </p>
                        <InputError :message="form.errors.email ?? userError" />
                    </div>
                </template>

                <div class="grid gap-2">
                    <Label for="participant-role">{{ $t('Role') }}</Label>
                    <FormSelect
                        id="participant-role"
                        v-model="form.role"
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                    >
                        <FormOption
                            v-for="role in roles"
                            :key="role"
                            :value="role"
                        >
                            {{ $t(`role.${role}`) }}
                        </FormOption>
                    </FormSelect>
                    <InputError :message="form.errors.role" />
                </div>

                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            (mode === 'existing' && form.user_id === null)
                        "
                        data-test="participant-submit"
                    >
                        {{ $t('Add to department') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
