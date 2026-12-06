<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { hideBrokenImage, mediaUrl } from '@/utils/mediaUrl';

const props = defineProps({
    orden: {
        type: Object,
        required: true,
    },
    puede_editar: { type: Boolean, default: false },
    auditorias: { type: Array, default: () => [] },
    gasolineras: { type: Array, default: () => [] },
    vehiculos: { type: Array, default: () => [] },
});

const ordenData = computed(() => props.orden?.data ?? props.orden?.orden ?? props.orden ?? {});
const page = usePage();
const imageUrl = (path) => mediaUrl(path, page.props.server_url);
const canOperate = computed(() => Boolean(page.props.auth?.can_operate ?? page.props.can_operate));
const enlargedEvidence = ref(null);
const unavailableEvidence = ref(new Set());
const rehabilitationModalOpen = ref(false);
const editModalOpen = ref(false);
const rehabilitationForm = useForm({
    horas_vigencia: 1,
    password: '',
});
const editForm = useForm({
    gasolinera_id: '',
    horas_vigencia: 1,
    fecha_vencimiento: '',
    observaciones: '',
    detalles: [],
});

const lineasOrden = computed(() => {
    for (const key of ['detalles', 'lineas', 'items']) {
        if (Array.isArray(ordenData.value[key]) && ordenData.value[key].length) {
            return ordenData.value[key];
        }
    }

    return [];
});
const montoLinea = (linea) => Number(
    linea.monto ?? linea.monto_autorizado ?? linea.monto_autorizado_total ?? 0,
);
const totalAutorizado = computed(() => {
    const montoTotal = Number(ordenData.value.monto_total);
    return montoTotal > 0
        ? montoTotal
        : lineasOrden.value.reduce((total, linea) => total + montoLinea(linea), 0);
});
const fechaComoDate = (value) => {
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
const estadoEfectivo = (orden) => {
    const estado = String(orden?.estado || 'pendiente').toLocaleLowerCase();
    const vencimiento = fechaComoDate(
        orden?.fecha_vencimiento || orden?.expira_en || orden?.vence_asignacion || orden?.vence_apertura,
    );

    return ['pendiente', 'abierta'].includes(estado)
        && vencimiento
        && vencimiento.getTime() < Date.now()
        ? 'vencida'
        : estado;
};
const estadoActual = computed(() => estadoEfectivo(ordenData.value));

const formatCurrency = (amount) => `L ${new Intl.NumberFormat('es-HN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
}).format(Number(amount) || 0)}`;

const formatDateTime = (value) => {
    const date = fechaComoDate(value);
    if (!date) return '—';

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};

const dateTimeInputValue = (value) => {
    const date = fechaComoDate(value);
    if (!date) return '';
    const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return localDate.toISOString().slice(0, 16);
};

const formatDate = (value) => {
    if (!value) return '—';
    const dateOnly = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    const date = fechaComoDate(dateOnly ? `${value}T12:00:00-06:00` : value);
    if (!date) return '—';

    return new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium',
        timeZone: 'America/Tegucigalpa',
    }).format(date);
};

const destinoLinea = (detalle) => detalle.vehiculo?.placa
    ? `${detalle.vehiculo.placa}${detalle.vehiculo.marca ? ` · ${detalle.vehiculo.marca}` : ''}${detalle.vehiculo.modelo ? ` ${detalle.vehiculo.modelo}` : ''}`
    : detalle.descripcion_mgp || (detalle.tipo_destino === 'mgp' ? 'Planta MGP' : 'Vehículo');

const evidenciaLabel = (tipo) => ({
    bomba: 'Bomba',
    factura: 'Factura',
    tablero: 'Tablero',
    tanque: 'Tanque',
}[tipo] || tipo || 'Evidencia');

const montoDespachado = (detalle) => detalle.monto_despachado
    ?? detalle.monto_despachado_total
    ?? detalle.despacho?.monto;

