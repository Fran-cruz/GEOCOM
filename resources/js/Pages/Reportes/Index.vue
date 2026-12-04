<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    filtros: {
        type: Object,
        default: () => ({}),
    },
    resumen: {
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
    porConductor: {
        type: Array,
        default: () => [],
    },
    porGasolinera: {
        type: Array,
        default: () => [],
    },
    por_combustible: {
        type: Array,
        default: () => [],
    },
    por_mes: {
        type: Array,
        default: () => [],
    },
    por_vehiculo: {
        type: Array,
        default: () => [],
    },
    top_conductores: {
        type: Array,
        default: () => [],
    },
    top_gasolineras: {
        type: Array,
        default: () => [],
    },
    export_pdf_url: {
        type: String,
        default: '/reportes/exportar-pdf',
    },
    ordenes: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
});

const page = usePage();
const filters = reactive({
    desde: props.filtros.desde || '',
    hasta: props.filtros.hasta || '',
    conductor_id: props.filtros.conductor_id || '',
    gasolinera_id: props.filtros.gasolinera_id || '',
    vehiculo_id: props.filtros.vehiculo_id || '',
    estado: props.filtros.estado || '',
});

const estados = [
    { value: 'pendiente', label: 'Pendiente' },
    { value: 'abierta', label: 'Abierta' },
    { value: 'abierta_tarde', label: 'Abierta tarde' },
    { value: 'completada', label: 'Completada' },
    { value: 'completada_tarde', label: 'Completada tarde' },
    { value: 'vencida', label: 'Vencida' },
];

const carouselPage = ref(0);
const onTimePercentage = computed(() => {
    const aTiempo = Number(props.resumen.cumplidas_a_tiempo) || 0;
    const tarde = Number(props.resumen.completadas_tarde) || 0;
    const vencida = Number(props.resumen.vencidas) || 0;
    const totalEvaluable = aTiempo + tarde + vencida;

    return totalEvaluable > 0 ? ((aTiempo / totalEvaluable) * 100).toFixed(1) : '0.0';
});
const primaryCards = computed(() => [
    {
        label: 'Cumplimiento a tiempo',
        value: `${onTimePercentage.value}%`,
        metrics: [
            { label: 'A tiempo', value: numberFormat(props.resumen.cumplidas_a_tiempo) },
            { label: 'Tarde', value: numberFormat(props.resumen.completadas_tarde) },
            { label: 'Vencida', value: numberFormat(props.resumen.vencidas) },
        ],
        accent: 'bg-rose-50 text-rose-700',
        icon: 'compliance',
    },
    {
        label: 'Monto total',
        value: formatCurrency(props.resumen.monto_total),
        detail: `${numberFormat(props.resumen.cantidad_ordenes)} órdenes ejecutadas`,
        accent: 'bg-[#EEE7FA] text-[#6042A6]',
        icon: 'currency',
    },
    {
        label: 'Órdenes ejecutadas',
        value: numberFormat(props.resumen.ordenes_ejecutadas ?? props.resumen.cantidad_ordenes),
        detail: `${numberFormat(props.resumen.total)} órdenes en el período`,
        accent: 'bg-emerald-50 text-emerald-700',
        icon: 'orders',
    },
]);

