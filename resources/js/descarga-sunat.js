(() => {
    const $ = (sel) => document.querySelector(sel);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    // --- Pestañas ---
    const tabs = {
        individual: [$('#tab-individual'), $('#panel-individual')],
        listado: [$('#tab-listado'), $('#panel-listado')],
    };

    function activarTab(nombre) {
        Object.entries(tabs).forEach(([clave, [tab, panel]]) => {
            tab.classList.toggle('active', clave === nombre);
            panel.classList.toggle('hidden', clave !== nombre);
        });
    }
    Object.entries(tabs).forEach(([clave, [tab]]) => tab.addEventListener('click', () => activarTab(clave)));

    // --- Utilidades ---
    async function mensajeDeError(resp, porDefecto) {
        try {
            const j = await resp.json();
            if (j?.mensaje) return j.mensaje;
            if (j?.errors) return Object.values(j.errors).flat()[0] || porDefecto;
            if (j?.message) return j.message;
        } catch (_) {}
        if (resp.status === 429) return 'Demasiados intentos. Espera un momento e intenta de nuevo.';
        if (resp.status === 419) return 'La página expiró. Recárgala e intenta de nuevo.';
        return porDefecto;
    }

    async function guardarZip(resp) {
        const blob = await resp.blob();
        const cd = resp.headers.get('Content-Disposition') || '';
        const m = cd.match(/filename="?([^"]+)"?/);
        const filename = m ? m[1] : 'comprobante.zip';

        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);

        return {
            filename,
            cdr: resp.headers.get('X-Comprobante-Cdr') === '1',
            pdf: resp.headers.get('X-Comprobante-Pdf') || 'ninguno',
        };
    }

    function describir({ filename, cdr, pdf }) {
        const partes = ['XML'];
        partes.push(cdr ? 'CDR' : 'sin CDR (SUNAT no lo incluyó)');
        if (pdf === 'generado') partes.push('PDF referencial');
        if (pdf === 'cache') partes.push('PDF');
        return `Archivo: ${filename} · ${partes.join(' · ')}`;
    }

    // --- Consulta individual (real) ---
    const form = $('#form-individual');
    const btnDescargar = $('#btn-descargar');
    const estado = $('#ds-estado');
    const resultado = $('#ds-resultado');
    const resumen = $('#ds-resumen');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        resultado.classList.add('hidden');
        estado.textContent = 'Descargando comprobante…';
        btnDescargar.disabled = true;

        const fd = new FormData(form);
        if (!fd.has('consentimiento')) fd.append('consentimiento', '0');

        try {
            const resp = await fetch('/descarga-sunat/consultar', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/zip, application/json' },
                body: fd,
            });

            if (!resp.ok) {
                estado.textContent = await mensajeDeError(resp, 'No se pudo completar la descarga.');
                return;
            }

            const info = await guardarZip(resp);
            estado.textContent = 'Descarga completada.';
            resumen.textContent = describir(info);
            resultado.classList.remove('hidden');
        } catch (err) {
            estado.textContent = 'Error de red. Intente nuevamente.';
        } finally {
            btnDescargar.disabled = false;
        }
    });

    // --- Listado por mes (SIRE) ---
    const panel = $('#panel-listado');
    const guiaOk = $('#lst-guia-ok');
    const paso2 = $('#lst-paso2');
    const paso3 = $('#lst-paso3');
    const paso4 = $('#lst-paso4');
    const formListado = $('#form-listado');
    const btnListar = $('#btn-listar');
    const lstEstado = $('#lst-estado');
    const lstError = $('#lst-error');
    const tabla = $('#lst-tabla');
    const btnPrev = $('#lst-prev');
    const btnNext = $('#lst-next');
    const lblPagina = $('#lst-pagina');
    const muestraEstado = $('#lst-muestra-estado');

    let listadoId = null;
    let pagina = 1;
    let paginas = 1;
    let sondeo = null;

    guiaOk.addEventListener('change', () => {
        const ok = guiaOk.checked;
        paso2.classList.toggle('opacity-50', !ok);
        paso2.classList.toggle('pointer-events-none', !ok);
        paso2.setAttribute('aria-disabled', ok ? 'false' : 'true');
    });

    function mostrarError(msg) {
        lstError.textContent = msg;
        lstError.classList.remove('hidden');
    }

    formListado.addEventListener('submit', async (e) => {
        e.preventDefault();
        lstError.classList.add('hidden');
        paso3.classList.add('hidden');
        paso4.classList.add('hidden');
        btnListar.disabled = true;
        lstEstado.textContent = 'Enviando solicitud a SUNAT…';

        const fd = new FormData(formListado);
        if (!fd.has('consentimiento')) fd.append('consentimiento', '0');

        try {
            const resp = await fetch('/descarga-sunat/listado', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                body: fd,
            });

            if (!resp.ok) {
                lstEstado.textContent = '';
                mostrarError(await mensajeDeError(resp, 'No se pudo iniciar el listado.'));
                btnListar.disabled = false;
                return;
            }

            const j = await resp.json();
            listadoId = j.id;
            pagina = 1;
            sessionStorage.setItem('ds_listado', listadoId);
            // Las credenciales ya no se necesitan en el navegador.
            formListado.querySelectorAll('input[type="password"]').forEach((i) => (i.value = ''));
            esperarListado(Date.now());
        } catch (_) {
            lstEstado.textContent = '';
            mostrarError('Error de red. Intenta nuevamente.');
            btnListar.disabled = false;
        }
    });

    const mensajesEspera = [
        'SUNAT está preparando la propuesta del período…',
        'Esperando a que SUNAT termine de procesar el ticket…',
        'Descargando el listado de comprobantes…',
    ];

    function esperarListado(inicio) {
        clearTimeout(sondeo);
        const seg = Math.round((Date.now() - inicio) / 1000);
        lstEstado.textContent = `${mensajesEspera[Math.min(2, Math.floor(seg / 20))]} (${seg} s)`;

        cargarPagina(1).then((estadoListado) => {
            if (estadoListado === 'listando') {
                sondeo = setTimeout(() => esperarListado(inicio), 3000);
            } else {
                btnListar.disabled = false;
            }
        });
    }

    async function cargarPagina(n) {
        try {
            const resp = await fetch(`/descarga-sunat/listado/${listadoId}?pagina=${n}`, {
                headers: { 'Accept': 'application/json' },
            });

            if (!resp.ok) {
                lstEstado.textContent = '';
                mostrarError(await mensajeDeError(resp, 'No se pudo consultar el listado.'));
                return 'error';
            }

            const j = await resp.json();

            if (j.estado === 'listando') return 'listando';

            if (j.estado === 'error' || j.estado === 'vacio') {
                lstEstado.textContent = '';
                mostrarError(j.mensaje || 'No se pudo obtener el listado.');
                return j.estado;
            }

            lstEstado.textContent = 'Listado obtenido.';
            pintar(j);
            return 'listo';
        } catch (_) {
            // Error de red pasajero: seguir esperando.
            return 'listando';
        }
    }

    function celda(texto, clase = '') {
        const td = document.createElement('td');
        td.className = `py-2 px-2 align-top ${clase}`;
        td.textContent = texto;
        return td;
    }

    function pintar(j) {
        pagina = j.pagina;
        paginas = j.paginas;
        $('#lst-titulo-periodo').textContent = j.periodo;
        $('#lst-total').textContent = `${j.total} comprobantes · RUC ${j.ruc}`;
        lblPagina.textContent = `Página ${j.pagina} de ${j.paginas}`;
        btnPrev.disabled = pagina <= 1;
        btnNext.disabled = pagina >= paginas;

        tabla.replaceChildren();
        j.items.forEach((it) => {
            const tr = document.createElement('tr');
            tr.className = 'border-b border-byt-line/60';

            tr.appendChild(celda(it.fecha));

            const emisor = celda(it.razon_social || '—');
            const ruc = document.createElement('div');
            ruc.className = 'font-mono text-[11px] text-byt-grey';
            ruc.textContent = it.ruc_emisor;
            emisor.appendChild(ruc);
            tr.appendChild(emisor);

            const comp = celda(`${it.serie}-${it.numero}`, 'font-mono');
            const tipo = document.createElement('div');
            tipo.className = 'font-sans text-[11px] text-byt-grey';
            tipo.textContent = it.tipo_nombre;
            comp.appendChild(tipo);
            tr.appendChild(comp);

            tr.appendChild(celda(it.total || '—', 'text-right font-mono'));

            const accion = document.createElement('td');
            accion.className = 'py-2 px-2 text-right align-top';

            if (it.descargado) {
                accion.innerHTML = '<span class="text-green-700 font-semibold">Descargado</span>';
            } else if (it.habilitado) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn-byt !py-1 !px-3 text-xs';
                btn.textContent = 'Descargar muestra';
                btn.addEventListener('click', () => descargarMuestra(it.indice, btn));
                accion.appendChild(btn);
            } else {
                const a = document.createElement('a');
                a.href = panel.dataset.waTodos;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.className = 'inline-flex items-center gap-1 text-byt-grey hover:text-byt-blue';
                a.innerHTML = '<span class="material-symbols-outlined text-[15px]">lock</span>';
                a.appendChild(document.createTextNode(it.valido ? 'Para los demás, contáctanos' : 'Contáctanos para acceder a todos'));
                accion.appendChild(a);
            }

            tr.appendChild(accion);
            tabla.appendChild(tr);
        });

        if (j.items.length === 0) {
            const tr = document.createElement('tr');
            tr.appendChild(celda('No hay comprobantes en esta página.'));
            tabla.appendChild(tr);
        }

        if (j.muestra_usada) {
            muestraEstado.textContent = 'Ya usaste tu descarga de muestra. Para los demás comprobantes, contáctanos o inicia sesión.';
        } else if (j.validos === 0) {
            muestraEstado.textContent = 'Ninguno de los comprobantes de este período se puede descargar como muestra.';
        }

        paso3.classList.remove('hidden');
        paso4.classList.remove('hidden');
    }

    // Retomar el listado de esta pestaña al recargar la página (las
    // credenciales siguen solo en el servidor, cifradas y con TTL).
    const guardado = sessionStorage.getItem('ds_listado');
    if (guardado && /^[A-Za-z0-9]{40}$/.test(guardado)) {
        listadoId = guardado;
        activarTab('listado');
        guiaOk.checked = true;
        guiaOk.dispatchEvent(new Event('change'));
        btnListar.disabled = true;
        cargarPagina(1).then((e) => {
            if (e === 'listando') {
                esperarListado(Date.now());
            } else {
                btnListar.disabled = false;
                if (e !== 'listo') sessionStorage.removeItem('ds_listado');
            }
        });
    }

    btnPrev.addEventListener('click', () => pagina > 1 && cargarPagina(pagina - 1));
    btnNext.addEventListener('click', () => pagina < paginas && cargarPagina(pagina + 1));

    const muestraAviso = $('#lst-muestra-aviso');
    const estilosAviso = {
        info: 'bg-byt-blue-soft border border-byt-blue/30 text-byt-navy',
        ok: 'bg-green-50 border border-green-200 text-green-800',
        error: 'bg-red-50 border border-red-200 text-red-700',
    };

    function avisoMuestra(tipo, texto) {
        muestraAviso.className = `mb-4 rounded-xl p-4 text-sm ${estilosAviso[tipo]}`;
        muestraAviso.textContent = texto;
        muestraAviso.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    async function descargarMuestra(indice, btn) {
        tabla.querySelectorAll('button').forEach((b) => (b.disabled = true));
        btn.textContent = 'Descargando…';
        avisoMuestra('info', 'Descargando el comprobante desde SUNAT. Puede tardar hasta un minuto, no cierres la página…');

        try {
            const fd = new FormData();
            fd.append('indice', indice);

            const resp = await fetch(`/descarga-sunat/listado/${listadoId}/muestra`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/zip, application/json' },
                body: fd,
            });

            if (!resp.ok) {
                const msg = await mensajeDeError(resp, 'No se pudo descargar el comprobante.');
                await cargarPagina(pagina);
                avisoMuestra('error', msg);
                return;
            }

            const info = await guardarZip(resp);
            await cargarPagina(pagina);
            avisoMuestra('ok', `Descarga completada. ${describir(info)}`);
        } catch (_) {
            await cargarPagina(pagina);
            avisoMuestra('error', 'Error de red. Intenta nuevamente.');
        }
    }
})();
