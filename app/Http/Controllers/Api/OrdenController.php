<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\FechaHonduras;
use App\Models\{Auditoria, DetalleOrden, Evidencia, Gasolinera, Orden, Solicitud};
use App\Models\Vehiculo;
use App\Notifications\{OrdenAsignada, OrdenCompletada, OrdenEditada};
use App\Services\RendimientoVehiculoService;
use App\Support\ReglasEntrada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\EstimadorCombustible;

class OrdenController extends Controller
{
    // Estados en los que el admin todavía puede corregir una orden. Las vencidas se
    // rehabilitan y las completadas ya tienen evidencia: sirven de respaldo del gasto.
    private const ESTADOS_EDITABLES = ['pendiente'];

    // Códigos QR incorrectos seguidos antes de bloquear el escaneo, y duración del bloqueo
    private const MAX_FALLOS_QR = 5;
    private const BLOQUEO_QR_SEGUNDOS = 900;

    // Consulta con filtros (estado, conductor, gasolinera, fechas)
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', 'string', function ($atributo, $valor, $fallar) {
                $estados = array_map('trim', explode(',', $valor));
                $validos = ['pendiente', 'abierta', 'abierta_tarde', 'completada', 'completada_tarde', 'vencida'];

                if (array_diff($estados, $validos)) {
                    $fallar('El filtro contiene un estado de orden inválido.');
                }
            }],
            'conductor_id' => 'nullable|integer|min:1',
            'gasolinera_id' => 'nullable|integer|min:1',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
        ]);

        Orden::marcarVencidas(); // respaldo: actualiza vencimientos antes de listar

        // when() aplica cada filtro solo si viene en la petición
        $consulta = Orden::with(['conductor.usuario:id,name', 'solicitud:id,es_foranea', 'gasolinera', 'detalles.vehiculo', 'detalles.evidencias'])
            ->when($filtros['estado'] ?? null, function ($q, $v) {
                $estados = array_filter(array_map('trim', explode(',', $v)));

                return $q->whereIn('estado', $estados);
            })
            ->when($filtros['conductor_id'] ?? null,  fn ($q, $v) => $q->where('conductor_id', $v))
            ->when($filtros['gasolinera_id'] ?? null, fn ($q, $v) => $q->where('gasolinera_id', $v))
            ->when($filtros['desde'] ?? null,         fn ($q, $v) => $q->where('fecha_asignacion', '>=', FechaHonduras::inicioUtc($v)))
            ->when($filtros['hasta'] ?? null,         fn ($q, $v) => $q->where('fecha_asignacion', '<', FechaHonduras::siguienteDiaUtc($v)))
            ->latest('fecha_asignacion');

        // El conductor solo ve las suyas, sin vencidas, y las pendientes en versión reducida
        if ($conductor = $request->user()->conductor) {
            $consulta->where('conductor_id', $conductor->id)->where('estado', '!=', 'vencida');

            return $consulta->paginate(15)->through(fn ($orden) => $this->presentarParaConductor($orden));
        }

        return $consulta->paginate(15);
    }

    // El admin asigna los montos y se genera la orden
    public function store(Request $request)
    {
        $datos = $request->validate([
            'solicitud_id'               => 'required|exists:solicitudes,id',
            'gasolinera_id'              => 'nullable|exists:gasolineras,id',
            // Lo decide el admin al aprobar (el conductor lo pide en la descripción).
            // Si no se envía, se conserva lo que ya tenga la solicitud.
            'es_foranea'                 => 'sometimes|boolean',
            'horas_vigencia'             => 'required|integer|between:1,3',
            'detalles'                   => 'required|array|min:1|max:2', // máx. una línea de vehículo y una de MGP
            'detalles.*.tipo_destino'    => 'required|in:vehiculo,mgp',
            'detalles.*.monto'           => 'required|numeric|min:0.01|max:' . $this->montoMaximo(),
        ], $this->mensajesMonto('detalles.*.monto'));

        // Transacción: orden + líneas + cambio de estado de la solicitud, o nada
        $orden = DB::transaction(function () use ($datos, $request) {
            $solicitud = Solicitud::lockForUpdate()->findOrFail($datos['solicitud_id']);
            abort_unless($solicitud->estado === 'pendiente', 422, 'La solicitud ya fue procesada.');

            $esperados = $solicitud->tipo_destino === 'ambos'
                ? ['mgp', 'vehiculo']
                : [$solicitud->tipo_destino];
            $tipos = array_column($datos['detalles'], 'tipo_destino');
            sort($tipos);
            if ($tipos !== $esperados) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'detalles' => ['Las líneas deben corresponder al tipo de solicitud.'],
                ]);
            }

            $vehiculoSolicitado = in_array('vehiculo', $esperados, true)
                ? Vehiculo::where('activo', true)->find($solicitud->vehiculo_id)
                : null;
            abort_if(in_array('vehiculo', $esperados, true) && ! $vehiculoSolicitado, 422, 'El vehículo solicitado no está activo.');

            // Si el admin no la envía, se conserva lo que ya tenga la solicitud
            $esForanea = (bool) ($datos['es_foranea'] ?? $solicitud->es_foranea);

            $ahora = now();

            $gasolinera = $esForanea
                ? Gasolinera::where('es_foranea', true)->where('activo', true)->first()
                : Gasolinera::where('activo', true)->find($datos['gasolinera_id'] ?? null);

            abort_unless(
                $gasolinera,
                422,
                $esForanea
                    ? 'La gasolinera Foránea no está configurada.'
                    : 'La gasolinera no está disponible.'
            );

            $orden = Orden::create([
                // Ej.: ORD-20261110-A1B2C
                'numero_orden'     => 'ORD-' . $ahora->format('Ymd') . '-' . strtoupper(Str::random(5)),
                'solicitud_id'     => $solicitud->id,
                'conductor_id'     => $solicitud->conductor_id,
                'gasolinera_id'    => $gasolinera->id,
                'asignado_por'     => $request->user()->id,
                'estado'           => 'pendiente',
                'horas_vigencia'   => $datos['horas_vigencia'],
                'fecha_asignacion' => $ahora,
                'vence_asignacion' => $ahora->copy()->addHours($datos['horas_vigencia']),
                'fecha_apertura'   => null,
                'vence_apertura'   => null,
            ]);

            foreach ($datos['detalles'] as $linea) {
                $vehiculo = $linea['tipo_destino'] === 'vehiculo' ? $vehiculoSolicitado : null;

                // Vehículo: el combustible que tiene registrado (diésel por defecto). MGP: gasolina.
                $tipo = $linea['tipo_destino'] === 'vehiculo'
                    ? ($vehiculo?->tipo_combustible ?: 'diesel')
                    : 'gasolina';

                // Foto del precio de esta semana; si aún no hay precios, la orden se crea igual
                $estimacion = EstimadorCombustible::calcular(
                    (float) $linea['monto'],
                    EstimadorCombustible::clavePrecio($tipo),
                    $vehiculo
                ) ?? [];

                $orden->detalles()->create([
                    'tipo_destino'     => $linea['tipo_destino'],
                    'vehiculo_id'      => $vehiculo?->id,
                    'descripcion_mgp'  => $linea['tipo_destino'] === 'mgp' ? $solicitud->descripcion_mgp : null,
                    'tipo_combustible' => $tipo,
                    'monto'            => $linea['monto'],
                ] + array_intersect_key($estimacion, array_flip([
                    'combustible_precio', 'ciudad_precio', 'precio_galon',
                    'precio_vigente_desde', 'galones_estimados', 'km_estimados',
                ])));
            }

            // Se guarda la decisión del admin: sinQr() de la orden depende de este valor
            $solicitud->update(['estado' => 'aprobada', 'es_foranea' => $esForanea]);

            return $orden;
        });

        // Se avisa por correo al conductor y a contabilidad (fuera de la transacción)
        $orden->load('detalles.evidencias', 'gasolinera', 'conductor.usuario');
        $orden->avisar(new OrdenAsignada($orden));

        return response()->json($orden, 201);
    }

    // Vista previa al asignar: cuánto combustible y kilómetros alcanzan con el monto.
    // Para vehículo manda vehiculo_id; para MGP manda solo tipo_combustible (gasolina).
    public function estimar(Request $request)
    {
        $datos = $request->validate([
            'monto'            => 'required|numeric|min:0.01|max:' . $this->montoMaximo(),
            'vehiculo_id'      => 'nullable|required_without:tipo_combustible|exists:vehiculos,id',
            'tipo_combustible' => 'nullable|in:diesel,gasolina',
            'ciudad'           => 'nullable|in:tegucigalpa,san_pedro_sula',
            'combustible'      => 'nullable|in:regular,super,diesel',
        ], $this->mensajesMonto('monto'));

        $vehiculo = ($datos['vehiculo_id'] ?? null) ? Vehiculo::findOrFail($datos['vehiculo_id']) : null;
        $tipo = $vehiculo?->tipo_combustible ?: ($datos['tipo_combustible'] ?? 'gasolina');
        $clave = EstimadorCombustible::clavePrecio($tipo, $datos['combustible'] ?? null);

        $estimacion = EstimadorCombustible::calcular((float) $datos['monto'], $clave, $vehiculo, $datos['ciudad'] ?? null);

        abort_unless($estimacion, 422, 'No hay un precio vigente para ese combustible y ciudad.');

        return response()->json([
            'monto_autorizado'       => round((float) $datos['monto'], 2),
            'combustible'            => $estimacion['combustible_precio'],
            'ciudad'                 => $estimacion['ciudad_precio'],
            'precio_por_galon'       => $estimacion['precio_galon'],
            'vigente_desde'          => $estimacion['precio_vigente_desde'],
            'galones_aproximados'    => $estimacion['galones_estimados'],
            'litros_aproximados'     => $estimacion['litros_estimados'],
            'rendimiento_km_litro'   => $estimacion['rendimiento_km_litro'],
            'kilometros_aproximados' => $estimacion['km_estimados'],
        ]);
    }

    public function rehabilitar(Request $request, string $id)
    {
        $datos = $request->validate([
            'horas_vigencia' => 'required|integer|between:1,3',
        ]);

        $orden = Orden::with(['detalles', 'gasolinera', 'conductor.usuario'])->findOrFail($id);

        abort_unless($orden->estado === 'vencida', 422, 'Solo se pueden rehabilitar órdenes vencidas.');

        $ahora = now();

        $actualizada = Orden::whereKey($orden->id)->where('estado', 'vencida')->update([
            'estado'           => 'pendiente',
            'rehabilitada'     => true,
            'horas_vigencia'   => $datos['horas_vigencia'],
            'justificacion'    => null,
            'asignado_por'     => $request->user()->id,
            'fecha_asignacion' => $ahora,
            'vence_asignacion' => $ahora->copy()->addHours($datos['horas_vigencia']),
            'fecha_apertura'   => null,
            'vence_apertura'   => null,
            'fecha_completada' => null,
        ]);

        abort_unless($actualizada, 422, 'Solo se pueden rehabilitar órdenes vencidas.');
        $orden->refresh();
        $orden->avisar(new OrdenAsignada($orden));

        return response()->json($orden->fresh([
            'detalles.vehiculo',
            'gasolinera',
            'conductor.usuario',
        ]));
    }

    // El admin corrige una orden pendiente (antes de que el conductor la abra). Todo es opcional: solo se cambia lo que viene.
    //  - gasolinera_id / es_foranea: la foránea siempre usa la gasolinera Foránea.
    //  - horas_vigencia: el plazo cuenta desde fecha_asignacion.
    //  - detalles: líneas por su id (no se agregan ni se quitan); monto, vehículo (líneas de
    //    vehículo) y descripcion_mgp (líneas MGP). Si cambia el monto o el vehículo se recalcula
    //    la estimación con el precio de la fecha de la orden, no con el de hoy.
    public function update(Request $request, string $id)
    {
        $datos = $request->validate([
            'gasolinera_id'              => 'sometimes|integer|exists:gasolineras,id',
            'es_foranea'                 => 'sometimes|boolean',
            'horas_vigencia'             => 'sometimes|integer|between:1,3',
            'detalles'                   => 'sometimes|array|min:1|max:2',
            'detalles.*.id'              => 'required|integer|distinct',
            'detalles.*.monto'           => 'sometimes|numeric|min:0.01|max:' . $this->montoMaximo(),
            'detalles.*.vehiculo_id'     => 'sometimes|integer|exists:vehiculos,id',
            'detalles.*.descripcion_mgp' => 'sometimes|string|min:3|max:150',
        ], $this->mensajesMonto('detalles.*.monto') + [
            'detalles.*.descripcion_mgp.min' => ReglasEntrada::MENSAJES['descripcion_mgp.min'],
        ]);

        Orden::marcarVencidas(); // una orden que ya venció no se puede editar

        $auditoria = null;

        $orden = DB::transaction(function () use ($datos, $id, &$auditoria) {
            $orden = Orden::lockForUpdate()->with(['detalles.vehiculo', 'solicitud'])->findOrFail($id);

            abort_unless(
                in_array($orden->estado, self::ESTADOS_EDITABLES, true),
                422,
                'Solo se pueden editar órdenes pendientes. Las abiertas ya las trabaja el conductor, las vencidas se rehabilitan y las completadas no se modifican.'
            );

            $solicitud = $orden->solicitud;
            $esForanea = (bool) ($datos['es_foranea'] ?? $solicitud->es_foranea);
            $cambiaForanea = $esForanea !== (bool) $solicitud->es_foranea;

            $antes = [
                'gasolinera_id'  => $orden->gasolinera_id,
                'horas_vigencia' => $orden->horas_vigencia,
                'es_foranea'     => (bool) $solicitud->es_foranea,
            ];
            $cambios = [];

            // Gasolinera
            if ($esForanea && isset($datos['gasolinera_id'])) {
                throw ValidationException::withMessages([
                    'gasolinera_id' => ['Una orden foránea siempre usa la gasolinera Foránea.'],
                ]);
            }

            if ($esForanea && $cambiaForanea) {
                $foranea = Gasolinera::where('es_foranea', true)->where('activo', true)->first();
                abort_unless($foranea, 422, 'La gasolinera Foránea no está configurada.');
                $cambios['gasolinera_id'] = $foranea->id;
            } elseif (! $esForanea && isset($datos['gasolinera_id'])) {
                $gasolinera = Gasolinera::where('activo', true)->find($datos['gasolinera_id']);
                abort_unless($gasolinera, 422, 'La gasolinera no está disponible.');
                $cambios['gasolinera_id'] = $gasolinera->id;
            } elseif (! $esForanea && $cambiaForanea) {
                abort(422, 'Indica la gasolinera: la orden dejó de ser foránea.');
            }

            // Vigencia
            if (isset($datos['horas_vigencia']) && (int) $datos['horas_vigencia'] !== (int) $orden->horas_vigencia) {
                $vence = $orden->fecha_asignacion->copy()->addHours((int) $datos['horas_vigencia']);
                abort_unless($vence->isFuture(), 422, 'Con esa vigencia la orden ya estaría vencida.');

                $cambios['horas_vigencia'] = (int) $datos['horas_vigencia'];
                $cambios['vence_asignacion'] = $vence;
            }

            // Líneas
            $cambiosLineas = [];
            foreach ($datos['detalles'] ?? [] as $entrada) {
                $linea = $orden->detalles->firstWhere('id', $entrada['id']);
                if (! $linea) {
                    throw ValidationException::withMessages([
                        'detalles' => ["La línea {$entrada['id']} no pertenece a esta orden."],
                    ]);
                }

                $lineaAntes = $linea->only(['monto', 'vehiculo_id', 'descripcion_mgp']);
                $nuevos = [];
                $vehiculo = $linea->vehiculo;

                if (array_key_exists('vehiculo_id', $entrada)) {
                    if ($linea->tipo_destino !== 'vehiculo') {
                        throw ValidationException::withMessages(['detalles' => ['Una línea MGP no lleva vehículo.']]);
                    }
                    $vehiculo = Vehiculo::where('activo', true)->find($entrada['vehiculo_id']);
                    abort_unless($vehiculo, 422, 'El vehículo no está activo.');

                    $nuevos['vehiculo_id'] = $vehiculo->id;
                    $nuevos['tipo_combustible'] = $vehiculo->tipo_combustible ?: 'diesel';
                }

                if (array_key_exists('descripcion_mgp', $entrada)) {
                    if ($linea->tipo_destino !== 'mgp') {
                        throw ValidationException::withMessages(['detalles' => ['Una línea de vehículo no lleva descripción MGP.']]);
                    }
                    $nuevos['descripcion_mgp'] = $entrada['descripcion_mgp'];
                }

                if (array_key_exists('monto', $entrada)) {
                    $nuevos['monto'] = $entrada['monto'];
                }

                if (isset($nuevos['monto']) || isset($nuevos['vehiculo_id'])) {
                    $campos = ['combustible_precio', 'ciudad_precio', 'precio_galon', 'precio_vigente_desde', 'galones_estimados', 'km_estimados'];
                    $estimacion = EstimadorCombustible::calcular(
                        (float) ($nuevos['monto'] ?? $linea->monto),
                        EstimadorCombustible::clavePrecio($nuevos['tipo_combustible'] ?? $linea->tipo_combustible),
                        $vehiculo,
                        $linea->ciudad_precio,
                        $orden->fecha_asignacion
                    );

                    // Sin precio no se deja una estimación vieja que ya no corresponde al monto
                    $nuevos += $estimacion
                        ? array_intersect_key($estimacion, array_flip($campos))
                        : array_fill_keys($campos, null);
                }

                if ($nuevos) {
                    $linea->update($nuevos);
                }

                $diferencias = Auditoria::diferencias($lineaAntes, $linea->only(array_keys($lineaAntes)));
                if ($diferencias) {
                    $cambiosLineas[$linea->id] = $diferencias;
                }
            }

            if ($cambiaForanea) {
                $solicitud->update(['es_foranea' => $esForanea]);
            }
            if ($cambios) {
                $orden->update($cambios);
            }

            $registro = array_filter([
                'orden' => Auditoria::diferencias($antes, [
                    'gasolinera_id'  => $orden->gasolinera_id,
                    'horas_vigencia' => $orden->horas_vigencia,
                    'es_foranea'     => $esForanea,
                ]),
                'lineas' => $cambiosLineas,
            ]);

            // Se registra después de confirmar la transacción: si el registro fallara,
            // no debe dejar la edición a medias ni invalidar la transacción.
            $auditoria = $registro ? ['estado' => $orden->estado] + $registro : null;

            return $orden;
        });

        if ($auditoria) {
            Auditoria::registrar('orden.editada', $orden, $auditoria);

            // Avisa al conductor y a contabilidad qué campos cambiaron
            $campos = array_merge(
                array_keys($auditoria['orden'] ?? []),
                ...array_map('array_keys', array_values($auditoria['lineas'] ?? []))
            );
            $orden->load('gasolinera', 'conductor.usuario');
            $orden->avisar(new OrdenEditada($orden, $campos));
        }

        return response()->json($orden->fresh([
            'conductor.usuario:id,name', 'solicitud:id,es_foranea', 'gasolinera', 'detalles.vehiculo', 'detalles.evidencias',
        ]));
    }

    public function show(Request $request, string $id)
    {
        Orden::marcarVencidas();

        $relaciones = ['conductor.usuario:id,name', 'solicitud:id,es_foranea', 'gasolinera', 'detalles.vehiculo', 'detalles.evidencias'];

        // El rendimiento (km escrito, cálculo y nota de corrección) es para el admin y contabilidad;
        // al conductor no se le envía.
        if (! $request->user()->conductor) {
            $relaciones[] = 'detalles.rendimiento';
        }

        $orden = Orden::with($relaciones)->findOrFail($id);

        if ($conductor = $request->user()->conductor) {
            abort_if($orden->conductor_id !== $conductor->id, 403); // no es suya
            abort_if($orden->estado === 'vencida', 404);            // vencida: el conductor ya no la ve

            return $this->presentarParaConductor($orden);
        }

        return $orden;
    }

    // El conductor escanea el QR de la gasolinera: la orden pasa de pendiente a abierta
    public function escanear(Request $request)
    {
        $request->validate(['codigo_qr' => 'required|string|max:100']);
        $conductor = $request->user()->conductor ?? abort(403);

        // Tras varios códigos incorrectos seguidos se bloquea el escaneo un rato,
        // para que no se puedan probar códigos uno tras otro.
        $claveFallos = 'qr-fallos:' . $request->user()->id;
        if (RateLimiter::tooManyAttempts($claveFallos, self::MAX_FALLOS_QR)) {
            $minutos = (int) ceil(RateLimiter::availableIn($claveFallos) / 60);

            return response()->json([
                'mensaje' => "Demasiados códigos incorrectos. Intenta de nuevo en {$minutos} minuto(s).",
            ], 429);
        }

        Orden::marcarVencidas(); // una orden pendiente ya vencida no debe poder abrirse

        $gasolinera = Gasolinera::where('codigo_qr', $request->codigo_qr)->where('activo', true)->first();

        // Busca una orden pendiente de este conductor en esa gasolinera
        $orden = $gasolinera
            ? Orden::where('conductor_id', $conductor->id)
                ->where('gasolinera_id', $gasolinera->id)
                ->where('estado', 'pendiente')
                ->first()
            : null;

        if (! $orden) { // mismo mensaje en todos los casos, sin exponer datos
            RateLimiter::hit($claveFallos, self::BLOQUEO_QR_SEGUNDOS);

            return response()->json(['mensaje' => 'No tienes una orden pendiente para esta gasolinera.'], 404);
        }

        RateLimiter::clear($claveFallos);

        // Desde el escaneo tiene 15 minutos para subir las evidencias
        return $this->iniciarApertura($orden);
    }

    // El conductor abre desde la app una orden de una gasolinera sin QR.
    public function abrir(Request $request, string $id)
    {
        $conductor = $request->user()->conductor ?? abort(403);

        Orden::marcarVencidas();

        $orden = Orden::with([
            'solicitud:id,es_foranea',
            'gasolinera',
            'detalles.vehiculo',
            'detalles.evidencias',
        ])->findOrFail($id);

        abort_unless($orden->conductor_id === $conductor->id, 403);
        abort_unless($orden->estado === 'pendiente', 422, 'La orden no está pendiente o ya venció.');
        abort_unless($orden->sinQr(), 422, 'Esta gasolinera requiere escanear el código QR.');

        return $this->iniciarApertura($orden);
    }

    private function iniciarApertura(Orden $orden): Orden
    {
        $ahora = now();
        $actualizada = Orden::where('id', $orden->id)
            ->where('estado', 'pendiente')
            ->where('vence_asignacion', '>=', $ahora)
            ->update([
                'estado'         => $orden->rehabilitada ? 'abierta_tarde' : 'abierta',
                'fecha_apertura' => $ahora,
                'vence_apertura' => $ahora->copy()->addMinutes(15),
            ]);

        abort_unless($actualizada, 422, 'La orden no está pendiente o ya venció.');

        return $this->presentarParaConductor($orden->fresh([
            'detalles.vehiculo',
            'gasolinera',
            'detalles.evidencias',
        ]));
    }

    // Sube una de las 4 evidencias de una línea. Al completar todas las líneas, la orden se cierra.
    public function subirEvidencia(Request $request, string $id)
    {
        $datos = $request->validate([
            'foto' => 'required|image|mimes:jpg,jpeg,png|max:5120', // máx. 5 MB
            'tipo' => 'required|in:' . implode(',', Evidencia::TIPOS), // bomba|tablero|tanque|factura
            'justificacion' => 'nullable|string|min:5|max:500',
        ]);

        $conductor = $request->user()->conductor ?? abort(403);
        $detalle = DetalleOrden::findOrFail($id);

        // La foto del tablero de una línea de vehículo trae el kilometraje del odómetro
        // (las líneas MGP y los demás tipos de foto no lo piden)
        $pideKilometraje = $datos['tipo'] === 'tablero' && $detalle->vehiculo_id !== null;
        if ($pideKilometraje) {
            $datos += $request->validate([
                'kilometraje' => 'required|integer|min:0|max:9999999',
            ], [
                'kilometraje.required' => 'Escribe el kilometraje que marca el tablero.',
                'kilometraje.integer'  => 'El kilometraje debe ser un número entero, sin decimales.',
                'kilometraje.min'      => 'El kilometraje no puede ser negativo.',
                'kilometraje.max'      => 'El kilometraje es demasiado alto. Revisa que esté bien escrito.',
            ]);
        }

        Orden::marcarVencidas();
        $ruta = null;
        try {
            $completada = DB::transaction(function () use ($request, $detalle, $datos, $conductor, $pideKilometraje, &$ruta) {
                $orden = $detalle->orden()->lockForUpdate()->firstOrFail();

                abort_unless($orden->conductor_id === $conductor->id, 403);                // debe ser suya
                abort_unless(
                    in_array($orden->estado, ['abierta', 'abierta_tarde'], true)
                        && $orden->vence_apertura?->gte(now()),
                    422,
                    'La orden no está abierta o ya venció.'
                );

                if ($orden->estado === 'abierta_tarde' && blank($orden->justificacion) && blank($datos['justificacion'] ?? null)) {
                    abort(422, 'La justificación es obligatoria para una orden abierta tarde.');
                }

                if ($orden->estado === 'abierta_tarde' && blank($orden->justificacion)) {
                    $orden->update(['justificacion' => $datos['justificacion']]);
                }

                // Una sola foto de cada tipo por línea
                abort_if(
                    $detalle->evidencias()->where('tipo', $datos['tipo'])->exists(),
                    422,
                    'Ese tipo de evidencia ya fue subido para esta línea.'
                );

                // storage/app/private/evidencias/{id_orden}/{id_detalle}/{tipo}/archivo
                $ruta = $request->file('foto')->store(
                    "evidencias/{$orden->id}/{$detalle->id}/{$datos['tipo']}",
                    'local'
                );

                abort_unless($ruta, 500, 'No se pudo guardar la evidencia.');

                $detalle->evidencias()->create([
                    'tipo'         => $datos['tipo'],
                    'ruta'         => $ruta,
                    'fecha_subida' => now(),
                ]);

                // Si el kilometraje no es válido lanza 422 y se revierte también la foto
                if ($pideKilometraje) {
                    app(RendimientoVehiculoService::class)
                        ->registrarLectura($detalle->vehiculo, $detalle, (int) $datos['kilometraje']);
                }

                // La orden se completa solo cuando TODAS las líneas tienen las 4 fotos
                $completa = $orden->detalles()->with('evidencias')->get()->every(
                    fn (DetalleOrden $linea) => $linea->evidencias
                        ->pluck('tipo')
                        ->unique()
                        ->count() >= count(Evidencia::TIPOS)
                );

                if ($completa) {
                    $orden->update([
                        'estado' => $orden->estado === 'abierta_tarde' ? 'completada_tarde' : 'completada',
                        'fecha_completada' => now(),
                    ]);
                }
                return $completa;
            });
        } catch (\Throwable $error) {
            if ($ruta) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($ruta);
            }

            throw $error;
        }

        $orden = $detalle->orden;

        // Se recarga para ver el estado real tras la transacción
        $orden = $orden->fresh(['detalles.evidencias', 'gasolinera', 'conductor.usuario']);

        // Solo se avisa si esta foto fue la que cerró la orden
        if ($completada) {
            $orden->avisar(new OrdenCompletada($orden));
        }

        return $this->presentarParaConductor($orden);
    }

    // Tope de negocio para el monto de una línea (config/combustible.php)
    private function montoMaximo(): float
    {
        return (float) config('combustible.monto_maximo');
    }

    private function mensajesMonto(string $campo): array
    {
        return [
            "{$campo}.max" => 'El monto no puede ser mayor a L ' . number_format($this->montoMaximo(), 2) . '.',
        ];
    }

    // Antes del escaneo la orden está oculta: el conductor no ve montos ni líneas.
    // Después tampoco ve el código QR de la gasolinera (solo admin y contabilidad).
    private function presentarParaConductor(Orden $orden)
    {
        if ($orden->estado === 'pendiente') {
            return [
                'id'               => $orden->id,
                'numero_orden'     => $orden->numero_orden,
                'estado'           => $orden->estado,
                'gasolinera'       => $orden->gasolinera?->nombre,
                'sin_qr'           => $orden->sinQr(),
                'vence_asignacion' => $orden->vence_asignacion,
            ];
        }

        $orden->gasolinera?->makeHidden('codigo_qr');

        return $orden;
    }
}
