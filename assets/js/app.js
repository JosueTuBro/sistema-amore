/**
 * Interactividad en cliente - Sistema Web Amore
 * - Filtro instantáneo por categoría y buscador en el catálogo público (RF-16)
 * - Cotizador en tiempo real de pedidos, promociones, código promocional y combos -5% (RN-24)
 * - Cálculo en vivo de envío según modalidad/zona y anticipo mínimo del 50% (RN-23, RN-26)
 */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Filtro de catálogo público (Pantalla 01)
    const pills = document.querySelectorAll('.cat-pill[data-cat]');
    const searchInput = document.getElementById('buscadorCatalogo');
    const cards = document.querySelectorAll('.product-card[data-cat]');

    function filtrarCatalogo() {
        const activePill = document.querySelector('.cat-pill.active');
        const catActiva = activePill ? activePill.dataset.cat : 'todos';
        const termino = (searchInput ? searchInput.value : '').trim().toLowerCase();

        cards.forEach(card => {
            const coincideCat = (catActiva === 'todos' || card.dataset.cat === catActiva);
            const coincideTxt = !termino || card.dataset.nombre.includes(termino) || card.dataset.desc.includes(termino);
            card.style.display = (coincideCat && coincideTxt) ? 'flex' : 'none';
        });
    }

    pills.forEach(pill => {
        pill.addEventListener('click', () => {
            pills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            filtrarCatalogo();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', filtrarCatalogo);
    }

    // 2. Cotizador interactivo en pedido_nuevo.php (Pantalla 03)
    const formPedido = document.getElementById('formPedidoPersonalizado');
    if (formPedido) {
        const checksProd = formPedido.querySelectorAll('.chk-producto');
        const inputsCant = formPedido.querySelectorAll('.inp-cantidad');
        const selModalidad = document.getElementById('modalidad_entrega');
        const selZona = document.getElementById('id_zona');
        const selHorario = document.getElementById('horario_entrega');
        const inpDireccion = document.getElementById('direccion_entrega');
        const inpFecha = document.getElementById('fecha_entrega');
        const inpCupon = document.getElementById('codigo_promocional');
        const btnCupon = document.getElementById('btnAplicarCupon');
        const msgCupon = document.getElementById('msgCupon');

        function actualizarHorariosYEnvio() {
            if (!selModalidad || !selZona || !selHorario) return;
            const esRecojo = selModalidad.value === 'Recojo en local';

            const valorPrevio = selHorario.value;
            selHorario.innerHTML = '';
            const opciones = esRecojo
                ? ['10:00 - 12:00 (Recojo mañana)', '14:00 - 19:00 (Recojo tarde)']
                : ['10:00 - 13:00 (Delivery mañana)', '13:00 - 16:00 (Delivery mediodía)', '16:00 - 19:00 (Delivery tarde)'];

            opciones.forEach(op => {
                const opt = document.createElement('option');
                opt.value = op;
                opt.textContent = op;
                if (op === valorPrevio) opt.selected = true;
                selHorario.appendChild(opt);
            });

            if (esRecojo) {
                Array.from(selZona.options).forEach(o => {
                    if (parseFloat(o.dataset.costo || '0') === 0) o.selected = true;
                });
                if (inpDireccion && (!inpDireccion.value || inpDireccion.dataset.auto === '1')) {
                    inpDireccion.value = 'Tienda Local Amore - Calle René Moreno #245';
                    inpDireccion.dataset.auto = '1';
                }
            } else if (inpDireccion && inpDireccion.dataset.auto === '1') {
                inpDireccion.value = '';
                inpDireccion.dataset.auto = '0';
            }
            recalcularTotales();
        }

        function recalcularTotales() {
            let subtotal = 0;
            let descPromos = 0;
            let subtotalComboElegible = 0;
            let conteoComboItems = 0;
            let maxHoras = 12;
            const nombresSeleccionados = [];

            checksProd.forEach(chk => {
                const id = chk.value;
                const fila = chk.closest('.item-seleccion-card');
                const cantInput = formPedido.querySelector(`.inp-cantidad[data-id="${id}"]`);
                const cant = Math.max(1, parseInt(cantInput ? cantInput.value : '1', 10) || 1);

                if (chk.checked) {
                    if (fila) fila.style.borderColor = '#A42F59';
                    const precio = parseFloat(chk.dataset.precio || '0');
                    const promoPct = parseFloat(chk.dataset.promo || '0');
                    const permiteCombo = chk.dataset.combo === '1';
                    const horas = parseInt(chk.dataset.horas || '12', 10);
                    const nombre = chk.dataset.nombre || 'Detalle';
                    nombresSeleccionados.push(cant > 1 ? `${cant}x ${nombre}` : nombre);
                    if (horas > maxHoras) maxHoras = horas;

                    const linea = precio * cant;
                    subtotal += linea;
                    const descItem = linea * (promoPct / 100);
                    descPromos += descItem;

                    if (permiteCombo) {
                        conteoComboItems += cant;
                        subtotalComboElegible += (linea - descItem);
                    }
                } else if (fila) {
                    fila.style.borderColor = '#EEDDE3';
                }
            });

            // RN-24: 5% de descuento adicional al armar combo con 2 o más productos habilitados
            const descCombo = conteoComboItems >= 2 ? (subtotalComboElegible * 0.05) : 0;

            // Código promocional opcional (AMORE10 -> 10% sobre monto neto si no supera promociones)
            const codigoTxt = (inpCupon ? inpCupon.value : '').trim().toUpperCase();
            let descCupon = 0;
            if (codigoTxt === 'AMORE10' && subtotal > 0) {
                descCupon = Math.max(0, (subtotal - descPromos - descCombo) * 0.10);
                if (msgCupon) msgCupon.textContent = 'Código AMORE10 aplicado (-10%).';
            } else if (codigoTxt !== '' && msgCupon) {
                msgCupon.textContent = 'Los descuentos vigentes por producto o combo ya están activos.';
            } else if (msgCupon) {
                msgCupon.textContent = '';
            }

            const descuentoTotal = descPromos + descCombo + descCupon;

            let costoEnvio = 0;
            if (selModalidad && selModalidad.value === 'Delivery' && selZona) {
                const optZ = selZona.options[selZona.selectedIndex];
                costoEnvio = optZ ? parseFloat(optZ.dataset.costo || '0') : 0;
            }

            const total = Math.max(0, subtotal - descuentoTotal + costoEnvio);
            const anticipo = total * 0.50;

            const setTxt = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = 'Bs ' + val.toFixed(2);
            };
            setTxt('res_subtotal', subtotal);
            setTxt('res_descuento', descuentoTotal);
            setTxt('res_envio', costoEnvio);
            setTxt('res_total', total);
            setTxt('res_anticipo', anticipo);

            const lblTituloProd = document.getElementById('res_titulo_producto');
            if (lblTituloProd) {
                if (nombresSeleccionados.length === 0) {
                    lblTituloProd.textContent = 'Selecciona tu detalle';
                } else if (nombresSeleccionados.length === 1) {
                    lblTituloProd.textContent = nombresSeleccionados[0];
                } else {
                    lblTituloProd.textContent = `Combo Amore (${nombresSeleccionados.length} detalles)`;
                }
            }

            const avisoCombo = document.getElementById('avisoComboActivo');
            if (avisoCombo) {
                avisoCombo.style.display = conteoComboItems >= 2 ? 'block' : 'none';
            }

            if (inpFecha) {
                const diasMin = Math.ceil(maxHoras / 24);
                const minDate = new Date();
                minDate.setDate(minDate.getDate() + diasMin);
                const iso = minDate.toISOString().split('T')[0];
                inpFecha.min = iso;
                if (!inpFecha.value || inpFecha.value < iso) {
                    inpFecha.value = iso;
                }
                const lblHoras = document.getElementById('lblTiempoMinimo');
                if (lblHoras) lblHoras.textContent = `Plazo mínimo: ${maxHoras} horas (${diasMin} día(s)) de elaboración.`;
            }
        }

        checksProd.forEach(c => c.addEventListener('change', recalcularTotales));
        inputsCant.forEach(i => i.addEventListener('input', recalcularTotales));
        if (selModalidad) selModalidad.addEventListener('change', actualizarHorariosYEnvio);
        if (selZona) selZona.addEventListener('change', recalcularTotales);
        if (btnCupon) btnCupon.addEventListener('click', recalcularTotales);
        if (inpCupon) inpCupon.addEventListener('input', recalcularTotales);

        actualizarHorariosYEnvio();
    }

    // 3. Selector de estado en vista móvil del repartidor (Pantalla 07)
    document.querySelectorAll('.sel-estado-entrega').forEach(sel => {
        const actualizarBloques = () => {
            const form = sel.closest('form');
            if (!form) return;
            const bloqueFoto = form.querySelector('.bloque-foto-entrega');
            const bloqueMotivo = form.querySelector('.bloque-motivo-fallo');
            const inputMotivo = form.querySelector('[name="motivo_no_entrega"]');
            if (bloqueFoto) bloqueFoto.style.display = sel.value === 'Entregado' ? 'block' : 'none';
            if (bloqueMotivo) bloqueMotivo.style.display = sel.value === 'No entregado' ? 'block' : 'none';
            if (inputMotivo) inputMotivo.required = (sel.value === 'No entregado');
        };
        sel.addEventListener('change', actualizarBloques);
        actualizarBloques();
    });
});
