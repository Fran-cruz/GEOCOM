<script setup>
import { useForm, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { hideBrokenImage, mediaUrl } from '@/utils/mediaUrl';

const props = defineProps({
    vehiculos: {
        type: Object,
        required: true,
    },
    filtros: { type: Object, default: () => ({}) },
});

const page = usePage();
const filters = reactive({
    placa: props.filtros.placa || '',
    buscar: props.filtros.buscar || '',
    tipo_combustible: props.filtros.tipo_combustible || '',
    activo: props.filtros.activo ?? '',
});
const perPage = 10;
const currentPage = ref(1);
const filteredVehiculos = computed(() => {
    const plateSearch = filters.placa.trim().toLocaleLowerCase();
    const textSearch = filters.buscar.trim().toLocaleLowerCase();

    return (props.vehiculos.data || []).filter((vehiculo) => {
        const plate = String(vehiculo.placa || '').toLocaleLowerCase();
        const details = `${vehiculo.marca || ''} ${vehiculo.modelo || ''}`.toLocaleLowerCase();
        const isActive = vehiculo.activo === true || vehiculo.activo === 1 || vehiculo.activo === '1';

        return (!plateSearch || plate.includes(plateSearch))
            && (!textSearch || details.includes(textSearch))
            && (!filters.tipo_combustible || vehiculo.tipo_combustible === filters.tipo_combustible)
            && (!filters.activo || (filters.activo === '1' ? isActive : !isActive));
    });
});
const paginatedVehiculos = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return filteredVehiculos.value.slice(start, start + perPage);
});
const pageCount = computed(() => Math.ceil(filteredVehiculos.value.length / perPage));
const pageNumbers = computed(() => Array.from({ length: pageCount.value }, (_, index) => index + 1));
const hasFilters = computed(() => Object.values(filters).some((value) => String(value || '').trim() !== ''));
let filterTimer;
watch(filters, (values) => {
    currentPage.value = 1;
    window.clearTimeout(filterTimer);
    filterTimer = window.setTimeout(() => {
        const query = Object.fromEntries(
            Object.entries(values).filter(([, value]) => String(value || '').trim() !== ''),
        );
        query.page = 1;
        router.get('/vehiculos', query, { preserveState: true, preserveScroll: true, replace: true });
    }, 250);
});
onBeforeUnmount(() => window.clearTimeout(filterTimer));
onMounted(() => window.addEventListener('keydown', closePhotoPreviewOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closePhotoPreviewOnEscape));

