<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useListQuery';
import { formatDate, formatMoney } from '@/lib/format';
import { create, edit, index } from '@/routes/admin/coupons';

defineProps<{
    coupons: {
        id: number;
        code: string;
        percent: number | null;
        amount: number | null;
        currency: string | null;
        max_uses: number | null;
        uses_count: number;
        is_active: boolean;
        is_expired: boolean;
        expires_at: string | null;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Coupons', href: index() }] },
});
</script>

<template>
    <Head title="Coupons" />

    <div class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Coupons"
                description="Discounts on the first invoice of an order"
            />
            <Button as-child>
                <Link :href="create()"><Plus /> Add coupon</Link>
            </Button>
        </div>

        <p
            v-if="!coupons.length"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No coupons yet.
        </p>
        <div
            v-else
            class="overflow-x-auto rounded-2xl border bg-card shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead class="border-b bg-muted/30 text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">Code</th>
                        <th class="p-3 font-medium">Discount</th>
                        <th class="p-3 font-medium">Used</th>
                        <th class="p-3 font-medium">Last day</th>
                        <th class="p-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="coupon in coupons"
                        :key="coupon.id"
                        class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                        @click="openRow($event, edit.url(coupon.id))"
                    >
                        <td class="p-3">
                            <Link
                                :href="edit(coupon.id)"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ coupon.code }}</Link
                            >
                        </td>
                        <td class="p-3">
                            {{
                                coupon.percent !== null
                                    ? `${coupon.percent}%`
                                    : formatMoney(
                                          coupon.amount ?? 0,
                                          coupon.currency ?? 'USD',
                                      )
                            }}
                        </td>
                        <td class="p-3">
                            {{ coupon.uses_count
                            }}<template v-if="coupon.max_uses">
                                of {{ coupon.max_uses }}</template
                            >
                        </td>
                        <td class="p-3">{{ formatDate(coupon.expires_at) }}</td>
                        <td class="p-3">
                            <Badge v-if="!coupon.is_active" variant="outline"
                                >Off</Badge
                            >
                            <Badge
                                v-else-if="coupon.is_expired"
                                variant="outline"
                                >Expired</Badge
                            >
                            <Badge v-else>Active</Badge>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
