<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad para el sitio público.
 *
 * La CSP se omite en /admin y /livewire porque el panel de Filament (Alpine +
 * Livewire) necesita eval e inline; ahí la sesión ya está autenticada y el
 * panel no es indexable.
 *
 * Excepciones acotadas:
 *  - /app (aplicación del cliente, Livewire): se permite 'unsafe-eval' porque
 *    Alpine lo necesita; es un área autenticada.
 *  - Páginas con pago (Culqi Checkout Custom): se permiten los dominios de
 *    Culqi y los iframes https (autenticación 3-D Secure del banco), y no se
 *    envía COEP, que impediría cargar el iframe de pago de otro dominio.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), magnetometer=(), gyroscope=(), accelerometer=()');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        if ($this->esPaginaDePago($request)) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        } else {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
            $response->headers->set('Cross-Origin-Embedder-Policy', 'credentialless');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! $this->isAdmin($request)) {
            $response->headers->set('Content-Security-Policy', $this->policy($request));
        }

        $this->hardenXsrfCookie($response);

        return $response;
    }

    protected function isAdmin(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'livewire', 'livewire/*');
    }

    protected function esApp(Request $request): bool
    {
        return $request->is('app', 'app/*');
    }

    protected function esPaginaDePago(Request $request): bool
    {
        return $this->esApp($request) || $request->is('paquetes', 'panel', 'planes');
    }

    protected function policy(Request $request): string
    {
        $culqi = $this->esPaginaDePago($request) ? ' https://*.culqi.com' : '';
        $eval = $this->esApp($request) ? " 'unsafe-eval'" : '';
        $frames = $this->esPaginaDePago($request) ? ' https:' : '';

        // En local, Vite sirve desde localhost:5173 y usa websockets para el HMR.
        $local = app()->environment('local');
        $ws = $local ? ' http://localhost:5173 ws://localhost:5173' : '';

        $directives = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'{$eval}{$ws}{$culqi}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: https:",
            "connect-src 'self'{$ws}{$culqi}",
            "frame-src 'self'{$frames}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];

        if ($request->isSecure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /**
     * Laravel publica XSRF-TOKEN sin HttpOnly porque las SPA lo leen por JS.
     * Este sitio envía el token por meta tag, así que la cookie puede ser
     * HttpOnly sin romper nada.
     */
    protected function hardenXsrfCookie(Response $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() !== 'XSRF-TOKEN' || $cookie->isHttpOnly()) {
                continue;
            }

            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());

            $response->headers->setCookie(new Cookie(
                $cookie->getName(),
                $cookie->getValue(),
                $cookie->getExpiresTime(),
                $cookie->getPath(),
                $cookie->getDomain(),
                $cookie->isSecure(),
                true,
                $cookie->isRaw(),
                $cookie->getSameSite(),
            ));
        }
    }
}
