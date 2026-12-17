<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { about } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'about.title',
                href: about(),
            },
        ],
    },
});

defineProps<{
    version: string;
}>();

const repositoryUrl = 'https://github.com/ERuizCode/NodoPOS-Web';
const licenseUrl = `${repositoryUrl}/blob/main/LICENSE`;
</script>

<template>
    <Head :title="$t('about.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <Heading :title="$t('about.title')" />

        <Card class="max-w-2xl">
            <CardHeader>
                <CardTitle class="text-2xl">NodoPOS</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-4">
                <p>{{ $t('about.description') }}</p>

                <dl
                    class="grid gap-2 text-sm sm:grid-cols-[auto_1fr] sm:gap-x-6"
                >
                    <dt class="text-muted-foreground">
                        {{ $t('about.version') }}
                    </dt>
                    <dd>{{ version }}</dd>

                    <dt class="text-muted-foreground">
                        {{ $t('about.author') }}
                    </dt>
                    <dd>ERuizCode</dd>

                    <dt class="text-muted-foreground">
                        {{ $t('about.repository') }}
                    </dt>
                    <dd class="break-all">
                        <a
                            :href="repositoryUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline underline-offset-4"
                        >
                            {{ repositoryUrl }}
                        </a>
                    </dd>

                    <dt class="text-muted-foreground">
                        {{ $t('about.license') }}
                    </dt>
                    <dd>
                        <a
                            :href="licenseUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline underline-offset-4"
                        >
                            BSD 3-Clause
                        </a>
                    </dd>
                </dl>

                <p class="text-sm font-medium">{{ $t('powered_by') }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ $t('about.keep_credit') }}
                </p>
            </CardContent>
        </Card>
    </div>
</template>
