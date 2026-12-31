$(function () {
    'use strict';

    const $app = $('#cuestionarios-app');
    if (!$app.length) return;

    const urls = {
        datos: $app.data('datos'),
        crear: $app.data('crear'),
        editar: $app.data('editar'),
        duplicar: $app.data('duplicar'),
        eliminar: $app.data('eliminar'),
        publicar: $app.data('publicar'),
        archivar: $app.data('archivar'),
        vistaPrevia: $app.data('vistaPrevia'),
        exportar: $app.data('exportar'),
        importarPrevisualizar: $app.data('importarPrevisualizar'),
        importar: $app.data('importar'),
        importarInicial: $app.data('importarInicial'),
        vincular: $app.data('vincular'),
    };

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

    function peticionJson(url, payload) {
        return $.ajax({
            url: url,
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(payload || {}),
        });
    }

    function peticionForm(url, formData) {
        return $.ajax({
            url: url,
            method: 'POST',
            dataType: 'json',
            data: formData,
            processData: false,
            contentType: false,
        });
    }

    function mostrarAlerta(mensaje, tipo) {
        const $a = $('#cuestionarios-alert');
        if (!mensaje) {
            $a.addClass('d-none alert-danger alert-info alert-success').text('');
            return;
        }
        $a.removeClass('d-none alert-danger alert-info alert-success')
            .addClass('alert-' + (tipo || 'info'))
            .text(mensaje);
    }

    function errorMensaje(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.error) || 'No se pudo completar la operación.';
    }

    function abrirModal(id) {
        bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
    }

    function cerrarModal(id) {
        const el = document.getElementById(id);
        const modal = bootstrap.Modal.getInstance(el);
        if (modal) modal.hide();
    }

    function errorCampo(errores) {
        const $lista = $('<ul class="mb-0">');
        (errores || []).forEach(function (error) {
            const texto = [error.componente, error.pregunta, error.mensaje].filter(Boolean).join(' · ');
            $lista.append($('<li>').text(texto));
        });
        return $lista;
    }

    // ==========================================
    // LISTADO, FILTROS E INDICADORES
    // ==========================================
    let page = 1;
    let pages = 1;
    let listRequest = null;
    let debounce = null;

    function fecha(valor) {
        return valor ? String(valor) : '—';
    }

    function actualizarIndicadores(indicadores) {
        if (!indicadores) return;
        $('#ind-total').text(indicadores.total);
        $('#ind-publicada').text(indicadores.publicada);
        $('#ind-borradores').text(indicadores.borradores);
        $('#ind-archivadas').text(indicadores.archivadas);
    }

    function botonAccion(texto, accion, id, clase) {
        return $('<button>', {
            type: 'button',
            class: 'btn btn-sm ' + (clase || 'btn-outline-secondary'),
            text: texto,
        }).attr('data-accion', accion).attr('data-id', id);
    }

    let ultimaLista = [];

    function renderLista(data) {
        ultimaLista = data.rows || [];
        const $body = $('#cuestionarios-rows').empty();
        data.rows.forEach(function (row) {
            const $tr = $('<tr>').attr('data-version-row', row.id);

            const $nombre = $('<td>');
            $nombre.append($('<a>', {
                href: urls.editar + '/' + row.id,
                class: 'fw-semibold text-decoration-none',
                text: row.nombre || '(Sin nombre)',
            }));
            if (row.descripcion) {
                $nombre.append($('<div class="small text-muted text-truncate cuestionario-desc">').text(row.descripcion));
            }
            $tr.append($nombre);

            $tr.append($('<td>').append($('<code>').text(row.version || '—')));
            $tr.append($('<td>').text(row.tipo === 'oficial' ? 'Oficial' : (row.tipo === 'provisional' ? 'Provisional' : 'Sin definir')));

            const $estado = $('<td>');
            const etiquetas = { borrador: 'Borrador', publicado: 'Publicado', archivado: 'Archivado' };
            $estado.append($('<span>', {
                class: 'badge-estado badge-' + row.estado,
                text: etiquetas[row.estado] || row.estado,
            }));
            $tr.append($estado);

            $tr.append($('<td>').text(row.bloques_count));
            $tr.append($('<td>').text(row.preguntas_count));
            $tr.append($('<td>').text(row.encuestas_count));
            $tr.append($('<td>').text(fecha(row.created_at)));

            const fechas = [];
            if (row.fecha_publicacion) fechas.push('Publicación: ' + row.fecha_publicacion);
            if (row.fecha_archivado) fechas.push('Archivado: ' + row.fecha_archivado);
            $tr.append($('<td>').text(fechas.length ? fechas.join(' · ') : '—'));

            const $acciones = $('<td>').addClass('cuestionarios-acciones-cell');
            const $grupo = $('<div class="d-flex flex-wrap gap-1">');
            $grupo.append($('<a>', {
                class: 'btn btn-sm btn-outline-secondary',
                href: urls.editar + '/' + row.id,
                text: row.estado === 'borrador' ? 'Editar' : 'Consultar',
            }));
            $grupo.append($('<a>', {
                class: 'btn btn-sm btn-outline-secondary',
                href: urls.vistaPrevia + '/' + row.id,
                target: '_blank',
                rel: 'noopener',
                text: 'Vista previa',
            }));
            $grupo.append($('<a>', {
                class: 'btn btn-sm btn-outline-secondary',
                href: urls.exportar + '/' + row.id,
                text: 'Exportar',
            }));
            $grupo.append(botonAccion('Duplicar', 'duplicar', row.id));
            if (row.estado === 'borrador') {
                $grupo.append(botonAccion('Publicar', 'publicar', row.id, 'btn-primary'));
                $grupo.append(botonAccion('Eliminar', 'eliminar', row.id, 'btn-outline-danger'));
            } else if (row.estado === 'publicado') {
                $grupo.append(botonAccion('Archivar', 'archivar', row.id, 'btn-outline-danger'));
            }
            $acciones.append($grupo);
            $tr.append($acciones);
            $body.append($tr);
        });

        if (!data.rows.length) {
            $body.append($('<tr>').append($('<td>', {
                colspan: 10,
                class: 'text-center text-muted py-4',
                text: 'No se encontraron versiones con los filtros seleccionados.',
            })));
        }
        pages = data.pages;
        $('#cuestionarios-count').text(data.total + (data.total === 1 ? ' versión' : ' versiones'));
        $('#cuestionarios-page').text('Página ' + data.page + ' de ' + pages);
        $('#cuestionarios-prev').prop('disabled', data.page <= 1);
        $('#cuestionarios-next').prop('disabled', data.page >= pages);
        actualizarIndicadores(data.indicadores);
    }

    function loadList() {
        if (listRequest) listRequest.abort();
        mostrarAlerta('Cargando cuestionarios...', 'info');
        const params = $('#cuestionarios-filtros').serialize() + '&page=' + page;
        listRequest = $.getJSON(urls.datos + '?' + params)
            .done(function (data) {
                actualizarCsrf(data);
                renderLista(data);
                mostrarAlerta('');
            })
            .fail(function (xhr, status) {
                if (status === 'abort') return;
                actualizarCsrf(xhr.responseJSON);
                mostrarAlerta(errorMensaje(xhr), 'danger');
            });
    }

    function resetPageYCargar() {
        page = 1;
        loadList();
    }

    $('#cuestionarios-filtros').on('change', 'select, input[type="date"]', resetPageYCargar);
    $('#cuestionarios-filtros').on('input', 'input[type="search"]', function () {
        clearTimeout(debounce);
        debounce = setTimeout(resetPageYCargar, 300);
    });
    $('#cuestionarios-filtros').on('submit', function (event) {
        event.preventDefault();
        resetPageYCargar();
    });
    $('#btn-limpiar-filtros').on('click', function () {
        $('#cuestionarios-filtros')[0].reset();
        resetPageYCargar();
    });
    $('#cuestionarios-prev').on('click', function () {
        if (page > 1) { page--; loadList(); }
    });
    $('#cuestionarios-next').on('click', function () {
        if (page < pages) { page++; loadList(); }
    });

    // ==========================================
    // CREAR
    // ==========================================
    $('#btn-abrir-crear').on('click', function () {
        $('#form-crear')[0].reset();
        $('#crear-error').addClass('d-none').empty();
        abrirModal('modal-crear');
    });

    $('#form-crear').on('submit', function (event) {
        event.preventDefault();
        const $error = $('#crear-error').addClass('d-none').empty();
        const payload = {
            nombre: $('#crear-nombre').val(),
            version: $('#crear-version').val(),
            tipo: $('#crear-tipo').val(),
            descripcion: $('#crear-descripcion').val(),
            bloques: [],
        };
        const $btn = $('#crear-guardar').prop('disabled', true).text('Creando...');
        peticionJson(urls.crear, payload)
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                window.location.href = urls.editar + '/' + data.version.id;
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                $error.removeClass('d-none').text(errorMensaje(xhr));
                if (xhr.responseJSON && xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                    $error.append(errorCampo(xhr.responseJSON.errores));
                }
            })
            .always(function () {
                $btn.prop('disabled', false).text('Crear borrador');
            });
    });

    // ==========================================
    // DUPLICAR
    // ==========================================
    let duplicarId = null;

    function abrirDuplicar(row) {
        duplicarId = row.id;
        $('#form-duplicar')[0].reset();
        $('#duplicar-error').addClass('d-none').empty();
        $('#duplicar-versione').val((row.version ? row.version + '-copia' : 'cuestionario-1'));
        $('#duplicar-nombre').val((row.nombre ? row.nombre + ' (copia)' : 'Copia del cuestionario'));
        $('#duplicar-info').text('Se creará un borrador a partir de "' + (row.nombre || 'Sin nombre') + '" (' + (row.version || 'sin versión') + '). No se copian encuestas, resultados ni justificaciones.');
        abrirModal('modal-duplicar');
    }

    $('#form-duplicar').on('submit', function (event) {
        event.preventDefault();
        const $error = $('#duplicar-error').addClass('d-none').empty();
        if (!duplicarId) return;
        const $btn = $('#duplicar-guardar').prop('disabled', true).text('Duplicando...');
        peticionJson(urls.duplicar + '/' + duplicarId, {
            nueva_version: $('#duplicar-versione').val(),
            nuevo_nombre: $('#duplicar-nombre').val(),
        })
            .done(function (data) {
                actualizarCsrf(data);
                if (data.ok) {
                    window.location.href = urls.editar + '/' + data.version.id;
                }
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                $error.removeClass('d-none').text(errorMensaje(xhr));
            })
            .always(function () {
                $btn.prop('disabled', false).text('Duplicar como borrador');
            });
    });

    // ==========================================
    // ACCIONES DE LISTADO Y CONFIRMACIÓN
    // ==========================================
    let confirmarAccion = null;
    let confirmarId = null;

    function abrirConfirmacion(opciones) {
        confirmarAccion = opciones.accion;
        confirmarId = opciones.id;
        $('#editor-confirmar-error').addClass('d-none').empty();
        $('#confirmar-error').addClass('d-none').empty();
        $('#confirmar-titulo').text(opciones.titulo);
        $('#confirmar-texto').empty();
        if (opciones.negrita) {
            $('#confirmar-texto').append($('<p>').addClass('fw-semibold').text(opciones.negrita));
        }
        if (opciones.detalle) {
            $('#confirmar-texto').append($('<p>').addClass('text-muted').text(opciones.detalle));
        }
        if (opciones.advertencia) {
            $('#confirmar-texto').append($('<div class="notice"><p class="mb-0">').text(opciones.advertencia));
        }
        const $btn = $('#confirmar-accion').prop('disabled', false);
        $btn.removeClass('btn-primary btn-outline-danger');
        $btn.addClass(opciones.peligro ? 'btn-outline-danger' : 'btn-primary');
        $btn.text(opciones.textoBoton || 'Confirmar');
        abrirModal('modal-confirmar');
    }

    $('#confirmar-accion').on('click', function () {
        if (!confirmarAccion || !confirmarId) return;
        const $error = $('#confirmar-error').addClass('d-none').empty();
        const $btn = $(this).prop('disabled', true).text('Procesando...');
        peticionJson(urls[confirmarAccion] + '/' + confirmarId, {})
            .done(function (data) {
                actualizarCsrf(data);
                if (data.ok) {
                    if (confirmarAccion === 'eliminar') {
                        location.reload();
                    } else {
                        location.reload();
                    }
                }
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                $error.removeClass('d-none').text(errorMensaje(xhr));
                if (xhr.responseJSON && xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                    $error.append(errorCampo(xhr.responseJSON.errores));
                }
                $btn.prop('disabled', false).text('Confirmar');
            });
    });

    $('#cuestionarios-rows').on('click', '[data-accion]', function () {
        const accion = String($(this).data('accion'));
        const id = Number($(this).data('id'));
        const $tr = $('tr[data-version-row="' + id + '"]');
        const row = ultimaLista.find(function (item) { return Number(item.id) === id; }) || { id: id, nombre: $tr.find('a').first().text(), version: $tr.find('code').text() };

        if (accion === 'duplicar') {
            abrirDuplicar(row);
        } else if (accion === 'publicar') {
            abrirConfirmacion({
                accion: 'publicar',
                id: id,
                titulo: 'Publicar versión',
                negrita: '¿Publicar "' + (row.nombre || 'Sin nombre') + '" (' + (row.version || 'sin versión') + ')?',
                detalle: 'Resumen: ' + row.bloques_count + ' componentes y ' + row.preguntas_count + ' preguntas.',
                advertencia: 'Al publicar, la versión vigente anterior se archivará automáticamente. Las versiones publicadas o archivadas son inmutables. El formulario público usará esta versión.',
                textoBoton: 'Publicar versión',
            });
        } else if (accion === 'archivar') {
            abrirConfirmacion({
                accion: 'archivar',
                id: id,
                titulo: 'Archivar versión publicada',
                negrita: '¿Archivar "' + (row.nombre || 'Sin nombre') + '" (' + (row.version || 'sin versión') + ')?',
                advertencia: 'Si no existe otra versión publicada, el formulario público mostrará un aviso institucional de instrumento temporalmente no disponible. No se borra la configuración ni el historial.',
                textoBoton: 'Archivar versión',
                peligro: true,
            });
        } else if (accion === 'eliminar') {
            abrirConfirmacion({
                accion: 'eliminar',
                id: id,
                titulo: 'Eliminar borrador',
                negrita: '¿Eliminar el borrador "' + (row.nombre || 'Sin nombre') + '" (' + (row.version || 'sin versión') + ')?',
                advertencia: 'Solo se puede eliminar si no tiene encuestas ni procesos asociados. Esta acción no se puede deshacer.',
                textoBoton: 'Eliminar borrador',
                peligro: true,
            });
        }
    });

    // ==========================================
    // IMPORTAR JSON
    // ==========================================
    let archivoSeleccionado = null;
    let previsualizacionActual = null;

    $('#btn-abrir-importar').on('click', function () {
        archivoSeleccionado = null;
        previsualizacionActual = null;
        $('#importar-archivo').val('');
        $('#importar-datos').addClass('d-none');
        $('#importar-colision').addClass('d-none').empty();
        $('#importar-preview').empty();
        $('#importar-error').addClass('d-none').empty();
        $('#btn-importar').prop('disabled', true);
        abrirModal('modal-importar');
    });

    $('#importar-archivo').on('change', function () {
        archivoSeleccionado = this.files && this.files[0] ? this.files[0] : null;
        $('#importar-error').addClass('d-none').empty();
        $('#importar-preview').empty();
        $('#importar-datos').addClass('d-none');
        $('#importar-colision').addClass('d-none').empty();
        previsualizacionActual = null;
        $('#btn-importar').prop('disabled', true);
    });

    $('#btn-previsualizar').on('click', function () {
        const $error = $('#importar-error').addClass('d-none').empty();
        if (!archivoSeleccionado) {
            $error.removeClass('d-none').text('Selecciona un archivo JSON.');
            return;
        }
        const maxBytes = Number($app.data('maxBytes'));
        if (maxBytes && archivoSeleccionado.size > maxBytes) {
            $error.removeClass('d-none').text('El archivo JSON supera el tamaño máximo permitido.');
            return;
        }
        const formData = new FormData();
        formData.append('archivo', archivoSeleccionado);
        const $btn = $(this).prop('disabled', true).text('Previsualizando...');
        peticionForm(urls.importarPrevisualizar, formData)
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                previsualizacionActual = data.previsualizacion;
                renderPrevisualizacion(data.previsualizacion);
                $('#btn-importar').prop('disabled', false);
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                previsualizacionActual = null;
                $('#btn-importar').prop('disabled', true);
                $error.removeClass('d-none').text(errorMensaje(xhr));
                if (xhr.responseJSON && xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                    $error.append(errorCampo(xhr.responseJSON.errores));
                }
            })
            .always(function () {
                $btn.prop('disabled', false).text('Previsualizar');
            });
    });

    function renderPrevisualizacion(p) {
        $('#importar-nombre').val(p.nombre || '');
        $('#importar-version').val(p.version || '');
        $('#importar-datos').removeClass('d-none');
        $('#importar-preview').empty();

        const $resumen = $('<div class="panel">');
        $resumen.append($('<h3 class="h6">').text('Contenido detectado'));
        const $dl = $('<dl class="row small mb-3">');
        [
            ['Nombre', p.nombre || '(Sin nombre)'],
            ['Versión', p.version || '(Sin identificador)'],
            ['Tipo', p.tipo || '(Sin definir)'],
            ['Componentes', String(p.bloques)],
            ['Preguntas', String(p.preguntas)],
            ['Huella SHA-256', p.hash],
        ].forEach(function (par) {
            $dl.append($('<dt class="col-sm-4">').text(par[0]));
            $dl.append($('<dd class="col-sm-8">').text(par[1]));
        });
        $resumen.append($dl);

        if (p.detalle_bloques && p.detalle_bloques.length) {
            const $ul = $('<ul class="list-group list-group-flush small">');
            p.detalle_bloques.forEach(function (bloque) {
                $ul.append($('<li class="list-group-item d-flex justify-content-between gap-2">')
                    .append($('<span>').text(bloque.titulo || '(Sin título)'))
                    .append($('<span class="text-muted">').text((bloque.clave || 'sin-id') + ' · ' + bloque.preguntas + ' preguntas')));
            });
            $resumen.append($ul);
        }
        $('#importar-preview').append($resumen);

        const $colision = $('#importar-colision').addClass('d-none').empty();
        if (p.colision_version) {
            const $botonSugerencia = $('<button>', {
                type: 'button',
                class: 'btn btn-sm btn-outline-secondary',
                text: 'Usar sugerencia',
            }).attr('data-usar-sugerencia', p.version_sugerida || '');
            $colision.removeClass('d-none')
                .append($('<strong>').text('Ya existe una versión con el identificador "' + p.version + '". '))
                .append($('<span>').text('Sugerencia disponible: ' + (p.version_sugerida || '') + '. Ajusta el identificador antes de importar; no se sobrescribirá ninguna versión.'))
                .append($('<div class="mt-2">').append($botonSugerencia));
            if (p.version_sugerida) {
                $('#importar-version').val(p.version_sugerida);
            }
        }
    }

    $('#importar-colision').on('click', '[data-usar-sugerencia]', function () {
        $('#importar-version').val(String($(this).data('usar-sugerencia') || ''));
    });

    $('#btn-importar').on('click', function () {
        if (!archivoSeleccionado || !previsualizacionActual) return;
        const $error = $('#importar-error').addClass('d-none').empty();
        const formData = new FormData();
        formData.append('archivo', archivoSeleccionado);
        formData.append('nueva_version', $('#importar-version').val());
        formData.append('nuevo_nombre', $('#importar-nombre').val());
        const $btn = $(this).prop('disabled', true).text('Importando...');
        peticionForm(urls.importar, formData)
            .done(function (data) {
                actualizarCsrf(data);
                if (data.ok) {
                    window.location.href = urls.editar + '/' + data.version.id;
                }
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                $error.removeClass('d-none').text(errorMensaje(xhr));
                if (xhr.responseJSON && xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                    $error.append(errorCampo(xhr.responseJSON.errores));
                    const sugerida = xhr.responseJSON.errores.find(e => e.version_sugerida);
                    if (sugerida) $('#importar-version').val(sugerida.version_sugerida);
                }
            })
            .always(function () {
                $btn.prop('disabled', false).text('Importar como borrador');
            });
    });

    // ==========================================
    // IMPORTACIÓN INICIAL Y VINCULACIÓN HISTÓRICA
    // ==========================================
    function mostrarResultado(titulo, contenido) {
        $('#resultado-titulo').text(titulo);
        $('#resultado-contenido').empty().append(contenido);
        abrirModal('modal-resultado');
    }

    function contenidoVinculacion(vinculacion) {
        const $wrap = $('<div>');
        $wrap.append($('<p>').text('Encuestas históricas vinculadas: ' + Number(vinculacion.vinculadas || 0)));
        const lista = vinculacion.no_vinculadas || [];
        if (!lista.length) {
            $wrap.append($('<p class="text-muted mb-0">').text('No quedaron encuestas históricas sin correspondencia comprobable.'));
        } else {
            $wrap.append($('<p class="fw-semibold">').text('Encuestas no vinculadas (' + lista.length + ' grupos):'));
            const $table = $('<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Versión histórica</th><th>Cantidad</th><th>Motivo</th></tr></thead><tbody></tbody></table></div>');
            const $tbody = $table.find('tbody');
            lista.forEach(function (item) {
                $tbody.append($('<tr>')
                    .append($('<td>').text(item.version || '(Sin versión)'))
                    .append($('<td>').text(item.cantidad))
                    .append($('<td>').text(item.motivo)));
            });
            $wrap.append($table);
        }
        return $wrap;
    }

    $('#btn-importar-inicial').on('click', function () {
        if (!window.confirm('¿Importar el JSON base actual como versión? Si no existe ninguna versión se registrará como publicada; si ya existe, la operación es idempotente y no duplica configuraciones.')) {
            return;
        }
        const $btn = $(this).prop('disabled', true);
        peticionJson(urls.importarInicial, {})
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                const $wrap = $('<div>');
                $wrap.append($('<p>').text(data.mensaje || ''));
                if (data.version && data.version.id) {
                    $wrap.append($('<p>').append($('<a>').attr('href', urls.editar + '/' + data.version.id).text('Abrir versión importada')).append(document.createTextNode(' · ' + (data.version.nombre || '') + ' · ' + (data.version.version || ''))));
                }
                if (data.vinculacion) {
                    $wrap.append(contenidoVinculacion(data.vinculacion));
                }
                mostrarResultado('Importación inicial', $wrap);
                page = 1;
                loadList();
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                const $wrap = $('<div>');
                $wrap.append($('<div class="alert alert-danger mb-0">').text(errorMensaje(xhr)));
                if (xhr.responseJSON && xhr.responseJSON.errores && xhr.responseJSON.errores.length) {
                    $wrap.append(errorCampo(xhr.responseJSON.errores));
                }
                mostrarResultado('Importación inicial', $wrap);
            })
            .always(function () {
                $btn.prop('disabled', false);
            });
    });

    $('#btn-vincular-historicas').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        peticionJson(urls.vincular, {})
            .done(function (data) {
                actualizarCsrf(data);
                if (!data.ok) return;
                mostrarResultado('Vinculación de encuestas históricas', contenidoVinculacion(data));
                loadList();
            })
            .fail(function (xhr) {
                actualizarCsrf(xhr.responseJSON);
                const $wrap = $('<div>').append($('<div class="alert alert-danger mb-0">').text(errorMensaje(xhr)));
                mostrarResultado('Vinculación de encuestas históricas', $wrap);
            })
            .always(function () {
                $btn.prop('disabled', false);
            });
    });

    loadList();
});