const galonesDespachados = (detalle) => detalle.galones_despachados
    ?? detalle.galones
    ?? detalle.galones_aproximados
    ?? detalle.despacho?.galones;

const precioPorGalon = (detalle) => detalle.precio_por_galon
    ?? detalle.precio_galon
    ?? detalle.despacho?.precio_por_galon;

const openRehabilitationModal = () => {
    rehabilitationForm.reset();
    rehabilitationForm.clearErrors();
    rehabilitationForm.horas_vigencia = 1;
    rehabilitationModalOpen.value = true;
};

const closeRehabilitationModal = () => {
    rehabilitationModalOpen.value = false;
    rehabilitationForm.reset();
    rehabilitationForm.clearErrors();
};

const rehabilitarOrden = () => {
    rehabilitationForm.post(`/ordenes/${ordenData.value.id}/rehabilitar`, {
        preserveScroll: true,
        onSuccess: closeRehabilitationModal,
    });
};

const combustibleLabel = (detalle) => ({
    regular: 'Regular',
    super: 'Súper',
    diesel: 'Diésel',
    gasolina: 'Gasolina',
}[detalle.combustible_precio || detalle.tipo_combustible] || 'No disponible');
const stopBrokenImage = (event) => {
    hideBrokenImage(event);
    if (enlargedEvidence.value) enlargedEvidence.value = null;
};
const evidenceKey = (evidence) => String(evidence.id ?? `${evidence.tipo}-${evidence.ruta || ''}`);
const evidenceAvailable = (evidence) => Boolean(evidence.url || evidence.ruta)
    && !unavailableEvidence.value.has(evidenceKey(evidence));
const markEvidenceUnavailable = (event, evidence) => {
    hideBrokenImage(event);
    unavailableEvidence.value.add(evidenceKey(evidence));
};

const formatNumber = (value) => value == null
    ? '—'
    : new Intl.NumberFormat('es-HN', { maximumFractionDigits: 2 }).format(Number(value));

const auditoriasOrden = computed(() => [...props.auditorias]
    .sort((first, second) => (fechaComoDate(second.created_at)?.getTime() || 0)
        - (fechaComoDate(first.created_at)?.getTime() || 0)));
const displayAuditValue = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'object') return JSON.stringify(value);
    return String(value);
};

const openEditModal = () => {
    const expiry = ordenData.value.fecha_vencimiento
        || ordenData.value.expira_en
        || ordenData.value.vence_asignacion
        || ordenData.value.vence_apertura;
    editForm.clearErrors();
    editForm.gasolinera_id = String(ordenData.value.gasolinera_id ?? ordenData.value.gasolinera?.id ?? '');
    editForm.horas_vigencia = Number(ordenData.value.horas_vigencia ?? ordenData.value.vigencia_horas ?? 1);
    editForm.fecha_vencimiento = dateTimeInputValue(expiry);
    editForm.observaciones = ordenData.value.observaciones || '';
    editForm.detalles = lineasOrden.value.map((detalle) => ({
        tipo_destino: detalle.tipo_destino || (detalle.vehiculo_id || detalle.vehiculo?.id ? 'vehiculo' : 'mgp'),
        vehiculo_id: String(detalle.vehiculo_id ?? detalle.vehiculo?.id ?? ''),
        descripcion_mgp: detalle.descripcion_mgp || '',
        monto: montoLinea(detalle),
    }));
    editModalOpen.value = true;
};

const closeEditModal = () => {
    editModalOpen.value = false;
    editForm.reset();
    editForm.clearErrors();
};

