<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    solicitudes: {
        type: Object,
        required: true,
    },
    filtros: {
        type: Object,
        default: () => ({}),
    },
    conductores: {
        type: Array,
        default: () => [],
    },
    gasolineras: {
        type: Array,
        default: () => [],
    },
    vehiculos: {
        type: Array,
        default: () => [],
    },
    ordenesPorSolicitud: {
        type: Object,
        default: () => ({}),
    },
    ordenCreada: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const canOperate = computed(() => Boolean(page.props.auth?.can_operate ?? page.props.can_operate));
const queryParams = () => new URLSearchParams(page.url.split('?')[1] || '');
const filters = reactive({
    estado: props.filtros.estado || '',
    conductor_id: props.filtros.conductor_id || '',
    tipo_destino: props.filtros.tipo_destino || props.filtros.destino || '',
    actividad: props.filtros.descripcion || props.filtros.actividad || props.filtros.buscar || '',
});
const hasActiveFilters = computed(() => Object.values(filters).some((value) => String(value || '').trim() !== ''));
const statusOptions = [
    { value: '', label: 'Todas' },
    { value: 'pendiente', label: 'Pendiente' },
    { value: 'aprobada', label: 'Aprobada' },
    { value: 'rechazada', label: 'Rechazada' },
];
const destinationOptions = [
    { value: '', label: 'Todos los destinos' },
    { value: 'vehiculo', label: 'Vehículo' },
    { value: 'mgp', label: 'MGP' },
    { value: 'ambos', label: 'Ambos' },
];
const solicitudesVisibles = computed(() => props.solicitudes.data || []);

watch(() => props.filtros, (value) => {
    filters.estado = value.estado || '';
    filters.conductor_id = value.conductor_id || '';
    filters.tipo_destino = value.tipo_destino || value.destino || '';
    filters.actividad = value.descripcion || value.actividad || value.buscar || '';
}, { deep: true });
watch(() => page.url, () => {
    const params = queryParams();
    filters.estado = params.get('estado') || '';
    filters.conductor_id = params.get('conductor_id') || '';
    filters.tipo_destino = params.get('tipo_destino') || params.get('destino') || '';
    filters.actividad = params.get('descripcion') || params.get('actividad') || params.get('buscar') || '';
});

