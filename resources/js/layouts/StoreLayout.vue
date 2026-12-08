<script setup lang="ts">
import ImpersonationBar from '@/components/ImpersonationBar.vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ChevronRight,
    Globe,
    Mail,
    Menu,
    Phone,
    Search,
    Tags,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import {
    NavigationMenu,
    NavigationMenuContent,
    NavigationMenuItem,
    NavigationMenuLink,
    NavigationMenuList,
    NavigationMenuTrigger,
} from '@/components/ui/navigation-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { categoryIcons, categoryUrl } from '@/lib/categories';
import { dashboard, home, login, register } from '@/routes';
import { search } from '@/routes/domains';

const page = usePage();
const year = new Date().getFullYear();

const categories = computed(() => page.props.store_categories ?? []);
const sellsDomains = computed(() => Boolean(page.props.sells_domains));
const support = computed(() => page.props.support);
const hasSupport = computed(
    () => Boolean(support.value?.email) || Boolean(support.value?.phone),
);
const plansUrl = `${home.url()}#plans`;

const domainLinks = [
    {
        title: 'Register a domain',
        description: 'Find a free name and make it yours.',
        href: search.url(),
        icon: Search,
    },
    {
        title: 'Domain prices',
        description: 'Every ending we sell, with its yearly price.',
        href: search.url(),
        icon: Tags,
    },
];
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <ImpersonationBar />
        <!-- Contact strip: only when the company filled it in. -->
        <div
            v-if="hasSupport"
            class="hidden border-b bg-muted/40 text-xs text-muted-foreground sm:block"
        >
            <div
                class="mx-auto flex h-9 w-full max-w-6xl items-center gap-5 px-4 sm:px-6"
            >
                <a
                    v-if="support.phone"
                    :href="`tel:${support.phone.replace(/[^0-9+]/g, '')}`"
                    class="flex items-center gap-1.5 hover:text-foreground"
                >
                    <Phone class="size-3.5" aria-hidden="true" />
                    {{ support.phone }}
                </a>
                <a
                    v-if="support.email"
                    :href="`mailto:${support.email}`"
                    class="flex items-center gap-1.5 hover:text-foreground"
                >
                    <Mail class="size-3.5" aria-hidden="true" />
                    {{ support.email }}
                </a>
                <Link
                    :href="page.props.auth.user ? dashboard() : login()"
                    class="ml-auto hover:text-foreground"
                    >Client area</Link
                >
            </div>
        </div>

        <header
            class="sticky top-0 z-30 border-b bg-background/75 backdrop-blur-xl supports-[backdrop-filter]:bg-background/60"
        >
            <div
                class="mx-auto flex h-16 w-full max-w-6xl items-center gap-3 px-4 sm:px-6"
            >
                <Link
                    :href="home()"
                    class="flex min-w-0 items-center rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <AppLogo />
                </Link>

                <NavigationMenu
                    class="ml-6 hidden lg:flex"
                    :viewport="false"
                    aria-label="Store"
                >
                    <NavigationMenuList class="gap-1">
                        <NavigationMenuItem v-if="categories.length">
                            <NavigationMenuTrigger class="bg-transparent"
                                >Hosting</NavigationMenuTrigger
                            >
                            <NavigationMenuContent>
                                <div
                                    class="grid w-[38rem] grid-cols-2 gap-1 p-2"
                                >
                                    <NavigationMenuLink
                                        v-for="item in categories"
                                        :key="item.value"
                                        as-child
                                    >
                                        <Link
                                            :href="categoryUrl(item.value)"
                                            class="flex gap-3 rounded-xl p-3 transition-colors hover:bg-accent"
                                        >
                                            <span
                                                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                            >
                                                <component
                                                    :is="
                                                        categoryIcons[
                                                            item.value
                                                        ]
                                                    "
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <span class="min-w-0">
                                                <span
                                                    class="block text-sm font-semibold"
                                                    >{{ item.label }}</span
                                                >
                                                <span
                                                    class="mt-0.5 block text-xs leading-snug text-muted-foreground"
                                                    >{{
                                                        item.description
                                                    }}</span
                                                >
                                            </span>
                                        </Link>
                                    </NavigationMenuLink>
                                    <NavigationMenuLink as-child>
                                        <Link
                                            :href="plansUrl"
                                            class="col-span-2 mt-1 flex items-center justify-between rounded-xl bg-muted/60 px-4 py-3 text-sm font-medium hover:bg-accent"
                                        >
                                            Compare all plans
                                            <ArrowRight
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </NavigationMenuLink>
                                </div>
                            </NavigationMenuContent>
                        </NavigationMenuItem>

                        <NavigationMenuItem v-if="sellsDomains">
                            <NavigationMenuTrigger class="bg-transparent"
                                >Domains</NavigationMenuTrigger
                            >
                            <NavigationMenuContent>
                                <div class="grid w-80 gap-1 p-2">
                                    <NavigationMenuLink
                                        v-for="item in domainLinks"
                                        :key="item.title"
                                        as-child
                                    >
                                        <Link
                                            :href="item.href"
                                            class="flex gap-3 rounded-xl p-3 transition-colors hover:bg-accent"
                                        >
                                            <span
                                                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                            >
                                                <component
                                                    :is="item.icon"
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <span>
                                                <span
                                                    class="block text-sm font-semibold"
                                                    >{{ item.title }}</span
                                                >
                                                <span
                                                    class="mt-0.5 block text-xs text-muted-foreground"
                                                    >{{
                                                        item.description
                                                    }}</span
                                                >
                                            </span>
                                        </Link>
                                    </NavigationMenuLink>
                                </div>
                            </NavigationMenuContent>
                        </NavigationMenuItem>

                        <NavigationMenuItem>
                            <Button variant="ghost" as-child>
                                <Link :href="`${home.url()}#features`"
                                    >Why us</Link
                                >
                            </Button>
                        </NavigationMenuItem>
                        <NavigationMenuItem>
                            <Button variant="ghost" as-child>
                                <Link :href="`${home.url()}#faq`">Help</Link>
                            </Button>
                        </NavigationMenuItem>
                    </NavigationMenuList>
                </NavigationMenu>

                <nav
                    class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2"
                    aria-label="Account"
                >
                    <ThemeToggle />
                    <Button
                        v-if="page.props.auth.user"
                        class="hidden sm:inline-flex"
                        as-child
                    >
                        <Link :href="dashboard()">Dashboard</Link>
                    </Button>
                    <template v-else>
                        <Button
                            variant="ghost"
                            class="hidden sm:inline-flex"
                            as-child
                        >
                            <Link :href="login()">Log in</Link>
                        </Button>
                        <Button class="hidden sm:inline-flex" as-child>
                            <Link :href="register()">Sign up</Link>
                        </Button>
                    </template>

                    <!-- The menu on phones and tablets. -->
                    <Sheet>
                        <SheetTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="lg:hidden"
                                aria-label="Open the menu"
                            >
                                <Menu class="size-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent
                            side="right"
                            class="w-full max-w-sm overflow-y-auto p-0"
                        >
                            <div class="border-b p-5">
                                <SheetTitle class="flex items-center">
                                    <AppLogo />
                                </SheetTitle>
                                <SheetDescription class="sr-only"
                                    >Store menu</SheetDescription
                                >
                            </div>
                            <nav class="space-y-6 p-5" aria-label="Menu">
                                <div v-if="categories.length">
                                    <p
                                        class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Hosting
                                    </p>
                                    <Link
                                        v-for="item in categories"
                                        :key="item.value"
                                        :href="categoryUrl(item.value)"
                                        class="flex items-center gap-3 rounded-xl px-2 py-2.5 hover:bg-accent"
                                    >
                                        <span
                                            class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                        >
                                            <component
                                                :is="categoryIcons[item.value]"
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span
                                            class="flex-1 text-sm font-medium"
                                            >{{ item.label }}</span
                                        >
                                        <ChevronRight
                                            class="size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </div>
                                <div v-if="sellsDomains">
                                    <p
                                        class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Domains
                                    </p>
                                    <Link
                                        :href="search()"
                                        class="flex items-center gap-3 rounded-xl px-2 py-2.5 hover:bg-accent"
                                    >
                                        <span
                                            class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary"
                                        >
                                            <Globe
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span class="flex-1 text-sm font-medium"
                                            >Search and prices</span
                                        >
                                        <ChevronRight
                                            class="size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </div>
                                <div class="grid gap-2 border-t pt-6">
                                    <Button
                                        v-if="page.props.auth.user"
                                        as-child
                                    >
                                        <Link :href="dashboard()"
                                            >Dashboard</Link
                                        >
                                    </Button>
                                    <template v-else>
                                        <Button as-child>
                                            <Link :href="register()"
                                                >Sign up</Link
                                            >
                                        </Button>
                                        <Button variant="outline" as-child>
                                            <Link :href="login()">Log in</Link>
                                        </Button>
                                    </template>
                                </div>
                            </nav>
                        </SheetContent>
                    </Sheet>
                </nav>
            </div>
        </header>

        <!-- The pages set their own width: the hero goes from edge to edge. -->
        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t bg-muted/30">
            <div
                class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:grid-cols-[1.4fr_1fr_1fr_1fr]"
            >
                <div class="space-y-4">
                    <Link :href="home()" class="flex items-center">
                        <AppLogo />
                    </Link>
                    <p
                        v-if="page.props.tagline"
                        class="max-w-xs text-sm text-muted-foreground"
                    >
                        {{ page.props.tagline }}
                    </p>
                    <ul
                        v-if="hasSupport"
                        class="space-y-2 text-sm text-muted-foreground"
                    >
                        <li v-if="support.phone">
                            <a
                                :href="`tel:${support.phone.replace(/[^0-9+]/g, '')}`"
                                class="flex items-center gap-2 hover:text-foreground"
                            >
                                <Phone class="size-4" aria-hidden="true" />
                                {{ support.phone }}
                            </a>
                        </li>
                        <li v-if="support.email">
                            <a
                                :href="`mailto:${support.email}`"
                                class="flex items-center gap-2 break-all hover:text-foreground"
                            >
                                <Mail class="size-4" aria-hidden="true" />
                                {{ support.email }}
                            </a>
                        </li>
                    </ul>
                </div>

                <div>
                    <h2 class="text-sm font-semibold">Hosting</h2>
                    <ul class="mt-4 space-y-2.5 text-sm text-muted-foreground">
                        <li v-for="item in categories" :key="item.value">
                            <Link
                                :href="categoryUrl(item.value)"
                                class="hover:text-foreground"
                                >{{ item.label }}</Link
                            >
                        </li>
                        <li>
                            <Link :href="plansUrl" class="hover:text-foreground"
                                >All plans</Link
                            >
                        </li>
                    </ul>
                </div>

                <div v-if="sellsDomains">
                    <h2 class="text-sm font-semibold">Domains</h2>
                    <ul class="mt-4 space-y-2.5 text-sm text-muted-foreground">
                        <li>
                            <Link :href="search()" class="hover:text-foreground"
                                >Register a domain</Link
                            >
                        </li>
                        <li>
                            <Link :href="search()" class="hover:text-foreground"
                                >Domain prices</Link
                            >
                        </li>
                    </ul>
                </div>

                <div>
                    <h2 class="text-sm font-semibold">Account</h2>
                    <ul class="mt-4 space-y-2.5 text-sm text-muted-foreground">
                        <template v-if="page.props.auth.user">
                            <li>
                                <Link
                                    :href="dashboard()"
                                    class="hover:text-foreground"
                                    >Dashboard</Link
                                >
                            </li>
                        </template>
                        <template v-else>
                            <li>
                                <Link
                                    :href="login()"
                                    class="hover:text-foreground"
                                    >Log in</Link
                                >
                            </li>
                            <li>
                                <Link
                                    :href="register()"
                                    class="hover:text-foreground"
                                    >Create an account</Link
                                >
                            </li>
                        </template>
                        <li>
                            <Link
                                :href="`${home.url()}#faq`"
                                class="hover:text-foreground"
                                >Questions and answers</Link
                            >
                        </li>
                    </ul>
                </div>
            </div>
            <div class="border-t">
                <p
                    class="mx-auto w-full max-w-6xl px-4 py-6 text-xs text-muted-foreground sm:px-6"
                >
                    © {{ year }} {{ page.props.name }}. All rights reserved.
                </p>
            </div>
        </footer>
    </div>
</template>
