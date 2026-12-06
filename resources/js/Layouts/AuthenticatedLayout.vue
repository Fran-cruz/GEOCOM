<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const page = usePage();
const mobileMenuOpen = ref(false);
const profileOpen = ref(false);
const interfaceScale = ref('normal');
const user = computed(() => page.props.auth?.user);
const profileForm = useForm({ nombre: '', correo: '', telefono: '', contrasena_actual: '' });
const passwordForm = useForm({
    contrasena_actual: '',
    contrasena: '',
    contrasena_confirmation: '',
});
const canEditPhone = computed(() => userRoles.value.includes('conductor'));
const emailChanged = computed(() => profileForm.correo.trim().toLocaleLowerCase()
    !== String(user.value?.email || '').trim().toLocaleLowerCase());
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
    { label: 'Dashboard', href: '/dashboard', icon: 'dashboard' },
    { label: 'Solicitudes', href: '/solicitudes', icon: 'requests' },
    { label: 'Historial', href: '/ordenes', icon: 'history' },
    { label: 'Conductores', href: '/conductores', icon: 'drivers' },
    { label: 'Vehículos', href: '/vehiculos', icon: 'vehicles' },
    { label: 'Gasolineras', href: '/gasolineras', icon: 'stations' },
    { label: 'Reportes', href: '/reportes', icon: 'reports' },
    { label: 'Auditoría', href: '/auditoria', icon: 'audit', roles: ['admin'] },
    { label: 'Tarifas', href: '/combustibles', icon: 'fuel' },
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
    profileForm.clearErrors();
    profileForm.nombre = user.value?.name || '';
    profileForm.correo = user.value?.email || '';
    profileForm.telefono = user.value?.telefono || '';
    profileForm.contrasena_actual = '';
    passwordForm.reset();
    passwordForm.clearErrors();
    profileOpen.value = true;
};

const saveProfile = () => {
    profileForm.transform((data) => {
        const { telefono, ...profile } = data;
        return canEditPhone.value ? data : profile;
    }).put('/perfil', {
        preserveScroll: true,
        onSuccess: () => { profileForm.contrasena_actual = ''; },
    });
};

