<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
});

const badgeClasses = computed(() => {
    const key = props.status?.toLowerCase();
    const map = {
        pendiente: 'bg-[#FDF1DD] text-[#8A5A00] border-[#F5A623]',
        abierta: 'bg-[#E3EEFB] text-[#285C91] border-[#4A90D9]',
        abierta_tarde: 'bg-[#E3EEFB] text-[#285C91] border-[#4A90D9]',
        aprobada: 'bg-emerald-100 text-emerald-800 border-emerald-300',
        completada: 'bg-[#E3F1E4] text-[#2E7D32] border-[#2E7D32]',
        completada_tarde: 'bg-[#E3F1E4] text-[#2E7D32] border-[#2E7D32]',
        ejecutada: 'bg-emerald-100 text-emerald-800 border-emerald-300',
        rechazada: 'bg-red-100 text-red-800 border-red-300',
        vencida: 'bg-[#FAE3E3] text-[#C62828] border-[#C62828]',
        cancelada: 'bg-rose-50 text-rose-700 border-rose-200',
        asignada: 'bg-blue-100 text-blue-800 border-blue-300',
        nueva_semana: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        sin_cambios: 'bg-blue-50 text-blue-700 border-blue-200',
        fuente_caida: 'bg-rose-50 text-rose-700 border-rose-200',
        revision: 'bg-amber-50 text-amber-700 border-amber-200',
        sin_verificar: 'bg-amber-50 text-amber-700 border-amber-200',
        corregido_manual: 'bg-violet-50 text-violet-700 border-violet-200',
        'contabilidad.cerrar': 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'contabilidad.reabrir': 'bg-rose-50 text-rose-700 border-rose-200',
        'contabilidad.registrar_importe': 'bg-blue-50 text-blue-700 border-blue-200',
        'orden.emitir': 'bg-violet-50 text-violet-700 border-violet-200',
        'orden.rehabilitar': 'bg-amber-50 text-amber-700 border-amber-200',
        'solicitud.rechazar': 'bg-rose-50 text-rose-700 border-rose-200',
        'combustible.corregir_tarifa': 'bg-violet-50 text-violet-700 border-violet-200',
    };
    return map[key] || 'bg-gray-100 text-gray-800 border-gray-300';
});

const badgeLabel = computed(() => props.status.replaceAll('.', ' ').replaceAll('_', ' '));
</script>

<template>
    <span class="px-2.5 py-0.5 text-xs font-medium rounded-full border capitalize" :class="badgeClasses">
        {{ badgeLabel }}
    </span>
</template>