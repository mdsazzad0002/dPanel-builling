<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import FormSection from '@/components/admin/FormSection.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store, update } from '@/routes/admin/coupons';

const props = defineProps<{
    coupon: {
        id: number;
        code: string;
        type: string;
        value: string;
        expires_on: string | null;
        max_uses: number | null;
        once_per_client: boolean;
        is_active: boolean;
    } | null;
    currencies: string[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Coupons', href: index() }] },
});

const title = props.coupon ? `Edit ${props.coupon.code}` : 'Add coupon';
const action = props.coupon ? update.form(props.coupon.id) : store.form();
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            :title="title"
            description="A discount on the first invoice of an order"
        />
        <div class="space-y-6">
            <Form
                v-bind="action"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <FormSection
                    title="Discount"
                    description="Customers enter the code when they order."
                >
                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid content-start gap-2">
                            <Label for="code">Code</Label>
                            <Input
                                id="code"
                                name="code"
                                class="uppercase"
                                :default-value="coupon?.code"
                                required
                                maxlength="40"
                            />
                            <InputError :message="errors.code" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="value">Discount</Label>
                            <Input
                                id="value"
                                name="value"
                                inputmode="decimal"
                                :default-value="coupon?.value"
                                required
                            />
                            <InputError :message="errors.value" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="type">Kind</Label>
                            <select
                                id="type"
                                name="type"
                                class="h-9 rounded-2xl border border-input bg-card px-3 text-sm shadow-sm dark:bg-input/30"
                            >
                                <option
                                    value="percent"
                                    :selected="
                                        (coupon?.type ?? 'percent') ===
                                        'percent'
                                    "
                                >
                                    Percent
                                </option>
                                <option
                                    v-for="currency in currencies"
                                    :key="currency"
                                    :value="currency"
                                    :selected="coupon?.type === currency"
                                >
                                    {{ currency }}, fixed amount
                                </option>
                            </select>
                            <InputError :message="errors.type" />
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            class="size-4 accent-primary"
                            :checked="coupon?.is_active ?? true"
                        />
                        Active
                    </label>
                </FormSection>
                <FormSection
                    title="Limits"
                    description="Leave empty for no limit."
                >
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="expires_on">Last day (optional)</Label>
                            <Input
                                id="expires_on"
                                name="expires_on"
                                type="date"
                                :default-value="coupon?.expires_on ?? undefined"
                            />
                            <InputError :message="errors.expires_on" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="max_uses">Total uses (optional)</Label>
                            <Input
                                id="max_uses"
                                name="max_uses"
                                type="number"
                                min="1"
                                :default-value="coupon?.max_uses ?? undefined"
                            />
                            <InputError :message="errors.max_uses" />
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="once_per_client"
                            value="1"
                            class="size-4 accent-primary"
                            :checked="coupon?.once_per_client ?? true"
                        />
                        Each customer can use it once
                    </label>
                </FormSection>
                <div class="flex justify-end gap-2">
                    <Button variant="outline" as-child
                        ><Link :href="index()">Cancel</Link></Button
                    >
                    <Button type="submit" :disabled="processing">Save</Button>
                </div>
            </Form>
            <FormSection
                v-if="coupon"
                title="Delete"
                description="Orders that used it keep their discount."
            >
                <Form v-bind="destroy.form(coupon.id)" v-slot="{ processing }"
                    ><Button
                        type="submit"
                        variant="outline"
                        class="text-destructive hover:text-destructive dark:text-red-400"
                        :disabled="processing"
                        >Delete coupon</Button
                    ></Form
                >
            </FormSection>
        </div>
    </div>
</template>
