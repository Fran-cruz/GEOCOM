<?php

namespace App\Notifications;

use App\Models\Solicitud;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Aviso al conductor de que el admin corrigió su solicitud pendiente
class SolicitudEditada extends Notification
{
    public function __construct(public Solicitud $solicitud) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Solicitud #{$this->solicitud->id} modificada")
            ->greeting("Hola {$notifiable->name}")
            ->line("El administrador modificó tu solicitud #{$this->solicitud->id}, que sigue pendiente.")
            ->line('Revisa los datos en la app.');
    }
}
