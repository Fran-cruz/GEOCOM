<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Orden no encontrada | GESTCOM</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-[#FAF9FC] text-[#24212D]">
    <main class="mx-auto flex min-h-screen max-w-3xl items-center justify-center px-4 py-10">
        <section class="w-full rounded-2xl border border-[#E5E0EB] bg-white p-8 text-center shadow-sm">
            <p class="text-sm font-bold uppercase tracking-[0.14em] text-[#6042A6]">Error 404</p>
            <h1 class="mt-2 text-2xl font-bold">Orden no encontrada</h1>
            <p class="mt-3 text-sm text-[#706A7A]">{{ $message }}</p>
            <a href="{{ route('web.ordenes.index') }}" class="mt-6 inline-flex rounded-xl bg-[#6042A6] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#342052]">
                Volver a órdenes
            </a>
        </section>
    </main>
</body>
</html>
