<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    precios: { type: [Object, Array], default: () => [] },
    historial: { type: [Object, Array], default: null },
    precios_vigentes: { type: Array, default: () => [] },
    ultima_vigencia: { type: String, default: null },
    ejecuciones: { type: Array, default: () => [] },
    revisiones: { type: Array, default: () => [] },
    filtros: { type: Object, default: () => ({}) },
    puede_editar: { type: Boolean, default: false },
    correccion_disponible: { type: Boolean, default: false },
});

const filters = reactive({
    ciudad: props.filtros.ciudad || '',
    combustible: props.filtros.combustible || '',
});
const historial = computed(() => props.historial ?? props.precios);
const historialPlano = computed(() => Array.isArray(historial.value));
const perPage = 10;
const currentPage = ref(1);
const historyRecords = computed(() => {
    const rows = historialPlano.value ? historial.value : (historial.value?.data || []);
    if (!historialPlano.value) return rows;

    return rows.filter((price) => (!filters.ciudad || price.ciudad === filters.ciudad)
        && (!filters.combustible || price.combustible === filters.combustible));
});
const visibleHistoryRecords = computed(() => {
    if (!historialPlano.value) return historyRecords.value;
    const start = (currentPage.value - 1) * perPage;
    return historyRecords.value.slice(start, start + perPage);
});
const localPageCount = computed(() => Math.ceil(historyRecords.value.length / perPage));
const localPageNumbers = computed(() => Array.from(
    { length: localPageCount.value },
    (_, index) => index + 1,
));
const editingPrice = ref(null);
const form = useForm({ precio: '', motivo: '' });
const fuelTypes = [
    { value: 'regular', label: 'Regular' },
    { value: 'super', label: 'Súper' },
    { value: 'diesel', label: 'Diésel' },
];
const cities = [
    { value: 'tegucigalpa', label: 'Tegucigalpa' },
    { value: 'san_pedro_sula', label: 'San Pedro Sula' },
];
const latestPrices = computed(() => props.precios_vigentes
    .filter((price) => price.vigente_desde === props.ultima_vigencia));
const correctionCount = computed(() => props.revisiones.length);
const latestExecution = computed(() => props.ejecuciones[0] || null);

watch(filters, (value) => {
    currentPage.value = 1;
    const cleanedParams = Object.fromEntries(
        Object.entries(value).filter(([, item]) => String(item || '').trim() !== ''),
    );
    cleanedParams.page = 1;
    router.get(route('web.combustibles.index'), cleanedParams, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
});
watch(() => props.filtros, (value) => {
    filters.ciudad = value.ciudad || '';
    filters.combustible = value.combustible || '';
}, { deep: true });

const numberFormat = (value) => new Intl.NumberFormat('es-HN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
}).format(Number(value) || 0);
const formatCurrency = (value) => `L ${numberFormat(value)}`;
const formatDate = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};
const fuelLabel = (value) => fuelTypes.find((fuel) => fuel.value === value)?.label || 'No disponible';
const cityLabel = (value) => cities.find((city) => city.value === value)?.label || value || '—';
const canCorrect = (price) => props.correccion_disponible && props.puede_editar
    && price.vigente_desde === props.ultima_vigencia;

const openCorrection = (price) => {
    editingPrice.value = price;
    form.clearErrors();
    form.precio = price.precio;
    form.motivo = '';
};
const closeCorrection = () => {
    editingPrice.value = null;
    form.reset();
    form.clearErrors();
};
const submitCorrection = () => {
    if (!editingPrice.value) return;
    form.put(`/combustibles/${editingPrice.value.id}`, {
        preserveScroll: true,
        onSuccess: closeCorrection,
    });
};
</script>

