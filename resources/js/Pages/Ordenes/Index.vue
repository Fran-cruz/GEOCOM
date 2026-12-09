<script setup>
import axios from 'axios';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    ordenes: {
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
    solicitudesPendientes: {
        type: Array,
        default: () => [],
    },
    preciosVigentes: { type: Array, default: () => [] },
});

const page = usePage();
const canOperate = computed(() => Boolean(page.props.auth?.can_operate ?? page.props.can_operate));
const filterValues = () => ({
    estado: props.filtros.estado || '',
    conductor_id: props.filtros.conductor_id || '',
    gasolinera_id: props.filtros.gasolinera_id || '',
    buscar: props.filtros.buscar || '',
    desde: props.filtros.desde || '',
    hasta: props.filtros.hasta || '',
    vehiculo_id: new URLSearchParams(page.url.split('?')[1] || '').get('vehiculo_id') || '',
});
const filters = reactive(filterValues());
const hasActiveFilters = computed(() => Object.values(filters).some((value) => String(value || '').trim() !== ''));
const filterStates = [
    { value: '', label: 'Todos' },
    { value: 'pendiente', label: 'Pendiente' },
    { value: 'abierta', label: 'Abierta' },
    { value: 'completada', label: 'Completada' },
    { value: 'vencida', label: 'Vencida' },
    { value: 'cancelada', label: 'Cancelada' },
    { value: 'abierta_tarde', label: 'Abierta Tarde' },
    { value: 'completada_tarde', label: 'Completada Tarde' },
];

watch(() => props.filtros, () => Object.assign(filters, filterValues()), { deep: true });
watch(() => page.url, () => {
    filters.vehiculo_id = new URLSearchParams(page.url.split('?')[1] || '').get('vehiculo_id') || '';
});

const applyFilters = () => {
    window.clearTimeout(searchTimer);
    const cleanedParams = Object.fromEntries(
        Object.entries(filters)
            .filter(([, value]) => String(value || '').trim() !== '')
            .map(([key, value]) => [key, typeof value === 'string' ? value.trim() : value]),
    );
    cleanedParams.page = 1;
    router.get('/ordenes', cleanedParams, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};
const clearFilters = () => {
    Object.keys(filters).forEach((key) => { filters[key] = ''; });
    applyFilters();
};

const formatCurrency = (amount) => `L ${new Intl.NumberFormat('es-HN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
}).format(Number(amount) || 0)}`;

const parseOrderDate = (value) => {
    if (!value) return null;
    let text = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(text)) {
        text = text.replace(' ', 'T');
    }
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(text) && !/(Z|[+-]\d{2}:?\d{2})$/i.test(text)) {
        text += '-06:00';
    }
    const date = new Date(text);
    return Number.isNaN(date.getTime()) ? null : date;
};
const formatDate = (value) => {
    const isDateOnly = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    const date = parseOrderDate(isDateOnly ? `${value}T12:00:00-06:00` : value);
    if (!date) return '—';

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};
const estadoEfectivo = (orden) => {
    const estado = String(orden?.estado || 'pendiente').toLocaleLowerCase();
    const expiry = orden?.fecha_vencimiento || orden?.expira_en
        || (estado === 'abierta' ? orden?.vence_apertura : orden?.vence_asignacion);
    const vencimiento = parseOrderDate(expiry);

    return ['pendiente', 'abierta'].includes(estado)
        && vencimiento
        && vencimiento.getTime() < Date.now()
        ? 'vencida'
        : estado;
};

const normalizedKey = (value) => String(value ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
    .toLocaleLowerCase()
    .replace(/[\s_-]+/g, ' ');
const normalizeCity = (value) => {
    const city = normalizedKey(value);
    if (city === 'sps' || city.includes('san pedro sula')) return 'san_pedro_sula';
    if (city.includes('tegucigalpa') || city.includes('distrito central')) return 'tegucigalpa';
    return '';
};
const normalizeFuel = (value) => {
    const fuel = normalizedKey(value).replace(/\s/g, '');
    if (fuel.includes('diesel')) return 'diesel';
    if (fuel.includes('super')) return 'super';
    if (fuel.includes('regular') || fuel.includes('gasolina') || fuel.includes('gasoline')) return 'regular';
    return '';
};
const fuelLabels = { regular: 'Regular', super: 'Súper', diesel: 'Diésel' };

const conductorNombre = (orden) => orden.conductor?.usuario?.name || 'Sin conductor';
const ordenDestino = (orden) => (orden.detalles || [])
    .map((detalle) => detalle.vehiculo?.placa || detalle.descripcion_mgp || (detalle.tipo_destino === 'mgp' ? 'Planta MGP' : ''))
    .filter(Boolean)
    .join(' · ') || '—';
const montoAutorizado = (orden) => (orden.detalles || [])
    .reduce((total, detalle) => total + Number(detalle.monto || 0), 0);
const ordenesVisibles = computed(() => props.ordenes.data || []);
let searchTimer;
const scheduleSearch = () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(applyFilters, 300);
};