const photoPreview = ref(null);
const formPhotoPreview = ref('');
let formPhotoObjectUrl = '';
const unavailablePhotos = ref(new Set());
const photoUrl = (vehiculo) => {
    const path = vehiculo.foto_url || vehiculo.foto_ruta;
    if (!path) return '';
    if (/^https?:\/\//i.test(path) || /^\/vehiculos\/\d+\/foto(?:\?|$)/.test(path)) return path;
    return mediaUrl(path, page.props.server_url);
};
const photoAvailable = (vehiculo) => Boolean(photoUrl(vehiculo))
    && !unavailablePhotos.value.has(String(vehiculo.id));
const hideVehiclePhoto = (event, vehiculo) => {
    hideBrokenImage(event);
    unavailablePhotos.value.add(String(vehiculo.id));
};
const closePhotoPreviewOnEscape = (event) => {
    if (event.key === 'Escape') photoPreview.value = null;
};
const formVisible = ref(false);
const editingVehiculo = ref(null);
const form = useForm({
    placa: '',
    marca: '',
    modelo: '',
    anio: '',
    tipo_combustible: 'diesel',
    rendimiento_km_litro: '8.00',
    foto: null,
});

const clearFormPhotoPreview = () => {
    if (formPhotoObjectUrl) {
        URL.revokeObjectURL(formPhotoObjectUrl);
        formPhotoObjectUrl = '';
    }
    formPhotoPreview.value = '';
};
const selectVehiclePhoto = (event) => {
    const file = event.target.files?.[0] || null;
    if (formPhotoObjectUrl) {
        URL.revokeObjectURL(formPhotoObjectUrl);
        formPhotoObjectUrl = '';
    }
    form.foto = file;
    if (file) {
        formPhotoObjectUrl = URL.createObjectURL(file);
        formPhotoPreview.value = formPhotoObjectUrl;
    } else {
        formPhotoPreview.value = editingVehiculo.value ? photoUrl(editingVehiculo.value) : '';
    }
};
onBeforeUnmount(clearFormPhotoPreview);

const closeForm = () => {
    formVisible.value = false;
    editingVehiculo.value = null;
    clearFormPhotoPreview();
    form.reset();
    form.clearErrors();
};

const createVehiculo = () => {
    editingVehiculo.value = null;
    form.reset();
    form.clearErrors();
    form.tipo_combustible = 'diesel';
    form.rendimiento_km_litro = '8.00';
    formVisible.value = true;
    clearFormPhotoPreview();
};

const editVehiculo = (vehiculo) => {
    editingVehiculo.value = vehiculo;
    clearFormPhotoPreview();
    formPhotoPreview.value = photoUrl(vehiculo);
    form.clearErrors();
    form.placa = vehiculo.placa || '';
    form.marca = vehiculo.marca || '';
    form.modelo = vehiculo.modelo || '';
    form.anio = vehiculo.anio || '';
    form.tipo_combustible = vehiculo.tipo_combustible || 'diesel';
    form.rendimiento_km_litro = vehiculo.rendimiento_km_litro || '8.00';
    formVisible.value = true;
};

const submitForm = () => {
    if (editingVehiculo.value) {
        form.transform((data) => ({ ...data, _method: 'put' })).post(`/vehiculos/${editingVehiculo.value.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: closeForm,
            onFinish: () => form.transform((data) => data),
        });
        return;
    }

    form.post('/vehiculos', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: closeForm,
    });
};

const deleteVehiculo = (vehiculo) => {
    if (window.confirm(`¿Deseas desactivar el vehículo ${vehiculo.placa}?`)) {
        router.delete(`/vehiculos/${vehiculo.id}`, {
            preserveScroll: true,
            preserveState: true,
        });
    }
};
const isRecordActive = (vehiculo) => vehiculo.activo === true || vehiculo.activo === 1 || vehiculo.activo === '1';
const toggleVehiculoStatus = (vehiculo) => {
    if (isRecordActive(vehiculo)) {
        deleteVehiculo(vehiculo);
        return;
    }

    router.put(`/vehiculos/${vehiculo.id}`, { activo: true }, {
        preserveScroll: true,
        preserveState: true,
    });
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Vehículos</h1>
                </div>
                <button
                    v-if="$page.props.can_operate"
                    type="button"
                    @click="createVehiculo"
                    class="rounded-lg bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#4E338E] focus:outline-none focus:ring-2 focus:ring-[#6042A6]/40"
                >
                    Nuevo vehículo
                </button>
            </header>

            <section class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 xl:grid-cols-4" aria-label="Filtros de vehículos">
                <label class="text-sm font-semibold text-slate-600">Placa
                    <input v-model="filters.placa" type="search" maxlength="100" placeholder="Ej. ABC-123" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-amber-500">
                </label>
                <label class="text-sm font-semibold text-slate-600">Marca o modelo
                    <input v-model="filters.buscar" type="search" maxlength="100" placeholder="Ej. Toyota Corolla" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-normal text-slate-900 outline-none focus:border-amber-500">
                </label>
                <label class="text-sm font-semibold text-slate-600">Combustible
                    <select v-model="filters.tipo_combustible" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal text-slate-900">
                        <option value="">Todos</option>
                        <option value="gasolina">Gasolina</option>
                        <option value="diesel">Diésel</option>
                    </select>
                </label>
                <label class="text-sm font-semibold text-slate-600">Estado
                    <select v-model="filters.activo" class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal text-slate-900">
                        <option value="">Todos</option>
                        <option value="1">Activo</option>
                        <option value="0">Inactivo</option>
                    </select>
                </label>
            </section>
            <div v-if="hasFilters" class="flex justify-end">
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    @click="filters.placa = ''; filters.buscar = ''; filters.tipo_combustible = ''; filters.activo = ''"
                >
                    Limpiar filtros
                </button>
            </div>

            <section
                v-if="$page.props.can_operate && formVisible"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
            >
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ editingVehiculo ? 'Editar vehículo' : 'Registrar vehículo' }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">Completa los datos de la unidad.</p>
                    </div>
                    <button
                        type="button"
                        @click="closeForm"
                        class="rounded-md px-2 py-1 text-sm font-medium text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                    >
                        Cerrar
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="vehiculo-placa" class="mb-1.5 block text-sm font-medium text-slate-700">Placa</label>
                        <input
                            id="vehiculo-placa"
                            v-model="form.placa"
                            type="text"
                            required
                            maxlength="15"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.placa" class="mt-1 text-sm text-red-600">{{ form.errors.placa }}</p>
                    </div>

                    <div>
                        <label for="vehiculo-marca" class="mb-1.5 block text-sm font-medium text-slate-700">Marca</label>
                        <input
                            id="vehiculo-marca"
                            v-model="form.marca"
                            type="text"
                            required
                            maxlength="50"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.marca" class="mt-1 text-sm text-red-600">{{ form.errors.marca }}</p>
                    </div>

                    <div>
                        <label for="vehiculo-modelo" class="mb-1.5 block text-sm font-medium text-slate-700">Modelo</label>
                        <input
                            id="vehiculo-modelo"
                            v-model="form.modelo"
                            type="text"
                            required
                            maxlength="80"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.modelo" class="mt-1 text-sm text-red-600">{{ form.errors.modelo }}</p>
                    </div>

                    <div>
                        <label for="vehiculo-anio" class="mb-1.5 block text-sm font-medium text-slate-700">Año</label>
                        <input
                            id="vehiculo-anio"
                            v-model="form.anio"
                            type="number"
                            min="1980"
                            max="2100"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.anio" class="mt-1 text-sm text-red-600">{{ form.errors.anio }}</p>
                    </div>

                    <div>
                        <label for="vehiculo-combustible" class="mb-1.5 block text-sm font-medium text-slate-700">Tipo de combustible</label>
                        <select
                            id="vehiculo-combustible"
                            v-model="form.tipo_combustible"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                            <option value="diesel">Diésel</option>
                            <option value="gasolina">Gasolina</option>
                        </select>
                        <p v-if="form.errors.tipo_combustible" class="mt-1 text-sm text-red-600">{{ form.errors.tipo_combustible }}</p>
                    </div>

                    <div>
                        <label for="vehiculo-rendimiento" class="mb-1.5 block text-sm font-medium text-slate-700">Rendimiento (km/litro)</label>
                        <input
                            id="vehiculo-rendimiento"
                            v-model="form.rendimiento_km_litro"
                            type="number"
                            min="0.01"
                            max="99.99"
                            step="0.01"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.rendimiento_km_litro" class="mt-1 text-sm text-red-600">{{ form.errors.rendimiento_km_litro }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="vehiculo-foto" class="mb-1.5 block text-sm font-medium text-slate-700">Fotografía del vehículo</label>
                        <input
                            id="vehiculo-foto"
                            type="file"
                            accept="image/*"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700"
                            @change="selectVehiclePhoto"
                        >
                        <p v-if="form.errors.foto" class="mt-1 text-sm text-red-600">{{ form.errors.foto }}</p>
                        <div class="mt-3 flex items-center gap-3">
                            <img
                                v-if="formPhotoPreview"
                                :src="formPhotoPreview"
                                alt="Vista previa de la fotografía del vehículo"
                                class="h-20 w-28 rounded-lg border border-slate-200 object-cover"
                                @error="hideBrokenImage"
                            >
                            <p v-else class="text-sm text-slate-500">Sin fotografía seleccionada.</p>
                            <p class="text-xs text-slate-500">Selecciona una imagen JPG, PNG u otro formato compatible.</p>
                        </div>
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
                            {{ form.processing ? 'Guardando...' : (editingVehiculo ? 'Guardar cambios' : 'Crear vehículo') }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white/95 shadow-[0_8px_30px_rgba(15,23,42,0.04)]">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Foto</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Placa</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Marca</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Modelo</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Año</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Combustible</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Rendimiento (km/L)</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Estado</th>
                                <th v-if="$page.props.can_operate" scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-600">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="vehiculo in paginatedVehiculos" :key="vehiculo.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="px-5 py-3">
                                    <button
                                        v-if="photoAvailable(vehiculo)"
                                        type="button"
                                        class="relative grid h-12 w-16 place-items-center overflow-hidden rounded-lg bg-slate-100 text-[10px] font-medium text-slate-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500"
                                        :aria-label="`Ampliar foto de ${vehiculo.placa}`"
                                        @click="photoPreview = { url: photoUrl(vehiculo), placa: vehiculo.placa }"
                                    >
                                            <img
                                                :src="photoUrl(vehiculo)"
                                                :alt="`Foto de ${vehiculo.placa}`"
                                                class="h-full w-full object-cover"
                                                @error="hideVehiclePhoto($event, vehiculo)"
                                            >
                                    </button>
                                    <span v-else class="grid h-12 w-16 place-items-center rounded-lg bg-slate-100 px-1 text-center text-[10px] font-medium text-slate-400">
                                        Sin foto
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-slate-900">{{ vehiculo.placa }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ vehiculo.marca }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ vehiculo.modelo }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ vehiculo.anio || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                                    {{ vehiculo.tipo_combustible === 'diesel' ? 'Diésel' : (vehiculo.tipo_combustible === 'gasolina' ? 'Gasolina' : '—') }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">
                                    {{ vehiculo.rendimiento_km_litro ? `${Number(vehiculo.rendimiento_km_litro).toFixed(2)} km/L` : '—' }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <StatusBadge :status="vehiculo.activo ? 'Activo' : 'Inactivo'" />
                                </td>
                                <td v-if="$page.props.can_operate" class="whitespace-nowrap px-5 py-4 text-right">
                                    <div class="flex justify-end gap-3">
                                        <button
                                            type="button"
                                            @click="editVehiculo(vehiculo)"
                                            class="purple-outline-action rounded-lg px-3 py-2 text-xs font-semibold transition"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            role="switch"
                                            :aria-checked="isRecordActive(vehiculo)"
                                            :aria-label="`${isRecordActive(vehiculo) ? 'Desactivar' : 'Activar'} vehículo ${vehiculo.placa}`"
                                            @click="toggleVehiculoStatus(vehiculo)"
                                            class="inline-flex items-center gap-2 rounded-full text-xs font-medium text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40"
                                        >
                                            <span
                                                class="relative h-6 w-11 rounded-full transition-colors duration-200"
                                                :class="isRecordActive(vehiculo) ? 'bg-[#6042A6]' : 'bg-slate-300'"
                                            >
                                                <span
                                                    class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform duration-200"
                                                    :class="isRecordActive(vehiculo) ? 'translate-x-5' : 'translate-x-0.5'"
                                                />
                                            </span>
                                            {{ isRecordActive(vehiculo) ? 'Activo' : 'Inactivo' }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredVehiculos.length === 0">
                                <td :colspan="$page.props.can_operate ? 9 : 8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No hay vehículos que coincidan con estos filtros.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="pageCount > 1" class="flex flex-wrap items-center justify-center gap-1 border-t border-slate-200 px-5 py-3" aria-label="Paginación de vehículos">
                    <button
                        type="button"
                        :disabled="currentPage === 1"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="currentPage = Math.max(1, currentPage - 1)"
                    >
                        Anterior
                    </button>
                    <button
                        v-for="number in pageNumbers"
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
                        :disabled="currentPage === pageCount"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="currentPage = Math.min(pageCount, currentPage + 1)"
                    >
                        Siguiente
                    </button>
                </div>
            </section>
        </section>
        <Transition name="modal">
        <div
            v-if="photoPreview"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/85 p-4 sm:p-8"
            role="dialog"
            aria-modal="true"
            :aria-label="`Foto ampliada del vehículo ${photoPreview.placa}`"
            @click.self="photoPreview = null"
        >
            <button
                type="button"
                class="absolute right-4 top-4 rounded-lg bg-white px-4 py-2.5 text-sm font-bold text-slate-900 shadow-lg transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
                aria-label="Cerrar vista previa"
                @click="photoPreview = null"
            >
                Cerrar
            </button>
            <img
                :src="photoPreview.url"
                :alt="`Foto del vehículo ${photoPreview.placa}`"
                class="max-h-full max-w-full rounded-xl object-contain shadow-2xl"
                @click.stop
            >
        </div>
        </Transition>
    </AuthenticatedLayout>
</template>
