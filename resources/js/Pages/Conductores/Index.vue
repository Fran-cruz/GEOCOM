<script setup>
import { useForm, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    conductores: {
        type: Object,
        required: true,
    },
    filtros: { type: Object, default: () => ({}) },
    cargos: { type: Array, default: () => [] },
});

const filters = reactive({
    buscar: props.filtros.buscar || '',
    cargo: props.filtros.cargo || '',
    estado: props.filtros.estado || '',
});
const perPage = 10;
const currentPage = ref(1);
const formVisible = ref(false);
const editingConductor = ref(null);
const statusChangingIds = ref(new Set());
let filterTimer;
const form = useForm({
    nombre: '',
    correo: '',
    contrasena: '',
    telefono: '',
    cargo: '',
});

const cargoOptions = computed(() => {
    return props.cargos;
});

const filteredConductores = computed(() => {
    const search = filters.buscar.trim().toLocaleLowerCase();

    return (props.conductores.data || []).filter((conductor) => {
        const name = conductor.usuario?.name || '';
        const email = conductor.usuario?.email || '';
        const phone = conductor.telefono || '';
        const isActive = conductor.activo === true || conductor.activo === 1 || conductor.activo === '1';

        return (!search || `${name} ${email} ${phone}`.toLocaleLowerCase().includes(search))
            && (!filters.cargo || conductor.cargo === filters.cargo)
            && (!filters.estado || (filters.estado === 'activo' ? isActive : !isActive));
    });
});
const paginatedConductores = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return filteredConductores.value.slice(start, start + perPage);
});
const pageCount = computed(() => Math.ceil(filteredConductores.value.length / perPage));
const pageNumbers = computed(() => Array.from({ length: pageCount.value }, (_, index) => index + 1));

const hasFilters = computed(() => Boolean(filters.buscar || filters.cargo || filters.estado));

