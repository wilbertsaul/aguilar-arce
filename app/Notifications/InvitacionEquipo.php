<?php

namespace App\Notifications;

use App\Models\Cuenta;
use App\Models\Invitacion;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de invitación al equipo. Se envía al momento (sin cola) para que el
 * token no quede guardado en la tabla de trabajos.
 */
class InvitacionEquipo extends Notification
{
    public function __construct(
        public readonly Invitacion $invitacion,
        public readonly Cuenta $cuenta,
        public readonly string $invitador,
        #[\SensitiveParameter] private readonly string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $rol = Cuenta::ROLES[$this->invitacion->rol] ?? $this->invitacion->rol;

        return (new MailMessage)
            ->subject($this->invitador.' te invitó a facturar con BYT SOLUTION')
            ->greeting('Hola')
            ->line("{$this->invitador} te invitó a la cuenta «{$this->cuenta->nombre}» de BYT SOLUTION con el rol {$rol}.")
            ->line($this->invitacion->rol === 'emisor'
                ? 'Podrás emitir y anular comprobantes, y administrar clientes y productos.'
                : 'Podrás ver y descargar los comprobantes, sin cambiar nada.')
            ->action('Aceptar la invitación', route('invitacion.ver', $this->token))
            ->line('La invitación vence el '.$this->invitacion->expira_at->format('d/m/Y').'. Si no esperabas este correo, ignóralo.');
    }
}
