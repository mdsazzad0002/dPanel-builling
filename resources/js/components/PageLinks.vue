<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types/billing';

defineProps<{ page: Paginated<unknown> }>();
</script>

<template>
    <nav
        v-if="page.last_page > 1"
        class="mt-4 flex items-center justify-between text-sm"
        aria-label="Pages"
    >
        <Button v-if="page.prev_page_url" variant="outline" size="sm" as-child>
            <Link :href="page.prev_page_url">Previous</Link>
        </Button>
        <span v-else></span>
        <span>Page {{ page.current_page }} of {{ page.last_page }}</span>
        <Button v-if="page.next_page_url" variant="outline" size="sm" as-child>
            <Link :href="page.next_page_url">Next</Link>
        </Button>
        <span v-else></span>
    </nav>
</template>