const formVisible = ref(false);
const requestedSolicitudId = new URLSearchParams(page.url.split('?')[1] || '').get('solicitud_id') || '';
const requestedReturn = new URLSearchParams(page.url.split('?')[1] || '').get('return_to');
const form = useForm({
    solicitud_id: requestedSolicitudId,
    gasolinera_id: '',
    ciudad: 'tegucigalpa',
    horas_vigencia: 1,
    return_to: requestedReturn === 'solicitudes' ? 'solicitudes' : '',
    detalles: [],
    password: '',
});
const confirmationVisible = ref(false);
const passwordInputUnlocked = ref(false);
const estimates = reactive([]);
const estimateTimers = new Map();
const estimateVersions = new Map();
let estimateVersionCounter = 0;

const clearEstimates = () => {
    estimateTimers.forEach((timer) => window.clearTimeout(timer));
    estimateTimers.clear();
    estimateVersions.clear();
    estimates.splice(0, estimates.length);
};
onBeforeUnmount(() => {
    clearEstimates();
    window.clearTimeout(searchTimer);
});

const solicitudSeleccionada = computed(() => props.solicitudesPendientes
    .find((solicitud) => String(solicitud.id) === String(form.solicitud_id)));
const selectedVehicle = (detail) => props.vehiculos.find(
    (vehicle) => String(vehicle.id) === String(detail.vehiculo_id),
);
const isActive = (value) => value === true || value === 1 || value === '1';
const activePrices = computed(() => props.preciosVigentes.filter((price) => (
    Number(price.precio) > 0 && (!price.estado || normalizedKey(price.estado) === 'vigente')
)));
const availableCities = computed(() => [...new Set(activePrices.value
    .map((price) => normalizeCity(price.ciudad))
    .filter(Boolean))]);
const resolveTariffCity = (station = null) => {
    const location = normalizedKey([
        station?.ciudad,
        station?.municipio,
        station?.direccion,
        station?.ubicacion,
    ].filter(Boolean).join(' '));
    const cityHint = location.includes('tegucigalpa') || location.includes('distrito central')
        ? 'tegucigalpa'
        : location.includes('san pedro') || /\bsps\b/.test(location)
            ? 'san_pedro_sula'
            : null;

    if (cityHint && availableCities.value.includes(cityHint)) return cityHint;
    if (availableCities.value.includes('san_pedro_sula')) return 'san_pedro_sula';
    return availableCities.value[0] || 'san_pedro_sula';
};
const fuelForVehicle = (vehicle) => (
    [vehicle?.combustible_precio, vehicle?.combustible, vehicle?.tipo_combustible]
        .map(normalizeFuel)
        .find(Boolean) || 'regular'
);
const currentFuelFor = (detail) => {
    if (detail.tipo_destino === 'mgp') return 'regular';
    return fuelForVehicle(selectedVehicle(detail));
};
const fuelLabelFor = (detail) => fuelLabels[currentFuelFor(detail)] || 'Regular';
const cityLabel = (city) => normalizeCity(city) === 'san_pedro_sula'
    ? 'San Pedro Sula'
    : normalizeCity(city) === 'tegucigalpa'
        ? 'Tegucigalpa'
        : city;
