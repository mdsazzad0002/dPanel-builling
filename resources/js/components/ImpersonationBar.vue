<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { back } from '@/routes/login';

const page = usePage();
</script>

<template>
    <div
        v-if="page.props.auth.is_impersonated"
        role="status"
        class="flex flex-wrap items-center justify-between gap-3 bg-amber-500/15 px-4 py-2 text-sm md:rounded-t-xl"
    >
        <p>
            You are in the account of
            <strong>{{ page.props.auth.user.name }}</strong>. What you do here
            is done for them, and is written down.
        </p>
        <Form v-bind="back.form()" v-slot="{ processing }"
            ><Button
                type="submit"
                size="sm"
                variant="outline"
                :disabled="processing"
                >Back to the admin area</Button
            ></Form
        >
    </div>
</template>
