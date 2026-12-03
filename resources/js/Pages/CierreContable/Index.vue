<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    detalles: { type: Object, required: true },
    filtros: { type: Object, default: () => ({}) },
    resumen: { type: Object, default: () => ({}) },
    puede_cerrar: { type: Boolean, default: false },
    puede_reabrir: { type: Boolean, default: false },
    api_disponible: { type: Boolean, default: false },
});

const page = usePage();
const filters = reactive({
    estado: props.filtros.estado || '',
    desde: new URLSearchParams(page.url.split('?')[1] || '').get('desde') || '',
    hasta: new URLSearchParams(page.url.split('?')[1] || '').get('hasta') || '',
    conductor: new URLSearchParams(page.url.split('?')[1] || '').get('conductor') || '',
    gasolinera: new URLSearchParams(page.url.split('?')[1] || '').get('gasolinera') || '',
});
const editingDetail = ref(null);
const reopeningDetail = ref(null);
const amountForm = useForm({ monto_real: '', motivo_diferencia: '' });
const reopenForm = useForm({ motivo: '' });
const saving = ref(false);

const visibleDetails = computed(() => (props.detalles.data || []).filter((detail) => {
    const order = detail.orden || {};
    const conductor = order.conductor?.usuario?.name || '';
    const station = order.gasolinera?.nombre || '';
    const date = String(order.fecha_asignacion || order.created_at || '').slice(0, 10);

    return (!filters.conductor || conductor.toLocaleLowerCase('es').includes(filters.conductor.toLocaleLowerCase('es')))
        && (!filters.gasolinera || station.toLocaleLowerCase('es').includes(filters.gasolinera.toLocaleLowerCase('es')))
        && (!filters.desde || date >= filters.desde)
        && (!filters.hasta || date <= filters.hasta);
}));

const pageAmounts = computed(() => visibleDetails.value.reduce((totals, detail) => {
    totals.authorized += Number(detail.monto || 0);
    if (detail.conciliacion?.estado === 'cerrada') {
        totals.authorizedClosed += Number(detail.monto || 0);
        totals.actual += Number(detail.conciliacion.monto_real || 0);
    }
    return totals;
}, { authorized: 0, authorizedClosed: 0, actual: 0 }));

const pageDifference = computed(() => pageAmounts.value.actual - pageAmounts.value.authorizedClosed);
const activeFilterCount = computed(() => Object.values(filters).filter(Boolean).length);

watch(filters, () => {
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value));
    router.get('/cierre-contable', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
});

watch(() => props.filtros.estado, (value) => {
    filters.estado = value || '';
});

const clearFilters = () => {
    Object.keys(filters).forEach((key) => { filters[key] = ''; });
};

const formatCurrency = (value) => `L ${new Intl.NumberFormat('es-HN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
}).format(Number(value) || 0)}`;

const formatDate = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? '—'
        : new Intl.DateTimeFormat('es-HN', { dateStyle: 'medium', timeZone: 'America/Tegucigalpa' }).format(date);
};

const hasEvidence = (detail, type) => (detail.evidencias || []).some((evidence) => evidence.tipo === type);

const startAccounting = (detail) => {
    editingDetail.value = detail;
    amountForm.clearErrors();
    amountForm.monto_real = detail.conciliacion?.monto_real ?? detail.monto ?? '';
    amountForm.motivo_diferencia = detail.conciliacion?.motivo_diferencia || '';
};

const closeAccounting = () => {
    editingDetail.value = null;
    amountForm.reset();
    amountForm.clearErrors();
};

