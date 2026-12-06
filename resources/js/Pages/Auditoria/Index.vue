<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    auditorias: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const search = ref(props.filters.buscar || '');

const searchAudits = () => {
    const query = search.value.trim();
    router.get(route('web.auditoria.index'), query ? { buscar: query } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearSearch = () => {
    search.value = '';
    searchAudits();
};

const formatDateTime = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return String(value);

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};

const orderId = (audit, side) => audit[`orden_${side}_id`] ?? (side === 'original' ? audit.orden_id : null);
const orderLabel = (audit, side) => audit[`numero_orden_${side}`]
    || audit.numero_orden
    || `Orden #${orderId(audit, side) ?? '—'}`;
const displayValue = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    return typeof value === 'object' ? JSON.stringify(value) : String(value);
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#6042A6]">Trazabilidad</p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-[#24212D]">Auditoría de Órdenes</h1>
                    <p class="mt-1 text-sm text-[#706A7A]">Historial de cambios administrativos en órdenes.</p>
                </div>
                <form class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row" @submit.prevent="searchAudits">
                    <label class="sr-only" for="buscar-auditoria">Buscar por número de orden o administrador</label>
                    <input
                        id="buscar-auditoria"
                        v-model="search"
                        type="search"
                        placeholder="Número de orden o administrador"
                        class="min-w-0 rounded-xl border border-[#E5E0EB] bg-white px-3.5 py-2.5 text-sm text-[#24212D] outline-none transition focus:border-[#6042A6] sm:w-72"
                    >
                    <button
                        type="submit"
                        class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#4E338E]"
                    >
                        Buscar
                    </button>
                    <button
                        v-if="search"
                        type="button"
                        class="rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] transition hover:bg-[#FAF9FC]"
                        @click="clearSearch"
                    >
                        Limpiar
                    </button>
                </form>
            </header>

            <div v-if="auditorias.length" class="space-y-4">
                <article
                    v-for="(audit, index) in auditorias"
                    :key="`${audit.orden_original_id || audit.orden_id}-${audit.fecha || audit.created_at}-${index}`"
                    class="overflow-hidden rounded-2xl border border-[#E5E0EB] bg-white shadow-sm"
                >
                    <header class="flex flex-col gap-3 border-b border-[#F0EDF3] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-[#24212D]">
                                <Link
                                    v-if="orderId(audit, 'original')"
                                    :href="route('web.ordenes.show', { id: orderId(audit, 'original') })"
                                    class="text-[#6042A6] underline-offset-2 hover:underline"
                                >
                                    {{ orderLabel(audit, 'original') }}
                                </Link>
                                <span v-else>{{ orderLabel(audit, 'original') }}</span>
                                <span v-if="orderId(audit, 'nueva')" class="text-[#A59BAC]" aria-hidden="true">→</span>
                                <Link
                                    v-if="orderId(audit, 'nueva')"
                                    :href="route('web.ordenes.show', { id: orderId(audit, 'nueva') })"
                                    class="text-[#6042A6] underline-offset-2 hover:underline"
                                >
                                    {{ orderLabel(audit, 'nueva') }}
                                </Link>
                            </div>
                            <p class="mt-1 text-xs text-[#706A7A]">
                                Editó <span class="font-semibold text-[#342052]">{{ audit.admin_nombre || audit.usuario_nombre || 'Administrador' }}</span>
                                <span v-if="audit.admin_id || audit.usuario_id"> · ID {{ audit.admin_id || audit.usuario_id }}</span>
                            </p>
                        </div>
                        <time class="shrink-0 text-xs font-medium text-[#706A7A]">{{ formatDateTime(audit.fecha || audit.created_at) }}</time>
                    </header>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left">
                            <thead class="bg-[#FAF9FC]">
                                <tr>
                                    <th class="px-5 py-3 text-[10px] font-bold uppercase tracking-wide text-[#706A7A]">Campo</th>
                                    <th class="px-5 py-3 text-[10px] font-bold uppercase tracking-wide text-[#706A7A]">Valor anterior</th>
                                    <th class="px-5 py-3 text-[10px] font-bold uppercase tracking-wide text-[#706A7A]">Valor nuevo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#F0EDF3]">
                                <tr
                                    v-for="(change, changeIndex) in (Array.isArray(audit.cambios) ? audit.cambios : [])"
                                    :key="`${change.campo || change.etiqueta}-${changeIndex}`"
                                >
                                    <td class="px-5 py-3 text-sm font-semibold text-[#342052]">{{ change.etiqueta || change.campo || 'Campo modificado' }}</td>
                                    <td class="px-5 py-3 text-sm text-[#706A7A]">{{ displayValue(change.anterior) }}</td>
                                    <td class="px-5 py-3 text-sm font-semibold text-[#24212D]">{{ displayValue(change.nuevo) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </article>
            </div>
            <div v-else class="rounded-2xl border border-dashed border-[#D8D1E2] bg-white px-6 py-12 text-center">
                <h2 class="text-base font-bold text-[#342052]">No hay cambios para mostrar</h2>
                <p class="mt-1 text-sm text-[#706A7A]">
                    {{ search ? 'No se encontraron modificaciones con esos criterios.' : 'Las ediciones registradas aparecerán aquí.' }}
                </p>
            </div>
        </section>
    </AuthenticatedLayout>
</template>