const hasCurrentPrice = (detail, estimate) => {
    const city = normalizeCity(form.ciudad);
    const fuel = currentFuelFor(detail);
    const estimateConfirmsPrice = estimate
        && normalizeCity(estimate.ciudad) === city
        && normalizeFuel(estimate.combustible) === fuel
        && Number(estimate.precio_por_galon) > 0;

    return Boolean(estimateConfirmsPrice) || activePrices.value.some((price) => (
        normalizeCity(price.ciudad) === city
        && normalizeFuel(price.combustible) === fuel
        && Number(price.precio) > 0
        && (!price.estado || normalizedKey(price.estado) === 'vigente')
    ));
};
const readinessChecks = computed(() => {
    const checks = [];
    checks.push({
        label: 'Al menos una línea de combustible',
        valid: form.detalles.length > 0,
        error: 'La solicitud no tiene destinos para crear una orden.',
    });
    checks.push({
        label: 'Solicitud pendiente seleccionada',
        valid: Boolean(solicitudSeleccionada.value),
        error: 'Selecciona una solicitud pendiente.',
    });
    const assignedDriver = solicitudSeleccionada.value?.conductor;
    checks.push({
        label: 'Conductor activo',
        valid: isActive(assignedDriver?.activo),
        error: assignedDriver?.activo === false || assignedDriver?.activo === 0
            ? 'El conductor de la solicitud está inactivo.'
            : 'No se pudo confirmar que el conductor de la solicitud esté activo.',
    });
    checks.push({
        label: 'Gasolinera seleccionada',
        valid: Boolean(form.gasolinera_id),
        error: 'Selecciona una gasolinera.',
    });
    const expectedTypes = getSolicitudDestinoTipos(solicitudSeleccionada.value);
    const actualTypes = form.detalles.map((detail) => detail.tipo_destino);
    checks.push({
        label: 'Destinos de la orden completos',
        valid: expectedTypes.length === actualTypes.length
            && expectedTypes.every((type) => actualTypes.includes(type)),
        error: 'Agrega todos los destinos solicitados antes de emitir la orden.',
    });

    form.detalles.forEach((detail, index) => {
        const estimate = estimates[index]?.data;
        if (detail.tipo_destino === 'vehiculo') {
            const vehicle = selectedVehicle(detail);
            checks.push({
                label: `Vehículo activo en línea ${index + 1}`,
                valid: Boolean(vehicle && isActive(vehicle.activo)),
                error: vehicle
                    ? `El vehículo ${vehicle.placa} no está activo o no se pudo confirmar su estado.`
                    : `Selecciona un vehículo para la línea ${index + 1}.`,
            });
            checks.push({
                label: `Rendimiento configurado en línea ${index + 1}`,
                valid: Number(vehicle?.rendimiento_km_litro) > 0,
                error: `El vehículo ${vehicle?.placa || `de la línea ${index + 1}`} no tiene rendimiento configurado.`,
            });
        }

        checks.push({
            label: `Tarifa vigente para ${form.ciudad} en línea ${index + 1}`,
            valid: hasCurrentPrice(detail, estimate),
            error: `No hay una tarifa vigente disponible para ${fuelLabelFor(detail)} en ${cityLabel(form.ciudad)}.`,
        });
        checks.push({
            label: `Galones y monto estimados en línea ${index + 1}`,
            valid: Boolean(
                estimate
                && Number(estimate.precio_por_galon) > 0
                && Number(estimate.galones_aproximados) > 0
                && Number(estimate.monto_autorizado ?? detail.monto) > 0
            ),
            error: estimates[index]?.error || `Completa el monto y espera el cálculo de galones de la línea ${index + 1}.`,
        });
    });

    return checks;
});
const readinessErrors = computed(() => [...new Set(
    readinessChecks.value.filter((check) => !check.valid).map((check) => check.error),
)]);

const getSolicitudDestinoTipos = (solicitud) => {
    if (!solicitud) return [];
    if (solicitud.tipo_destino === 'ambos') return ['vehiculo', 'mgp'];
    if (['vehiculo', 'mgp'].includes(solicitud.tipo_destino)) return [solicitud.tipo_destino];
    return solicitud.vehiculo_id ? ['vehiculo'] : ['mgp'];
};
const canAddVehicle = computed(() => getSolicitudDestinoTipos(solicitudSeleccionada.value).includes('vehiculo')
    && !form.detalles.some((detail) => detail.tipo_destino === 'vehiculo'));

const crearDetalle = (tipo, solicitud = solicitudSeleccionada.value) => ({
    tipo_destino: tipo,
    vehiculo_id: tipo === 'vehiculo' && solicitud?.vehiculo_id ? String(solicitud.vehiculo_id) : '',
    descripcion_mgp: tipo === 'mgp' ? (solicitud?.descripcion_mgp || '') : '',
    monto: '',
});

const cargarSolicitud = () => {
    clearEstimates();
    const destinationTypes = getSolicitudDestinoTipos(solicitudSeleccionada.value);
    form.detalles = destinationTypes.length > 1
        ? [crearDetalle('mgp')]
        : destinationTypes.map((tipo) => crearDetalle(tipo));
    form.clearErrors('solicitud_id', 'detalles', 'readiness');
};

const openForm = () => {
    form.reset();
    form.clearErrors();
    form.solicitud_id = requestedSolicitudId
        && props.solicitudesPendientes.some((solicitud) => String(solicitud.id) === String(requestedSolicitudId))
        ? requestedSolicitudId
        : '';
    form.gasolinera_id = '';
    form.ciudad = resolveTariffCity();
    form.horas_vigencia = 1;
    cargarSolicitud();
    formVisible.value = true;
};

const closeForm = () => {
    formVisible.value = false;
    confirmationVisible.value = false;
    passwordInputUnlocked.value = false;
    clearEstimates();
    form.reset();
    form.clearErrors();
};

