$(function () {
    'use strict';

    const $filters = $('#justificaciones-filters');
    if (!$filters.length) {
        return;
    }

    const $rows = $('#justificaciones-rows');
    const $alert = $('#justificaciones-alert');
    const etiquetas = { si: 'Sí', parcial: 'Parcialmente', no: 'No', na: 'No aplica' };
    let page = 1;
    let pages = 1;
    let request = null;
    let debounce = null;

    function showAlert(message, type) {
        $alert
            .removeClass('d-none alert-danger alert-info alert-success')
            .addClass('alert-' + type)
            .text(message);
    }

    function hideAlert() {
        $alert.addClass('d-none').removeClass('alert-danger alert-info alert-success').text('');
    }

    function setIndicators(indicators) {
        const keys = {
            total_observaciones: '#ind-total-observaciones',
            total_na: '#ind-total-na',
            total_si: '#ind-total-si',
            total_parcial: '#ind-total-parcial',
            total_no: '#ind-total-no'
        };
        Object.keys(keys).forEach(function (key) {
            $(keys[key]).text(Number((indicators && indicators[key]) || 0));
        });
    }

    function addCell($row, value) {
        $row.append($('<td>').text(value == null || value === '' ? '—' : value));
    }

    function load() {
        if (request) {
            request.abort();
        }
        showAlert('Cargando justificaciones y observaciones...', 'info');
        request = $.getJSON($filters.data('datos'), $filters.serialize() + '&page=' + page)
            .done(function (data) {
                const $body = $rows.empty();
                data.rows.forEach(function (row) {
                    const $tr = $('<tr>');
                    addCell($tr, row.folio);
                    addCell($tr, row.estado);
                    addCell($tr, row.municipio);
                    addCell($tr, row.presidente_municipal);
                    addCell($tr, row.version);
                    addCell($tr, row.fecha_registro);

                    const $componente = $('<td>').append(
                        $('<div>', { class: 'fw-semibold', text: row.nombre_componente || row.componente }),
                        $('<div>', { class: 'small text-muted', text: row.componente })
                    );
                    $tr.append($componente);

                    const $pregunta = $('<td>').append(
                        $('<div>', { text: row.pregunta }),
                        $('<div>', { class: 'small text-muted', text: row.pregunta_id })
                    );
                    $tr.append($pregunta);

                    const respuesta = etiquetas[row.respuesta] ? row.respuesta : 'otro';
                    const $respuesta = $('<td>').append(
                        $('<span>', {
                            class: 'response-badge response-' + respuesta,
                            text: etiquetas[row.respuesta] || row.respuesta
                        })
                    );
                    $tr.append($respuesta);
                    $tr.append(
                        $('<td>')
                            .addClass('observation-text')
                            .text(row.justificacion == null ? '' : row.justificacion)
                    );
                    $body.append($tr);
                });

                if (!data.rows.length) {
                    $body.append(
                        $('<tr>').append(
                            $('<td>', {
                                colspan: 10,
                                class: 'text-center text-muted py-4',
                                text: 'No se encontraron justificaciones u observaciones para los filtros seleccionados.'
                            })
                        )
                    );
                }

                setIndicators(data.indicadores);
                pages = data.pages;
                $('#justificaciones-count').text(data.total + ' observaciones');
                $('#justificaciones-page').text('Página ' + data.page + ' de ' + pages);
                $('#justificaciones-prev').prop('disabled', page <= 1);
                $('#justificaciones-next').prop('disabled', page >= pages);
                hideAlert();
            })
            .fail(function (xhr, status) {
                if (status === 'abort') {
                    return;
                }
                showAlert(xhr.responseJSON?.error || 'No se pudieron cargar las justificaciones y observaciones.', 'danger');
            });
    }

    function reloadFromFirstPage() {
        page = 1;
        load();
    }

    $('#jf-estado').on('change', function () {
        const estado = this.value;
        const $municipio = $('#jf-municipio')
            .empty()
            .append($('<option>', { value: '', text: 'Todos' }))
            .prop('disabled', true);
        if (estado) {
            $.getJSON($filters.data('municipios') + '/' + encodeURIComponent(estado))
                .done(function (data) {
                    if ($('#jf-estado').val() !== estado) {
                        return;
                    }
                    $.each(data.municipios, function (codigo, nombre) {
                        $municipio.append($('<option>', { value: codigo, text: nombre }));
                    });
                    $municipio.prop('disabled', false);
                })
                .fail(function () {
                    showAlert('No se pudo cargar la lista de municipios.', 'danger');
                });
        }
        reloadFromFirstPage();
    });

    $filters.on('change', 'select:not(#jf-estado), input[type=date]', reloadFromFirstPage);
    $filters.on('input', '#jf-q, #jf-folio', function () {
        clearTimeout(debounce);
        debounce = setTimeout(reloadFromFirstPage, 350);
    });

    $('#justificaciones-clear').on('click', function () {
        $filters.find('input, select').val('');
        $('#jf-municipio')
            .empty()
            .append($('<option>', { value: '', text: 'Todos' }))
            .prop('disabled', true);
        reloadFromFirstPage();
    });

    $('#justificaciones-prev').on('click', function () {
        if (page > 1) {
            page--;
            load();
        }
    });
    $('#justificaciones-next').on('click', function () {
        if (page < pages) {
            page++;
            load();
        }
    });

    load();
});