const applyFilters = () => {
    const params = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => String(value || '').trim() !== ''),
    );
    params.page = 1;
    router.get('/conductores', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

watch(filters, () => {
    currentPage.value = 1;
    window.clearTimeout(filterTimer);
    filterTimer = window.setTimeout(applyFilters, 250);
});
watch(() => props.filtros, (value) => {
    filters.buscar = value.buscar || '';
    filters.cargo = value.cargo || '';
    filters.estado = value.estado || '';
}, { deep: true });
onBeforeUnmount(() => window.clearTimeout(filterTimer));

const cargosPermitidos = {
    tecnico: 'Técnico',
    tecnico_jefe_cuadrilla: 'Técnico jefe de cuadrilla',
};

const cargoLabel = (cargo) => cargosPermitidos[cargo] || String(cargo).replaceAll('_', ' ');

const clearFilters = () => {
    filters.buscar = '';
    filters.cargo = '';
    filters.estado = '';
};

const closeForm = () => {
    formVisible.value = false;
    editingConductor.value = null;
    form.reset();
    form.clearErrors();
};

const createConductor = () => {
    editingConductor.value = null;
    form.reset();
    form.clearErrors();
    formVisible.value = true;
};

const editConductor = (conductor) => {
    editingConductor.value = conductor;
    form.clearErrors();
    form.nombre = conductor.usuario?.name || '';
    form.correo = conductor.usuario?.email || '';
    form.contrasena = '';
    form.telefono = conductor.telefono || '';
    form.cargo = conductor.cargo || '';
    formVisible.value = true;
};

const submitForm = () => {
    if (editingConductor.value) {
        form.put(`/conductores/${editingConductor.value.id}`, {
            preserveScroll: true,
            onSuccess: closeForm,
        });
        return;
    }

    form.post('/conductores', {
        preserveScroll: true,
        onSuccess: closeForm,
    });
};

const deleteConductor = (conductor) => {
    const nombre = conductor.usuario?.name || 'este conductor';
    if (!window.confirm(`¿Deseas desactivar a ${nombre}?`)) return;

    const id = String(conductor.id);
    if (statusChangingIds.value.has(id)) return;
    statusChangingIds.value.add(id);
    router.delete(`/conductores/${id}`, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => statusChangingIds.value.delete(id),
    });
};
const isRecordActive = (conductor) => conductor.activo === true || conductor.activo === 1 || conductor.activo === '1';
const toggleConductorStatus = (conductor) => {
    if (isRecordActive(conductor)) {
        deleteConductor(conductor);
        return;
    }

    const id = String(conductor.id);
    if (statusChangingIds.value.has(id)) return;
    statusChangingIds.value.add(id);
    router.put(`/conductores/${id}`, { activo: true }, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => statusChangingIds.value.delete(id),
    });
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Conductores</h1>
                </div>
                <button
                    v-if="$page.props.can_operate"
                    type="button"
                    @click="createConductor"
                    class="rounded-lg bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#4E338E] focus:outline-none focus:ring-2 focus:ring-[#6042A6]/40"
                >
                    Nuevo conductor
                </button>
            </header>

            <section
                v-if="$page.props.can_operate && formVisible"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
            >
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ editingConductor ? 'Editar conductor' : 'Registrar conductor' }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">Completa los datos solicitados.</p>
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
                        <label for="conductor-nombre" class="mb-1.5 block text-sm font-medium text-slate-700">Nombre</label>
                        <input
                            id="conductor-nombre"
                            v-model="form.nombre"
                            type="text"
                            autocomplete="name"
                            required
                            maxlength="255"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.nombre" class="mt-1 text-sm text-red-600">{{ form.errors.nombre }}</p>
                    </div>

                    <div>
                        <label for="conductor-correo" class="mb-1.5 block text-sm font-medium text-slate-700">Correo</label>
                        <input
                            id="conductor-correo"
                            v-model="form.correo"
                            type="email"
                            autocomplete="email"
                            required
                            maxlength="255"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.correo" class="mt-1 text-sm text-red-600">{{ form.errors.correo }}</p>
                    </div>

                    <div>
                        <label for="conductor-contrasena" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Contraseña
                            <span v-if="editingConductor" class="font-normal text-slate-500">(opcional al editar)</span>
                        </label>
                        <input
                            id="conductor-contrasena"
                            v-model="form.contrasena"
                            type="password"
                            :required="!editingConductor"
                            autocomplete="new-password"
                            minlength="8"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.contrasena" class="mt-1 text-sm text-red-600">{{ form.errors.contrasena }}</p>
                    </div>

                    <div>
                        <label for="conductor-telefono" class="mb-1.5 block text-sm font-medium text-slate-700">Teléfono</label>
                        <input
                            id="conductor-telefono"
                            v-model="form.telefono"
                            type="tel"
                            autocomplete="tel"
                            required
                            maxlength="20"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        <p v-if="form.errors.telefono" class="mt-1 text-sm text-red-600">{{ form.errors.telefono }}</p>
                    </div>

                    <div>
                        <label for="conductor-cargo" class="mb-1.5 block text-sm font-medium text-slate-700">Cargo</label>
                        <select
                            id="conductor-cargo"
                            v-model="form.cargo"
                            required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                            <option value="" disabled>Selecciona un cargo</option>
                            <option v-for="(label, valor) in cargosPermitidos" :key="valor" :value="valor">{{ label }}</option>
                            <option v-if="form.cargo && !cargosPermitidos[form.cargo]" :value="form.cargo">{{ cargoLabel(form.cargo) }}</option>
                        </select>
                        <p v-if="form.errors.cargo" class="mt-1 text-sm text-red-600">{{ form.errors.cargo }}</p>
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
                            {{ form.processing ? 'Guardando...' : (editingConductor ? 'Guardar cambios' : 'Crear conductor') }}
                        </button>
                    </div>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="conductores-filtros-title">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 id="conductores-filtros-title" class="text-base font-semibold text-slate-900">Filtros</h2>
                        <p class="text-sm text-slate-500">La búsqueda se aplica en tiempo real a los registros disponibles.</p>
                    </div>
                    <button
                        type="button"
                        :disabled="!hasFilters"
                        class="mt-2 self-start rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 sm:mt-0"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>
                <div class="mt-4 grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="conductores-busqueda" class="mb-1.5 block text-sm font-medium text-slate-700">
                            Nombre, correo o teléfono
                        </label>
                        <input
                            id="conductores-busqueda"
                            v-model="filters.buscar"
                            type="search"
                            autocomplete="off"
                            placeholder="Buscar conductor..."
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                    </div>
                    <div>
                        <label for="conductores-cargo-filtro" class="mb-1.5 block text-sm font-medium text-slate-700">Cargo</label>
                        <select
                            id="conductores-cargo-filtro"
                            v-model="filters.cargo"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                            <option value="">Todos</option>
                            <option v-for="cargo in cargoOptions" :key="cargo" :value="cargo">{{ cargoLabel(cargo) }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="conductores-estado-filtro" class="mb-1.5 block text-sm font-medium text-slate-700">Estado</label>
                        <select
                            id="conductores-estado-filtro"
                            v-model="filters.estado"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                            <option value="">Todos</option>
                            <option value="activo">Activo</option>
                            <option value="inactivo">Inactivo</option>
                        </select>
                    </div>
                </div>
                <p class="mt-3 text-xs text-slate-500" aria-live="polite">
                    {{ filteredConductores.length }} conductores coinciden con los filtros
                </p>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white/95 shadow-[0_8px_30px_rgba(15,23,42,0.04)]">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Nombre</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Correo</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Teléfono</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Cargo</th>
                                <th scope="col" class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">Estado</th>
                                <th v-if="$page.props.can_operate" scope="col" class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-600">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="conductor in paginatedConductores" :key="conductor.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-medium text-slate-900">{{ conductor.usuario?.name || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ conductor.usuario?.email || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ conductor.telefono || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-slate-600">{{ conductor.cargo ? cargoLabel(conductor.cargo) : '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <StatusBadge :status="isRecordActive(conductor) ? 'Activo' : 'Inactivo'" />
                                </td>
                                <td v-if="$page.props.can_operate" class="whitespace-nowrap px-5 py-4 text-right">
                                    <div class="flex justify-end gap-3">
                                        <button
                                            type="button"
                                            @click="editConductor(conductor)"
                                            class="purple-outline-action rounded-lg px-3 py-2 text-xs font-semibold transition"
                                        >
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            role="switch"
                                            :aria-checked="isRecordActive(conductor)"
                                            :disabled="statusChangingIds.has(String(conductor.id))"
                                            :aria-label="`${isRecordActive(conductor) ? 'Desactivar' : 'Activar'} ${conductor.usuario?.name || 'conductor'}`"
                                            @click="toggleConductorStatus(conductor)"
                                            class="inline-flex items-center gap-2 rounded-full text-xs font-medium text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 disabled:cursor-wait disabled:opacity-60"
                                        >
                                            <span
                                                class="relative h-6 w-11 rounded-full transition-colors duration-200"
                                                :class="isRecordActive(conductor) ? 'bg-[#6042A6]' : 'bg-slate-300'"
                                            >
                                                <span
                                                    class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform duration-200"
                                                    :class="isRecordActive(conductor) ? 'translate-x-5' : 'translate-x-0.5'"
                                                />
                                            </span>
                                            {{ isRecordActive(conductor) ? 'Activo' : 'Inactivo' }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredConductores.length === 0">
                                <td :colspan="$page.props.can_operate ? 6 : 5" class="px-5 py-10 text-center text-sm text-slate-500">
                                    {{ conductores.data.length === 0 ? 'No hay conductores registrados.' : 'No hay conductores que coincidan con los filtros.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="pageCount > 1" class="flex flex-wrap items-center justify-center gap-1 border-t border-slate-200 px-5 py-3" aria-label="Paginación de conductores">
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
    </AuthenticatedLayout>
</template>
