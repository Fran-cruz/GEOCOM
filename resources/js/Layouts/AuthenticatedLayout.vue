<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const page = usePage();
const mobileMenuOpen = ref(false);
const profileOpen = ref(false);
const interfaceScale = ref('normal');
const user = computed(() => page.props.auth?.user);
const canConsult = computed(() => Boolean(page.props.auth?.can_consult));
const canOperate = computed(() => Boolean(page.props.auth?.can_operate));
const flash = computed(() => page.props.flash || {});
const showSuccessFlash = computed(() => {
    const message = String(flash.value.success || '').trim().toLocaleLowerCase();
    return message.length > 0 && !message.startsWith('bienvenido');
});
const currentPath = computed(() => page.url.split('?')[0] || '/');
const userRoles = computed(() => {
    const roles = Array.isArray(user.value?.roles) ? user.value.roles : [];
    const names = roles
        .map((role) => typeof role === 'string' ? role : role?.nombre || role?.name || role?.slug)
        .filter(Boolean);

    return names.length ? names : (user.value?.rol ? [user.value.rol] : []);
});

const navigation = computed(() => [
    { label: 'Dashboard', href: '/dashboard', short: 'D' },
    { label: 'Solicitudes', href: '/solicitudes', short: 'S' },
    { label: 'Órdenes', href: '/ordenes', short: 'O' },
    { label: 'Conductores', href: '/conductores', short: 'C' },
    { label: 'Vehículos', href: '/vehiculos', short: 'V' },
    { label: 'Gasolineras', href: '/gasolineras', short: 'G' },
    { label: 'Reportes', href: '/reportes', short: 'R' },
    { label: 'Cierre Contable', href: '/cierre-contable', short: 'CC', roles: ['admin', 'contabilidad'] },
    { label: 'Auditoría', href: '/auditoria', short: 'A', roles: ['admin', 'supervisor'] },
    { label: 'Tarifas', href: '/combustibles', short: 'T' },
].filter((item) => !item.roles || item.roles.includes(user.value?.rol)));

const roleLabel = computed(() => {
    const roles = {
        admin: 'Administrador',
        supervisor: 'Supervisor',
        contabilidad: 'Contabilidad',
    };

    const role = user.value?.rol || userRoles.value[0];
    return roles[String(role || '').toLocaleLowerCase()] || role || 'Usuario';
});

const isActive = (href) => {
    if (href === '/ordenes') {
        return currentPath.value === href || currentPath.value.startsWith(`${href}/`);
    }

    return currentPath.value === href;
};

const closeMobileMenu = () => {
    mobileMenuOpen.value = false;
};

const openProfile = () => {
    closeMobileMenu();
    profileOpen.value = true;
};

const setInterfaceScale = (scale) => {
    interfaceScale.value = scale;
    localStorage.setItem('geocom-interface-scale', scale);
    document.documentElement.style.fontSize = scale === 'large' ? '18px' : '';
};

const closeProfileOnEscape = (event) => {
    if (event.key === 'Escape') {
        profileOpen.value = false;
    }
};

const logout = () => {
    router.post('/logout');
};

onMounted(() => {
    const savedScale = localStorage.getItem('geocom-interface-scale');
    setInterfaceScale(savedScale === 'large' ? 'large' : 'normal');
    window.addEventListener('keydown', closeProfileOnEscape);
});

onUnmounted(() => {
    window.removeEventListener('keydown', closeProfileOnEscape);
});

watch(currentPath, closeMobileMenu);
</script>

