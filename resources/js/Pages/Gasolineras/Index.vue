<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import QrCode from '@/Components/QrCode.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    gasolineras: {
        type: Object,
        required: true,
    },
    codigosQr: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const queryParams = new URLSearchParams(page.url.split('?')[1] || '');
const formVisible = ref(false);
const editingGasolinera = ref(null);
const qrGasolinera = ref(null);
const filters = reactive({
    buscar: queryParams.get('buscar') || '',
    estado: queryParams.get('estado') || '',
});
const hasFilters = computed(() => Boolean(filters.buscar || filters.estado));
const filteredGasolineras = computed(() => (props.gasolineras.data || []).filter((gasolinera) => {
    const search = filters.buscar.trim().toLocaleLowerCase();
    const text = `${gasolinera.nombre || ''} ${gasolinera.direccion || ''} ${gasolinera.codigo_qr || ''}`.toLocaleLowerCase();
    const isActive = gasolinera.activo === true || gasolinera.activo === 1 || gasolinera.activo === '1';

    return (!search || text.includes(search))
        && (!filters.estado || (filters.estado === 'activo' ? isActive : !isActive));
}));
let filterTimer;
const reloadFirstPage = () => {
    window.clearTimeout(filterTimer);
    const params = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => String(value || '').trim() !== ''),
    );
    params.page = 1;
    router.get('/gasolineras', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};
const scheduleFilterReload = () => {
    window.clearTimeout(filterTimer);
    filterTimer = window.setTimeout(reloadFirstPage, 300);
};
const clearFilters = () => {
    filters.buscar = '';
    filters.estado = '';
    reloadFirstPage();
};
const closeQrOnEscape = (event) => {
    if (event.key === 'Escape') qrGasolinera.value = null;
};
onMounted(() => window.addEventListener('keydown', closeQrOnEscape));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', closeQrOnEscape);
    window.clearTimeout(filterTimer);
});
const form = useForm({
    nombre: '',
    direccion: '',
    codigo_qr: '',
});

const normalizeQrSegment = (value) => value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
    .trim()
    .replace(/[^A-Z0-9]+/g, '-')
    .replace(/^-|-$/g, '');

const generateQrCode = () => {
    const nombre = normalizeQrSegment(form.nombre);
    if (!nombre) return '';

    const direccion = normalizeQrSegment(form.direccion);
    const prefix = ['QR', nombre, direccion].filter(Boolean).join('-');
    const existingCodes = new Set(props.codigosQr.map((codigo) => String(codigo).trim().toUpperCase()));
    let consecutivo = 1;
    let codigo;

    do {
        codigo = `${prefix}-${String(consecutivo).padStart(3, '0')}`;
        consecutivo += 1;
    } while (existingCodes.has(codigo));

    return codigo;
};

watch(
    [() => form.nombre, () => form.direccion],
    () => {
        if (!editingGasolinera.value) {
            form.codigo_qr = generateQrCode();
        }
    },
);

const closeForm = () => {
    formVisible.value = false;
    editingGasolinera.value = null;
    form.reset();
    form.clearErrors();
};

const createGasolinera = () => {
    editingGasolinera.value = null;
    form.reset();
    form.clearErrors();
    formVisible.value = true;
};

const editGasolinera = (gasolinera) => {
    editingGasolinera.value = gasolinera;
    form.clearErrors();
    form.nombre = gasolinera.nombre || '';
    form.direccion = gasolinera.direccion || '';
    form.codigo_qr = gasolinera.codigo_qr || '';
    formVisible.value = true;
};

const submitForm = () => {
    if (editingGasolinera.value) {
        form.put(`/gasolineras/${editingGasolinera.value.id}`, {
            preserveScroll: true,
            onSuccess: closeForm,
        });
        return;
    }

    form.post('/gasolineras', {
        preserveScroll: true,
        onSuccess: closeForm,
    });
};

