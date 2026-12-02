<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    registros: { type: Object, required: true },
    filtros: { type: Object, default: () => ({}) },
    api_disponible: { type: Boolean, default: false },
});

const page = usePage();
const permittedRoles = ['admin', 'supervisor'];
const canViewAudit = computed(() => {
    const roles = page.props.auth?.user?.roles || [page.props.auth?.user?.rol];
    return roles.some((role) => permittedRoles.includes(typeof role === 'string' ? role : role?.nombre));
});
const readQuery = (key) => new URLSearchParams(page.url.split('?')[1] || '').get(key) || '';
const filters = reactive({
    actor: readQuery('actor'),
    accion: props.filtros.accion || '',
    entidad: props.filtros.entidad || '',
    desde: props.filtros.desde || '',
    hasta: props.filtros.hasta || '',
});
const visibleRecords = computed(() => (props.registros.data || []).filter((record) => {
    const actor = record.usuario?.name || 'Sistema';
    return !filters.actor || actor === filters.actor;
}));
const actorOptions = computed(() => [...new Set((props.registros.data || [])
    .map((record) => record.usuario?.name || 'Sistema'))]);

watch(filters, (value) => {
    const params = Object.fromEntries(Object.entries(value).filter(([, item]) => item));
    router.get('/auditoria', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
});

watch(() => props.filtros, (value) => {
    filters.accion = value.accion || '';
    filters.entidad = value.entidad || '';
    filters.desde = value.desde || '';
    filters.hasta = value.hasta || '';
}, { deep: true });

watch(() => page.url, () => {
    filters.actor = readQuery('actor');
});

const clearFilters = () => {
    Object.keys(filters).forEach((key) => { filters[key] = ''; });
};

const actionLabel = (action) => ({
    'solicitud.rechazar': 'Solicitud rechazada',
    'orden.emitir': 'Orden emitida',
    'orden.rehabilitar': 'Orden rehabilitada',
    'contabilidad.registrar_importe': 'Importe contabilizado',
    'contabilidad.cerrar': 'Conciliación cerrada',
    'contabilidad.reabrir': 'Conciliación reabierta',
    'combustible.corregir_tarifa': 'Tarifa corregida',
}[action] || String(action || 'Evento').replaceAll('.', ' ').replaceAll('_', ' '));

const formatDate = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};

const formatJson = (value) => value ? JSON.stringify(value, null, 2) : 'Sin cambios registrados';
</script>

<template>
    <AuthenticatedLayout>
        <section v-if="canViewAudit" class="space-y-6">
            <header>
                <span class="inline-flex rounded-full bg-[#EEE7FA] px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-[#6042A6]">Trazabilidad</span>
                <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Auditoría del sistema</h1>
                <p class="mt-1.5 text-sm text-slate-500">Registro de solo lectura de cambios y operaciones críticas.</p>
            </header>

            <div v-if="!api_disponible" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                La API de Railway aún no publica auditoría. Esta vista no consulta registros locales.
            </div>

            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Filtrar eventos</h2>
                        <p class="mt-1 text-[11px] text-slate-500">Actor se filtra dentro de la página visible; acción, entidad y fechas filtran el historial.</p>
                    </div>
                    <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-[#6042A6] hover:bg-[#EEE7FA]" @click="clearFilters">Limpiar</button>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <label class="text-xs font-semibold text-slate-600">Usuario / actor (página)
                        <select v-model="filters.actor" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                            <option value="">Todos los actores</option>
                            <option v-for="actor in actorOptions" :key="actor" :value="actor">{{ actor }}</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Acción
                        <input v-model="filters.accion" type="search" maxlength="100" placeholder="Ej. orden.emitir" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Módulo / entidad
                        <input v-model="filters.entidad" type="search" maxlength="100" placeholder="Ej. orden" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Desde
                        <input v-model="filters.desde" type="date" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Hasta
                        <input v-model="filters.hasta" type="date" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Eventos registrados</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ registros.total || 0 }} eventos en el historial</p>
                    </div>
                    <span class="rounded-full border border-[#E5E0EB] bg-[#FAF9FC] px-3 py-1 text-[10px] font-semibold text-[#6042A6]">Solo lectura</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Fecha y hora</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Actor</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Acción</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Entidad</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Detalle auditado</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="record in visibleRecords" :key="record.id" class="align-top hover:bg-slate-50/70">
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-slate-500">{{ formatDate(record.created_at) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs font-medium text-slate-800">{{ record.usuario?.name || 'Sistema' }}</td>
                                <td class="min-w-44 px-5 py-4">
                                    <StatusBadge :status="record.accion" />
                                    <p class="mt-1 text-[10px] text-slate-500">{{ actionLabel(record.accion) }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-slate-700">
                                    <span class="capitalize">{{ String(record.entidad || '').replaceAll('_', ' ') }}</span>
                                    <span v-if="record.entidad_id" class="text-slate-400"> #{{ record.entidad_id }}</span>
                                </td>
                                <td class="min-w-56 max-w-sm px-5 py-4">
                                    <p v-if="record.motivo" class="mb-2 text-xs text-slate-700"><span class="font-semibold">Motivo:</span> {{ record.motivo }}</p>
                                    <details v-if="record.datos_anteriores || record.datos_nuevos" class="text-[10px]">
                                        <summary class="cursor-pointer font-semibold text-[#6042A6]">Ver valores anteriores / nuevos</summary>
                                        <div class="mt-2 grid gap-2">
                                            <div v-if="record.datos_anteriores">
                                                <p class="mb-1 font-bold text-slate-500">Antes</p>
                                                <pre class="max-h-36 overflow-auto rounded-lg bg-slate-50 p-2 text-[9px] text-slate-600">{{ formatJson(record.datos_anteriores) }}</pre>
                                            </div>
                                            <div v-if="record.datos_nuevos">
                                                <p class="mb-1 font-bold text-slate-500">Después</p>
                                                <pre class="max-h-36 overflow-auto rounded-lg bg-slate-50 p-2 text-[9px] text-slate-600">{{ formatJson(record.datos_nuevos) }}</pre>
                                            </div>
                                        </div>
                                    </details>
                                    <span v-else-if="!record.motivo" class="text-xs text-slate-400">—</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 font-mono text-[10px] text-slate-500">{{ record.ip || '—' }}</td>
                            </tr>
                            <tr v-if="visibleRecords.length === 0">
                                <td colspan="6" class="px-5 py-12 text-center text-sm text-slate-500">No hay eventos con esos filtros en esta página.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-3"><Pagination :links="registros.links || []" /></div>
            </section>
        </section>
        <section v-else class="rounded-2xl border border-rose-200 bg-white p-8 text-center shadow-sm">
            <h1 class="text-lg font-bold text-slate-900">Acceso restringido</h1>
            <p class="mt-2 text-sm text-slate-500">La consulta de auditoría está disponible para administración y supervisión.</p>
        </section>
    </AuthenticatedLayout>
</template>
