<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/date';
import type { OpenSession } from '@/types';

defineProps<{ sessions: OpenSession[] }>();

const page = usePage();

const formatDate = (value: string) =>
    formatDateTime(value, page.props.locale, page.props.timezone);
</script>

<template>
    <div v-if="sessions.length > 0" class="space-y-2">
        <h2 class="text-lg font-medium">
            {{ $t('register_sessions.open_sessions') }}
        </h2>
        <div class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            $t('register_sessions.register')
                        }}</TableHead>
                        <TableHead>{{
                            $t('register_sessions.user')
                        }}</TableHead>
                        <TableHead>{{
                            $t('register_sessions.opened_at')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="session in sessions" :key="session.id">
                        <TableCell>{{ session.register }}</TableCell>
                        <TableCell>{{ session.user }}</TableCell>
                        <TableCell>{{
                            formatDate(session.opened_at)
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="
                                        RegisterSessionController.closeView(
                                            session.id,
                                        )
                                    "
                                >
                                    {{ $t('register_sessions.close') }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
