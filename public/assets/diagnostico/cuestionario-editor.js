$(function () {
    'use strict';

    const $app = $('#editor-app');
    if (!$app.length) return;

    const payload = JSON.parse($('#editor-data').text());
    const urls = payload.urls || {};
    const limites = payload.limites || {};
    let config = payload.config || {};
    let hash = String(payload.hash_configuracion || '');
    let editable = payload.editable === true;
    let estado = String(payload.estado || 'borrador');
    let selected = config.bloques && config.bloques.length ? 0 : null;
    let dirty = false;
    let saving = false;
    let search = '';
    let dragComponente = null;
    let dragPregunta = null;
    let ultimoGuardado = String(payload.updated_at || '');

    config.bloques = Array.isArray(config.bloques) ? config.bloques : [];
    config.identificadores = config.identificadores || {};
    config.identificadores.componentes_retirados = Array.isArray(config.identificadores.componentes_retirados) ? config.identificadores.componentes_retirados : [];
    config.identificadores.preguntas_retiradas = Array.isArray(config.identificadores.preguntas_retiradas) ? config.identificadores.preguntas_retiradas : [];
    config.identificadores.secuencia_componente = Number(config.identificadores.secuencia_componente || 0);
    config.identificadores.secuencia_pregunta = Number(config.identificadores.secuencia_pregunta || 0);

    function csrfToken() {
        return String($('meta[name="csrf-token"]').attr('content') || '');
    }

    function actualizarCsrf(data) {
        if (data && data.csrf) {
            $('meta[name="csrf-token"]').attr('content', data.csrf);
        }
    }

    $.ajaxSetup({
        beforeSend: function (xhr) {
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken());
        },
    });

    function peticionJson(url, dataBody) {
        return $.ajax({
            url: url,
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(dataBody || {}),
        });
    }

    function abrirModal(id) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
    }

    function cerrarModal(id) {
        const modal = bootstrap.Modal.getInstance(document.getElementById(id));
        if (modal) modal.hide();
    }

    function hora(valor) {
        if (!valor) return '—';
        return String(valor);
    }

    function setEstado(texto, tipo) {
        const $estado = $('#editor-status');
        $estado.removeClass('alert-secondary alert-warning alert-success alert-danger alert-info');
        const clases = {
            pendiente: 'alert-warning',
            guardando: 'alert-info',
            guardado: 'alert-success',
            exitoso: 'alert-success',
            error: 'alert-danger',
        };
        $estado.addClass(clases[tipo] || 'alert-secondary').text(texto);
    }

    function marcarPendiente() {
        if (!editable) return;
        dirty = true;
        setEstado('Cambios pendientes de guardar', 'pendiente');
    }

    function limpiarErrores() {
        $('.is-invalid').removeClass('is-invalid');
        $('.field-error').empty();
        $('.has-error').removeClass('has-error');
        $('#editor-errores').addClass('d-none').empty();
        $('#editor-componente-contenido .component-error').remove();
    }

    function mostrarErrores(errores, mensaje) {
        limpiarErrores();
        const $alerta = $('#editor-errores');
        $alerta.removeClass('d-none').empty();
        if (mensaje) {
            $alerta.append($('<p class="mb-2 fw-semibold">').text(mensaje));
        }
        const lista = Array.isArray(errores) ? errores : [];
        if (lista.length) {
            const $ul = $('<ul class="mb-0">');
            lista.forEach(function (error) {
                const texto = [error.componente, error.pregunta, error.mensaje].filter(Boolean).join(' · ');
                $ul.append($('<li>').text(texto || 'Error de validación.'));
            });
            $alerta.append($ul);
        }
        $alerta.trigger('focus');
        window.scrollTo({ top: 0, behavior: 'auto' });

        let componenteObjetivo = null;
        lista.forEach(function (error) {
            const campo = String(error.campo || '');
            const indiceComponente = Number(error.indice_componente || 0);
            const indicePregunta = Number(error.indice_pregunta || 0);
            if (indiceComponente > 0 && componenteObjetivo === null) {
                componenteObjetivo = indiceComponente - 1;
            }
        });
        if (componenteObjetivo !== null && componenteObjetivo >= 0 && componenteObjetivo < config.bloques.length) {
            selected = componenteObjetivo;
            renderComponente();
        }

        lista.forEach(function (error) {
            const campo = String(error.campo || '');
            const indiceComponente = Number(error.indice_componente || 0) - 1;
            const indicePregunta = Number(error.indice_pregunta || 0) - 1;
            if (['nombre', 'version', 'tipo', 'descripcion'].includes(campo)) {
                const $input = $('#meta-' + campo);
                $input.addClass('is-invalid');
                $('.field-error[data-error-for="' + campo + '"]').text(error.mensaje || '');
                return;
            }
            if (indiceComponente >= 0 && indiceComponente < config.bloques.length) {
                const bloque = config.bloques[indiceComponente];
                if (campo.startsWith('componente.')) {
                    const sufijo = campo.split('.')[1] || '';
                    if (indiceComponente === selected) {
                        const $input = sufijo === 'titulo' ? $('#componente-titulo') : $('#componente-clave');
                        $input.addClass('is-invalid');
                        $('.field-error[data-error-for="componente.' + sufijo + '"]').text(error.mensaje || '');
                    } else {
                        const $item = $('#editor-componentes [data-componente-index="' + indiceComponente + '"]');
                        $item.addClass('has-error');
                    }
                    return;
                }
                if (campo.startsWith('pregunta.') && indicePregunta >= 0 && bloque.preguntas[indicePregunta]) {
                    const sufijo = campo.split('.')[1] || '';
                    const $card = $('#editor-preguntas [data-pregunta-index="' + indicePregunta + '"]');
                    if (sufijo === 'texto') {
                        $card.find('textarea').addClass('is-invalid');
                    } else {
                        $card.find('input').addClass('is-invalid');
                    }
                    $card.find('.field-error[data-error-for="pregunta.' + sufijo + '"]').text(error.mensaje || '');
                    $card.addClass('has-error');
                }
            }
        });
    }

    function mostrarAlerta(mensaje, tipo) {
        const $a = $('#editor-errores');
        $a.removeClass('d-none alert-danger alert-warning alert-info alert-success')
            .addClass('alert-' + (tipo || 'danger')).empty().append($('<span>').text(mensaje)).trigger('focus');
    }

    // ==========================================
    // IDENTIFICADORES
    // ==========================================
    function idUsado(id) {
        if (config.bloques.some(b => b.clave === id)) return true;
        if (config.identificadores.componentes_retirados.includes(id)) return true;
        return false;
    }

    function preguntaIdUsado(id) {
        if (config.bloques.some(b => b.preguntas.some(q => q.id === id))) return true;
        if (config.identificadores.preguntas_retiradas.includes(id)) return true;
        return false;
    }

    function siguienteIdComponente() {
        let max = Number(config.identificadores.secuencia_componente || 0);
        config.bloques.forEach(function (b) {
            const m = /^componente_(\d+)$/.exec(String(b.clave || ''));
            if (m) max = Math.max(max, Number(m[1]));
        });
        let seq = max + 1;
        let id;
        do {
            id = 'componente_' + String(seq).padStart(3, '0');
            seq++;
        } while (idUsado(id));
        config.identificadores.secuencia_componente = seq - 1;
        return id;
    }

    function siguienteIdPregunta() {
        let max = Number(config.identificadores.secuencia_pregunta || 0);
        config.bloques.forEach(function (b) {
            b.preguntas.forEach(function (q) {
                const m = /^p(\d+)$/.exec(String(q.id || ''));
                if (m) max = Math.max(max, Number(m[1]));
            });
        });
        let seq = max + 1;
        let id;
        do {
            id = 'p' + String(seq).padStart(3, '0');
            seq++;
        } while (preguntaIdUsado(id));
        config.identificadores.secuencia_pregunta = seq - 1;
        return id;
    }

    function retirarComponente(clave) {
        if (clave && !config.identificadores.componentes_retirados.includes(clave)) {
            config.identificadores.componentes_retirados.push(clave);
        }
    }

    function retirarPregunta(id) {
        if (id && !config.identificadores.preguntas_retiradas.includes(id)) {
            config.identificadores.preguntas_retiradas.push(id);
        }
    }

    function contarPreguntas() {
        return config.bloques.reduce((total, b) => total + b.preguntas.length, 0);
    }

    function numeroGlobal(componenteIndex, preguntaIndex) {
        let numero = 0;
        for (let i = 0; i < componenteIndex; i++) {
            numero += config.bloques[i].preguntas.length;
        }
        return numero + preguntaIndex + 1;
    }

    // ==========================================
    // BÚSQUEDA
    // ==========================================
    function coincideComponente(bloque, q) {
        if (!q) return true;
        const texto = (String(bloque.titulo || '') + ' ' + String(bloque.clave || '')).toLowerCase();
        if (texto.includes(q)) return true;
        return bloque.preguntas.some(p => (String(p.texto || '') + ' ' + String(p.id || '')).toLowerCase().includes(q));
    }

    function coincidePregunta(pregunta, q) {
        if (!q) return true;
        return (String(pregunta.texto || '') + ' ' + String(pregunta.id || '')).toLowerCase().includes(q);
    }

    // ==========================================
    // RENDER COMPONENTES (MENÚ LATERAL)
    // ==========================================
    function renderSidebar() {
        const $lista = $('#editor-componentes').empty();
        const q = search.trim().toLowerCase();
        let visibles = 0;
        config.bloques.forEach(function (bloque, index) {
            if (!coincideComponente(bloque, q)) return;
            visibles++;
            const $li = $('<li>', {
                class: 'editor-componente-item' + (index === selected ? ' active' : ''),
                'data-componente-index': index,
                tabindex: 0,
                role: 'button',
                draggable: editable ? 'true' : 'false',
                'aria-current': index === selected ? 'true' : null,
            });
            const $cabecera = $('<div class="d-flex align-items-start gap-2">');
            $cabecera.append($('<span class="editor-drag-handle" aria-hidden="true">⋮⋮</span>'));
            const $texto = $('<div class="flex-grow-1 min-w-0">');
            const $titulo = $('<div class="editor-componente-titulo text-truncate">');
            $titulo.append($('<span class="editor-componente-numero">').text(String(index + 1).padStart(2, '0')));
            $titulo.append(document.createTextNode(' ' + (bloque.titulo || '(Sin título)')));
            $texto.append($titulo);
            $texto.append($('<div class="small text-muted text-truncate">').text((bloque.clave || 'sin-id') + ' · ' + bloque.preguntas.length + (bloque.preguntas.length === 1 ? ' pregunta' : ' preguntas')));
            $cabecera.append($texto);
            if (editable) {
                const $controles = $('<div class="editor-item-controles">');
                $controles.append($('<button>', { type: 'button', class: 'editor-mini-btn', title: 'Subir componente', 'aria-label': 'Subir componente', text: '↑' }).attr('data-mover-componente', 'subir').attr('data-index', index));
                $controles.append($('<button>', { type: 'button', class: 'editor-mini-btn', title: 'Bajar componente', 'aria-label': 'Bajar componente', text: '↓' }).attr('data-mover-componente', 'bajar').attr('data-index', index));
                $cabecera.append($controles);
            }
            $li.append($cabecera);
            $lista.append($li);
        });
        if (!visibles) {
            $lista.append($('<li class="empty-state small">').text(q ? 'Ningún componente coincide con la búsqueda.' : 'Aún no hay componentes.'));
        }
        $('#editor-sin-componentes').toggleClass('d-none', config.bloques.length > 0 && (visibles > 0 || !q));
    }

    // ==========================================
    // RENDER PREGUNTAS
    // ==========================================
    function renderComponente() {
        if (selected === null || selected < 0 || selected >= config.bloques.length) {
            selected = config.bloques.length ? 0 : null;
        }
        if (selected === null) {
            $('#editor-componente-vacio').removeClass('d-none');
            $('#editor-componente-contenido').addClass('d-none');
            return;
        }
        const bloque = config.bloques[selected];
        $('#editor-componente-vacio').addClass('d-none');
        $('#editor-componente-contenido').removeClass('d-none');
        $('#editor-componente-numero').text(selected + 1);
        $('#editor-componente-titulo').text(bloque.titulo || '(Sin título)');
        $('#componente-clave').val(bloque.clave || '').prop('disabled', !editable);
        $('#componente-titulo').val(bloque.titulo || '').prop('disabled', !editable);
        $('#btn-componente-subir, #btn-componente-bajar, #btn-componente-duplicar, #btn-componente-eliminar').prop('disabled', !editable);
        if (editable) {
            $('#btn-componente-subir').prop('disabled', selected === 0);
            $('#btn-componente-bajar').prop('disabled', selected === config.bloques.length - 1);
        }

        const q = search.trim().toLowerCase();
        const $cont = $('#editor-preguntas').empty();
        let visibles = 0;
        bloque.preguntas.forEach(function (pregunta, index) {
            if (!coincidePregunta(pregunta, q)) return;
            visibles++;
            const numero = numeroGlobal(selected, index);
            const $card = $('<article>', {
                class: 'editor-pregunta-card',
                'data-pregunta-index': index,
                'data-pregunta-id': pregunta.id || '',
                tabindex: 0,
            });
            const $cabecera = $('<div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">');
            const $titulo = $('<div class="d-flex align-items-center gap-2">');
            if (editable) {
                $titulo.append($('<span class="editor-drag-handle" aria-hidden="true" title="Arrastrar para reordenar">⋮⋮</span>'));
            }
            $titulo.append($('<span class="editor-pregunta-numero">').text('Pregunta ' + numero + '.'));
            $cabecera.append($titulo);
            if (editable) {
                $card.attr('draggable', 'true');
                const $acciones = $('<div class="editor-item-controles">');
                $acciones.append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-secondary', text: 'Subir', title: 'Subir pregunta', 'aria-label': 'Subir pregunta' }).attr('data-accion-pregunta', 'subir').attr('data-pregunta-index', index));
                $acciones.append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-secondary', text: 'Bajar', title: 'Bajar pregunta', 'aria-label': 'Bajar pregunta' }).attr('data-accion-pregunta', 'bajar').attr('data-pregunta-index', index));
                $acciones.append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-secondary', text: 'Duplicar', 'aria-label': 'Duplicar pregunta' }).attr('data-accion-pregunta', 'duplicar').attr('data-pregunta-index', index));
                $acciones.append($('<button>', { type: 'button', class: 'btn btn-sm btn-outline-danger', text: 'Eliminar', 'aria-label': 'Eliminar pregunta' }).attr('data-accion-pregunta', 'eliminar').attr('data-pregunta-index', index));
                $cabecera.append($acciones);
            }
            $card.append($cabecera);

            const $row = $('<div class="row g-3">');
            const $colId = $('<div class="col-md-3">');
            $colId.append($('<label class="form-label small">').attr('for', 'pregunta-id-' + selected + '-' + index).text('Identificador'));
            $colId.append($('<input class="form-control form-control-sm" type="text">').attr('id', 'pregunta-id-' + selected + '-' + index)
                .attr('maxlength', limites.maxLongitudIdPregunta || 50)
                .val(pregunta.id || '')
                .prop('disabled', !editable)
                .attr('data-campo-pregunta', 'id'));
            $colId.append($('<div class="field-error" data-error-for="pregunta.id">'));
            $row.append($colId);
            const $colTexto = $('<div class="col-md-9">');
            $colTexto.append($('<label class="form-label small">').attr('for', 'pregunta-texto-' + selected + '-' + index).text('Texto de la pregunta'));
            $colTexto.append($('<textarea class="form-control" rows="2">').attr('id', 'pregunta-texto-' + selected + '-' + index)
                .attr('maxlength', limites.maxLongitudTextoPregunta || 2000)
                .val(pregunta.texto || '')
                .prop('disabled', !editable)
                .attr('data-campo-pregunta', 'texto'));
            $colTexto.append($('<div class="field-error" data-error-for="pregunta.texto">'));
            $row.append($colTexto);
            $card.append($row);

            if (editable && config.bloques.length > 1) {
                const $mover = $('<div class="d-flex align-items-center gap-2 mt-2 flex-wrap">');
                $mover.append($('<label class="form-label small mb-0">').text('Mover pregunta a otro componente:'));
                const $select = $('<select class="form-select form-select-sm editor-mover" style="max-width:320px">');
                $select.append($('<option value="">Selecciona un componente…</option>'));
                config.bloques.forEach(function (otro, otraIndex) {
                    if (otraIndex === selected) return;
                    $select.append($('<option>').val(otraIndex).text((otraIndex + 1) + '. ' + (otro.titulo || '(Sin título)')));
                });
                $select.attr('data-mover-a', index);
                $mover.append($select);
                $card.append($mover);
            }
            $cont.append($card);
        });

        if (!visibles) {
            $('#editor-sin-preguntas').removeClass('d-none').text(
                bloque.preguntas.length
                    ? 'Ninguna pregunta coincide con la búsqueda actual.'
                    : (editable ? 'Este componente aún no tiene preguntas. Usa “Agregar pregunta” para crear la primera.' : 'Este componente no tiene preguntas.')
            );
        } else {
            $('#editor-sin-preguntas').addClass('d-none').text('');
        }
    }

    function renderAll() {
        renderSidebar();
        renderComponente();
        actualizarEstadoCabecera();
    }

    function actualizarEstadoCabecera() {
        const nombre = $('#meta-nombre').val();
        const version = $('#meta-version').val();
        $('h1.page-title').text(nombre || 'Cuestionario sin nombre');
        $('#editor-version-etiqueta').text(version || 'Sin identificador');
    }

    // ==========================================
    // EVENTOS DE METADATOS
    // ==========================================
    $('#meta-nombre, #meta-version, #meta-descripcion, #meta-tipo').on('input change', function () {
        marcarPendiente();
        actualizarEstadoCabecera();
    });

    // ==========================================
    // BÚSQUEDA
    // ==========================================
    $('#editor-buscar').on('input', function () {
        search = String(this.value || '');
        if (search.trim()) {
            const q = search.trim().toLowerCase();
            if (selected === null || !config.bloques[selected] || !coincideComponente(config.bloques[selected], q)) {
                const primero = config.bloques.findIndex(b => coincideComponente(b, q));
                if (primero >= 0) selected = primero;
            }
        }
        renderAll();
    });

    // ==========================================
    // SELECCIÓN DE COMPONENTE
    // ==========================================
    $('#editor-componentes').on('click', '.editor-componente-item', function (event) {
        if ($(event.target).closest('button').length) return;
        selected = Number($(this).data('componente-index'));
        renderAll();
    });
    $('#editor-componentes').on('keydown', '.editor-componente-item', function (event) {
        if (event.target !== this) return;
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            selected = Number($(this).data('componente-index'));
            renderAll();
        } else if (editable && event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            const index = Number($(this).data('componente-index'));
            moverComponente(index, event.key === 'ArrowUp' ? index - 1 : index + 1);
        }
    });

    $('#editor-componentes').on('click', '[data-mover-componente]', function (event) {
        event.stopPropagation();
        if (!editable) return;
        const index = Number($(this).data('index'));
        const destino = String($(this).data('mover-componente')) === 'subir' ? index - 1 : index + 1;
        moverComponente(index, destino);
    });

    // ==========================================
    // ACCIONES DE COMPONENTE
    // ==========================================
    $('#componente-clave').on('input', function () {
        if (!editable || selected === null) return;
        config.bloques[selected].clave = String(this.value || '');
        marcarPendiente();
        renderSidebar();
    });
    $('#componente-titulo').on('input', function () {
        if (!editable || selected === null) return;
        config.bloques[selected].titulo = String(this.value || '');
        $('#editor-componente-titulo').text(this.value || '(Sin título)');
        marcarPendiente();
        renderSidebar();
    });

    function moverComponente(desde, hasta) {
        if (!editable) return;
        if (hasta < 0 || hasta >= config.bloques.length || desde === hasta) return;
        const item = config.bloques.splice(desde, 1)[0];
        config.bloques.splice(hasta, 0, item);
        selected = hasta;
        marcarPendiente();
        renderAll();
    }

    $('#btn-componente-subir').on('click', function () {
        if (selected !== null) moverComponente(selected, selected - 1);
    });
    $('#btn-componente-bajar').on('click', function () {
        if (selected !== null) moverComponente(selected, selected + 1);
    });

    $('#btn-agregar-componente').on('click', function () {
        if (!editable) return;
        limits();
        if (config.bloques.length >= Number(limites.maxBloques || 50)) {
            mostrarAlerta('Se alcanzó el máximo de componentes permitido.', 'warning');
            return;
        }
        const clave = siguienteIdComponente();
        config.bloques.push({ clave: clave, titulo: '', orden: config.bloques.length + 1, preguntas: [] });
        selected = config.bloques.length - 1;
        marcarPendiente();
        limpiarErrores();
        renderAll();
        $('#componente-titulo').trigger('focus');
    });

    function limits() {
        // Los límites se validan siempre también en servidor.
    }

    $('#btn-componente-duplicar').on('click', function () {
        if (!editable || selected === null) return;
        const origen = config.bloques[selected];
        if (contarPreguntas() + origen.preguntas.length > Number(limites.maxPreguntas || 500)) {
            mostrarAlerta('La copia superaría el máximo total de preguntas permitido.', 'warning');
            return;
        }
        if (origen.preguntas.length > Number(limites.maxPreguntasPorBloque || 200)) {
            mostrarAlerta('La copia superaría el máximo de preguntas por componente.', 'warning');
            return;
        }
        const copia = {
            clave: siguienteIdComponente(),
            titulo: origen.titulo ? origen.titulo + ' (copia)' : '',
            orden: 0,
            preguntas: origen.preguntas.map(function (p) {
                return { id: siguienteIdPregunta(), texto: p.texto || '', orden: 0 };
            }),
        };
        config.bloques.splice(selected + 1, 0, copia);
        selected = selected + 1;
        marcarPendiente();
        limpiarErrores();
        renderAll();
    });

    $('#btn-componente-eliminar').on('click', function () {
        if (!editable || selected === null) return;
        const bloque = config.bloques[selected];
        const mensaje = bloque.preguntas.length
            ? 'Este componente contiene ' + bloque.preguntas.length + ' pregunta(s). ¿Eliminar el componente y todas sus preguntas? Sus identificadores no se reutilizarán.'
            : '¿Eliminar este componente vacío?';
        if (!window.confirm(mensaje)) return;
        retirarComponente(bloque.clave);
        bloque.preguntas.forEach(function (p) { retirarPregunta(p.id); });
        config.bloques.splice(selected, 1);
        if (selected >= config.bloques.length) selected = config.bloques.length - 1;
        if (selected < 0) selected = null;
        marcarPendiente();
        limpiarErrores();
        renderAll();
    });

    // ==========================================
    // ACCIONES DE PREGUNTA
    // ==========================================
    $('#btn-agregar-pregunta').on('click', function () {
        if (!editable || selected === null) return;
        const bloque = config.bloques[selected];
        if (contarPreguntas() >= Number(limites.maxPreguntas || 500)) {
            mostrarAlerta('Se alcanzó el máximo total de preguntas permitido.', 'warning');
            return;
        }
        if (bloque.preguntas.length >= Number(limites.maxPreguntasPorBloque || 200)) {
            mostrarAlerta('Se alcanzó el máximo de preguntas por componente.', 'warning');
            return;
        }
        bloque.preguntas.push({ id: siguienteIdPregunta(), texto: '', orden: bloque.preguntas.length + 1 });
        marcarPendiente();
        limpiarErrores();
        renderAll();
        const $nuevo = $('#editor-preguntas .editor-pregunta-card').last();
        $nuevo.find('textarea').trigger('focus');
    });

    $('#editor-preguntas').on('input', '[data-campo-pregunta]', function () {
        if (!editable || selected === null) return;
        const $card = $(this).closest('[data-pregunta-index]');
        const index = Number($card.data('pregunta-index'));
        const bloque = config.bloques[selected];
        if (!bloque || !bloque.preguntas[index]) return;
        const campo = String($(this).data('campo-pregunta'));
        bloque.preguntas[index][campo] = String(this.value || '');
        if (campo === 'id') {
            $card.attr('data-pregunta-id', this.value || '');
        }
        marcarPendiente();
    });

    function moverPregunta(compOrigen, qOrigen, compDestino, qDestino) {
        if (!editable) return;
        if (compDestino < 0 || compDestino >= config.bloques.length) return;
        const origen = config.bloques[compOrigen];
        const destino = config.bloques[compDestino];
        if (!origen || !origen.preguntas[qOrigen]) return;
        if (compOrigen === compDestino && qOrigen === qDestino) return;
        if (compOrigen === compDestino) {
            if (qDestino < 0 || qDestino >= origen.preguntas.length) return;
            const item = origen.preguntas.splice(qOrigen, 1)[0];
            origen.preguntas.splice(qDestino, 0, item);
        } else {
            if (destino.preguntas.length >= Number(limites.maxPreguntasPorBloque || 200)) {
                mostrarAlerta('El componente destino alcanzó el máximo de preguntas permitido.', 'warning');
                return;
            }
            const item = origen.preguntas.splice(qOrigen, 1)[0];
            const indice = Math.max(0, Math.min(qDestino, destino.preguntas.length));
            destino.preguntas.splice(indice, 0, item);
        }
        marcarPendiente();
        renderAll();
    }

    $('#editor-preguntas').on('click', '[data-accion-pregunta]', function (event) {
        event.stopPropagation();
        if (!editable || selected === null) return;
        const accion = String($(this).data('accion-pregunta'));
        const index = Number($(this).data('pregunta-index'));
        const bloque = config.bloques[selected];
        if (!bloque || !bloque.preguntas[index]) return;

        if (accion === 'subir') {
            if (index > 0) moverPregunta(selected, index, selected, index - 1);
        } else if (accion === 'bajar') {
            if (index < bloque.preguntas.length - 1) moverPregunta(selected, index, selected, index + 1);
        } else if (accion === 'duplicar') {
            if (contarPreguntas() >= Number(limites.maxPreguntas || 500) || bloque.preguntas.length >= Number(limites.maxPreguntasPorBloque || 200)) {
                mostrarAlerta('No se puede duplicar: se alcanzó un límite de preguntas.', 'warning');
                return;
            }
            const original = bloque.preguntas[index];
            const copia = { id: siguienteIdPregunta(), texto: original.texto || '', orden: 0 };
            bloque.preguntas.splice(index + 1, 0, copia);
            marcarPendiente();
            limpiarErrores();
            renderAll();
        } else if (accion === 'eliminar') {
            if (!window.confirm('¿Eliminar esta pregunta? Su identificador no se reutilizará.')) return;
            retirarPregunta(bloque.preguntas[index].id);
            bloque.preguntas.splice(index, 1);
            marcarPendiente();
            limpiarErrores();
            renderAll();
        }
    });

    $('#editor-preguntas').on('keydown', '.editor-pregunta-card', function (event) {
        if (event.target !== this) return;
        if (!editable) return;
        const index = Number($(this).data('pregunta-index'));
        if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            if (event.key === 'ArrowUp' && index > 0) moverPregunta(selected, index, selected, index - 1);
            if (event.key === 'ArrowDown' && index < config.bloques[selected].preguntas.length - 1) moverPregunta(selected, index, selected, index + 1);
        }
    });

    $('#editor-preguntas').on('change', '.editor-mover', function () {
        if (!editable || selected === null) return;
        const destino = $(this).val();
        if (destino === '' || destino === null) return;
        const qIndex = Number($(this).data('mover-a'));
        moverPregunta(selected, qIndex, Number(destino), config.bloques[Number(destino)].preguntas.length);
    });

    // ==========================================
    // ARRASTRAR Y SOLTAR
    // ==========================================
    $('#editor-componentes').on('dragstart', '.editor-componente-item', function (event) {
        if (!editable) {
            event.preventDefault();
            return;
        }
        dragComponente = Number($(this).data('componente-index'));
        event.originalEvent.dataTransfer.effectAllowed = 'move';
        event.originalEvent.dataTransfer.setData('text/plain', 'componente:' + dragComponente);
        $(this).addClass('dragging');
    });
    $('#editor-componentes').on('dragend', '.editor-componente-item', function () {
        $(this).removeClass('dragging');
        $('#editor-componentes .drag-over').removeClass('drag-over');
        dragComponente = null;
    });
    $('#editor-componentes').on('dragover', '.editor-componente-item', function (event) {
        if (dragComponente === null && dragPregunta === null) return;
        event.preventDefault();
        event.stopPropagation();
        $('#editor-componentes .drag-over').removeClass('drag-over');
        $(this).addClass('drag-over');
    });
    $('#editor-componentes').on('dragleave', '.editor-componente-item', function () {
        $(this).removeClass('drag-over');
    });
    $('#editor-componentes').on('drop', '.editor-componente-item', function (event) {
        event.preventDefault();
        event.stopPropagation();
        const $item = $(this);
        $item.removeClass('drag-over');
        const destino = Number($item.data('componente-index'));
        if (dragComponente !== null) {
            if (dragComponente !== destino) moverComponente(dragComponente, destino);
        } else if (dragPregunta && dragPregunta.componente !== destino) {
            const origen = dragPregunta;
            dragPregunta = null;
            moverPregunta(origen.componente, origen.pregunta, destino, config.bloques[destino].preguntas.length);
        }
        dragComponente = null;
        dragPregunta = null;
    });

    $('#editor-preguntas').on('dragstart', '.editor-pregunta-card', function (event) {
        if (!editable || selected === null) {
            event.preventDefault();
            return;
        }
        const qIndex = Number($(this).data('pregunta-index'));
        dragPregunta = { componente: selected, pregunta: qIndex };
        event.originalEvent.dataTransfer.effectAllowed = 'move';
        event.originalEvent.dataTransfer.setData('text/plain', 'pregunta:' + selected + ':' + qIndex);
        $(this).addClass('dragging');
    });
    $('#editor-preguntas').on('dragend', '.editor-pregunta-card', function () {
        $(this).removeClass('dragging');
        $('#editor-preguntas .drag-over').removeClass('drag-over');
        dragPregunta = null;
    });
    $('#editor-preguntas').on('dragover', '.editor-pregunta-card', function (event) {
        if (dragPregunta === null) return;
        event.preventDefault();
        event.stopPropagation();
        $('#editor-preguntas .drag-over').removeClass('drag-over');
        $(this).addClass('drag-over');
    });
    $('#editor-preguntas').on('dragleave', '.editor-pregunta-card', function () {
        $(this).removeClass('drag-over');
    });
    $('#editor-preguntas').on('drop', '.editor-pregunta-card', function (event) {
        event.preventDefault();
        event.stopPropagation();
        if (!dragPregunta) return;
        const $card = $(this);
        $card.removeClass('drag-over');
        const qDestino = Number($card.data('pregunta-index'));
        const origen = dragPregunta;
        dragPregunta = null;
        let indice = qDestino;
        if (origen.componente === selected && origen.pregunta < qDestino) {
            indice = qDestino;
        } else if (origen.componente === selected && origen.pregunta > qDestino) {
            indice = qDestino;
        }
        moverPregunta(origen.componente, origen.pregunta, selected, indice);
    });
    $('#editor-preguntas').on('dragover', function (event) {
        if (dragPregunta === null || $(event.target).closest('.editor-pregunta-card').length) return;
        event.preventDefault();
    });
    $('#editor-preguntas').on('drop', function (event) {
        if (dragPregunta === null || $(event.target).closest('.editor-pregunta-card').length) return;
        event.preventDefault();
        const origen = dragPregunta;
        dragPregunta = null;
        moverPregunta(origen.componente, origen.pregunta, selected, config.bloques[selected].preguntas.length);
    });

    // ==========================================
    // GUARDAR
    // ==========================================
    function recolectarConfig() {
        return {
            version: String($('#meta-version').val() || ''),
            nombre: String($('#meta-nombre').val() || ''),
            descripcion: String($('#meta-descripcion').val() || ''),
            tipo: String($('#meta-tipo').val() || ''),
            bloques: config.bloques.map(function (bloque, i) {
                return {
                    clave: bloque.clave || '',
                    titulo: bloque.titulo || '',
                    orden: i + 1,
                    preguntas: bloque.preguntas.map(function (pregunta, j) {
                        return { id: pregunta.id || '', texto: pregunta.texto || '', orden: j + 1 };
                    }),
                };
            }),
            identificadores: config.identificadores,
        };
    }

    function guardar() {
        if (!editable || saving) return;
        if (estado !== 'borrador') return;
        saving = true;
        setEstado('Guardando cambios…', 'guardando');
        $('#btn-guardar').prop('disabled', true).text('Guardando...');
        peticionJson(urls.guardar, {
            configuracion: recolectarConfig(),
            hash_configuracion: hash,
        })
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                config = data.configuracion;
                config.identificadores = config.identificadores || {};
                config.identificadores.componentes_retirados = Array.isArray(config.identificadores.componentes_retirados) ? config.identificadores.componentes_retirados : [];
                config.identificadores.preguntas_retiradas = Array.isArray(config.identificadores.preguntas_retiradas) ? config.identificadores.preguntas_retiradas : [];
                hash = String(data.hash_configuracion || '');
                ultimoGuardado = String(data.updated_at || '');
                if (selected !== null && selected >= config.bloques.length) selected = config.bloques.length - 1;
                if (selected === null && config.bloques.length) selected = 0;
                $('#meta-nombre').val(config.nombre || '');
                $('#meta-version').val(config.version || '');
                $('#meta-descripcion').val(config.descripcion || '');
                $('#meta-tipo').val(config.tipo || '');
                dirty = false;
                limpiarErrores();
                renderAll();
                setEstado('Último guardado: ' + hora(ultimoGuardado) + ' · Cambios guardados correctamente', 'exitoso');
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                const respuesta = xhr.responseJSON || {};
                const mensaje = respuesta.error || 'No se pudo guardar el borrador.';
                const errores = Array.isArray(respuesta.errores) ? respuesta.errores : [];
                if (xhr.status === 409) {
                    setEstado('Error al guardar: ' + mensaje, 'error');
                    mostrarAlerta(mensaje + ' Recarga la página para sincronizar la versión más reciente.', 'danger');
                } else {
                    setEstado('Error al guardar: ' + mensaje, 'error');
                    mostrarErrores(errores, mensaje);
                }
            })
            .always(function () {
                saving = false;
                $('#btn-guardar').prop('disabled', false).text('Guardar cambios');
            });
    }

    $('#btn-guardar').on('click', guardar);
    $(document).on('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && String(event.key).toLowerCase() === 's') {
            event.preventDefault();
            guardar();
        }
    });
    $('#form-editor-duplicar').on('submit', function (event) {
        event.preventDefault();
    });

    // ==========================================
    // PUBLICAR / ARCHIVAR / ELIMINAR / DUPLICAR
    // ==========================================
    let confirmarTipo = null;

    function abrirConfirmacion(tipo, titulo, mensaje, advertencia, boton) {
        confirmarTipo = tipo;
        $('#editor-confirmar-error').addClass('d-none').empty();
        $('#editor-confirmar-titulo').text(titulo);
        const $texto = $('#editor-confirmar-texto').empty();
        $texto.append($('<p class="fw-semibold">').text(mensaje));
        if (advertencia) {
            $texto.append($('<div class="notice"><p class="mb-0">').text(advertencia));
        }
        const $btn = $('#editor-confirmar-accion').removeClass('btn-primary btn-outline-danger').addClass(tipo === 'publicar' ? 'btn-primary' : 'btn-outline-danger').prop('disabled', false).text(boton);
        abrirModal('modal-editor-confirmar');
    }

    $('#btn-publicar').on('click', function () {
        if (!editable) return;
        if (dirty) {
            mostrarAlerta('Guarda los cambios antes de publicar. La publicación valida siempre la configuración almacenada.', 'warning');
            setEstado('Cambios pendientes de guardar antes de publicar', 'pendiente');
            return;
        }
        abrirConfirmacion(
            'publicar',
            'Publicar versión',
            '¿Publicar "' + (config.nombre || 'Sin nombre') + '" (' + (config.version || 'sin versión') + ')?',
            'Resumen: ' + config.bloques.length + ' componentes y ' + contarPreguntas() + ' preguntas. Al publicar se archivará automáticamente la versión activa anterior y el formulario público usará esta versión. Las versiones publicadas son inmutables.',
            'Publicar versión'
        );
    });

    $('#btn-archivar').on('click', function () {
        if (editable) return;
        abrirConfirmacion(
            'archivar',
            'Archivar versión publicada',
            '¿Archivar la versión publicada actual?',
            'Si no hay otra versión publicada, el formulario público mostrará un aviso institucional de instrumento temporalmente no disponible. No se borra la configuración ni el historial.',
            'Archivar versión'
        );
    });

    $('#btn-eliminar').on('click', function () {
        if (!editable) return;
        abrirConfirmacion(
            'eliminar',
            'Eliminar borrador',
            '¿Eliminar este borrador?',
            'Solo se puede eliminar si no tiene encuestas ni procesos asociados. Esta acción no se puede deshacer.',
            'Eliminar borrador'
        );
    });

    $('#editor-confirmar-accion').on('click', function () {
        if (!confirmarTipo) return;
        const $btn = $(this).prop('disabled', true).text('Procesando...');
        const $error = $('#editor-confirmar-error').addClass('d-none').empty();
        const url = confirmarTipo === 'publicar' ? urls.publicar : (confirmarTipo === 'archivar' ? urls.archivar : urls.eliminar);
        peticionJson(url, {})
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                if (confirmarTipo === 'eliminar') {
                    window.location.href = urls.lista;
                } else {
                    window.location.reload();
                }
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                const respuesta = xhr.responseJSON || {};
                const mensaje = respuesta.error || 'No se pudo completar la acción.';
                const errores = Array.isArray(respuesta.errores) ? respuesta.errores : [];
                if (errores.length && confirmarTipo === 'publicar') {
                    cerrarModal('modal-editor-confirmar');
                    setEstado('Error al publicar: ' + mensaje, 'error');
                    mostrarErrores(errores, mensaje);
                } else {
                    $error.removeClass('d-none').text(mensaje);
                    if (errores.length) {
                        const $ul = $('<ul class="mb-0">');
                        errores.forEach(e => $ul.append($('<li>').text(e.mensaje || 'Error de validación.')));
                        $error.append($ul);
                    }
                }
                $btn.prop('disabled', false).text('Confirmar');
            });
    });

    $('#btn-duplicar').on('click', function () {
        $('#form-editor-duplicar')[0].reset();
        $('#editor-duplicar-error').addClass('d-none').empty();
        $('#editor-duplicar-version').val((config.version ? config.version + '-copia' : 'cuestionario-1'));
        $('#editor-duplicar-nombre').val((config.nombre ? config.nombre + ' (copia)' : 'Copia del cuestionario'));
        abrirModal('modal-editor-duplicar');
    });

    $('#form-editor-duplicar').on('submit', function (event) {
        event.preventDefault();
        const $error = $('#editor-duplicar-error').addClass('d-none').empty();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('Duplicando...');
        peticionJson(urls.duplicar, {
            nueva_version: $('#editor-duplicar-version').val(),
            nuevo_nombre: $('#editor-duplicar-nombre').val(),
        })
            .done(function (data) {
                actualizarCsrf(data);
                if (data.ok) {
                    window.location.href = urls.editar + '/' + data.version.id;
                }
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                $error.removeClass('d-none').text((xhr.responseJSON && xhr.responseJSON.error) || 'No se pudo duplicar la versión.');
            })
            .always(function () {
                $btn.prop('disabled', false).text('Duplicar como borrador');
            });
    });

    // ==========================================
    // SALIDA CON CAMBIOS SIN GUARDAR
    // ==========================================
    window.addEventListener('beforeunload', function (event) {
        if (editable && dirty && !saving) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // ==========================================
    // INICIALIZACIÓN
    // ==========================================
    if (editable) {
        setEstado('Último guardado: ' + hora(ultimoGuardado) + ' · Sin cambios pendientes', 'guardado');
    } else {
        setEstado('Versión en ' + estado + ': solo lectura', 'info');
    }
    renderAll();
});