const addDetalle = () => {
    const requestedTypes = getSolicitudDestinoTipos(solicitudSeleccionada.value);
    const canAddVehicle = requestedTypes.includes('vehiculo')
        && !form.detalles.some((detalle) => detalle.tipo_destino === 'vehiculo');
    if (canAddVehicle && form.detalles.length < 2) {
        form.detalles.push(crearDetalle('vehiculo'));
        form.clearErrors('readiness');
    }
};

const removeDetalle = (index) => {
    if (form.detalles.length > 1 && form.detalles[index]?.tipo_destino === 'vehiculo') {
        form.detalles.splice(index, 1);
        clearEstimates();
        form.detalles.forEach((detalle, detailIndex) => {
            if (detalle.monto) estimateLine(detailIndex);
        });
    }
};

const estimateLine = (index) => {
    form.clearErrors('readiness');
    const previousTimer = estimateTimers.get(index);
    if (previousTimer) window.clearTimeout(previousTimer);

    const version = ++estimateVersionCounter;
    estimateVersions.set(index, version);
    const detalle = form.detalles[index];
    const monto = Number(detalle?.monto);

    if (!detalle || !Number.isFinite(monto) || monto < 0.01) {
        estimates[index] = null;
        return;
    }
    estimates[index] = { data: null, loading: true, error: '' };

    if (detalle.tipo_destino === 'vehiculo' && !detalle.vehiculo_id) {
        estimates[index] = {
            data: null,
            loading: false,
            error: 'Selecciona un vehículo para calcular la estimación.',
        };
        return;
    }

    const lineSnapshot = detalle;
    const timer = window.setTimeout(async () => {
        estimates[index] = { data: null, loading: true, error: '' };
        const payload = {
            monto,
            ciudad: form.ciudad,
            ...(detalle.tipo_destino === 'vehiculo'
                ? { vehiculo_id: detalle.vehiculo_id, combustible: currentFuelFor(detalle) }
                : { tipo_combustible: 'gasolina' }),
        };

        try {
            const response = await axios.post('/ordenes/estimar', payload);
            if (estimateVersions.get(index) !== version || form.detalles[index] !== lineSnapshot) return;
            estimates[index] = { data: response.data, loading: false, error: '' };
        } catch (error) {
            if (estimateVersions.get(index) !== version || form.detalles[index] !== lineSnapshot) return;
            estimates[index] = {
                data: null,
                loading: false,
                error: error.response?.data?.message || 'No se pudo calcular la estimación con los precios vigentes.',
            };
        }
    }, 300);
    estimateTimers.set(index, timer);
};

watch(() => form.gasolinera_id, (stationId) => {
    form.clearErrors('readiness');
    const station = props.gasolineras.find((item) => String(item.id) === String(stationId));
    const resolvedCity = resolveTariffCity(station);
    if (form.ciudad !== resolvedCity) {
        form.ciudad = resolvedCity;
        form.detalles.forEach((detail, index) => {
            if (detail.monto) estimateLine(index);
        });
    }
});

const totalOrder = computed(() => form.detalles.reduce(
    (total, detail) => total + (Number(detail.monto) || 0),
    0,
));
const setQuickAmount = (detail, index, amount) => {
    detail.monto = String(amount);
    estimateLine(index);
};
const submitForm = () => {
    if (readinessErrors.value.length) {
        form.setError('readiness', readinessErrors.value.join(' '));
        return;
    }
    form.clearErrors('readiness', 'password');
    form.password = '';
    passwordInputUnlocked.value = false;
    confirmationVisible.value = true;
};

const cancelConfirmation = () => {
    if (form.processing) return;
    confirmationVisible.value = false;
    form.password = '';
    passwordInputUnlocked.value = false;
    form.clearErrors('password');
};

const confirmEmission = () => {
    if (form.processing) return;
    if (!form.password) {
        form.setError('password', 'La contraseña actual es obligatoria.');
        return;
    }

    form.clearErrors('password');
    form.post('/ordenes', {
        preserveScroll: true,
        onSuccess: closeForm,
        onError: (errors) => {
            form.password = '';
            passwordInputUnlocked.value = false;
            if (!errors.password) {
                confirmationVisible.value = false;
            }
        },
    });
};