const deleteGasolinera = (gasolinera) => {
    if (window.confirm(`¿Deseas desactivar la gasolinera ${gasolinera.nombre}?`)) {
        router.delete(`/gasolineras/${gasolinera.id}`, { preserveScroll: true });
    }
};
const isRecordActive = (gasolinera) => gasolinera.activo === true || gasolinera.activo === 1 || gasolinera.activo === '1';
const toggleGasolineraStatus = (gasolinera) => {
    if (isRecordActive(gasolinera)) {
        deleteGasolinera(gasolinera);
        return;
    }

    router.put(`/gasolineras/${gasolinera.id}`, { activo: true }, { preserveScroll: true });
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Gasolineras</h1>
                </div>
                <button
                    v-if="$page.props.can_operate"
                    type="button"
                    @click="createGasolinera"
                    class="rounded-lg bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#4E338E] focus:outline-none focus:ring-2 focus:ring-[#6042A6]/40"
                >
                    Nueva gasolinera
                </button>
            </header>

            <section class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[minmax(0,1fr)_16rem_auto]" aria-label="Filtros de gasolineras">
                <label class="text-sm font-semibold text-slate-600">
                    Buscar gasolinera
                    <input
                        v-model="filters.buscar"
                        type="search"
                        placeholder="Nombre, dirección o código QR"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-amber-500"
                        @input="scheduleFilterReload"
                    >
                </label>
                <label class="text-sm font-semibold text-slate-600">
                    Estado
                    <select
                        v-model="filters.estado"
                        class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-amber-500"
                        @change="reloadFirstPage"
                    >
                        <option value="">Todos</option>
                        <option value="activo">Activas</option>
                        <option value="inactivo">Inactivas</option>
                    </select>
                </label>
                <div class="flex items-end">
                    <button
                        v-if="hasFilters"
                        type="button"
                        class="w-full rounded-xl bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-300 sm:w-auto"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>
            </section>

            <section
                v-if="$page.props.can_operate && formVisible"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
            >
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ editingGasolinera ? 'Editar gasolinera' : 'Registrar gasolinera' }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">Completa los datos de la estación afiliada.</p>
                    </div>
                </div>

                <form @submit.prevent="submitForm" class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="gasolinera-nombre" class="mb-1.5 block text-sm font-medium text-slate-700">Nombre</label>
                        <input
                            id="gasolinera-nombre"
                            v-model="form.nombre"
                            type="text"
                            required
                            maxlength="100"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.nombre" class="mt-1 text-sm text-red-600">{{ form.errors.nombre }}</p>
                    </div>

                    <div>
                        <label for="gasolinera-direccion" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Dirección <span class="font-normal text-slate-500">(opcional)</span>
                        </label>
                        <input
                            id="gasolinera-direccion"
                            v-model="form.direccion"
                            type="text"
                            maxlength="255"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.direccion" class="mt-1 text-sm text-red-600">{{ form.errors.direccion }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="gasolinera-codigo-qr" class="mb-1.5 block text-sm font-medium text-slate-700">Código QR</label>
                        <input
                            id="gasolinera-codigo-qr"
                            v-model="form.codigo_qr"
                            type="text"
                            required
                            maxlength="100"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.codigo_qr" class="mt-1 text-sm text-red-600">{{ form.errors.codigo_qr }}</p>
                    </div>

                    <div class="flex items-center justify-end gap-3 sm:col-span-2">
                        <button
                            type="button"
                            @click="closeForm"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-lg bg-[#6042A6] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#4E338E] disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {{ form.processing ? 'Guardando...' : (editingGasolinera ? 'Guardar cambios' : 'Crear gasolinera') }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white/95 shadow-[0_8px_30px_rgba(15,23,42,0.04)]">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Nombre</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Dirección</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Código QR</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Estado</th>
                                <th v-if="$page.props.can_operate" scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-600">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="gasolinera in filteredGasolineras" :key="gasolinera.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-medium text-slate-900">{{ gasolinera.nombre }}</td>
                                <td class="px-5 py-4 text-sm text-slate-600">{{ gasolinera.direccion || '—' }}</td>
                                <td class="px-5 py-4 text-sm text-slate-600">
                                    <div class="flex flex-col items-start gap-2">
                                        <span class="max-w-56 break-all font-mono text-xs">{{ gasolinera.codigo_qr || 'Sin código QR' }}</span>
                                        <button
                                            v-if="gasolinera.codigo_qr"
                                            type="button"
                                            class="rounded-md bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200"
                                            @click="qrGasolinera = gasolinera"
                                        >
                                            Ver y descargar QR
                                        </button>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <StatusBadge :status="gasolinera.activo ? 'Activo' : 'Inactivo'" />
                                </td>
                                <td v-if="$page.props.can_operate" class="whitespace-nowrap px-5 py-4 text-right">
                                    <div class="flex justify-end gap-3">
                                        <button
                                            type="button"
                                            @click="editGasolinera(gasolinera)"
                                            class="purple-outline-action rounded-lg px-3 py-2 text-xs font-semibold transition"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            role="switch"
                                            :aria-checked="isRecordActive(gasolinera)"
                                            :aria-label="`${isRecordActive(gasolinera) ? 'Desactivar' : 'Activar'} gasolinera ${gasolinera.nombre}`"
                                            @click="toggleGasolineraStatus(gasolinera)"
                                            class="inline-flex items-center gap-2 rounded-full text-xs font-medium text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40"
                                        >
                                            <span
                                                class="relative h-6 w-11 rounded-full transition-colors duration-200"
                                                :class="isRecordActive(gasolinera) ? 'bg-[#6042A6]' : 'bg-slate-300'"
                                            >
                                                <span
                                                    class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform duration-200"
                                                    :class="isRecordActive(gasolinera) ? 'translate-x-5' : 'translate-x-0.5'"
                                                />
                                            </span>
                                            {{ isRecordActive(gasolinera) ? 'Activo' : 'Inactivo' }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredGasolineras.length === 0">
                                <td :colspan="$page.props.can_operate ? 5 : 4" class="px-5 py-10 text-center text-sm text-slate-500">
                                    {{ gasolineras.data.length === 0 ? 'No hay gasolineras registradas.' : 'No hay gasolineras que coincidan con los filtros.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-200 px-5 py-3">
                    <Pagination :links="gasolineras.links" />
                </div>
            </section>
        </section>
        <Transition name="modal">
        <div
            v-if="qrGasolinera"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="gasolinera-qr-title"
            @click.self="qrGasolinera = null"
        >
            <section class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h2 id="gasolinera-qr-title" class="text-lg font-bold text-slate-900">Código QR</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ qrGasolinera.nombre }}</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-100"
                        @click="qrGasolinera = null"
                    >
                        Cerrar
                    </button>
                </div>
                <QrCode
                    :value="qrGasolinera.codigo_qr"
                    :alt="`Código QR de ${qrGasolinera.nombre}`"
                    :filename="`codigo-qr-${qrGasolinera.id}.png`"
                />
                <p class="mt-3 break-all rounded-lg bg-slate-50 p-3 text-center font-mono text-xs text-slate-600">
                    {{ qrGasolinera.codigo_qr }}
                </p>
            </section>
        </div>
        </Transition>
    </AuthenticatedLayout>
</template>
