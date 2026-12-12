<?php

namespace App\Notifications;

use App\Models\Orden;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Aviso de que el admin corrigió una orden pendiente
class OrdenEditada extends Notification
{
    private const ETIQUETAS = [
        'gasolinera_id'   => 'gasolinera',
        'horas_vigencia'  => 'vigencia',
        'es_foranea'      => 'orden foránea',
        'monto'           => 'monto',
        'vehiculo_id'     => 'vehículo',
        'descripcion_mgp' => 'descripción MGP',
    ];

    // $campos: nombres de los campos que cambiaron (ver etiquetas())
    public function __construct(public Orden $orden, public array $campos = []) {}

    // Traduce los nombres de campo a texto para el correo, sin repetirlos
    public static function etiquetas(array $campos): array
    {
        return array_values(array_unique(array_map(
            fn ($campo) => self::ETIQUETAS[$campo] ?? $campo,
            $campos
        )));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mensaje = (new MailMessage)
            ->subject("Orden {$this->orden->numero_orden} modificada")
            ->greeting("Hola {$notifiable->name}")
            ->line("El administrador modificó la orden {$this->orden->numero_orden}.")
            ->line("Gasolinera: {$this->orden->gasolinera->nombre}");

        if ($this->campos) {
            $mensaje->line('Se cambió: ' . implode(', ', self::etiquetas($this->campos)) . '.');
        }

        return $mensaje->line('Revisa la orden en la app antes de usarla.');
    }
}