onMounted(() => {
    if (requestedSolicitudId && props.solicitudesPendientes.some(
        (solicitud) => String(solicitud.id) === String(requestedSolicitudId),
    )) {
        openForm();
    }
});
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-[#24212D] sm:text-3xl">Historial de órdenes</h1>
                </div>
                <button
                    v-if="canOperate"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 focus-visible:ring-offset-2"
                    @click="openForm"
                >
                    <span aria-hidden="true" class="text-lg leading-none">+</span>
                    Nueva Orden
                </button>
            </header>

            <section class="space-y-4 rounded-2xl border border-[#E5E0EB] bg-white p-4 shadow-sm sm:p-5" aria-label="Filtros de órdenes">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Estado</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="state in filterStates"
                            :key="state.value || 'todos'"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/30"
                            :class="filters.estado === state.value
                                ? 'border-[#6042A6] bg-[#6042A6] text-white'
                                : 'border-[#E5E0EB] bg-white text-[#706A7A] hover:border-[#6042A6]/40 hover:bg-[#EEE7FA]/50'"
                            @click="filters.estado = state.value; applyFilters()"
                        >
                            {{ state.label }}
                        </button>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Conductor
                        <select
                            v-model="filters.conductor_id"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="applyFilters"
                        >
                            <option value="">Todos los conductores</option>
                            <option v-for="conductor in conductores" :key="conductor.id" :value="String(conductor.id)">
                                {{ conductor.usuario?.name || `Conductor #${conductor.id}` }}
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Gasolinera
                        <select
                            v-model="filters.gasolinera_id"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="applyFilters"
                        >
                            <option value="">Todas las gasolineras</option>
                            <option v-for="gasolinera in gasolineras" :key="gasolinera.id" :value="String(gasolinera.id)">
                                {{ gasolinera.nombre }}
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Vehículo
                        <select
                            v-model="filters.vehiculo_id"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="applyFilters"
                        >
                            <option value="">Todos los vehículos</option>
                            <option v-for="vehiculo in vehiculos" :key="vehiculo.id" :value="String(vehiculo.id)">
                                {{ vehiculo.placa }} · {{ vehiculo.marca || '' }} {{ vehiculo.modelo || '' }}
                            </option>
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Desde
                        <input
                            v-model="filters.desde"
                            type="date"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="applyFilters"
                        >
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A]">
                        Hasta
                        <input
                            v-model="filters.hasta"
                            type="date"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="applyFilters"
                        >
                    </label>
                    <label class="text-xs font-semibold text-[#706A7A] xl:col-span-2">
                        Buscar orden, solicitud, conductor, vehículo o gasolinera
                        <input
                            v-model="filters.buscar"
                            type="search"
                            maxlength="100"
                            placeholder="Código, nombre, placa o estación"
                            class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm font-normal text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @input="scheduleSearch"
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
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">N.° de Orden</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Solicitud</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Conductor</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Vehículo / MGP</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Gasolinera</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-right text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Monto autorizado</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Vencimiento</th>
                                <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Estado</th>
                                <th scope="col" class="px-5 py-3.5 text-right text-[11px] font-bold uppercase tracking-wide text-[#706A7A]">Detalle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F0EDF3]">
                            <tr v-for="orden in ordenesVisibles" :key="orden.id" class="transition-colors hover:bg-purple-50/40">
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-bold text-[#6042A6]">
                                    <a
                                        :href="`/ordenes/${orden.id}`"
                                        class="inline-flex items-center rounded-full border border-purple-200 bg-purple-50 px-3 py-1 text-xs font-bold !text-[#4E338E] transition-colors hover:bg-[#6042A6] hover:!text-white"
                                    >
                                        {{ orden.numero_orden || `Orden #${orden.id}` }}
                                    </a>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#706A7A]">
                                    <span v-if="orden.solicitud_id">Solicitud #{{ orden.solicitud_id }}</span>
                                    <span v-else>—</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#24212D]">{{ conductorNombre(orden) }}</td>
                                <td class="max-w-56 px-5 py-4 text-sm text-[#706A7A]">{{ ordenDestino(orden) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#24212D]">{{ orden.gasolinera?.nombre || '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-semibold text-[#24212D]">{{ formatCurrency(montoAutorizado(orden)) }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-[#706A7A]">{{ formatDate(orden.fecha_vencimiento || orden.expira_en || orden.vence_asignacion || orden.vence_apertura) }}</td>
                                <td class="whitespace-nowrap px-5 py-4"><StatusBadge :status="estadoEfectivo(orden)" /></td>
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    <a
                                        :href="`/ordenes/${orden.id}`"
                                        class="inline-flex items-center justify-center rounded-full bg-[#6042A6] px-4 py-1.5 text-xs font-bold !text-white shadow-sm transition-colors hover:bg-[#4E338E]"
                                    >
                                        Ver detalles
                                    </a>
                                </td>
                            </tr>
                            <tr v-if="!ordenesVisibles.length">
                                <td colspan="9" class="px-5 py-12 text-center">
                                    <p class="text-sm font-semibold text-[#24212D]">No hay órdenes para mostrar</p>
                                    <p class="mt-1 text-xs text-[#706A7A]">Ajusta los filtros o vuelve a consultar más tarde.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-6 flex justify-center">
                    <Pagination :links="ordenes.links" />
                </div>
            </section>
        </section>

        <Transition name="modal">
        <div
            v-if="formVisible"
            class="fixed inset-0 z-[60] flex items-end justify-center bg-[#24212D]/50 p-0 backdrop-blur-sm sm:items-center sm:p-5"
            @click.self="closeForm"
        >
            <section
                class="max-h-[94vh] w-full max-w-3xl overflow-y-auto rounded-t-2xl border border-[#E5E0EB] bg-white p-5 shadow-2xl sm:rounded-2xl sm:p-7"
                role="dialog"
                aria-modal="true"
                aria-labelledby="nueva-orden-title"
            >
                <div class="mb-6 flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#6042A6]">Asignación de combustible</p>
                        <h2 id="nueva-orden-title" class="mt-1 text-xl font-bold text-[#24212D]">Emitir nueva orden</h2>
                        <p class="mt-1 text-sm text-[#706A7A]">Selecciona una solicitud pendiente y asigna los montos autorizados.</p>
                    </div>
                    <button type="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-[#706A7A] hover:bg-[#FAF9FC]" @click="closeForm">
                        Cerrar
                    </button>
                </div>

                <form class="space-y-5" @submit.prevent="submitForm">
                    <input v-if="form.return_to" type="hidden" name="return_to" :value="form.return_to">
                    <p v-if="form.errors.api" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                        {{ form.errors.api }}
                    </p>
                    <div>
                        <label for="orden-solicitud" class="mb-1.5 block text-sm font-semibold text-[#24212D]">Solicitud pendiente</label>
                        <select
                            id="orden-solicitud"
                            v-model="form.solicitud_id"
                            required
                            class="w-full rounded-xl border border-[#E5E0EB] bg-white px-3.5 py-3 text-sm text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            @change="cargarSolicitud"
                        >
                            <option value="" disabled>Selecciona una solicitud</option>
                            <option v-for="solicitud in solicitudesPendientes" :key="solicitud.id" :value="String(solicitud.id)">
                                #{{ solicitud.id }} · {{ solicitud.conductor?.usuario?.name || 'Conductor sin asignar' }}
                                · {{ solicitud.vehiculo?.placa || solicitud.descripcion_mgp || solicitud.tipo_destino }}
                            </option>
                        </select>
                        <p v-if="form.errors.solicitud_id" class="mt-1.5 text-xs text-red-600">{{ form.errors.solicitud_id }}</p>
                        <p v-if="!solicitudesPendientes.length" class="mt-1.5 text-xs text-amber-700">No hay solicitudes pendientes para emitir una orden.</p>
                    </div>

                    <div v-if="solicitudSeleccionada" class="grid gap-3 rounded-xl bg-[#FAF9FC] p-4 sm:grid-cols-2">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#706A7A]">Conductor asignado</p>
                            <p class="mt-1 text-sm font-semibold text-[#24212D]">{{ solicitudSeleccionada.conductor?.usuario?.name || 'Sin conductor' }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-[#706A7A]">Destino solicitado</p>
                            <p class="mt-1 text-sm font-semibold text-[#24212D]">{{ solicitudSeleccionada.vehiculo?.placa || solicitudSeleccionada.descripcion_mgp || solicitudSeleccionada.tipo_destino || '—' }}</p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="orden-gasolinera" class="mb-1.5 block text-sm font-semibold text-[#24212D]">Gasolinera</label>
                            <select
                                id="orden-gasolinera"
                                v-model="form.gasolinera_id"
                                required
                                class="w-full rounded-xl border border-[#E5E0EB] bg-white px-3.5 py-3 text-sm text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            >
                                <option value="" disabled>Selecciona una gasolinera</option>
                                <option v-for="gasolinera in gasolineras" :key="gasolinera.id" :value="String(gasolinera.id)">{{ gasolinera.nombre }}</option>
                            </select>
                            <p v-if="form.errors.gasolinera_id" class="mt-1.5 text-xs text-red-600">{{ form.errors.gasolinera_id }}</p>
                            <p class="mt-1.5 text-xs text-[#706A7A]">La tarifa vigente se selecciona automáticamente según la estación y los precios activos.</p>
                        </div>
                        <div>
                            <label for="orden-vigencia" class="mb-1.5 block text-sm font-semibold text-[#24212D]">Vigencia</label>
                            <select
                                id="orden-vigencia"
                                v-model.number="form.horas_vigencia"
                                required
                                class="w-full rounded-xl border border-[#E5E0EB] bg-white px-3.5 py-3 text-sm text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15"
                            >
                                <option :value="1">1 hora</option>
                                <option :value="2">2 horas</option>
                                <option :value="3">3 horas</option>
                            </select>
                            <p v-if="form.errors.horas_vigencia" class="mt-1.5 text-xs text-red-600">{{ form.errors.horas_vigencia }}</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <p v-if="form.errors.readiness" class="text-sm text-rose-700" role="alert">{{ form.errors.readiness }}</p>
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-sm font-bold text-[#24212D]">Vehículos y montos autorizados</h3>
                            <button
                                v-if="canAddVehicle && form.detalles.length < 2"
                                type="button"
                                class="rounded-lg px-3 py-2 text-xs font-semibold text-[#6042A6] hover:bg-[#EEE7FA]"
                                @click="addDetalle"
                            >
                                + Agregar vehículo
                            </button>
                        </div>
                        <p v-if="form.errors.detalles" class="text-xs text-red-600">{{ form.errors.detalles }}</p>
                        <article v-for="(detalle, index) in form.detalles" :key="index" class="rounded-xl border border-[#E5E0EB] p-4">
                            <div class="mb-4 flex items-center justify-between">
                                <p class="text-xs font-bold uppercase tracking-wide text-[#6042A6]">
                                    {{ detalle.tipo_destino === 'vehiculo' ? `Vehículo · ${fuelLabelFor(detalle)}` : 'MGP · Gasolina' }}
                                </p>
                                <button
                                    v-if="detalle.tipo_destino === 'vehiculo' && form.detalles.length > 1"
                                    type="button"
                                    class="text-xs font-semibold text-red-600 hover:text-red-800"
                                    @click="removeDetalle(index)"
                                >
                                    Quitar
                                </button>
                            </div>
                            <div v-if="detalle.tipo_destino === 'vehiculo'" class="mb-4">
                                <label :for="`orden-vehiculo-${index}`" class="mb-1.5 block text-xs font-semibold text-[#706A7A]">Vehículo</label>
                                <select
                                    :id="`orden-vehiculo-${index}`"
                                    v-model="detalle.vehiculo_id"
                                    required
                                    class="w-full rounded-lg border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm text-[#24212D] outline-none focus:border-[#6042A6]"
                                    @change="estimateLine(index)"
                                >
                                    <option value="" disabled>Selecciona un vehículo</option>
                                    <option v-for="vehiculo in vehiculos" :key="vehiculo.id" :value="String(vehiculo.id)">
                                        {{ vehiculo.placa }} · {{ vehiculo.marca || '' }} {{ vehiculo.modelo || '' }}
                                    </option>
                                </select>
                                <p v-if="form.errors[`detalles.${index}.vehiculo_id`]" class="mt-1 text-xs text-red-600">{{ form.errors[`detalles.${index}.vehiculo_id`] }}</p>
                            </div>
                            <div v-else class="mb-4">
                                <label :for="`orden-mgp-${index}`" class="mb-1.5 block text-xs font-semibold text-[#706A7A]">Descripción de MGP</label>
                                <input
                                    :id="`orden-mgp-${index}`"
                                    v-model="detalle.descripcion_mgp"
                                    type="text"
                                    required
                                    maxlength="150"
                                    class="w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm text-[#24212D] outline-none focus:border-[#6042A6]"
                                >
                                <p v-if="form.errors[`detalles.${index}.descripcion_mgp`]" class="mt-1 text-xs text-red-600">{{ form.errors[`detalles.${index}.descripcion_mgp`] }}</p>
                            </div>
                            <label :for="`orden-monto-${index}`" class="mb-1.5 block text-xs font-semibold text-[#706A7A]">Monto autorizado (L)</label>
                            <input
                                :id="`orden-monto-${index}`"
                                v-model="detalle.monto"
                                type="number"
                                min="0.01"
                                max="99999999.99"
                                step="0.01"
                                required
                                placeholder="0.00"
                                class="w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm text-[#24212D] outline-none focus:border-[#6042A6]"
                                @input="estimateLine(index)"
                            >
                            <div class="mt-2 flex flex-wrap gap-2" aria-label="Montos rápidos">
                                <button
                                    v-for="amount in [100, 200, 500, 1000, 1500]"
                                    :key="amount"
                                    type="button"
                                    class="rounded-lg border border-[#E5E0EB] px-3 py-1.5 text-xs font-semibold text-[#6042A6] transition hover:border-[#6042A6] hover:bg-[#EEE7FA]"
                                    @click="setQuickAmount(detalle, index, amount)"
                                >
                                    L {{ amount.toLocaleString('es-HN') }}
                                </button>
                            </div>
                            <p v-if="form.errors[`detalles.${index}.monto`]" class="mt-1 text-xs text-red-600">{{ form.errors[`detalles.${index}.monto`] }}</p>
                            <div v-if="estimates[index]?.loading" class="mt-3 rounded-lg bg-[#FAF9FC] px-3 py-2 text-xs text-[#706A7A]">
                                Calculando al precio vigente…
                            </div>
                            <div v-else-if="estimates[index]?.error" class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700" role="alert">
                                {{ estimates[index].error }}
                            </div>
                            <div v-else-if="estimates[index]?.data" class="mt-3 rounded-xl bg-[#EEE7FA]/60 p-3">
                                <p class="text-[10px] font-bold uppercase tracking-wide text-[#6042A6]">Estimación al precio vigente</p>
                                <dl class="mt-2 grid grid-cols-2 gap-3 text-xs sm:grid-cols-5">
                                    <div>
                                        <dt class="text-[#706A7A]">Monto estimado</dt>
                                        <dd class="mt-0.5 font-bold text-[#24212D]">{{ formatCurrency(estimates[index].data.monto_autorizado ?? detalle.monto) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[#706A7A]">Precio / galón</dt>
                                        <dd class="mt-0.5 font-bold text-[#24212D]">{{ formatCurrency(estimates[index].data.precio_por_galon) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[#706A7A]">Galones aprox.</dt>
                                        <dd class="mt-0.5 font-bold text-[#24212D]">{{ estimates[index].data.galones_aproximados ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[#706A7A]">Litros aprox.</dt>
                                        <dd class="mt-0.5 font-bold text-[#24212D]">{{ estimates[index].data.litros_aproximados ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[#706A7A]">Kilómetros</dt>
                                        <dd class="mt-0.5 font-bold text-[#24212D]">{{ estimates[index].data.kilometros_aproximados ?? '—' }}</dd>
                                    </div>
                                </dl>
                                <p class="mt-2 text-[10px] text-[#706A7A]">
                                    {{ estimates[index].data.combustible }} · {{ estimates[index].data.ciudad }}
                                    <span v-if="estimates[index].data.vigente_desde">· vigente desde {{ estimates[index].data.vigente_desde }}</span>
                                </p>
                            </div>
                        </article>
                        <div class="flex items-center justify-between rounded-xl bg-[#EEE7FA]/60 px-4 py-3">
                            <span class="text-sm font-semibold text-[#342052]">Total de la orden (L)</span>
                            <span class="text-lg font-bold text-[#342052]">{{ formatCurrency(totalOrder) }}</span>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-[#E5E0EB] pt-5 sm:flex-row sm:justify-end">
                        <button type="button" class="rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] hover:bg-[#FAF9FC]" @click="closeForm">
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || !canOperate || !solicitudesPendientes.length"
                            class="rounded-xl bg-[#6042A6] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ form.processing ? 'Emitiendo...' : 'Emitir Orden' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
        </Transition>
        <Transition name="modal">
            <div
                v-if="confirmationVisible"
                class="fixed inset-0 z-[70] flex items-center justify-center bg-[#24212D]/60 p-4 backdrop-blur-sm"
                @click.self="cancelConfirmation"
            >
                <section
                    class="w-full max-w-md rounded-2xl border border-[#E5E0EB] bg-white p-6 shadow-2xl"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="confirmar-emision-title"
                >
                    <h2 id="confirmar-emision-title" class="text-lg font-bold text-[#24212D]">Confirmar emisión</h2>
                    <p class="mt-1 text-sm text-[#706A7A]">Ingresa tu contraseña actual para emitir la orden.</p>
                    <label for="orden-password" class="mt-5 block text-sm font-semibold text-[#24212D]">Contraseña actual</label>
                    <input
                        id="orden-password"
                        name="order-confirmation-password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="off"
                        data-lpignore="true"
                        data-1p-ignore="true"
                        data-bwignore="true"
                        :readonly="!passwordInputUnlocked"
                        :disabled="form.processing"
                        :aria-invalid="Boolean(form.errors.password)"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] px-3.5 py-3 text-sm text-[#24212D] outline-none focus:border-[#6042A6] focus:ring-2 focus:ring-[#6042A6]/15 disabled:bg-slate-100"
                        @focus="passwordInputUnlocked = true"
                        @input="form.clearErrors('password')"
                    >
                    <p v-if="form.errors.password" class="mt-1.5 text-sm text-red-600" role="alert">{{ form.errors.password }}</p>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] hover:bg-[#FAF9FC] disabled:cursor-not-allowed disabled:opacity-50"
                            @click="cancelConfirmation"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="rounded-xl bg-[#6042A6] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052] disabled:cursor-not-allowed disabled:opacity-50"
                            @click="confirmEmission"
                        >
                            Confirmar emisión
                        </button>
                    </div>
                </section>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>
