<?php

namespace App\Notifications;

use App\Support\FechaHonduras;

use App\Models\Orden;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrdenAsignada extends Notification
{
    // Recibe la orden ya cargada con sus relaciones (gasolinera, conductor)
    public function __construct(public Orden $orden) {}

    // Canal de envío: solo correo
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    // $notifiable es el User que recibe el correo (conductor o contabilidad)
    public function toMail(object $notifiable): MailMessage
    {
        $mensaje = (new MailMessage)
            ->subject("Orden {$this->orden->numero_orden} asignada")
            ->greeting("Hola {$notifiable->name}")
            ->line("Se asignó la orden {$this->orden->numero_orden}.")
            ->line("Gasolinera: {$this->orden->gasolinera->nombre}");

        if ($this->orden->estado === 'abierta_tarde') {
            return $mensaje
                ->line('La orden fue rehabilitada y ya está abierta para subir evidencias.')
                ->line('Sube las evidencias antes del ' . $this->orden->vence_apertura->copy()->timezone(FechaHonduras::ZONA)->format('d/m/Y h:i A') . '.');
        }

        if ($this->orden->estado === 'abierta') {
            return $mensaje
                ->line('La orden ya está abierta para subir evidencias.')
                ->line('Sube las evidencias antes del ' . $this->orden->vence_apertura->copy()->timezone(FechaHonduras::ZONA)->format('d/m/Y h:i A') . '.');
        }

        $mensaje = $mensaje
            ->line("Vigencia: {$this->orden->horas_vigencia} hora(s), hasta el "
                . $this->orden->vence_asignacion->copy()->timezone(FechaHonduras::ZONA)->format('d/m/Y h:i A'));

        return $mensaje->line(
            $this->orden->sinQr()
                ? 'Abre la orden desde la app antes de que venza. Tendrás 15 minutos para subir las evidencias.'
                : 'Escanea el QR de la gasolinera antes de que venza.'
        );
    }
}
