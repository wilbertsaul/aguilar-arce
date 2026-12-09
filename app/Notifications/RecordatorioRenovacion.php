<?php

namespace App\Notifications;

use App\Models\Suscripcion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RecordatorioRenovacion extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Suscripcion $suscripcion, public readonly int $dias) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plan = $this->suscripcion->plan?->nombre ?? 'de facturación';
        $fecha = $this->suscripcion->expira_at?->format('d/m/Y');

        if ($this->suscripcion->plan?->esPrueba()) {
            return (new MailMessage)
                ->subject($this->dias === 1 ? 'Tu prueba gratuita termina mañana' : "Tu prueba gratuita termina en {$this->dias} días")
                ->greeting('Hola '.$notifiable->name)
                ->line("Tu prueba gratuita de BYT SOLUTION termina el {$fecha}.")
                ->line('Elige un plan para seguir emitiendo y pasar tu empresa a producción. Lo que ya configuraste se mantiene.')
                ->action('Elegir mi plan', route('app.plan'));
        }

        return (new MailMessage)
            ->subject($this->dias === 1 ? 'Tu plan vence mañana' : "Tu plan vence en {$this->dias} días")
            ->greeting('Hola '.$notifiable->name)
            ->line("Tu plan {$plan} de BYT SOLUTION vence el {$fecha}.")
            ->line('Al vencer podrás ver y descargar lo que ya tienes, pero no emitir comprobantes ni descargar compras nuevas.')
            ->action('Renovar mi plan', route('app.plan'))
            ->line('Si renuevas antes del vencimiento, el nuevo periodo se suma desde esa fecha.');
    }
}