const applyFilters = () => {
    window.clearTimeout(activityFilterTimer);
    const cleanedParams = Object.fromEntries(
        Object.entries(filters)
            .filter(([, value]) => String(value || '').trim() !== '')
            .map(([key, value]) => [key, typeof value === 'string' ? value.trim() : value]),
    );
    if (cleanedParams.tipo_destino) cleanedParams.destino = cleanedParams.tipo_destino;
    if (cleanedParams.actividad) {
        cleanedParams.descripcion = cleanedParams.actividad;
        cleanedParams.buscar = cleanedParams.actividad;
    }
    cleanedParams.page = 1;
    router.get('/solicitudes', cleanedParams, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};
const clearFilters = () => {
    Object.keys(filters).forEach((key) => { filters[key] = ''; });
    applyFilters();
};

let activityFilterTimer;
const scheduleActivityFilter = () => {
    window.clearTimeout(activityFilterTimer);
    activityFilterTimer = window.setTimeout(applyFilters, 300);
};
onBeforeUnmount(() => window.clearTimeout(activityFilterTimer));

const rejectForm = useForm({});
const rejectSolicitud = (solicitud) => {
    if (solicitud.estado !== 'pendiente') return;
    if (!window.confirm(`¿Confirmas rechazar la solicitud #${solicitud.id}?`)) return;

    rejectForm.post(`/solicitudes/${solicitud.id}/rechazar`, {
        preserveScroll: true,
    });
};

const destinoSolicitud = (solicitud) => {
    const destinos = [];
    if (solicitud.vehiculo?.placa) destinos.push(solicitud.vehiculo.placa);
    if (solicitud.descripcion_mgp) destinos.push(solicitud.descripcion_mgp);
    if (!destinos.length && solicitud.tipo_destino) destinos.push(solicitud.tipo_destino);

    return destinos.join(' · ') || 'Sin destino especificado';
};

const formatDate = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#6042A6]">Gestión de solicitudes</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-[#24212D] sm:text-3xl">Solicitudes de Combustible</h1>
                    <p class="mt-1 text-sm text-[#706A7A]">Revisa los destinos y da seguimiento a cada solicitud.</p>
                </div>
                <p class="rounded-xl bg-[#EEE7FA] px-4 py-2.5 text-xs font-semibold text-[#6042A6]">
                    {{ solicitudes.total ?? solicitudes.data?.length ?? 0 }} solicitudes
                </p>
            </header>

            <section
                v-if="ordenCreada"
                class="flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 sm:flex-row sm:items-center sm:justify-between"
                role="status"
            >
                <p class="text-sm font-medium text-emerald-800">
                    Solicitud #{{ ordenCreada.solicitud_id }} aprobada y orden creada en GEOCOM.
                </p>
                <a
                    v-if="ordenCreada.id"
                    :href="`/ordenes/${ordenCreada.id}`"
                    class="shrink-0 rounded-lg bg-white px-3 py-2 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200 transition hover:bg-emerald-100"
                >
                    Ver orden #{{ ordenCreada.id }}
                </a>
            </section>

            <section class="space-y-4 rounded-2xl border border-[#E5E0EB] bg-white p-4 shadow-sm sm:p-5" aria-label="Filtros de solicitudes">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Estado</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="estado in statusOptions"
                            :key="estado.value || 'todas'"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                            :class="filters.estado === estado.value
                                ? 'border-[#6042A6] bg-[#6042A6] text-white'
                                : 'border-[#E5E0EB] text-[#706A7A] hover:bg-[#EEE7FA]/50'"
                            @click="filters.estado = estado.value; applyFilters()"
                        >
                            {{ estado.label }}
                        </button>
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Conductor
                        <select
                            v-model="filters.conductor_id"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los conductores</option>
                            <option v-for="conductor in conductores" :key="conductor.id" :value="conductor.id">{{ conductor.usuario?.name || `Conductor #${conductor.id}` }}</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Destino
                        <select
                            v-model="filters.tipo_destino"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6]"
                            @change="applyFilters"
                        >
                            <option v-for="destino in destinationOptions" :key="destino.value || 'todos'" :value="destino.value">{{ destino.label }}</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Descripción de actividad
                        <input
                            v-model="filters.actividad"
                            type="search"
                            placeholder="Buscar descripción..."
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6]"
                            @input="scheduleActivityFilter"
                        >
                    </label>
                </div>
                <div v-if="hasActiveFilters" class="flex justify-end border-t border-[#F0EDF3] pt-3">
                    <button
                        type="button"
                        class="rounded-lg border border-[#E5E0EB] px-3 py-2 text-xs font-semibold text-[#6042A6] transition hover:bg-[#EEE7FA]/60"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white/95 shadow-[0_8px_30px_rgba(15,23,42,0.04)]">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#E5E0EB]">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Solicitud</th>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Conductor</th>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Destino</th>
                                <th class="min-w-52 px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Descripción de actividad</th>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Estado</th>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Fecha</th>
                                <th class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Orden asociada</th>
                                <th v-if="canOperate" class="whitespace-nowrap px-5 py-3.5 text-right text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0EDF3]">
                            <tr v-for="solicitud in solicitudesVisibles" :key="solicitud.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-bold text-[#6042A6]">Solicitud #{{ solicitud.id }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#24212D]">{{ solicitud.conductor?.usuario?.name || 'Sin conductor' }}</td>
                                <td class="px-5 py-4">
                                    <p class="text-sm font-medium text-[#24212D]">{{ destinoSolicitud(solicitud) }}</p>
                                    <p class="mt-1 text-[10px] capitalize text-[#706A7A]">{{ solicitud.tipo_destino || '—' }}</p>
                                </td>
                                <td class="max-w-sm px-5 py-4 text-sm text-[#706A7A]">{{ solicitud.descripcion_actividad || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4"><StatusBadge :status="solicitud.estado || 'pendiente'" /></td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#706A7A]">{{ formatDate(solicitud.created_at || solicitud.fecha) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm">
                                    <Link
                                        v-if="ordenesPorSolicitud[solicitud.id]"
                                        :href="`/ordenes/${ordenesPorSolicitud[solicitud.id]}`"
                                        class="font-semibold text-emerald-700 hover:underline"
                                    >
                                        Ver orden #{{ ordenesPorSolicitud[solicitud.id] }}
                                    </Link>
                                    <span v-else class="text-[#706A7A]">—</span>
                                </td>
                                <td v-if="canOperate" class="whitespace-nowrap px-5 py-4 text-right">
                                    <div class="flex justify-end gap-2">
                                        <a
                                            v-if="solicitud.estado === 'pendiente' && !ordenesPorSolicitud[solicitud.id]"
                                            :href="`/ordenes?solicitud_id=${solicitud.id}&return_to=solicitudes`"
                                            class="rounded-lg bg-[#6042A6] px-3 py-2 text-xs font-semibold text-white transition hover:bg-[#342052]"
                                        >
                                            Aprobar y asignar orden
                                        </a>
                                        <button
                                            v-if="solicitud.estado === 'pendiente' && !ordenesPorSolicitud[solicitud.id]"
                                            type="button"
                                            :disabled="rejectForm.processing"
                                            class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                                            @click="rejectSolicitud(solicitud)"
                                        >
                                            Rechazar
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!solicitudesVisibles.length">
                                <td :colspan="canOperate ? 8 : 7" class="px-5 py-12 text-center text-sm text-[#706A7A]">
                                    No hay solicitudes que coincidan con los filtros.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-[#E5E0EB] px-5 py-3">
                    <Pagination :links="solicitudes.links" />
                </div>
            </section>
        </section>
    </AuthenticatedLayout>
</template>