const saveOrderChanges = () => {
    editForm.transform((data) => {
        const payload = {
            ...data,
            gasolinera_id: data.gasolinera_id ? Number(data.gasolinera_id) : null,
            detalles: data.detalles.map((detalle) => ({
                ...detalle,
                vehiculo_id: detalle.tipo_destino === 'vehiculo' && detalle.vehiculo_id
                    ? Number(detalle.vehiculo_id)
                    : null,
                descripcion_mgp: detalle.tipo_destino === 'mgp' ? detalle.descripcion_mgp : null,
                monto: Number(detalle.monto),
            })),
        };
        if (!payload.fecha_vencimiento) delete payload.fecha_vencimiento;

        return payload;
    });
    editForm.put(route('web.ordenes.update', { id: ordenData.value.id }), {
        preserveScroll: true,
        onSuccess: () => { editModalOpen.value = false; },
        onFinish: () => editForm.transform((data) => data),
    });
};
</script>

<template>
    <AuthenticatedLayout>
        <section class="space-y-6">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <a href="/ordenes" class="inline-flex items-center gap-2 text-xs font-semibold text-[#6042A6] hover:text-[#342052]">
                        <span aria-hidden="true">←</span> Volver al historial
                    </a>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-[#24212D]">Historial de órdenes · Detalle</h1>
                </div>
                <a href="/ordenes" class="rounded-xl border border-[#E5E0EB] bg-white px-4 py-2.5 text-xs font-semibold text-[#706A7A] transition hover:bg-[#FAF9FC]">
                    Ver historial
                </a>
                <button
                    v-if="estadoActual === 'vencida' && canOperate"
                    type="button"
                    class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-[#342052]"
                    @click="openRehabilitationModal"
                >
                    Rehabilitar Orden
                </button>
                <button
                    v-if="puede_editar && estadoActual === 'pendiente' && canOperate"
                    type="button"
                    class="rounded-xl border border-[#6042A6]/20 bg-[#EEE7FA] px-4 py-2.5 text-xs font-semibold text-[#6042A6] transition hover:bg-[#6042A6] hover:text-white"
                    @click="openEditModal"
                >
                    Editar orden
                </button>
            </header>
            <p
                v-if="estadoActual !== 'pendiente'"
                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600"
                role="note"
            >
                Esta orden no puede editarse porque ya fue abierta o procesada.
            </p>

            <section class="overflow-hidden rounded-2xl bg-[#6042A6] text-white shadow-[0_16px_40px_rgba(52,32,82,0.2)]">
                <div class="grid gap-8 p-6 sm:p-8 lg:grid-cols-[1.2fr_1fr] lg:items-end">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-white/75">Orden de combustible</span>
                            <StatusBadge :status="estadoActual" />
                        </div>
                        <h2 class="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">{{ ordenData.numero_orden || `Orden #${ordenData.id}` }}</h2>
                        <p class="mt-2 text-sm text-white/70">Emitida para {{ ordenData.conductor?.usuario?.name || ordenData.conductor?.name || 'conductor sin asignar' }}</p>
                    </div>
                    <div class="lg:text-right">
                        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-white/65">Monto total autorizado</p>
                        <p class="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">{{ formatCurrency(totalAutorizado) }}</p>
                    </div>
                </div>
                <div class="grid gap-4 border-t border-white/15 bg-[#342052]/35 px-6 py-4 text-sm sm:grid-cols-2 sm:px-8">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-white/55">Fecha y hora de emisión</p>
                        <p class="mt-1 font-medium">{{ formatDateTime(ordenData.fecha_asignacion || ordenData.fecha_emision || ordenData.created_at) }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-white/55">Fecha y hora de vencimiento</p>
                        <p class="mt-1 font-medium">{{ formatDateTime(ordenData.fecha_vencimiento || ordenData.expira_en || ordenData.vence_asignacion || ordenData.vence_apertura) }}</p>
                    </div>
                </div>
            </section>

            <section v-if="ordenData.justificacion" class="rounded-2xl border border-amber-200 bg-[#FDF1DD] p-5 sm:p-6">
                <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-amber-800">Justificación de tardanza</p>
                <p class="mt-2 whitespace-pre-line text-sm leading-6 text-[#24212D]">{{ ordenData.justificacion }}</p>
            </section>

            <section class="grid gap-5 lg:grid-cols-[0.9fr_1.1fr]">
                <article class="rounded-2xl border border-[#E5E0EB] bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#6042A6]">Información operativa</p>
                        <h2 class="mt-1 text-lg font-bold text-[#24212D]">Datos de la asignación</h2>
                    </div>
                    <dl class="space-y-4">
                        <div class="border-b border-[#F0EDF3] pb-3">
                            <dt class="text-[11px] font-semibold text-[#706A7A]">Conductor asignado</dt>
                            <dd class="mt-1 text-sm font-semibold text-[#24212D]">{{ ordenData.conductor?.usuario?.name || ordenData.conductor?.name || 'Sin conductor asignado' }}</dd>
                        </div>
                        <div class="border-b border-[#F0EDF3] pb-3">
                            <dt class="text-[11px] font-semibold text-[#706A7A]">Vehículo / Planta MGP</dt>
                            <dd class="mt-1 space-y-1 text-sm font-semibold text-[#24212D]">
                                <p v-for="(detalle, index) in lineasOrden" :key="`${detalle.id || index}-destino-${index}`">
                                    {{ destinoLinea(detalle) }}
                                    <span class="font-normal text-[#706A7A]">· {{ detalle.tipo_destino === 'mgp' ? 'MGP' : 'Vehículo' }}</span>
                                </p>
                                <p v-if="!lineasOrden.length">Sin destino registrado</p>
                            </dd>
                        </div>
                        <div class="border-b border-[#F0EDF3] pb-3">
                            <dt class="text-[11px] font-semibold text-[#706A7A]">Gasolinera afiliada</dt>
                            <dd class="mt-1 text-sm font-semibold text-[#24212D]">{{ ordenData.gasolinera?.nombre || 'Sin gasolinera' }}</dd>
                            <p v-if="ordenData.gasolinera?.direccion" class="mt-1 text-xs text-[#706A7A]">{{ ordenData.gasolinera.direccion }}</p>
                        </div>
                        <div>
                            <dt class="text-[11px] font-semibold text-[#706A7A]">Solicitud vinculada</dt>
                            <dd v-if="ordenData.solicitud" class="mt-1 text-sm font-semibold text-[#24212D]">
                                Solicitud #{{ ordenData.solicitud.id }}
                                <span v-if="ordenData.solicitud.tipo_destino" class="font-normal capitalize text-[#706A7A]">· {{ ordenData.solicitud.tipo_destino }}</span>
                            </dd>
                            <dd v-else class="mt-1 text-sm text-[#706A7A]">No hay una solicitud vinculada.</dd>
                        </div>
                    </dl>
                </article>

                <article class="rounded-2xl border border-[#E5E0EB] bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#6042A6]">Combustible</p>
                        <h2 class="mt-1 text-lg font-bold text-[#24212D]">Líneas autorizadas y despachadas</h2>
                    </div>
                    <div v-if="lineasOrden.length" class="space-y-4">
                        <article v-for="(detalle, index) in lineasOrden" :key="detalle.id || index" class="rounded-xl border border-[#E5E0EB] bg-[#FAF9FC]/70 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-[#24212D]">{{ combustibleLabel(detalle) }}</p>
                                    <p class="mt-1 text-xs text-[#706A7A]">{{ destinoLinea(detalle) }}</p>
                                </div>
                                <span class="rounded-full bg-[#EEE7FA] px-2.5 py-1 text-[10px] font-semibold capitalize text-[#6042A6]">
                                    {{ detalle.tipo_destino === 'mgp' ? 'MGP' : 'Vehículo' }}
                                </span>
                            </div>
                            <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Monto autorizado</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ formatCurrency(montoLinea(detalle)) }}</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Combustible</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ combustibleLabel(detalle) }}</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Monto despachado</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">
                                        {{ montoDespachado(detalle) != null ? formatCurrency(montoDespachado(detalle)) : 'No disponible' }}
                                    </dd>
                                </div>
                                <div v-if="galonesDespachados(detalle) != null" class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Galones</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ Number(galonesDespachados(detalle)).toLocaleString('es-HN') }} gal</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Precio por galón</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ precioPorGalon(detalle) == null ? '—' : formatCurrency(precioPorGalon(detalle)) }}</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Precio vigente desde</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ formatDate(detalle.precio_vigente_desde) }}</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Galones estimados</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ formatNumber(detalle.galones_estimados) }} gal</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Litros estimados</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ formatNumber(detalle.litros_estimados) }} L</dd>
                                </div>
                                <div class="rounded-lg bg-white p-3">
                                    <dt class="text-[10px] font-semibold uppercase tracking-wide text-[#706A7A]">Kilómetros estimados</dt>
                                    <dd class="mt-1 text-sm font-bold text-[#24212D]">{{ formatNumber(detalle.km_estimados) }} km</dd>
                                </div>
                            </dl>
                        </article>
                    </div>
                    <p v-else class="rounded-xl bg-[#FAF9FC] px-4 py-8 text-center text-sm text-[#706A7A]">Esta orden no tiene líneas de combustible registradas.</p>
                </article>
            </section>

            <section class="rounded-2xl border border-[#E5E0EB] bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#6042A6]">Trazabilidad</p>
                    <h2 class="mt-1 text-lg font-bold text-[#24212D]">Auditoría de cambios</h2>
                </div>
                <div v-if="auditoriasOrden.length" class="space-y-5">
                    <article
                        v-for="(auditoria, index) in auditoriasOrden"
                        :key="`${auditoria.orden_id}-${auditoria.created_at}-${index}`"
                        class="border-l-2 border-[#EEE7FA] pl-4"
                    >
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm font-semibold text-[#24212D]">{{ auditoria.usuario_nombre || 'Administrador' }}</p>
                            <time class="text-xs text-[#706A7A]">{{ formatDateTime(auditoria.created_at) }}</time>
                        </div>
                        <ul class="mt-3 space-y-3">
                            <li
                                v-for="(cambio, changeIndex) in (Array.isArray(auditoria.cambios) ? auditoria.cambios : [])"
                                :key="`${cambio.campo || cambio.etiqueta}-${changeIndex}`"
                                class="rounded-xl bg-[#FAF9FC] p-3"
                            >
                                <p class="text-xs font-semibold text-[#342052]">{{ cambio.etiqueta || cambio.campo || 'Campo modificado' }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs">
                                    <span class="text-slate-500">Antes: <strong class="font-semibold text-slate-700">{{ displayAuditValue(cambio.anterior) }}</strong></span>
                                    <span class="text-slate-300" aria-hidden="true">→</span>
                                    <span class="text-slate-500">Ahora: <strong class="font-semibold text-[#6042A6]">{{ displayAuditValue(cambio.nuevo) }}</strong></span>
                                </div>
                            </li>
                        </ul>
                    </article>
                </div>
                <p v-else class="rounded-xl bg-[#FAF9FC] px-4 py-6 text-center text-sm text-[#706A7A]">
                    Esta orden no registra modificaciones posteriores a su emisión.
                </p>
            </section>

            <section class="rounded-2xl border border-[#E5E0EB] bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#6042A6]">Registro visual</p>
                    <h2 class="mt-1 text-lg font-bold text-[#24212D]">Evidencias Fotográficas</h2>
                    <p class="mt-1 text-xs text-[#706A7A]">Fotografías de bomba, factura, tablero y tanque asociadas a cada línea.</p>
                </div>
                <div v-if="lineasOrden.some((detalle) => detalle.evidencias?.length)" class="space-y-5">
                    <div v-for="(detalle, index) in lineasOrden" :key="`evidencias-${detalle.id || index}`">
                        <h3 v-if="detalle.evidencias?.length" class="mb-3 text-xs font-semibold text-[#706A7A]">
                            {{ detalle.tipo_combustible === 'diesel' ? 'Diésel' : 'Gasolina' }} · {{ destinoLinea(detalle) }}
                        </h3>
                        <div v-if="detalle.evidencias?.length" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <button
                                v-for="evidencia in detalle.evidencias"
                                :key="evidencia.id"
                                type="button"
                                :disabled="!evidenceAvailable(evidencia)"
                                class="group overflow-hidden rounded-xl border border-[#E5E0EB] bg-[#FAF9FC] text-left transition hover:border-[#6042A6]/50 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 disabled:cursor-not-allowed disabled:opacity-70"
                                :aria-label="`Ampliar evidencia: ${evidenciaLabel(evidencia.tipo)}`"
                                @click="enlargedEvidence = evidencia"
                            >
                                <span class="relative grid aspect-square place-items-center bg-slate-100 px-4 text-center text-xs text-slate-500">
                                    <img
                                        v-if="evidenceAvailable(evidencia)"
                                        :src="evidencia.url || imageUrl(evidencia.ruta)"
                                        :alt="`Evidencia fotográfica: ${evidenciaLabel(evidencia.tipo)}`"
                                        class="absolute inset-0 h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]"
                                        loading="lazy"
                                        @error="markEvidenceUnavailable($event, evidencia)"
                                    >
                                    <span v-if="!evidenceAvailable(evidencia)">
                                        {{ evidencia.url || evidencia.ruta ? 'Imagen no disponible' : 'Evidencia registrada sin imagen' }}
                                    </span>
                                </span>
                                <span class="block px-3 py-2 text-xs font-semibold capitalize text-[#24212D]">{{ evidenciaLabel(evidencia.tipo) }}</span>
                            </button>
                        </div>
                    </div>
                </div>
                <p v-else class="rounded-xl bg-[#FAF9FC] px-4 py-8 text-center text-sm text-[#706A7A]">No hay evidencias fotográficas disponibles para esta orden.</p>
            </section>
        </section>

        <Transition name="modal">
        <div
            v-if="editModalOpen"
            class="fixed inset-0 z-[80] flex items-center justify-center overflow-y-auto bg-[#24212D]/55 p-4 backdrop-blur-sm"
            @click.self="closeEditModal"
        >
            <section
                class="my-auto max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-[#E5E0EB] bg-white p-5 shadow-2xl sm:p-7"
                role="dialog"
                aria-modal="true"
                aria-labelledby="editar-orden-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#6042A6]">Edición administrativa</p>
                        <h2 id="editar-orden-title" class="mt-1 text-xl font-bold text-[#24212D]">Editar orden</h2>
                        <p class="mt-1 text-sm text-[#706A7A]">{{ ordenData.numero_orden || `Orden #${ordenData.id}` }}</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-3 py-2 text-sm font-semibold text-[#706A7A] transition hover:bg-[#FAF9FC]"
                        @click="closeEditModal"
                    >
                        Cerrar
                    </button>
                </div>
                <form class="mt-5 space-y-5" @submit.prevent="saveOrderChanges">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-medium text-[#24212D]">
                            Gasolinera
                            <select v-model="editForm.gasolinera_id" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <option value="">Sin gasolinera</option>
                                <option v-for="gasolinera in gasolineras" :key="gasolinera.id" :value="String(gasolinera.id)">{{ gasolinera.nombre }}</option>
                            </select>
                            <span v-if="editForm.errors.gasolinera_id" class="mt-1 block text-xs text-rose-700">{{ editForm.errors.gasolinera_id }}</span>
                        </label>
                        <label class="text-sm font-medium text-[#24212D]">
                            Vigencia
                            <select v-model.number="editForm.horas_vigencia" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <option :value="1">1 hora</option>
                                <option :value="2">2 horas</option>
                                <option :value="3">3 horas</option>
                            </select>
                            <span v-if="editForm.errors.horas_vigencia" class="mt-1 block text-xs text-rose-700">{{ editForm.errors.horas_vigencia }}</span>
                        </label>
                        <label class="text-sm font-medium text-[#24212D] sm:col-span-2">
                            Fecha y hora de vencimiento
                            <input v-model="editForm.fecha_vencimiento" type="datetime-local" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                            <span v-if="editForm.errors.fecha_vencimiento" class="mt-1 block text-xs text-rose-700">{{ editForm.errors.fecha_vencimiento }}</span>
                        </label>
                        <label class="text-sm font-medium text-[#24212D] sm:col-span-2">
                            Observaciones
                            <textarea v-model="editForm.observaciones" rows="2" maxlength="1000" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]" />
                            <span v-if="editForm.errors.observaciones" class="mt-1 block text-xs text-rose-700">{{ editForm.errors.observaciones }}</span>
                        </label>
                    </div>

                    <div v-if="editForm.detalles.length" class="space-y-4">
                        <h3 class="text-sm font-bold text-[#24212D]">Líneas autorizadas</h3>
                        <article v-for="(detalle, index) in editForm.detalles" :key="index" class="rounded-xl border border-[#E5E0EB] bg-[#FAF9FC]/70 p-4">
                            <p class="mb-3 text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Línea {{ index + 1 }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="text-sm font-medium text-[#24212D]">
                                    Tipo de destino
                                    <select v-model="detalle.tipo_destino" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                        <option value="vehiculo">Vehículo</option>
                                        <option value="mgp">Planta MGP</option>
                                    </select>
                                    <span v-if="editForm.errors[`detalles.${index}.tipo_destino`]" class="mt-1 block text-xs text-rose-700">{{ editForm.errors[`detalles.${index}.tipo_destino`] }}</span>
                                </label>
                                <label v-if="detalle.tipo_destino === 'vehiculo'" class="text-sm font-medium text-[#24212D]">
                                    Vehículo
                                    <select v-model="detalle.vehiculo_id" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                        <option v-if="detalle.vehiculo_id && !vehiculos.some((vehiculo) => String(vehiculo.id) === String(detalle.vehiculo_id))" :value="detalle.vehiculo_id">
                                            {{ destinoLinea(lineasOrden[index] || {}) }}
                                        </option>
                                        <option v-for="vehiculo in vehiculos" :key="vehiculo.id" :value="String(vehiculo.id)">
                                            {{ vehiculo.placa }} · {{ vehiculo.marca || '' }} {{ vehiculo.modelo || '' }}
                                        </option>
                                    </select>
                                    <span v-if="editForm.errors[`detalles.${index}.vehiculo_id`]" class="mt-1 block text-xs text-rose-700">{{ editForm.errors[`detalles.${index}.vehiculo_id`] }}</span>
                                </label>
                                <label v-else class="text-sm font-medium text-[#24212D]">
                                    Descripción MGP
                                    <input v-model="detalle.descripcion_mgp" type="text" maxlength="150" class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                    <span v-if="editForm.errors[`detalles.${index}.descripcion_mgp`]" class="mt-1 block text-xs text-rose-700">{{ editForm.errors[`detalles.${index}.descripcion_mgp`] }}</span>
                                </label>
                                <label class="text-sm font-medium text-[#24212D] sm:col-span-2">
                                    Monto autorizado (L)
                                    <input v-model="detalle.monto" type="number" min="0.01" max="99999999.99" step="0.01" required class="mt-1.5 w-full rounded-xl border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                    <span v-if="editForm.errors[`detalles.${index}.monto`]" class="mt-1 block text-xs text-rose-700">{{ editForm.errors[`detalles.${index}.monto`] }}</span>
                                </label>
                            </div>
                        </article>
                        <p v-if="editForm.errors.detalles" class="text-xs text-rose-700">{{ editForm.errors.detalles }}</p>
                    </div>

                    <p v-if="editForm.errors.estado" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert">{{ editForm.errors.estado }}</p>
                    <p v-if="editForm.errors.orden" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert">{{ editForm.errors.orden }}</p>
                    <p v-if="editForm.errors.api" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert">{{ editForm.errors.api }}</p>
                    <div class="flex flex-col-reverse gap-3 border-t border-[#E5E0EB] pt-4 sm:flex-row sm:justify-end">
                        <button type="button" class="rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] hover:bg-[#FAF9FC]" @click="closeEditModal">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="editForm.processing" class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#4E338E] disabled:cursor-wait disabled:opacity-50">
                            {{ editForm.processing ? 'Guardando…' : 'Guardar cambios' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
        </Transition>

        <Transition name="modal">
        <div
            v-if="enlargedEvidence"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-[#17131F]/90 p-4 sm:p-8"
            role="dialog"
            aria-modal="true"
            :aria-label="`Evidencia ampliada: ${evidenciaLabel(enlargedEvidence.tipo)}`"
            @click.self="enlargedEvidence = null"
            @keydown.esc="enlargedEvidence = null"
        >
            <button
                type="button"
                class="absolute right-4 top-4 rounded-full bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20"
                aria-label="Cerrar imagen ampliada"
                @click="enlargedEvidence = null"
            >
                Cerrar
            </button>
            <img
                :src="enlargedEvidence.url || imageUrl(enlargedEvidence.ruta)"
                :alt="`Evidencia fotográfica: ${evidenciaLabel(enlargedEvidence.tipo)}`"
                class="max-h-full max-w-full rounded-xl object-contain shadow-2xl"
                @error="stopBrokenImage"
                @click.stop
            >
        </div>
        </Transition>

        <Transition name="modal">
        <div
            v-if="rehabilitationModalOpen"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-[#24212D]/55 p-4 backdrop-blur-sm"
            @click.self="closeRehabilitationModal"
        >
            <section
                class="w-full max-w-md rounded-2xl border border-[#E5E0EB] bg-white p-6 shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="rehabilitar-orden-title"
            >
                <h2 id="rehabilitar-orden-title" class="text-lg font-bold text-[#24212D]">Rehabilitar orden vencida</h2>
                <p class="mt-1 text-sm text-[#706A7A]">La orden volverá a estar disponible por el periodo elegido.</p>
                <form class="mt-5 space-y-4" @submit.prevent="rehabilitarOrden">
                    <div>
                        <label for="rehabilitar-horas" class="mb-1.5 block text-sm font-semibold text-[#24212D]">Nueva vigencia</label>
                        <select
                            id="rehabilitar-horas"
                            v-model.number="rehabilitationForm.horas_vigencia"
                            required
                            class="w-full rounded-xl border border-[#E5E0EB] bg-white px-3 py-2.5 text-sm text-[#24212D] outline-none focus:border-[#6042A6]"
                        >
                            <option :value="1">1 hora</option>
                            <option :value="2">2 horas</option>
                            <option :value="3">3 horas</option>
                        </select>
                        <p v-if="rehabilitationForm.errors.horas_vigencia" class="mt-1 text-xs text-rose-700">{{ rehabilitationForm.errors.horas_vigencia }}</p>
                    </div>
                    <div>
                        <label for="rehabilitar-password" class="mb-1.5 block text-sm font-semibold text-[#24212D]">Contraseña del administrador</label>
                        <input
                            id="rehabilitar-password"
                            v-model="rehabilitationForm.password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="w-full rounded-xl border border-[#E5E0EB] px-3 py-2.5 text-sm text-[#24212D] outline-none focus:border-[#6042A6]"
                        >
                        <p v-if="rehabilitationForm.errors.password" class="mt-1 text-xs text-rose-700">{{ rehabilitationForm.errors.password }}</p>
                    </div>
                    <div class="flex flex-col-reverse gap-3 border-t border-[#E5E0EB] pt-4 sm:flex-row sm:justify-end">
                        <button type="button" class="rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] hover:bg-[#FAF9FC]" @click="closeRehabilitationModal">
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="rehabilitationForm.processing || !canOperate"
                            class="rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ rehabilitationForm.processing ? 'Rehabilitando…' : 'Confirmar rehabilitación' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
        </Transition>
    </AuthenticatedLayout>
</template>
