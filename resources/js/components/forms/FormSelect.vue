<script setup lang="ts">
import type { AcceptableValue } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { computed, ref, watch } from 'vue';
import {
    Select,
    SelectContent,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { FormSelectValue } from './formSelectValue';
import { toInner, toOuter } from './formSelectValue';

/**
 * The app's select box: the UI kit's Select with the API of a native
 * <select> (v-model, id, name, required, disabled) and <FormOption>
 * children. Unlike the kit's Select it accepts undefined, null and '' as
 * values, so "All", "None" and "No project" options work.
 *
 * It sizes to its content in rows (filters) and stretches in form grids.
 * Without v-model it keeps its own value (starting from `default-value`),
 * for native forms that read it through `name`. The named field always
 * carries the real value: '' for null, undefined and ''.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    modelValue?: FormSelectValue;
    defaultValue?: FormSelectValue;
    id?: string;
    name?: string;
    required?: boolean;
    disabled?: boolean;
    placeholder?: string;
    dir?: 'ltr' | 'rtl';
    class?: HTMLAttributes['class'];
}>();

const emit = defineEmits<{
    'update:modelValue': [value: FormSelectValue];
    change: [value: FormSelectValue];
}>();

const current = ref<FormSelectValue>(
    props.modelValue !== undefined ? props.modelValue : props.defaultValue,
);

watch(
    () => props.modelValue,
    (value) => (current.value = value),
);

const submitted = computed(() =>
    current.value === undefined || current.value === null
        ? ''
        : String(current.value),
);

function update(value: AcceptableValue): void {
    const outer = toOuter(value);
    current.value = outer;
    emit('update:modelValue', outer);
    emit('change', outer);
}
</script>

<template>
    <Select
        :model-value="toInner(current)"
        :required="required"
        :disabled="disabled"
        :dir="dir"
        @update:model-value="update"
    >
        <SelectTrigger
            :id="id"
            v-bind="$attrs"
            :class="cn('h-9 w-auto min-w-36 bg-transparent', props.class)"
        >
            <SelectValue :placeholder="placeholder" />
        </SelectTrigger>
        <SelectContent>
            <slot />
        </SelectContent>
    </Select>
    <input
        v-if="name"
        type="hidden"
        :name="name"
        :value="submitted"
        :disabled="disabled"
    />
</template>