const carouselCards = computed(() => [
    ...props.por_combustible.map((item, index) => ({
        id: `combustible-${item.tipo_combustible || index}`,
        category: 'Consumo por combustible',
        title: fuelLabel(item.tipo_combustible),
        orders: item.cantidad_ordenes,
        amount: item.monto_total,
        gallons: item.galones_total,
    })),
    ...props.por_mes.map((item, index) => ({
        id: `mes-${item.mes || index}`,
        category: 'Resumen mensual',
        title: item.mes || 'Período',
        orders: item.cantidad_ordenes,
        amount: item.monto_total,
        gallons: item.galones_total,
    })),
    ...props.por_vehiculo.map((item, index) => ({
        id: `vehiculo-${item.id || index}`,
        category: 'Resumen por vehículo',
        title: [item.placa, item.descripcion].filter(Boolean).join(' · ') || 'Vehículo',
        orders: item.cantidad_ordenes,
        amount: item.monto_total,
        gallons: item.galones_total,
    })),
    ...props.top_conductores.map((item, index) => ({
        id: `conductor-${item.id || index}`,
        category: 'Resumen por conductor',
        title: item.nombre || item.nombre_conductor || 'Conductor',
        orders: item.cantidad_ordenes,
        amount: item.monto_total,
        gallons: item.galones_total,
    })),
    ...props.top_gasolineras.map((item, index) => ({
        id: `gasolinera-${item.id || index}`,
        category: 'Resumen por gasolinera',
        title: item.nombre || item.nombre_gasolinera || 'Gasolinera',
        orders: item.cantidad_ordenes,
        amount: item.monto_total,
        gallons: item.galones_total,
    })),
]);
const carouselPageCount = computed(() => Math.max(1, Math.ceil(carouselCards.value.length / 4)));
const visibleCarouselCards = computed(() => {
    const total = carouselCards.value.length;
    if (!total) return [];

    return Array.from({ length: Math.min(4, total) }, (_, index) => (
        carouselCards.value[(carouselPage.value * 4 + index) % total]
    ));
});
const previousCarouselPage = () => {
    carouselPage.value = (carouselPage.value - 1 + carouselPageCount.value) % carouselPageCount.value;
};
const nextCarouselPage = () => {
    carouselPage.value = (carouselPage.value + 1) % carouselPageCount.value;
};

const fuelSummaries = computed(() => {
    const categories = [
        { key: 'regular', label: 'Regular', color: 'bg-amber-500' },
        { key: 'super', label: 'Súper', color: 'bg-violet-500' },
        { key: 'diesel', label: 'Diésel', color: 'bg-slate-700' },
    ];

    return categories.map((category) => {
        const row = props.por_combustible.find((item) => {
            const type = String(item.tipo_combustible || '').toLowerCase();
            if (category.key === 'regular') return type.includes('regular') || type.includes('gasolina');
            if (category.key === 'super') return type.includes('super') || type.includes('súper');
            return type.includes('diesel') || type.includes('diésel');
        });

        return { ...category, ...(row || {}) };
    });
});

const exportUrl = (endpoint) => {
    const params = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) params.set(key, value);
    });
    const query = params.toString();

    return query ? `${endpoint}?${query}` : endpoint;
};
const exportPdfUrl = computed(() => exportUrl(props.export_pdf_url.split('?')[0] || '/reportes/exportar-pdf'));
const exportExcelUrl = computed(() => exportUrl('/reportes/exportar-excel'));

