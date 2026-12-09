<?php

namespace App\Services\WhatsApp;

/** Normaliza celulares para WhatsApp (portado de IziPay: PhoneNormalizer). */
class Telefono
{
    /**
     * Solo dígitos con código de país (p. ej. 51987654321), o null si no es válido.
     * "987 654 321", "+51 987654321" y "0051987654321" dan el mismo resultado.
     */
    public static function normalizar(?string $telefono): ?string
    {
        $raw = trim((string) $telefono);

        if ($raw === '') {
            return null;
        }

        $internacional = str_starts_with($raw, '+');
        $digitos = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($digitos, '00')) {
            $digitos = substr($digitos, 2);
            $internacional = true;
        }

        $pais = preg_replace('/\D+/', '', (string) config('whatsapp.default_country_code', '51')) ?: '51';

        if (! $internacional) {
            $digitos = ltrim($digitos, '0');

            // Un celular local (9 dígitos en Perú) lleva el código de país delante.
            if (! (str_starts_with($digitos, $pais) && strlen($digitos) > 9)) {
                $digitos = $pais.$digitos;
            }
        }

        return strlen($digitos) >= 10 && strlen($digitos) <= 15 ? $digitos : null;
    }

    /** Identificador de chat que espera WAHA. */
    public static function chatId(string $normalizado): string
    {
        return $normalizado.'@c.us';
    }

    /** Para mostrar: +51 987 654 321. */
    public static function mostrar(?string $normalizado): string
    {
        if (blank($normalizado)) {
            return '';
        }

        $pais = (string) config('whatsapp.default_country_code', '51');

        if (str_starts_with($normalizado, $pais) && strlen($normalizado) === strlen($pais) + 9) {
            $local = substr($normalizado, strlen($pais));

            return '+'.$pais.' '.substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6);
        }

        return '+'.$normalizado;
    }
}
