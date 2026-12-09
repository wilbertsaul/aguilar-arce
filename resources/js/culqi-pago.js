/**
 * Pago de planes con Culqi Checkout Custom (tarjeta / Yape).
 *
 *  1. POST /pagos/pedido  → crea el pedido y devuelve monto, llave pública y si se permite Yape.
 *  2. Se abre el Checkout Custom de Culqi (https://js.culqi.com/checkout-js).
 *  3. Con el token de Culqi: POST /pagos/cobrar → el servidor cobra y activa el plan.
 *
 * Uso: window.BytPago.pagar(planId, { onEstado: (texto, tipo) => {} })
 */
const SCRIPT_CULQI = 'https://js.culqi.com/checkout-js';

let cargaCulqi = null;

function cargarCulqi() {
    if (window.CulqiCheckout) return Promise.resolve();
    if (cargaCulqi) return cargaCulqi;

    cargaCulqi = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = SCRIPT_CULQI;
        s.async = true;
        s.onload = () => (window.CulqiCheckout ? resolve() : reject(new Error('Culqi no cargó.')));
        s.onerror = () => {
            cargaCulqi = null;
            reject(new Error('No se pudo cargar el formulario de pago de Culqi.'));
        };
        document.head.appendChild(s);
    });

    return cargaCulqi;
}

async function postJson(url, body) {
    const resp = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify(body),
    });
    if (resp.status === 401) {
        window.location.href = '/acceder';
        throw new Error('Inicia sesión para continuar.');
    }
    let json = {};
    try {
        json = await resp.json();
    } catch (e) {
        json = {};
    }
    if (!resp.ok || !json.ok) {
        throw new Error(json.mensaje || json.message || 'No se pudo completar la operación.');
    }
    return json;
}

async function pagar(planId, { onEstado = () => {} } = {}) {
    onEstado('Preparando el pago…', 'info');

    let pedido;
    try {
        pedido = await postJson('/pagos/pedido', { plan_id: Number(planId) });
        await cargarCulqi();
    } catch (e) {
        onEstado(e.message, 'error');
        throw e;
    }

    return new Promise((resolve, reject) => {
        const culqi = new window.CulqiCheckout(pedido.public_key, {
            settings: {
                title: pedido.titulo,
                currency: 'PEN',
                amount: pedido.monto,
            },
            client: { email: pedido.email },
            options: {
                lang: 'auto',
                installments: false,
                modal: true,
                paymentMethods: {
                    tarjeta: true,
                    // Yape solo hasta S/ 2,000 por pago.
                    yape: Boolean(pedido.yape),
                    billetera: false,
                    bancaMovil: false,
                    agente: false,
                    cuotealo: false,
                },
            },
            appearance: {},
        });

        culqi.culqi = async () => {
            if (culqi.token) {
                const token = culqi.token.id;
                if (typeof culqi.close === 'function') culqi.close();
                onEstado('Procesando el pago, no cierres esta página…', 'info');
                try {
                    const r = await postJson('/pagos/cobrar', { pedido_id: pedido.pedido_id, token });
                    onEstado(r.mensaje, 'ok');
                    resolve(r);
                } catch (e) {
                    onEstado(e.message, 'error');
                    reject(e);
                }
            } else if (culqi.error) {
                const msg = culqi.error.user_message || culqi.error.merchant_message || 'Culqi no pudo procesar el medio de pago.';
                onEstado(msg, 'error');
                reject(new Error(msg));
            }
        };

        onEstado('', 'info');
        culqi.open();
    });
}

window.BytPago = { pagar };

// Botones de pago de /app (también funcionan tras un re-render de Livewire).
document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('[data-pagar-plan]');
    if (!btn || btn.disabled) return;
    const estado = document.getElementById('pago-estado');
    btn.disabled = true;
    try {
        const r = await pagar(btn.getAttribute('data-pagar-plan'), {
            onEstado: (texto) => { if (estado) estado.textContent = texto; },
        });
        if (r && r.redirect) window.location.href = r.redirect;
    } catch (e) {
        // El mensaje ya se mostró en onEstado.
    } finally {
        btn.disabled = false;
    }
});
