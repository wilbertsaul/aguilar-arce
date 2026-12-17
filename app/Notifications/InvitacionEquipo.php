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
        $inv = $this->invitacion;
        $puede = match ($inv->rol_empresa ?? $inv->rol) {
            'admin' => 'Podrás configurar la empresa, emitir y anular comprobantes, y administrar clientes, productos y operadores.',
            'operador' => 'Podrás emitir comprobantes, atender clientes y consultar productos y compras.',
            'emisor' => 'Podrás emitir y anular comprobantes, y administrar clientes y productos.',
            default => 'Podrás ver y descargar los comprobantes, sin cambiar nada.',
        };

        return (new MailMessage)
            ->subject($this->invitador.' te invitó a facturar con BYT SOLUTION')
            ->greeting('Hola')
            ->line("{$this->invitador} te invitó a {$inv->destino()} en BYT SOLUTION con el rol {$inv->rolNombre()}.")
            ->line($puede)
            ->action('Aceptar la invitación', route('invitacion.ver', $this->token))
            ->line('La invitación vence el '.$this->invitacion->expira_at->format('d/m/Y').'. Si no esperabas este correo, ignóralo.');
    }
}