const savePassword = () => {
    passwordForm.put('/perfil/contrasena', {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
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
    <div class="min-h-screen bg-slate-50/90 text-[#24212D] [background-image:radial-gradient(ellipse_at_55%_-10%,rgba(124,92,190,0.10),transparent_42%)]">
        <button
            v-if="mobileMenuOpen"
            type="button"
            class="fixed inset-0 z-40 bg-slate-950/55 md:hidden"
            aria-label="Cerrar menú de navegación"
            @click="closeMobileMenu"
        />

        <aside
            class="fixed inset-y-0 left-0 z-50 flex h-screen w-72 -translate-x-full flex-col overflow-y-auto bg-gradient-to-b from-[#331B5C] via-[#2B164F] to-[#21103E] text-white shadow-[12px_0_40px_rgba(52,32,82,0.12)] transition-transform duration-200 md:translate-x-0"
            :class="{ 'translate-x-0': mobileMenuOpen }"
        >
            <div class="flex items-center justify-between border-b border-white/10 px-6 py-6">
                <Link
                    href="/dashboard"
                    class="flex min-w-0 items-center gap-3 rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-[#EEE7FA]"
                    aria-label="GESTCOM, ir al dashboard"
                    @click="closeMobileMenu"
                >
                    <img
                        src="/Images/logo-gestcom.png"
                        alt="GESTCOM"
                        class="h-12 w-auto max-w-14 shrink-0 object-contain brightness-0 invert"
                    >
                    <span class="max-w-32 text-xs leading-5 tracking-wide text-white/75">Gestión de combustible</span>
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
                        class="group flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition-all duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EEE7FA]"
                        :class="isActive(item.href)
                            ? 'bg-white/15 text-white shadow-sm'
                            : 'text-white/70 hover:bg-white/10 hover:text-white hover:translate-x-0.5'"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        @click="closeMobileMenu"
                    >
                        <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5 shrink-0" aria-hidden="true">
                            <path
                                v-if="item.icon === 'dashboard'"
                                d="M4 4h6v6H4zM14 4h6v4h-6zM14 12h6v8h-6zM4 14h6v6H4z"
                                stroke="currentColor" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'requests'"
                                d="M7 4.5h8l3 3V19a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 19V6A1.5 1.5 0 0 1 7.5 4.5ZM14 4.5V8h4M9 12h6m-6 3.5h6"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'history'"
                                d="M4.5 8A8 8 0 1 1 4 13m.5-9v4h4m3.5-1v5l3 2"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'drivers'"
                                d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20m6-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6-7.5a3.5 3.5 0 0 1 0 6.8m2 3.2a3.5 3.5 0 0 1 2 3.2V20"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'vehicles'"
                                d="m3 13 1.5-5h15L21 13v5h-2v-2H5v2H3v-5Zm2 0h14m-11-5 1-3h6l1 3M6.5 13.5h.01m11 0h.01"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'stations'"
                                d="M5 20V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v15M3 20h14M8 7h4v4H8zm7-1h2l2 2v8a2 2 0 0 0 4 0v-5h-3"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'reports'"
                                d="M4 19.5h16M6.5 16V10m5 6V5m5 11v-8"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else-if="item.icon === 'audit'"
                                d="M7 4h10a2 2 0 0 1 2 2v13H5V6a2 2 0 0 1 2-2Zm2 4h6m-6 4h6m-6 4h3"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                            <path
                                v-else
                                d="M12 3v18m4-14.5c-1-1-2.3-1.5-4-1.5-2.2 0-4 1.2-4 3s1.8 3 4 3 4 1.2 4 3-1.8 3-4 3c-1.7 0-3-.5-4-1.5"
                                stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75"
                            />
                        </svg>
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
                <p class="mt-4 px-1 text-xs tracking-wide text-white/45">GESTCOM · Gestión de combustible</p>
            </div>
        </aside>

        <div class="min-h-screen md:pl-72">
            <header class="sticky top-0 z-30 border-b border-slate-200/60 bg-white/80 backdrop-blur-md">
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
                            <p class="truncate text-base font-semibold text-[#24212D]">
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
                            class="inline-flex items-center gap-2 rounded-xl bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#4E338E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#6042A6]/40 focus-visible:ring-offset-2"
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
                <Transition name="page-enter" mode="out-in" appear>
                    <div :key="currentPath">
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
                    </div>
                </Transition>
            </main>
        </div>

        <Transition name="modal">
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

                <div class="space-y-6 px-6 py-6 sm:px-8">
                    <form class="space-y-4" aria-labelledby="profile-data-title" @submit.prevent="saveProfile">
                        <div>
                            <h3 id="profile-data-title" class="text-base font-semibold text-[#24212D]">Mi perfil</h3>
                            <p class="mt-1 text-sm text-[#706A7A]">Los cambios se guardan en tu cuenta de GEOCOM.</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="text-sm font-medium text-[#24212D]">
                                Nombre
                                <input v-model="profileForm.nombre" required minlength="2" maxlength="100" autocomplete="name" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="profileForm.errors.nombre" class="mt-1 block text-xs text-rose-700">{{ profileForm.errors.nombre }}</span>
                            </label>
                            <label class="text-sm font-medium text-[#24212D]">
                                Correo electrónico
                                <input v-model="profileForm.correo" required type="email" maxlength="254" autocomplete="email" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="profileForm.errors.correo" class="mt-1 block text-xs text-rose-700">{{ profileForm.errors.correo }}</span>
                            </label>
                            <label class="text-sm font-medium text-[#24212D]">
                                Número de teléfono
                                <input v-model="profileForm.telefono" type="tel" maxlength="20" :disabled="!canEditPhone" autocomplete="tel" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6] disabled:bg-slate-100 disabled:text-slate-500">
                                <span v-if="profileForm.errors.telefono" class="mt-1 block text-xs text-rose-700">{{ profileForm.errors.telefono }}</span>
                                <span v-if="!canEditPhone" class="mt-1 block text-xs text-[#706A7A]">GEOCOM solo permite editar el teléfono de perfiles con ficha de conductor.</span>
                            </label>
                            <label v-if="emailChanged" class="text-sm font-medium text-[#24212D]">
                                Contraseña actual para confirmar el cambio de correo
                                <input v-model="profileForm.contrasena_actual" required type="password" autocomplete="current-password" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="profileForm.errors.contrasena_actual" class="mt-1 block text-xs text-rose-700">{{ profileForm.errors.contrasena_actual }}</span>
                            </label>
                        </div>
                        <p v-if="profileForm.errors.api" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ profileForm.errors.api }}</p>
                        <button type="submit" :disabled="profileForm.processing" class="rounded-lg bg-[#6042A6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052] disabled:opacity-50">
                            {{ profileForm.processing ? 'Guardando…' : 'Guardar perfil' }}
                        </button>
                    </form>

                    <div class="grid gap-6 border-t border-[#E5E0EB] pt-6 md:grid-cols-2">
                        <form class="space-y-4" aria-labelledby="password-title" @submit.prevent="savePassword">
                            <div>
                                <h3 id="password-title" class="text-base font-semibold text-[#24212D]">Cambiar contraseña</h3>
                                <p class="mt-1 text-sm text-[#706A7A]">Confirma tu contraseña actual para continuar.</p>
                            </div>
                            <label class="block text-sm font-medium text-[#24212D]">
                                Contraseña actual
                                <input v-model="passwordForm.contrasena_actual" required type="password" autocomplete="current-password" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="passwordForm.errors.contrasena_actual" class="mt-1 block text-xs text-rose-700">{{ passwordForm.errors.contrasena_actual }}</span>
                            </label>
                            <label class="block text-sm font-medium text-[#24212D]">
                                Nueva contraseña
                                <input v-model="passwordForm.contrasena" required minlength="8" maxlength="128" type="password" autocomplete="new-password" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="passwordForm.errors.contrasena" class="mt-1 block text-xs text-rose-700">{{ passwordForm.errors.contrasena }}</span>
                            </label>
                            <label class="block text-sm font-medium text-[#24212D]">
                                Confirmar nueva contraseña
                                <input v-model="passwordForm.contrasena_confirmation" required minlength="8" maxlength="128" type="password" autocomplete="new-password" class="mt-1.5 w-full rounded-lg border border-[#E5E0EB] px-3 py-2.5 text-sm outline-none focus:border-[#6042A6]">
                                <span v-if="passwordForm.errors.contrasena_confirmation" class="mt-1 block text-xs text-rose-700">{{ passwordForm.errors.contrasena_confirmation }}</span>
                            </label>
                            <p v-if="passwordForm.errors.api" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ passwordForm.errors.api }}</p>
                            <button type="submit" :disabled="passwordForm.processing" class="rounded-lg border border-[#6042A6] px-4 py-2.5 text-sm font-semibold text-[#6042A6] transition hover:bg-[#EEE7FA] disabled:opacity-50">
                                {{ passwordForm.processing ? 'Actualizando…' : 'Actualizar contraseña' }}
                            </button>
                        </form>

                        <section class="space-y-4" aria-labelledby="visual-settings-title">
                            <div>
                                <h3 id="visual-settings-title" class="text-base font-semibold text-[#24212D]">Preferencias y roles</h3>
                                <p class="mt-1 text-sm text-[#706A7A]">El tamaño de texto se guarda en este navegador.</p>
                            </div>
                            <div class="space-y-4 rounded-xl border border-[#E5E0EB] bg-[#FAF9FC] p-4">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-[#706A7A]">Roles asignados</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span v-for="role in userRoles" :key="role" class="rounded-full bg-[#EEE7FA] px-3 py-1 text-xs font-semibold text-[#6042A6]">
                                            {{ ({ admin: 'Administrador', supervisor: 'Supervisor', contabilidad: 'Contabilidad' })[String(role).toLocaleLowerCase()] || role }}
                                        </span>
                                    </div>
                                </div>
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
                </div>
            </section>
        </div>
        </Transition>
    </div>
</template>