<template>
    <AuthenticatedLayout>
        <div class="space-y-6">
            <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <span class="inline-flex rounded-full bg-[#EEE7FA] px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-[#6042A6]">Gestión de precios</span>
                    <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Tarifas de combustibles</h1>
                    <p class="mt-1.5 text-sm text-slate-500">Historial de precios oficiales y estado de revisión automática.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs">
                    <span class="text-slate-500">Vigencia más reciente</span>
                    <span class="ml-2 font-semibold text-slate-800">{{ formatDate(ultima_vigencia) }}</span>
                </div>
            </header>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Tarifas vigentes</p>
                    <p class="mt-3 text-2xl font-bold text-slate-900">{{ latestPrices.length }}</p>
                    <p class="mt-1 text-[10px] text-slate-400">Visibles con los filtros actuales</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Ejecuciones recientes</p>
                    <p class="mt-3 text-2xl font-bold text-slate-900">{{ ejecuciones.length }}</p>
                    <p class="mt-1 text-[10px] text-slate-400">Últimas ejecuciones del scraper</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Resultado más reciente</p>
                    <div class="mt-3">
                        <StatusBadge v-if="latestExecution" :status="latestExecution.resultado" />
                        <span v-else class="text-sm font-semibold text-slate-400">Sin ejecuciones</span>
                    </div>
                    <p class="mt-2 text-[10px] text-slate-400">{{ latestExecution ? formatDate(latestExecution.ejecutado_en) : '—' }}</p>
                </article>
                <article class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 shadow-sm">
                    <p class="text-xs font-medium text-amber-800">Alertas para revisión</p>
                    <p class="mt-3 text-2xl font-bold text-amber-900">{{ correctionCount }}</p>
                    <p class="mt-1 text-[10px] text-amber-700">Imágenes pendientes de validación</p>
                </article>
            </section>

            <div v-if="!correccion_disponible" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                La API de Railway aún no habilita la corrección manual de tarifas; los precios mostrados son de solo lectura.
            </div>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="price in latestPrices" :key="price.id" class="rounded-2xl border border-[#E5E0EB]/80 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold text-[#6042A6]">{{ cityLabel(price.ciudad) }}</p>
                            <h2 class="mt-1 text-sm font-bold text-slate-800">{{ fuelLabel(price.combustible) }}</h2>
                        </div>
                        <StatusBadge :status="price.estado" />
                    </div>
                    <p class="mt-4 text-2xl font-bold tracking-tight text-slate-900">{{ formatCurrency(price.precio) }} <span class="text-xs font-medium text-slate-400">/ galón</span></p>
                    <div class="mt-3 flex items-center justify-between text-[10px] text-slate-500">
                        <span>Vigente desde {{ formatDate(price.vigente_desde) }}</span>
                        <span :class="Number(price.variacion) > 0 ? 'text-rose-600' : Number(price.variacion) < 0 ? 'text-emerald-600' : ''">
                            {{ Number(price.variacion) > 0 ? '+' : '' }}{{ formatCurrency(price.variacion) }}
                        </span>
                    </div>
                    <button
                        v-if="canCorrect(price)"
                        type="button"
                        class="mt-4 w-full rounded-lg border border-[#6042A6]/20 bg-[#EEE7FA]/50 px-3 py-2 text-xs font-semibold text-[#6042A6] transition hover:bg-[#EEE7FA]"
                        @click="openCorrection(price)"
                    >
                        Corregir tarifa (admin)
                    </button>
                </article>
                <div v-if="latestPrices.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 sm:col-span-2 xl:col-span-3">
                    No hay tarifas para la vigencia más reciente con estos filtros.
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Historial de tarifas</h2>
                        <p class="mt-1 text-xs text-slate-500">Filtra por ciudad o tipo de combustible.</p>
                    </div>
                    <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-[#6042A6] hover:bg-[#EEE7FA]" @click="filters.ciudad = ''; filters.combustible = ''">
                        Limpiar filtros
                    </button>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs font-semibold text-slate-600">Ciudad
                        <select v-model="filters.ciudad" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                            <option value="">Todas las ciudades</option>
                            <option v-for="city in cities" :key="city.value" :value="city.value">{{ city.label }}</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Combustible
                        <select v-model="filters.combustible" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                            <option value="">Todos los combustibles</option>
                            <option v-for="fuel in fuelTypes" :key="fuel.value" :value="fuel.value">{{ fuel.label }}</option>
                        </select>
                    </label>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Vigencia</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Ciudad</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Combustible</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Precio</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Variación</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Fuente / estado</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="price in visibleHistoryRecords" :key="price.id" class="hover:bg-slate-50/70">
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-600">{{ formatDate(price.vigente_desde) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-slate-700">{{ cityLabel(price.ciudad) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs font-medium text-slate-800">{{ fuelLabel(price.combustible) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right text-xs font-semibold text-slate-800">{{ formatCurrency(price.precio) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right text-xs text-slate-600">{{ price.variacion == null ? '—' : `${Number(price.variacion) > 0 ? '+' : ''}${formatCurrency(price.variacion)}` }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    <p class="text-[10px] text-slate-500">{{ price.fuente || '—' }}</p>
                                    <StatusBadge :status="price.estado" />
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                    <button v-if="canCorrect(price)" type="button" class="rounded-lg px-2.5 py-1.5 text-[10px] font-semibold text-[#6042A6] hover:bg-[#EEE7FA]" @click="openCorrection(price)">Corregir</button>
                                    <span v-else class="text-[10px] text-slate-300">—</span>
                                </td>
                            </tr>
                            <tr v-if="visibleHistoryRecords.length === 0">
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">No hay tarifas registradas para estos filtros.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-1 pt-3">
                    <Pagination v-if="!historialPlano" :links="historial.links" />
                    <nav
                        v-else-if="localPageCount > 1"
                        class="mt-4 flex flex-wrap items-center justify-center gap-1"
                        aria-label="Paginación del historial de tarifas"
                    >
                        <button
                            type="button"
                            :disabled="currentPage === 1"
                            class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            @click="currentPage = Math.max(1, currentPage - 1)"
                        >
                            Anterior
                        </button>
                        <button
                            v-for="number in localPageNumbers"
                            :key="number"
                            type="button"
                            class="min-w-10 rounded-lg border px-3 py-2 text-sm transition"
                            :class="currentPage === number ? 'border-[#6042A6] bg-[#6042A6] font-semibold text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                            :aria-current="currentPage === number ? 'page' : undefined"
                            @click="currentPage = number"
                        >
                            {{ number }}
                        </button>
                        <button
                            type="button"
                            :disabled="currentPage === localPageCount"
                            class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            @click="currentPage = Math.min(localPageCount, currentPage + 1)"
                        >
                            Siguiente
                        </button>
                    </nav>
                </div>
            </section>

            <section class="grid gap-5 xl:grid-cols-2">
                <article class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-900">Ejecuciones del scraper</h2>
                        <p class="mt-1 text-xs text-slate-500">Últimas {{ ejecuciones.length }} ejecuciones reportadas.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <div v-for="execution in ejecuciones" :key="execution.id" class="flex items-start justify-between gap-4 px-5 py-3.5">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">{{ execution.fuente || 'Scraper' }} · {{ formatDate(execution.ejecutado_en) }}</p>
                                <p class="mt-1 text-[10px] text-slate-500">{{ execution.detalle || 'Sin detalle adicional.' }}</p>
                            </div>
                            <StatusBadge :status="execution.resultado" />
                        </div>
                        <p v-if="!ejecuciones.length" class="px-5 py-8 text-center text-xs text-slate-400">Aún no hay ejecuciones registradas.</p>
                    </div>
                </article>
                <article class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
                    <div class="border-b border-amber-100 bg-amber-50/70 px-5 py-4">
                        <h2 class="text-base font-bold text-amber-950">Imágenes para revisión</h2>
                        <p class="mt-1 text-xs text-amber-800">Alertas de reconocimiento de tarifas.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <div v-for="(image, index) in revisiones" :key="image.sha256 || index" class="flex items-start justify-between gap-4 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-slate-800">{{ image.fuente || 'Fuente sin identificar' }} · {{ formatDate(image.vigente_desde) }}</p>
                                <p class="mt-1 text-[10px] text-slate-500">{{ image.motivo || 'Requiere validación manual' }}</p>
                            </div>
                            <StatusBadge :status="image.estado" />
                        </div>
                        <p v-if="!revisiones.length" class="px-5 py-8 text-center text-xs text-slate-400">No hay alertas pendientes de revisión.</p>
                    </div>
                </article>
            </section>
        </div>

        <div v-if="editingPrice" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/55 p-4" @click.self="closeCorrection">
            <section class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="price-correction-title">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[#6042A6]">Corrección auditada · Admin</p>
                        <h2 id="price-correction-title" class="mt-1 text-lg font-bold text-slate-900">Corregir tarifa vigente</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ fuelLabel(editingPrice.combustible) }} · {{ cityLabel(editingPrice.ciudad) }}</p>
                    </div>
                    <button type="button" class="rounded-lg px-2 py-1 text-slate-400 hover:bg-slate-100" aria-label="Cerrar" @click="closeCorrection">✕</button>
                </div>
                <form class="mt-5 space-y-4" @submit.prevent="submitCorrection">
                    <label class="block text-xs font-semibold text-slate-600">Nuevo precio (L por galón)
                        <input v-model="form.precio" type="number" min="0.01" max="99999999.99" step="0.01" required class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                    </label>
                    <p v-if="form.errors.precio" class="text-xs text-rose-600">{{ form.errors.precio }}</p>
                    <label class="block text-xs font-semibold text-slate-600">Motivo obligatorio
                        <textarea v-model="form.motivo" rows="4" minlength="3" maxlength="1000" required class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]" />
                    </label>
                    <p v-if="form.errors.motivo" class="text-xs text-rose-600">{{ form.errors.motivo }}</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-semibold text-slate-600" @click="closeCorrection">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#342052] disabled:opacity-50">Guardar corrección</button>
                    </div>
                </form>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
