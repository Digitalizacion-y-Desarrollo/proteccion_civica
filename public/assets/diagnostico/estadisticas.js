$(function () {
    'use strict';
    const $app = $('#estadisticas-app'), $form = $('#estadisticas-filtros');
    let request = null, geoRequest = null, sequence = 0, data = null, componentChart = null, levelChart = null;
    const percent = value => value === null || value === undefined ? 'Sin evaluación aplicable' : Number(value).toFixed(2) + '%';
    function card($target, label, value) {
        const $card = $('<div>').addClass('dashboard-metric');
        $('<span>').text(label).appendTo($card);
        $('<strong>').text(value).appendTo($card);
        $target.append($card);
    }
    function list(selector, values) {
        const $list = $(selector).empty();
        (values.length ? values : ['Sin componentes que cumplan el criterio.']).forEach(value => $('<li>').text(value).appendTo($list));
    }
    function chartLevels() {
        if (!data) return;
        const distribution = data.niveles[$('#est-unidad').val()];
        const labels = Object.keys(distribution), values = Object.values(distribution);
        const total = values.reduce((a, b) => a + b, 0);
        if (levelChart) levelChart.destroy();
        levelChart = new Chart(document.getElementById('est-niveles'), {
            type: 'doughnut',
            data: { labels, datasets: [{ data: values, backgroundColor: labels.map(color), borderColor: '#fff', borderWidth: 2 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: {
                label: ctx => `${ctx.label}: ${ctx.raw} (${total ? (100 * ctx.raw / total).toFixed(2) : '0.00'}%)`
            } } } }
        });
        $('#est-niveles-texto').text('Total de ' + ($('#est-unidad').val() === 'municipio' ? 'municipios' : 'encuestas') + ': ' + total);
    }
    function color(level) {
        return ({ 'Crítico':'#b45555', 'Bajo':'#ce8750', 'Intermedio':'#bc955c', 'Avanzado':'#6d9c7c', 'Consolidado':'#18443b', 'Sin evaluación aplicable':'#a9aeab', 'Sin datos':'#e5e9e6' })[level] || '#7a8c7f';
    }
    function filtrarIndicadores() {
        const consulta = String($('#est-buscar-indicador').val() || '').trim().toLocaleLowerCase('es-MX');
        const $filas = $('#est-indicadores tr');
        let visibles = 0;
        $filas.each(function () {
            const coincide = $(this).text().toLocaleLowerCase('es-MX').includes(consulta);
            this.hidden = !coincide;
            if (coincide) visibles++;
        });
        $('#est-indicadores-vacio').prop('hidden', visibles !== 0);
        $('#est-indicadores-conteo').text('Mostrando ' + visibles + ' de ' + $filas.length + ' indicadores');
    }
    function render(d) {
        data = d;
        const $indicadores = $('#est-indicadores').empty();
        (d.indicadores || []).forEach(function (indicador) {
            const $row = $('<tr>');
            [indicador.etiqueta, indicador.unidad, indicador.cantidad, indicador.total, indicador.promedio, indicador.minimo, indicador.maximo].forEach(function (value, index) {
                const text = value === null || value === undefined ? 'Sin datos' : (index >= 3 ? Number(value).toLocaleString('es-MX', { maximumFractionDigits: 2 }) : value);
                $('<td>').text(text).appendTo($row);
            });
            $indicadores.append($row);
        });
        filtrarIndicadores();
        const r = d.resumen;
        let $p = $('#est-participacion').empty(), $c = $('#est-cumplimiento').empty();
        card($p, 'Encuestas contestadas', r.encuestas);
        card($p, 'Entidades participantes', r.entidades);
        card($p, 'Municipios participantes', r.municipios);
        card($p, 'Cobertura estatal (' + r.catalogo_estados + ' entidades)', percent(r.cobertura_estatal));
        card($p, 'Cobertura municipal (' + r.catalogo_municipios + ' municipios)', percent(r.cobertura_municipal));
        card($p, 'Encuestas por municipio participante', r.encuestas_por_municipio ?? 'Sin datos');
        card($c, 'Puntos obtenidos', r.puntos);
        card($c, 'Máximo aplicable', r.maximo);
        card($c, 'Cumplimiento agregado ponderado', r.encuestas ? percent(r.cumplimiento) : 'Sin datos');
        card($c, 'Nivel global', r.nivel);
        card($c, 'Cumplimiento promedio municipal', r.encuestas ? percent(r.promedio_municipal) : 'Sin datos');
        card($c, 'Encuestas con evaluación aplicable', r.aplicables);
        card($c, 'Encuestas sin evaluación aplicable', r.no_aplicables);
        const $v = $('#est-validaciones').empty();
        card($v, 'Registradas', r.encuestas); card($v, 'Validadas', r.validadas); card($v, 'Pendientes', r.pendientes);
        card($v, 'Porcentaje validadas', r.encuestas ? percent(r.porcentaje_validadas) : 'Sin datos');
        card($v, 'Porcentaje pendientes', r.encuestas ? percent(r.porcentaje_pendientes) : 'Sin datos');
        const $o = $('#est-observaciones').empty(), obs = d.observaciones;
        card($o, 'Observaciones registradas', obs.total); card($o, 'Encuestas con observaciones', obs.encuestas);
        card($o, 'Justificaciones de No aplica', obs.respuestas.na || 0);
        card($o, 'Observaciones de Sí', obs.respuestas.si || 0); card($o, 'Observaciones de Parcialmente', obs.respuestas.parcial || 0);
        card($o, 'Observaciones de No', obs.respuestas.no || 0); card($o, 'Encuestas históricas sin módulo', r.sin_modulo);
        list('#est-fortalezas', d.sugerencias.fortalezas); list('#est-mejoras', d.sugerencias.areas_mejora);
        if (componentChart) componentChart.destroy();
        componentChart = new Chart(document.getElementById('est-componentes'), {
            type:'bar', data:{ labels:d.componentes.map(c => c.nombre_componente), datasets:[{
                label:'Cumplimiento (%)', data:d.componentes.map(c => c.porcentaje), backgroundColor:d.componentes.map(c => color(c.nivel))
            }] }, options:{ indexAxis:'y', maintainAspectRatio:false, scales:{ x:{min:0,max:100} }, plugins:{ legend:{display:false}, tooltip:{callbacks:{
                label:ctx => { const c = d.componentes[ctx.dataIndex]; return `${percent(c.porcentaje)} · ${c.puntos}/${c.maximo_aplicable} puntos · ${c.encuestas} encuestas · ${c.aplicables} aplicables`; }
            } } } }
        });
        const $table = $('<table>').addClass('table table-sm').append($('<thead>').append($('<tr>').append(
            $('<th>').text('Componente'), $('<th>').text('Puntos / máximo'), $('<th>').text('Cumplimiento'), $('<th>').text('Encuestas / aplicables'))));
        const $body = $('<tbody>').appendTo($table);
        d.componentes.forEach(c => $('<tr>').append($('<td>').text(c.nombre_componente), $('<td>').text(c.puntos + ' / ' + c.maximo_aplicable),
            $('<td>').text(c.encuestas ? percent(c.porcentaje) : 'Sin datos'), $('<td>').text(c.encuestas + ' / ' + c.aplicables)).appendTo($body));
        $('#est-componentes-tabla').empty().append($table);
        chartLevels();
        $('#est-aviso').toggleClass('d-none', !d.no_vinculadas).text(d.no_vinculadas + ' encuestas sin versión vinculada quedan fuera de estas estadísticas; no se puede asegurar su configuración histórica.');
        $('#est-contenido').prop('hidden', false);
        if (window.gsap && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            gsap.fromTo('#est-contenido .dashboard-metric', { opacity: 0, y: 8 }, { opacity: 1, y: 0, duration: .25, stagger: .015, clearProps: 'all' });
        }
    }
    $('#est-unidad').on('change', chartLevels);
    $('#est-buscar-indicador').on('input', filtrarIndicadores);
    $('#est-estado').on('change', function () {
        if (geoRequest) geoRequest.abort();
        const estado = $(this).val(), $municipio = $('#est-municipio').empty().append($('<option>').val('').text('Todos')).prop('disabled', true);
        if (!estado) return;
        geoRequest = $.getJSON($app.data('municipios') + '/' + encodeURIComponent(estado))
            .done(result => { Object.entries(result.municipios || {}).forEach(([key, value]) => $('<option>').val(key).text(value).appendTo($municipio)); $municipio.prop('disabled', false); })
            .fail((xhr, status) => { if (status !== 'abort') $('#est-error').removeClass('d-none').text('No se pudo cargar el catálogo de municipios.'); });
    });
    function load() {
        if (!$('#est-version').val()) { $('#est-estado-carga').text('No hay versiones publicadas o históricas disponibles.'); return; }
        const current = ++sequence;
        if (request) request.abort();
        $('#est-error').addClass('d-none').text('');
        $('#est-estado-carga').text('Cargando estadísticas…');
        $app.attr('aria-busy', 'true');
        request = $.getJSON($app.data('url'), $form.serialize())
            .done(result => {
                if (current !== sequence) return;
                render(result.datos);
                const active = $form.serializeArray().filter(x => x.name !== 'version_id' && x.value).length;
                $('#est-estado-carga').text('Actualizado: ' + new Date().toLocaleString() + ' · ' + active + ' filtros adicionales activos.');
            })
            .fail((xhr, status) => {
                if (current !== sequence || status === 'abort') return;
                $('#est-contenido').prop('hidden', true);
                $('#est-error').removeClass('d-none').text(xhr.responseJSON?.error || 'No se pudieron cargar las estadísticas.');
                $('#est-estado-carga').text('Error de consulta.');
            })
            .always(() => { if (current === sequence) $app.removeAttr('aria-busy'); });
    }
    $form.on('submit', event => { event.preventDefault(); load(); });
    $('#est-limpiar').on('click', () => { $form[0].reset(); $('#est-estado').trigger('change'); load(); });
    load();
});
