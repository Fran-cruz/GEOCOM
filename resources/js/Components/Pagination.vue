<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    links: {
        type: Array,
        default: () => [],
    },
});

const visibleLinks = computed(() => props.links.length > 3 ? props.links : []);
const labelFor = (label) => {
    const text = String(label)
        .replace(/<[^>]*>/g, '')
        .replace(/&laquo;|&raquo;|&#171;|&#187;/gi, '')
        .trim();
    const normalized = text.toLocaleLowerCase();

    if (normalized.includes('previous') || normalized.includes('anterior')) return 'Anterior';
    if (normalized.includes('next') || normalized.includes('siguiente')) return 'Siguiente';
    return text;
};
</script>

<template>
    <nav v-if="visibleLinks.length" aria-label="Paginación" class="mt-4 flex flex-wrap items-center gap-1">
        <template v-for="(link, key) in links" :key="key">
            <span
                v-if="link.url === null"
                class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-400"
                aria-disabled="true"
            >{{ labelFor(link.label) }}</span>
            <Link
                v-else
                :href="link.url"
                class="rounded-lg border px-3 py-2 text-sm transition"
                preserve-scroll
                :class="link.active
                    ? 'border-[#6042A6] bg-[#6042A6] font-semibold text-white'
                    : 'border-slate-200 bg-white text-slate-700 hover:bg-[#EEE7FA]'"
                :aria-current="link.active ? 'page' : undefined"
            >{{ labelFor(link.label) }}</Link>
        </template>
    </nav>
</template>