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
import { update } from '@/routes/idioma';

const page = usePage();

const change = (idioma: string) =>
    router.post(
        update(),
        { idioma },
        {
            preserveScroll: true,
            onSuccess: () => {
                document.documentElement.lang = idioma;

                return loadLanguageAsync(idioma);
            },
        },
    );
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="sm" data-test="language-selector">
                <Languages class="size-4" />
                {{ $t(`idioma.${page.props.locale}`) }}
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
                    {{ $t(`idioma.${locale}`) }}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
