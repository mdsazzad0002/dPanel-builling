<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { use } from '@/routes/login/link';

defineOptions({
    layout: {
        title: 'Log in',
        description: 'Press the button to go to your account',
    },
});

defineProps<{ token: string }>();
</script>

<template>
    <Head title="Log in" />

    <Form v-bind="use.form(token)" v-slot="{ processing }">
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Log in
        </Button>
    </Form>
</template>
