<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { loadLanguageAsync } from 'laravel-vue-i18n';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { update } from '@/routes/locale';

const page = usePage();

const change = (locale: string) =>
    router.post(
        update(),
        { locale },
        {
            preserveScroll: true,
            onSuccess: () => {
                document.documentElement.lang = locale;

                return loadLanguageAsync(locale);
            },
        },
    );
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="sm" data-test="language-selector">
                <Languages class="size-4" />
                {{ $t(`language.${page.props.locale}`) }}
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuRadioGroup
                :model-value="page.props.locale"
                @update:model-value="(value) => change(String(value))"
            >
                <DropdownMenuRadioItem
                    v-for="locale in page.props.locales"
                    :key="locale"
                    :value="locale"
                >
                    {{ $t(`language.${locale}`) }}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