<template>
    <div class="min-h-screen bg-[#FAF9FC] text-[#24212D]" style="font-family: 'Instrument Sans', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif">
        <button
            v-if="mobileMenuOpen"
            type="button"
            class="fixed inset-0 z-40 bg-slate-950/55 md:hidden"
            aria-label="Cerrar menú de navegación"
            @click="closeMobileMenu"
        />

        <aside
            class="fixed inset-y-0 left-0 z-50 flex h-screen w-72 -translate-x-full flex-col overflow-y-auto bg-[#342052] text-white shadow-[12px_0_40px_rgba(52,32,82,0.12)] transition-transform duration-200 md:translate-x-0"
            :class="{ 'translate-x-0': mobileMenuOpen }"
        >
            <div class="flex items-center justify-between border-b border-white/10 bg-[#342052] px-6 py-6">
                <Link
                    href="/dashboard"
                    class="flex items-center gap-3 rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-[#EEE7FA]"
                    aria-label="GESTCOM, ir al dashboard"
                    @click="closeMobileMenu"
                >
                    <img
                        src="/Images/logo-gestcom.png"
                        alt="GESTCOM"
                        class="h-14 w-auto max-w-20 shrink-0 object-contain brightness-0 invert"
                    >
                    <span class="max-w-28 text-xs leading-5 tracking-wide text-white/75">Gestión institucional</span>
                </Link>
                <button
                    type="button"
                    class="grid h-9 w-9 place-items-center rounded-lg text-white/60 transition hover:bg-white/10 hover:text-white md:hidden"
                    aria-label="Cerrar menú"
                    @click="closeMobileMenu"
                >
                    <svg viewBox="0 0 20 20" fill="none" class="h-5 w-5" aria-hidden="true">
                        <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-linecap="round" stroke-width="1.7" />
                    </svg>
                </button>
            </div>

            <div class="px-5 pt-7">
                <p class="px-3 text-xs font-bold uppercase tracking-[0.18em] text-white/50">Menú principal</p>
                <nav v-if="canConsult" aria-label="Navegación principal" class="mt-3 space-y-1.5">
                    <Link
                        v-for="item in navigation"
                        :key="item.href"
                        :href="item.href"
                        class="group flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EEE7FA]"
                        :class="isActive(item.href)
                            ? 'bg-[#6042A6] text-white shadow-[0_8px_24px_rgba(20,10,40,0.18)]'
                            : 'text-white/70 hover:bg-white/8 hover:text-white'"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        @click="closeMobileMenu"
                    >
                        <span
                            class="grid h-8 min-w-8 place-items-center rounded-lg border text-xs font-bold transition"
                            :class="isActive(item.href)
                                ? 'border-white/20 bg-white/12 text-white'
                                : 'border-white/10 bg-white/5 text-white/55 group-hover:border-white/20 group-hover:text-white'"
                            aria-hidden="true"
                        >
                            {{ item.short }}
                        </span>
                        <span>{{ item.label }}</span>
                        <span v-if="isActive(item.href)" class="ml-auto h-1.5 w-1.5 rounded-full bg-[#EEE7FA]" />
                    </Link>
                </nav>
                <p v-else class="mt-3 rounded-xl bg-white/5 px-3 py-3 text-sm leading-6 text-white/70">
                    Tu cuenta no tiene acceso a los módulos de consulta.
                </p>
            </div>

            <div class="mt-auto px-5 pb-5 pt-8">
                <button
                    v-if="user"
                    type="button"
                    class="group w-full rounded-2xl border border-white/10 bg-white/5 p-4 text-left transition hover:border-white/25 hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EEE7FA]"
                    :aria-expanded="profileOpen"
                    aria-controls="profile-settings-dialog"
                    :aria-label="`Perfil y configuración de ${user.name}`"
                    @click="openProfile"
                >
                    <div class="flex items-center gap-3">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[#6042A6] text-sm font-bold text-white">
                            {{ user?.name?.slice(0, 1)?.toUpperCase() || 'U' }}
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-white">{{ user?.name || 'Usuario' }}</span>
                            <span class="mt-0.5 block truncate text-xs text-white/60">{{ roleLabel }}</span>
                        </span>
                        <svg viewBox="0 0 20 20" fill="none" class="ml-auto h-4 w-4 shrink-0 text-white/45 transition group-hover:translate-x-0.5 group-hover:text-white" aria-hidden="true">
                            <path d="m7.5 4 6 6-6 6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" />
                        </svg>
                    </div>
                </button>
                <p class="mt-4 px-1 text-xs tracking-wide text-white/45">GESTCOM · Portal institucional</p>
            </div>
        </aside>

        <div class="min-h-screen md:pl-72">
            <header class="sticky top-0 z-30 border-b border-[#E5E0EB]/80 bg-white/95 backdrop-blur">
                <div class="mx-auto flex min-h-[76px] max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-7 lg:px-9">
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-[#E5E0EB] text-[#342052] transition hover:bg-[#EEE7FA] md:hidden"
                            :aria-expanded="mobileMenuOpen"
                            aria-label="Abrir menú de navegación"
                            @click="mobileMenuOpen = true"
                        >
                            <svg viewBox="0 0 20 20" fill="none" class="h-5 w-5" aria-hidden="true">
                                <path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor" stroke-linecap="round" stroke-width="1.6" />
                            </svg>
                        </button>
                        <div class="min-w-0">
                            <span class="inline-flex rounded-full bg-[#EEE7FA] px-2.5 py-1.5 text-xs font-bold uppercase tracking-[0.14em] text-[#6042A6]">
                                Portal institucional
                            </span>
                            <p class="mt-1 truncate text-base font-semibold text-[#24212D]">
                                {{ user ? `Bienvenido, ${user.name}` : 'Bienvenido a GESTCOM' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-3 sm:gap-4">
                        <div v-if="user" class="hidden text-right sm:block">
                            <p class="max-w-48 truncate text-sm font-semibold text-[#24212D]">{{ user.name }}</p>
                            <p class="mt-0.5 text-xs text-[#706A7A]">{{ roleLabel }}</p>
                        </div>
                        <span v-if="user" class="hidden h-9 w-px bg-[#E5E0EB] sm:block" />
                        <button
                            v-if="user"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E0EB] px-4 py-2.5 text-sm font-semibold text-[#706A7A] transition hover:border-[#6042A6]/30 hover:bg-[#EEE7FA] hover:text-[#6042A6] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/30"
                            @click="logout"
                        >
                            <svg viewBox="0 0 20 20" fill="none" class="h-4 w-4" aria-hidden="true">
                                <path d="M8 3.5H4.5a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1H8m3-3 3.5-3.5L11 6.5m3.5 3.5H7" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" />
                            </svg>
                            <span class="hidden sm:inline">Cerrar sesión</span>
                        </button>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1600px] px-4 py-7 sm:px-8 sm:py-9 lg:px-10">
                <div v-if="showSuccessFlash || flash.error" class="mb-6 space-y-3">
                    <div
                        v-if="showSuccessFlash"
                        class="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-base text-emerald-800"
                        role="status"
                    >
                        <span class="font-semibold">Listo</span>
                        <span>{{ flash.success }}</span>
                    </div>
                    <div
                        v-if="flash.error"
                        class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-5 py-4 text-base text-rose-800"
                        role="alert"
                    >
                        <span class="font-semibold">Atención</span>
                        <span>{{ flash.error }}</span>
                    </div>
                </div>
                <slot />
            </main>
        </div>

        <div
            v-if="profileOpen"
            class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4 backdrop-blur-sm"
            @click.self="profileOpen = false"
        >
            <section
                id="profile-settings-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="profile-settings-title"
                class="my-auto w-full max-w-2xl overflow-hidden rounded-2xl border border-[#E5E0EB] bg-white shadow-2xl"
            >
                <header class="flex items-start justify-between gap-4 border-b border-[#E5E0EB] px-6 py-5 sm:px-8">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#6042A6]">Cuenta</p>
                        <h2 id="profile-settings-title" class="mt-1 text-2xl font-bold text-[#24212D]">Perfil y Configuración</h2>
                    </div>
                    <button
                        type="button"
                        class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-[#706A7A] transition hover:bg-[#EEE7FA] hover:text-[#342052] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40"
                        aria-label="Cerrar perfil y configuración"
                        @click="profileOpen = false"
                    >
                        <svg viewBox="0 0 20 20" fill="none" class="h-5 w-5" aria-hidden="true">
                            <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-linecap="round" stroke-width="1.7" />
                        </svg>
                    </button>
                </header>

                <div class="grid gap-6 px-6 py-6 sm:px-8 md:grid-cols-2">
                    <section class="space-y-4" aria-labelledby="profile-data-title">
                        <div>
                            <h3 id="profile-data-title" class="text-base font-semibold text-[#24212D]">Datos de la sesión</h3>
                            <p class="mt-1 text-sm text-[#706A7A]">Información de la cuenta autenticada.</p>
                        </div>
                        <dl class="space-y-3 rounded-xl border border-[#E5E0EB] bg-[#FAF9FC] p-4">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Nombre</dt>
                                <dd class="mt-1 break-words text-sm font-medium text-[#24212D]">{{ user?.name || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Correo</dt>
                                <dd class="mt-1 break-words text-sm font-medium text-[#24212D]">{{ user?.email || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Rol / roles asignados</dt>
                                <dd class="mt-2 flex flex-wrap gap-2">
                                    <span
                                        v-for="role in userRoles"
                                        :key="role"
                                        class="rounded-full bg-[#EEE7FA] px-3 py-1 text-xs font-semibold text-[#6042A6]"
                                    >
                                        {{ ({ admin: 'Administrador', supervisor: 'Supervisor', contabilidad: 'Contabilidad' })[String(role).toLocaleLowerCase()] || role }}
                                    </span>
                                    <span v-if="userRoles.length === 0" class="text-sm text-[#706A7A]">Sin rol informado</span>
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section class="space-y-4" aria-labelledby="visual-settings-title">
                        <div>
                            <h3 id="visual-settings-title" class="text-base font-semibold text-[#24212D]">Preferencias visuales</h3>
                            <p class="mt-1 text-sm text-[#706A7A]">Se guardan en este navegador.</p>
                        </div>
                        <div class="space-y-4 rounded-xl border border-[#E5E0EB] bg-[#FAF9FC] p-4">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-medium text-[#24212D]">Tema</span>
                                <span class="rounded-full border border-[#E5E0EB] bg-white px-3 py-1 text-xs font-medium text-[#706A7A]">
                                    Claro institucional
                                </span>
                            </div>
                            <fieldset>
                                <legend class="text-sm font-medium text-[#24212D]">Tamaño del texto</legend>
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        class="rounded-lg border px-3 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40"
                                        :class="interfaceScale === 'normal'
                                            ? 'border-[#6042A6] bg-[#EEE7FA] text-[#342052]'
                                            : 'border-[#E5E0EB] bg-white text-[#706A7A] hover:bg-slate-50'"
                                        :aria-pressed="interfaceScale === 'normal'"
                                        @click="setInterfaceScale('normal')"
                                    >
                                        Estándar
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border px-3 py-2 text-base font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40"
                                        :class="interfaceScale === 'large'
                                            ? 'border-[#6042A6] bg-[#EEE7FA] text-[#342052]'
                                            : 'border-[#E5E0EB] bg-white text-[#706A7A] hover:bg-slate-50'"
                                        :aria-pressed="interfaceScale === 'large'"
                                        @click="setInterfaceScale('large')"
                                    >
                                        Grande
                                    </button>
                                </div>
                            </fieldset>
                        </div>
                    </section>
                </div>
            </section>
        </div>
    </div>
</template>
