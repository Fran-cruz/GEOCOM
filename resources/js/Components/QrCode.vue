<script setup>
import QRCode from 'qrcode';
import { ref, watch } from 'vue';

const props = defineProps({
    value: { type: [String, Number], default: '' },
    alt: { type: String, default: 'Código QR' },
    filename: { type: String, default: 'codigo-qr.png' },
});

const image = ref('');
const error = ref('');
let generation = 0;

const generate = async (value) => {
    const currentGeneration = ++generation;
    image.value = '';
    error.value = '';
    if (!String(value || '').trim()) return;

    try {
        const dataUrl = await QRCode.toDataURL(String(value), {
            errorCorrectionLevel: 'M',
            margin: 2,
            width: 240,
        });
        if (currentGeneration === generation) image.value = dataUrl;
    } catch {
        if (currentGeneration === generation) {
            error.value = 'No se pudo generar la imagen del código QR.';
        }
    }
};

watch(() => props.value, generate, { immediate: true });
</script>

<template>
    <div class="flex min-h-48 flex-col items-center justify-center gap-3 rounded-xl border border-slate-200 bg-white p-3">
        <img v-if="image" :src="image" :alt="alt" class="h-48 w-48 object-contain">
        <p v-else-if="error" role="alert" class="text-center text-sm text-rose-700">{{ error }}</p>
        <p v-else class="text-sm text-slate-500">No hay un código QR disponible.</p>
        <a
            v-if="image"
            :href="image"
            :download="filename"
            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-700"
        >
            Descargar QR
        </a>
    </div>
</template>