const submitAmount = (alsoClose = false) => {
    if (!editingDetail.value) return;
    const detail = editingDetail.value;
    const delta = Math.abs(Number(amountForm.monto_real) - Number(detail.monto || 0));
    if (delta > 0 && !amountForm.motivo_diferencia.trim()) {
        amountForm.setError('motivo_diferencia', 'Indica el motivo de la diferencia con el monto autorizado.');
        return;
    }

    saving.value = alsoClose;
    amountForm.put(`/cierre-contable/detalles/${detail.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            if (alsoClose) {
                router.post(`/cierre-contable/detalles/${detail.id}/cerrar`, {}, {
                    preserveScroll: true,
                    onFinish: () => { saving.value = false; closeAccounting(); },
                });
            } else {
                closeAccounting();
            }
        },
        onError: () => { saving.value = false; },
    });
};

const startReopen = (detail) => {
    reopeningDetail.value = detail;
    reopenForm.reset();
    reopenForm.clearErrors();
};

const submitReopen = () => {
    if (!reopeningDetail.value) return;
    reopenForm.post(`/cierre-contable/detalles/${reopeningDetail.value.id}/reabrir`, {
        preserveScroll: true,
        onSuccess: () => { reopeningDetail.value = null; reopenForm.reset(); },
    });
};
</script>

<template>
    <AuthenticatedLayout>
        <div class="space-y-6">
            <header>
                <span class="inline-flex rounded-full bg-[#EEE7FA] px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-[#6042A6]">Conciliación financiera</span>
                <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Cierre contable</h1>
                <p class="mt-1.5 text-sm text-slate-500">Verifica facturas y evidencias antes de cerrar cada detalle completado.</p>
            </header>

            <div v-if="!api_disponible" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                Railway aún no publica endpoints de cierre contable. No se cargarán ni modificarán datos locales.
            </div>

            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Pendientes de conciliar</p>
                    <p class="mt-3 text-2xl font-bold text-amber-700">{{ resumen.pendientes || 0 }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Cierres completados</p>
                    <p class="mt-3 text-2xl font-bold text-emerald-700">{{ resumen.cerradas || 0 }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Autorizado (página visible)</p>
                    <p class="mt-3 text-2xl font-bold text-slate-900">{{ formatCurrency(pageAmounts.authorized) }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Real facturado (cerrados visibles)</p>
                    <p class="mt-3 text-2xl font-bold text-slate-900">{{ formatCurrency(pageAmounts.actual) }}</p>
                    <p class="mt-1 text-[10px] text-slate-400">Total global cerrado: {{ formatCurrency(resumen.monto_contabilizado) }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">Diferencia neta (página visible)</p>
                    <p class="mt-3 text-2xl font-bold" :class="pageDifference > 0 ? 'text-rose-700' : 'text-slate-900'">
                        {{ formatCurrency(pageDifference) }}
                    </p>
                    <p class="mt-1 text-[10px] text-slate-400">Monto real cerrado menos monto autorizado visible.</p>
                </article>
            </section>

            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Filtros</h2>
                        <p class="mt-1 text-[11px] text-slate-500">Estado filtra el listado en el servidor; fecha, conductor y gasolinera acotan la página visible.</p>
                    </div>
                    <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-[#6042A6] hover:bg-[#EEE7FA]" @click="clearFilters">
                        Limpiar ({{ activeFilterCount }})
                    </button>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <label class="text-xs font-semibold text-slate-600">Estado de conciliación
                        <select v-model="filters.estado" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                            <option value="">Pendientes y cerradas</option>
                            <option value="pendiente">Pendiente</option>
                            <option value="cerrada">Cerrada</option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Desde
                        <input v-model="filters.desde" type="date" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Hasta
                        <input v-model="filters.hasta" type="date" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Conductor (página)
                        <input v-model="filters.conductor" type="search" placeholder="Buscar conductor" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Gasolinera (página)
                        <input v-model="filters.gasolinera" type="search" placeholder="Buscar gasolinera" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-normal outline-none focus:border-[#6042A6]">
                    </label>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-base font-bold text-slate-900">Detalles de órdenes completadas</h2>
                    <p class="mt-1 text-xs text-slate-500">Las cuatro evidencias son obligatorias para cerrar una conciliación.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Orden / destino</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Conductor / estación</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Autorizado</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Real factura</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Evidencias</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold uppercase tracking-wide text-slate-500">Conciliación</th>
                                <th class="px-4 py-3 text-right text-[10px] font-bold uppercase tracking-wide text-slate-500">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="detail in visibleDetails" :key="detail.id" class="align-top hover:bg-slate-50/70">
                                <td class="min-w-40 px-4 py-4">
                                    <Link :href="`/ordenes/${detail.orden?.id}`" class="text-xs font-bold text-[#6042A6] hover:underline">{{ detail.orden?.numero_orden || `Orden #${detail.orden?.id}` }}</Link>
                                    <p class="mt-1 text-xs text-slate-700">{{ detail.vehiculo?.placa || detail.descripcion_mgp || detail.tipo_destino || '—' }}</p>
                                    <p class="mt-1 text-[10px] text-slate-400">{{ formatDate(detail.orden?.fecha_asignacion) }}</p>
                                </td>
                                <td class="min-w-40 px-4 py-4 text-xs text-slate-700">
                                    <p>{{ detail.orden?.conductor?.usuario?.name || '—' }}</p>
                                    <p class="mt-1 text-[10px] text-slate-400">{{ detail.orden?.gasolinera?.nombre || '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-xs font-semibold text-slate-800">{{ formatCurrency(detail.monto) }}</td>
                                <td class="whitespace-nowrap px-4 py-4 text-right text-xs font-semibold text-slate-800">{{ detail.conciliacion?.monto_real == null ? '—' : formatCurrency(detail.conciliacion.monto_real) }}</td>
                                <td class="min-w-52 px-4 py-4">
                                    <div class="flex flex-wrap gap-1.5">
                                        <template v-for="type in ['bomba', 'tablero', 'tanque', 'factura']" :key="type">
                                            <a
                                                v-if="hasEvidence(detail, type)"
                                                :href="`/evidencias/${detail.evidencias.find((evidence) => evidence.tipo === type).id}`"
                                                target="_blank"
                                                rel="noopener"
                                                class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-1 text-[10px] font-semibold capitalize text-emerald-700"
                                            >
                                                {{ type }}
                                            </a>
                                            <span v-else class="rounded-md border border-rose-100 bg-rose-50 px-2 py-1 text-[10px] font-medium capitalize text-rose-500">{{ type }}</span>
                                        </template>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4">
                                    <StatusBadge :status="detail.conciliacion?.estado || 'pendiente'" />
                                    <p v-if="detail.conciliacion?.motivo_diferencia" class="mt-1 max-w-36 whitespace-normal text-[10px] text-slate-500" :title="detail.conciliacion.motivo_diferencia">
                                        Motivo: {{ detail.conciliacion.motivo_diferencia }}
                                    </p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right">
                                    <div class="flex flex-col items-end gap-1.5">
                                        <button
                                            v-if="puede_cerrar && detail.conciliacion?.estado !== 'cerrada'"
                                            type="button"
                                            class="rounded-lg bg-[#6042A6] px-3 py-2 text-[10px] font-semibold text-white hover:bg-[#342052]"
                                            @click="startAccounting(detail)"
                                        >
                                            {{ detail.conciliacion?.monto_real == null ? 'Registrar factura' : 'Revisar / cerrar' }}
                                        </button>
                                        <button
                                            v-if="puede_reabrir && detail.conciliacion?.estado === 'cerrada'"
                                            type="button"
                                            class="rounded-lg border border-rose-200 px-3 py-2 text-[10px] font-semibold text-rose-700 hover:bg-rose-50"
                                            @click="startReopen(detail)"
                                        >
                                            Reabrir
                                        </button>
                                        <span v-if="detail.conciliacion?.cerrador" class="text-[9px] text-slate-400">Cerró: {{ detail.conciliacion.cerrador.name }}</span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="visibleDetails.length === 0">
                                <td colspan="7" class="px-5 py-12 text-center text-sm text-slate-500">No hay detalles que coincidan con los filtros de esta página.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-3"><Pagination :links="detalles.links || []" /></div>
            </section>
        </div>

        <Transition name="modal">
        <div v-if="editingDetail" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/55 p-4" @click.self="closeAccounting">
            <section class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="accounting-title">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[#6042A6]">Contabilidad</p>
                        <h2 id="accounting-title" class="mt-1 text-lg font-bold text-slate-900">Registrar factura real</h2>
                        <p class="mt-1 text-xs text-slate-500">Autorizado: {{ formatCurrency(editingDetail.monto) }}</p>
                    </div>
                    <button type="button" class="rounded-lg px-2 py-1 text-slate-400 hover:bg-slate-100" aria-label="Cerrar" @click="closeAccounting">✕</button>
                </div>
                <form class="mt-5 space-y-4" @submit.prevent="submitAmount(false)">
                    <label class="block text-xs font-semibold text-slate-600">Importe real facturado (L)
                        <input v-model="amountForm.monto_real" type="number" min="0" max="99999999.99" step="0.01" required class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                    </label>
                    <label class="block text-xs font-semibold text-slate-600">Motivo de diferencia <span class="font-normal text-slate-400">(obligatorio si difiere del autorizado)</span>
                        <textarea v-model="amountForm.motivo_diferencia" rows="3" maxlength="1000" class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]" />
                    </label>
                    <p v-if="amountForm.errors.monto_real" class="text-xs text-rose-600">{{ amountForm.errors.monto_real }}</p>
                    <p v-if="amountForm.errors.motivo_diferencia" class="text-xs text-rose-600">{{ amountForm.errors.motivo_diferencia }}</p>
                    <div v-if="!['bomba', 'tablero', 'tanque', 'factura'].every((type) => hasEvidence(editingDetail, type))" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        Faltan evidencias obligatorias. Podrás guardar el importe, pero no cerrar hasta completar las cuatro fotografías.
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 pt-1">
                        <button type="button" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-50" @click="closeAccounting">Cancelar</button>
                        <button type="submit" :disabled="amountForm.processing" class="rounded-xl border border-[#6042A6] px-4 py-2.5 text-xs font-semibold text-[#6042A6] disabled:opacity-50">Guardar importe</button>
                        <button
                            type="button"
                            :disabled="amountForm.processing || saving || !['bomba', 'tablero', 'tanque', 'factura'].every((type) => hasEvidence(editingDetail, type))"
                            class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#342052] disabled:cursor-not-allowed disabled:opacity-50"
                            @click="submitAmount(true)"
                        >
                            Guardar y cerrar
                        </button>
                    </div>
                </form>
            </section>
        </div>
        </Transition>

        <Transition name="modal">
        <div v-if="reopeningDetail" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/55 p-4" @click.self="reopeningDetail = null">
            <section class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="reopen-title">
                <p class="text-[10px] font-bold uppercase tracking-wider text-rose-600">Acción administrativa auditada</p>
                <h2 id="reopen-title" class="mt-1 text-lg font-bold text-slate-900">Reabrir conciliación</h2>
                <p class="mt-1 text-xs text-slate-500">{{ reopeningDetail.orden?.numero_orden || `Detalle #${reopeningDetail.id}` }}</p>
                <form class="mt-5 space-y-4" @submit.prevent="submitReopen">
                    <label class="block text-xs font-semibold text-slate-600">Motivo de reapertura (mínimo 3 caracteres)
                        <textarea v-model="reopenForm.motivo" rows="4" minlength="3" maxlength="1000" required class="mt-1.5 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]" />
                    </label>
                    <p v-if="reopenForm.errors.motivo" class="text-xs text-rose-600">{{ reopenForm.errors.motivo }}</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-semibold text-slate-600" @click="reopeningDetail = null">Cancelar</button>
                        <button type="submit" :disabled="reopenForm.processing" class="rounded-xl bg-rose-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50">Confirmar reapertura</button>
                    </div>
                </form>
            </section>
        </div>
        </Transition>
    </AuthenticatedLayout>
</template>
