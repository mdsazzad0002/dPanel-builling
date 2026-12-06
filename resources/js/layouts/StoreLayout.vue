<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';
import { search } from '@/routes/domains';

const page = usePage();
const year = new Date().getFullYear();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <header
            class="sticky top-0 z-30 border-b bg-background/75 backdrop-blur-xl supports-[backdrop-filter]:bg-background/60"
        >
            <div
                class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 px-4 sm:px-6"
            >
                <Link
                    :href="home()"
                    class="flex min-w-0 items-center rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <AppLogo />
                </Link>
                <!-- On a phone the search box of the home page does this. -->
                <nav
                    v-if="page.props.sells_domains"
                    class="mr-auto hidden items-center gap-1 sm:ml-4 sm:flex"
                    aria-label="Store"
                >
                    <Button variant="ghost" as-child>
                        <Link :href="home()">Hosting</Link>
                    </Button>
                    <Button variant="ghost" as-child>
                        <Link :href="search()">Domains</Link>
                    </Button>
                </nav>
                <nav
                    class="flex shrink-0 items-center gap-1 sm:gap-2"
                    aria-label="Account"
                >
                    <ThemeToggle />
                    <Button v-if="page.props.auth.user" as-child>
                        <Link :href="dashboard()">Dashboard</Link>
                    </Button>
                    <template v-else>
                        <Button variant="ghost" as-child>
                            <Link :href="login()">Log in</Link>
                        </Button>
                        <Button as-child>
                            <Link :href="register()">Sign up</Link>
                        </Button>
                    </template>
                </nav>
            </div>
        </header>

        <!-- The pages set their own width: the hero goes from edge to edge. -->
        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t bg-muted/30">
            <div
                class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-center sm:justify-between sm:px-6"
            >
                <div class="space-y-3">
                    <Link :href="home()" class="flex items-center">
                        <AppLogo />
                    </Link>
                    <p
                        v-if="page.props.tagline"
                        class="max-w-sm text-sm text-muted-foreground"
                    >
                        {{ page.props.tagline }}
                    </p>
                </div>
                <nav
                    class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-muted-foreground"
                    aria-label="Footer"
                >
                    <Link :href="home()" class="hover:text-foreground"
                        >Hosting</Link
                    >
                    <Link
                        v-if="page.props.sells_domains"
                        :href="search()"
                        class="hover:text-foreground"
                        >Domains</Link
                    >
                    <Link
                        :href="page.props.auth.user ? dashboard() : login()"
                        class="hover:text-foreground"
                        >{{
                            page.props.auth.user ? 'Dashboard' : 'Log in'
                        }}</Link
                    >
                </nav>
            </div>
            <p
                class="mx-auto w-full max-w-6xl border-t px-4 py-6 text-xs text-muted-foreground sm:px-6"
            >
                © {{ year }} {{ page.props.name }}. All rights reserved.
            </p>
        </footer>
    </div>
</template>
