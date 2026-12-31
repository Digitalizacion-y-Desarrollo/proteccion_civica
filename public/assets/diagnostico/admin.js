$(function () {
    'use strict';
    const $filters = $('#admin-filters');
    let page = 1;
    let pages = 1;
    let territoryPage = 1;
    let territoryPages = 1;
    let listRequest = null;
    let territoryRequest = null;
    let debounce = null;

    function cell($row, value) {
        $row.append($('<td>').text(value == null || value === '' ? '—' : value));
    }

    function percent(value) {
        return value === null ? 'Sin evaluación aplicable' : Number(value).toFixed(2) + '%';
    }

    function alert(message, type) {
        $('#admin-alert').removeClass('d-none alert-danger alert-info').addClass('alert-' + type).text(message);
    }

    function loadList() {
        if (listRequest) listRequest.abort();
        alert('Cargando encuestas...', 'info');
        listRequest = $.getJSON($filters.data('lista'), $filters.serialize() + '&page=' + page)
            .done(function (data) {
                const $body = $('#admin-rows').empty();
                data.rows.forEach(function (row) {
                    const $tr = $('<tr>');
                    [row.id, row.estado, row.municipio, row.presidente_municipal, row.version, row.fecha_registro,
                        row.puntos, row.maximo_aplicable, percent(row.porcentaje), row.nivel,
                        row.estado_validacion === 'validado' ? 'Validado' : 'Pendiente'].forEach(value => cell($tr, value));
                    const $link = $('<a>', { class: 'btn btn-outline-secondary btn-sm', text: 'Ver detalle', href: $filters.data('detalle') + '/' + row.id });
                    $tr.append($('<td>').append($link));
                    $body.append($tr);
                });
                if (!data.rows.length) $body.append($('<tr>').append($('<td>', { colspan: 12, class: 'text-center text-muted py-4', text: 'No se encontraron encuestas.' })));
                pages = data.pages;
                $('#list-count').text(data.total + ' encuestas');
                $('#page-label').text('Página ' + data.page + ' de ' + pages);
                $('#page-prev').prop('disabled', page <= 1);
                $('#page-next').prop('disabled', page >= pages);
                $('#admin-alert').addClass('d-none');
            })
            .fail(function (xhr, status) {
                if (status !== 'abort') alert(xhr.responseJSON?.error || 'No se pudo cargar el concentrado.', 'danger');
            });
    }

    function loadTerritory() {
        if (territoryRequest) territoryRequest.abort();
        const params = $filters.serialize() + '&formato=json&agrupar=' + encodeURIComponent($('#group-by').val()) + '&page=' + territoryPage;
        territoryRequest = $.getJSON($filters.data('territorio'), params)
            .done(function (data) {
                const $body = $('#territory-rows').empty();
                data.rows.forEach(function (row) {
                    const $tr = $('<tr>');
                    [row.version, row.estado, row.municipio, row.nombre_componente, row.encuestas_contestadas,
                        row.puntos, row.maximo_aplicable, percent(row.porcentaje), row.nivel].forEach(value => cell($tr, value));
                    $body.append($tr);
                });
                if (!data.rows.length) $body.append($('<tr>').append($('<td>', { colspan: 9, class: 'text-center text-muted py-4', text: 'No hay resultados para esta agrupación.' })));
                territoryPages = data.pages;
                $('#territory-page').text('Página ' + data.page + ' de ' + territoryPages + ' · ' + data.total + ' grupos');
                $('#territory-prev').prop('disabled', territoryPage <= 1);
                $('#territory-next').prop('disabled', territoryPage >= territoryPages);
            })
            .fail(function (xhr, status) {
                if (status !== 'abort') alert(xhr.responseJSON?.error || 'No se pudo cargar la concentración territorial.', 'danger');
            });
    }

    function reload() { page = 1; territoryPage = 1; loadList(); loadTerritory(); }

    $('#f-estado').on('change', function () {
        const state = this.value;
        const $municipio = $('#f-municipio').empty().append($('<option>', { value: '', text: 'Todos' })).prop('disabled', true);
        if (!state) { reload(); return; }
        $.getJSON($filters.data('municipios') + '/' + encodeURIComponent(state))
            .done(function (data) {
                if ($('#f-estado').val() !== state) return;
                $.each(data.municipios, function (code, name) { $municipio.append($('<option>', { value: code, text: name })); });
                $municipio.prop('disabled', false);
            })
            .fail(function () { alert('No se pudo cargar la lista de municipios.', 'danger'); });
        reload();
    });
    $filters.on('change', 'select:not(#f-estado), input[type=date]', reload);
    $('#f-q').on('input', function () { clearTimeout(debounce); debounce = setTimeout(reload, 300); });
    $('#group-by').on('change', function () { territoryPage = 1; loadTerritory(); });
    $('#page-prev').on('click', function () { if (page > 1) { page--; loadList(); } });
    $('#page-next').on('click', function () { if (page < pages) { page++; loadList(); } });
    $('#territory-prev').on('click', function () { if (territoryPage > 1) { territoryPage--; loadTerritory(); } });
    $('#territory-next').on('click', function () { if (territoryPage < territoryPages) { territoryPage++; loadTerritory(); } });
    loadList();
    loadTerritory();
});