const requestFilters = () => {
    const params = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    );
    params.page = 1;

    router.get('/reportes', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

let filterTimeout;
watch(filters, () => {
    clearTimeout(filterTimeout);
    filterTimeout = setTimeout(requestFilters, 250);
});

onBeforeUnmount(() => clearTimeout(filterTimeout));
watch(() => props.filtros, (value) => {
    Object.keys(filters).forEach((key) => {
        filters[key] = value[key] || '';
    });
    carouselPage.value = 0;
}, { deep: true });

const clearFilters = () => {
    Object.keys(filters).forEach((key) => {
        filters[key] = '';
    });
};

function numberFormat(value, decimals = 0) {
    return new Intl.NumberFormat('es-HN', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(Number(value) || 0);
}

function formatCurrency(value) {
    return `L ${numberFormat(value, 2)}`;
}

function rankWidth(value, rows) {
    const max = Math.max(...rows.map((row) => Number(row.monto_total) || 0), 0);
    return max ? `${Math.max((Number(value) / max) * 100, 4)}%` : '0%';
}

function fuelLabel(value) {
    const type = String(value || '').toLowerCase();
    if (type.includes('regular') || type.includes('gasolina')) return 'Regular';
    if (type.includes('super') || type.includes('súper')) return 'Súper';
    if (type.includes('diesel') || type.includes('diésel')) return 'Diésel';
    return value || 'No especificado';
}

function formatDate(value) {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
}

function orderDestination(order) {
    return (order.detalles || [])
        .map((detail) => detail.vehiculo?.placa || detail.descripcion_mgp || detail.tipo_destino)
        .filter(Boolean)
        .join(', ') || '—';
}
</script>

<template>
    <Head title="Reportes | GESTCOM" />

    <AuthenticatedLayout>
        <div class="space-y-6">
            <header class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Reportes operativos</h1>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        :href="exportPdfUrl"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex w-fit items-center gap-2 rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#342052] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 focus-visible:ring-offset-2"
                    >
                        <svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" aria-hidden="true">
                            <path d="M10 3v9m0 0 3-3m-3 3L7 9m-3 5v2a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-2" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" />
                        </svg>
                        Exportar PDF
                    </a>
                    <a
                        :href="exportExcelUrl"
                        class="inline-flex w-fit items-center gap-2 rounded-xl border border-[#6042A6] px-4 py-2.5 text-sm font-semibold text-[#6042A6] shadow-sm transition hover:bg-[#EEE7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 focus-visible:ring-offset-2"
                    >
                        Exportar Excel
                    </a>
                </div>
            </header>

            <section class="rounded-2xl border border-[#E5E0EB]/80 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold tracking-tight text-slate-900">Filtros analíticos</h2>
                        <p class="mt-1 text-xs text-slate-500">Los resultados y las exportaciones se actualizan con los mismos filtros.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-xl bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-300"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
                    <div>
                        <label for="reporte-desde" class="mb-1.5 block text-xs font-semibold text-slate-600">Desde</label>
                        <input
                            id="reporte-desde"
                            v-model="filters.desde"
                            type="date"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                        <p v-if="page.props.errors?.desde" class="mt-1 text-[11px] text-rose-600">{{ page.props.errors.desde }}</p>
                    </div>
                    <div>
                        <label for="reporte-hasta" class="mb-1.5 block text-xs font-semibold text-slate-600">Hasta</label>
                        <input
                            id="reporte-hasta"
                            v-model="filters.hasta"
                            type="date"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                        <p v-if="page.props.errors?.hasta" class="mt-1 text-[11px] text-rose-600">{{ page.props.errors.hasta }}</p>
                    </div>
                    <div>
                        <label for="reporte-conductor" class="mb-1.5 block text-xs font-semibold text-slate-600">Conductor</label>
                        <select
                            id="reporte-conductor"
                            v-model="filters.conductor_id"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                            <option value="">Todos los conductores</option>
                            <option v-for="item in conductores" :key="item.id" :value="item.id">{{ item.usuario?.name || `Conductor #${item.id}` }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="reporte-gasolinera" class="mb-1.5 block text-xs font-semibold text-slate-600">Gasolinera</label>
                        <select
                            id="reporte-gasolinera"
                            v-model="filters.gasolinera_id"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                            <option value="">Todas las gasolineras</option>
                            <option v-for="item in gasolineras" :key="item.id" :value="item.id">{{ item.nombre }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="reporte-vehiculo" class="mb-1.5 block text-xs font-semibold text-slate-600">Vehículo</label>
                        <select
                            id="reporte-vehiculo"
                            v-model="filters.vehiculo_id"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                            <option value="">Todos los vehículos</option>
                            <option v-for="item in vehiculos" :key="item.id" :value="item.id">{{ item.placa }} · {{ item.marca }} {{ item.modelo }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="reporte-estado" class="mb-1.5 block text-xs font-semibold text-slate-600">Estado</label>
                        <select
                            id="reporte-estado"
                            v-model="filters.estado"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 outline-none transition focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/10"
                        >
                            <option value="">Todos los estados</option>
                            <option v-for="estado in estados" :key="estado.value" :value="estado.value">{{ estado.label }}</option>
                        </select>
                    </div>
                </div>
            </section>

            <section class="grid gap-5 lg:grid-cols-3" aria-label="Indicadores principales">
                <article
                    v-for="card in primaryCards"
                    :key="card.label"
                    class="rounded-2xl border border-slate-200/70 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.04)]"
                >
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-semibold leading-5 text-slate-500">{{ card.label }}</p>
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" :class="card.accent">
                            <svg v-if="card.icon === 'currency'" viewBox="0 0 20 20" fill="none" class="h-4 w-4" aria-hidden="true">
                                <path d="M10 3v14m4-10c0-1.1-1.8-2-4-2S6 5.9 6 7s1.8 2 4 2 4 .9 4 2-1.8 2-4 2-4-.9-4-2" stroke="currentColor" stroke-linecap="round" stroke-width="1.4" />
                            </svg>
                            <svg v-else-if="card.icon === 'orders'" viewBox="0 0 20 20" fill="none" class="h-4 w-4" aria-hidden="true">
                                <path d="M5 3.5h10a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-11a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.4" />
                                <path d="M7 7h6M7 10h6m-6 3h3" stroke="currentColor" stroke-linecap="round" stroke-width="1.4" />
                            </svg>
                            <svg v-else viewBox="0 0 20 20" fill="none" class="h-4 w-4" aria-hidden="true">
                                <path d="M10 2.8 16 5v4.8c0 3.5-2.5 6.1-6 7.4-3.5-1.3-6-3.9-6-7.4V5l6-2.2Z" stroke="currentColor" stroke-linejoin="round" stroke-width="1.4" />
                                <path d="m7.2 9.8 1.8 1.8 3.8-4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" />
                            </svg>
                        </span>
                    </div>
                    <p class="mt-4 truncate text-2xl font-bold tracking-tight text-slate-900">{{ card.value }}</p>
                    <dl v-if="card.metrics" class="mt-4 space-y-2.5 border-t border-slate-100 pt-4">
                        <div
                            v-for="metric in card.metrics"
                            :key="metric.label"
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <dt class="text-slate-500">{{ metric.label }}</dt>
                            <dd class="font-semibold text-slate-800">{{ metric.value }}</dd>
                        </div>
                    </dl>
                    <p v-else class="mt-2 text-sm text-slate-500">{{ card.detail }}</p>
                </article>
            </section>

            <section class="space-y-4" aria-label="Resumen detallado del período">
                <header class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#6042A6]">Explorar</p>
                        <h2 class="mt-1 text-lg font-bold tracking-tight text-slate-900">Resumen por categoría</h2>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            aria-label="Tarjetas anteriores"
                            class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-xl font-semibold text-slate-700 shadow-sm transition hover:border-[#6042A6]/30 hover:bg-[#EEE7FA] hover:text-[#6042A6] disabled:cursor-not-allowed disabled:opacity-40"
                            :disabled="carouselCards.length === 0"
                            @click="previousCarouselPage"
                        >
                            ‹
                        </button>
                        <button
                            type="button"
                            aria-label="Tarjetas siguientes"
                            class="grid h-10 w-10 place-items-center rounded-full border border-slate-200 bg-white text-xl font-semibold text-slate-700 shadow-sm transition hover:border-[#6042A6]/30 hover:bg-[#EEE7FA] hover:text-[#6042A6] disabled:cursor-not-allowed disabled:opacity-40"
                            :disabled="carouselCards.length === 0"
                            @click="nextCarouselPage"
                        >
                            ›
                        </button>
                    </div>
                </header>

                <div v-if="visibleCarouselCards.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article
                        v-for="card in visibleCarouselCards"
                        :key="card.id"
                        class="min-w-0 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.04)]"
                    >
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#6042A6]">{{ card.category }}</p>
                        <h3 class="mt-2 truncate text-lg font-bold text-slate-900" :title="card.title">{{ card.title }}</h3>
                        <dl class="mt-5 space-y-3">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <dt class="text-slate-500">Órdenes</dt>
                                <dd class="font-semibold text-slate-800">{{ numberFormat(card.orders) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <dt class="text-slate-500">Monto</dt>
                                <dd class="font-semibold text-slate-800">{{ formatCurrency(card.amount) }}</dd>
                            </div>
                            <div v-if="card.gallons !== undefined" class="flex items-center justify-between gap-3 text-sm">
                                <dt class="text-slate-500">Galones estimados</dt>
                                <dd class="font-semibold text-slate-800">{{ numberFormat(card.gallons, 2) }}</dd>
                            </div>
                        </dl>
                    </article>
                </div>
                <p v-else class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-8 text-center text-sm text-slate-500">
                    No hay resúmenes para mostrar con los filtros seleccionados.
                </p>

                <nav v-if="carouselCards.length" class="flex justify-center gap-2" aria-label="Páginas del resumen">
                    <button
                        v-for="pageNumber in carouselPageCount"
                        :key="pageNumber"
                        type="button"
                        class="h-2.5 rounded-full transition-all"
                        :class="carouselPage === pageNumber - 1 ? 'w-7 bg-[#6042A6]' : 'w-2.5 bg-slate-300 hover:bg-slate-400'"
                        :aria-label="`Ir a la página ${pageNumber}`"
                        :aria-current="carouselPage === pageNumber - 1 ? 'page' : undefined"
                        @click="carouselPage = pageNumber - 1"
                    />
                </nav>
            </section>

            <section class="grid gap-5 xl:grid-cols-2">
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                    <div>
                        <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#6042A6]">Desglose</p>
                        <h2 class="mt-1 text-base font-bold tracking-tight text-slate-900">Consumo por combustible</h2>
                    </div>
                    <div class="mt-5 space-y-4">
                        <div v-for="fuel in fuelSummaries" :key="fuel.key" class="rounded-xl border border-slate-100 p-4">
                            <div class="flex items-center justify-between gap-3">
                                <span class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                    <span class="h-2.5 w-2.5 rounded-full" :class="fuel.color" />
                                    {{ fuel.label }}
                                </span>
                                <span class="text-xs font-semibold text-slate-500">{{ numberFormat(fuel.cantidad_ordenes) }} órdenes</span>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                                <div><p class="text-[10px] text-slate-400">Monto</p><p class="mt-1 font-semibold text-slate-800">{{ formatCurrency(fuel.monto_total) }}</p></div>
                                <div><p class="text-[10px] text-slate-400">Galones</p><p class="mt-1 font-semibold text-slate-800">{{ numberFormat(fuel.galones_total, 2) }}</p></div>
                                <div><p class="text-[10px] text-slate-400">Kilómetros</p><p class="mt-1 font-semibold text-slate-800">{{ numberFormat(fuel.km_total, 2) }}</p></div>
                                <div><p class="text-[10px] text-slate-400">Promedio/galón</p><p class="mt-1 font-semibold text-slate-800">{{ fuel.precio_promedio_galon == null ? '—' : formatCurrency(fuel.precio_promedio_galon) }}</p></div>
                            </div>
                        </div>
                        <p v-if="!por_combustible.length" class="py-3 text-center text-xs text-slate-400">No hay consumo registrado para los filtros seleccionados.</p>
                    </div>
                </article>

                <div class="grid gap-5">
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#6042A6]">Ranking</p>
                                <h2 class="mt-1 text-base font-bold tracking-tight text-slate-900">Por conductor</h2>
                            </div>
                            <span class="text-[10px] text-slate-400">Ordenado por monto</span>
                        </div>
                        <div v-if="top_conductores.length" class="mt-4 space-y-3">
                            <div v-for="(item, index) in top_conductores.slice(0, 5)" :key="item.id" class="flex items-center gap-3">
                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-[#EEE7FA] text-[10px] font-bold text-[#6042A6]">{{ index + 1 }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex justify-between gap-2 text-xs">
                                        <span class="truncate font-medium text-slate-700">{{ item.nombre || 'Conductor' }}</span>
                                        <span class="shrink-0 font-semibold text-slate-800">{{ formatCurrency(item.monto_total) }}</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-[#6042A6]" :style="{ width: rankWidth(item.monto_total, top_conductores) }" />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-4 py-4 text-center text-xs text-slate-400">Sin datos de conductores para este período.</p>
                    </article>

                    <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#6042A6]">Ranking</p>
                                <h2 class="mt-1 text-base font-bold tracking-tight text-slate-900">Por gasolinera</h2>
                            </div>
                            <span class="text-[10px] text-slate-400">Ordenado por monto</span>
                        </div>
                        <div v-if="top_gasolineras.length" class="mt-4 space-y-3">
                            <div v-for="(item, index) in top_gasolineras.slice(0, 5)" :key="item.id" class="flex items-center gap-3">
                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-[#EEE7FA] text-[10px] font-bold text-[#6042A6]">{{ index + 1 }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex justify-between gap-2 text-xs">
                                        <span class="truncate font-medium text-slate-700">{{ item.nombre || 'Gasolinera' }}</span>
                                        <span class="shrink-0 font-semibold text-slate-800">{{ formatCurrency(item.monto_total) }}</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-violet-400" :style="{ width: rankWidth(item.monto_total, top_gasolineras) }" />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-4 py-4 text-center text-xs text-slate-400">Sin datos de gasolineras para este período.</p>
                    </article>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white/95 shadow-[0_8px_30px_rgba(15,23,42,0.04)]">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div>
                        <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#6042A6]">Detalle</p>
                        <h2 class="mt-1 text-base font-bold tracking-tight text-slate-900">Órdenes del reporte</h2>
                        <p class="mt-1 text-xs text-slate-500">Órdenes que coinciden con los filtros aplicados.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a
                            :href="exportPdfUrl"
                            target="_blank"
                            rel="noopener"
                            class="rounded-lg border border-[#E5E0EB] px-3 py-2 text-xs font-semibold text-[#6042A6] transition hover:bg-[#EEE7FA]"
                        >
                            Descargar detalle PDF
                        </a>
                        <a
                            :href="exportExcelUrl"
                            class="rounded-lg border border-[#E5E0EB] px-3 py-2 text-xs font-semibold text-[#6042A6] transition hover:bg-[#EEE7FA]"
                        >
                            Exportar Excel
                        </a>
                    </div>
                </div>

                <div v-if="ordenes.data.length === 0" class="px-6 py-10 text-center text-sm text-slate-500">
                    No hay órdenes para los filtros seleccionados.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Orden</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Fecha</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Conductor</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Gasolinera</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Vehículo / destino</th>
                                <th class="px-5 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Galones estimados</th>
                                <th class="px-5 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Estado</th>
                                <th class="px-5 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Autorizado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="order in ordenes.data" :key="order.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <Link :href="`/ordenes/${order.id}`" class="text-xs font-bold text-[#6042A6] hover:underline">
                                        {{ order.numero_orden || `Orden #${order.id}` }}
                                    </Link>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-xs text-slate-500">{{ formatDate(order.fecha_asignacion) }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-xs text-slate-700">{{ order.conductor?.usuario?.name || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-xs text-slate-700">{{ order.gasolinera?.nombre || '—' }}</td>
                                <td class="max-w-56 truncate px-5 py-3.5 text-xs text-slate-600">{{ orderDestination(order) }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-xs font-semibold text-slate-800">
                                    {{ numberFormat((order.detalles || []).reduce((total, detail) => total + Number(detail.galones_estimados || 0), 0), 2) }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5"><StatusBadge :status="order.estado || 'pendiente'" /></td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-xs font-semibold text-slate-800">
                                    {{ formatCurrency((order.detalles || []).reduce((total, detail) => total + Number(detail.monto || 0), 0)) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-3">
                    <Pagination :links="ordenes.links || []" />
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
