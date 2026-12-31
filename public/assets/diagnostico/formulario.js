
$(function () {
    'use strict';

    const $form = $('#survey');
    const $panels = $form.find('[data-step]');
    const $questions = $form.find('[data-question]');
    const last = $panels.length - 1;
    const csrfName = $form.data('csrf-name');
    const preview = String($form.data('preview') || '0') === '1';
    const version = String($form.data('version') || '');
    const versionHash = String($form.data('version-hash') || '');
    const draftScope = String($form.data('draft-scope') || '');

    let current = 0;
    let unlocked = 0;
    let geoRequest = null;
    let titulares = {};
    let saving = false;
    let completed = false;

    // ==========================================
    // GUARDADO AUTOMÁTICO
    // ==========================================

    const DRAFT_KEY = [
        'justicia_civica',
        $form.data('draft-scope'),
        $form.data('version')
    ].join(':');

    let restoring = false;
    let pendingSubmission = false;
    let pendingMunicipio = null;

    function saveDraft() {
        if (completed || restoring) {
            return;
        }

        try {
            const fields = $form.find('input:not([type="hidden"]), select, textarea').serializeArray();
            if (pendingMunicipio && !fields.some(item => item.name === 'municipio')) {
                fields.push({ name: 'municipio', value: pendingMunicipio });
            }
            const captureToken = String($form.find('[name="token"]').val() || '');
            const draft = {
                step: current,
                unlocked: unlocked,
                fields: fields,
                pendingSubmission: preview ? false : pendingSubmission,
                token: captureToken,
                captureToken: captureToken,
                version: version,
                versionHash: versionHash,
                draftScope: draftScope,
                preview: preview,
                savedAt: new Date().toISOString()
            };

            sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
            $('#save-status')
                .removeClass('failed')
                .addClass('saved')
                .text('Guardado a las ' + new Date().toLocaleTimeString('es-MX', {
                    hour: '2-digit',
                    minute: '2-digit'
                }));
        } catch (error) {
            $('#save-status')
                .removeClass('saved')
                .addClass('failed')
                .text('No se pudo guardar el avance');
        }
    }

    function clearDraft() {
        try {
            sessionStorage.removeItem(DRAFT_KEY);
        } catch (error) {
            console.warn('No se pudo limpiar el borrador.');
        }
    }

    function restoreDraft() {
        let draft;
        try {
            draft = JSON.parse(sessionStorage.getItem(DRAFT_KEY));
        } catch (error) {
            return;
        }

        if (!draft || !Array.isArray(draft.fields)) {
            return;
        }

        if (
            String(draft.version || '') !== version ||
            String(draft.versionHash || '') !== versionHash ||
            String(draft.draftScope || '') !== draftScope ||
            Boolean(draft.preview) !== preview
        ) {
            return;
        }

        restoring = true;
        const fields = draft.fields;
        const estado = fields.find(item => item.name === 'estado');
        const municipio = fields.find(item => item.name === 'municipio');
        pendingMunicipio = municipio?.value || null;

        pendingSubmission = !preview && draft.pendingSubmission === true && /^[a-f0-9]{64}$/.test(draft.token || '');
        if (pendingSubmission) {
            $form.find('[name="token"]').val(draft.token);
        }

        function restoreFields() {
            fields.forEach(function (item) {
                if (['estado', 'municipio'].includes(item.name)) {
                    return;
                }

                const $field = $form
                    .find('input:not([type="hidden"]), select, textarea')
                    .filter(function () { return this.name === item.name; });

                if ($field.is(':radio, :checkbox')) {
                    $field.filter(function () { return this.value === item.value; })
                        .prop('checked', true)
                        .trigger('change');
                } else {
                    $field.val(item.value);
                }
            });

            unlocked = 0;
            for (let i = 0; i < last; i++) {
                if (!validate(i, false)) {
                    break;
                }
                unlocked = i + 1;
            }

            const target = Math.min(Math.max(Number(draft.step) || 0, 0), unlocked);
            show(target);
            restoring = false;
            update();
            saveDraft();

            if (pendingSubmission) {
                notice('Se está verificando un envío sin confirmar.', 'warning');
                verifySubmission();
            } else {
                notice('Se recuperó el avance del cuestionario.', 'info');
            }
        }

        if (estado && estado.value) {
            $('#estado').val(estado.value).trigger('change');
            if (geoRequest) {
                geoRequest.always(restoreFields);
            } else {
                restoreFields();
            }
        } else {
            restoreFields();
        }
    }

    $form.on('input change', 'input:not([type="hidden"]), select, textarea', saveDraft);

    $('#reset-survey').on('click', function () {
        if (saving || restoring) return;
        if (pendingSubmission) {
            verifySubmission();
            return;
        }
        if (!confirm('¿Deseas eliminar todas las respuestas y comenzar nuevamente?')) return;
        clearDraft();
        completed = true;
        window.location.reload();
    });

    $('.topbar form').on('submit', function () {
        clearDraft();
        completed = true;
    });

    $('#new-survey').on('click', function (event) {
        if (!confirm('¿Deseas registrar una nueva encuesta?')) event.preventDefault();
    });

    // ==========================================
    // TOKEN CSRF
    // ==========================================

    function csrf(data) {
        if (data && data.csrf) {
            $('input[type=hidden]').filter(function () {
                return this.name === csrfName;
            }).val(data.csrf);
        }
    }

    // ==========================================
    // MENSAJES Y ALERTAS
    // ==========================================

    function notice(message, type = 'danger') {
        $('#aviso')
            .removeClass('d-none alert-danger alert-warning alert-info')
            .addClass('alert-' + type)
            .text(message)
            .trigger('focus');
    }

    function clearNotice() {
        $('#aviso').addClass('d-none').text('');
    }

    // ==========================================
    // CARGA DE ESTADOS Y MUNICIPIOS
    // ==========================================

    function loadGeo() {

        if (!restoring && this.id === 'estado') {
            pendingMunicipio = null;
        }

        if (geoRequest) {
            geoRequest.abort();
        }

        const state = $('#estado').val();
        const $mun = $('#municipio');
        titulares = {};
        $('#presidente_municipal').val('');

        $mun.empty()
            .append($('<option>', {
                value: '',
                text: state
                    ? 'Cargando municipios...'
                    : 'Selecciona primero la entidad'
            }))
            .prop('disabled', true);

        $('#retry-geo').addClass('d-none');

        if (!state) {
            return;
        }

        geoRequest = $.getJSON(
            $form.data('municipios') + '/' + encodeURIComponent(state)
        )
        .done(function (data) {

            if ($('#estado').val() !== state) {
                return;
            }

            $mun.empty().append($('<option>', {
                value: '',
                text: 'Selecciona un municipio'
            }));

            $.each(data.municipios, function (code, name) {
                $mun.append($('<option>', {
                    value: code,
                    text: name
                }));
            });

            titulares = data.titulares || {};
            $mun.prop('disabled', false);
            if (pendingMunicipio && $mun.find('option').filter(function () {
                return this.value === pendingMunicipio;
            }).length) {
                const restored = pendingMunicipio;
                pendingMunicipio = null;
                $mun.val(restored).trigger('change');
            }

        })
        .fail(function (xhr, status) {

            if (status === 'abort') {
                return;
            }

            $mun.empty().append($('<option>', {
                value: '',
                text: 'No se pudo cargar el catálogo'
            }));

            $('#retry-geo').removeClass('d-none');

            notice(
                xhr.responseJSON?.error ||
                'No fue posible cargar los municipios.'
            );

        });
    }

    $('#estado').on('change', loadGeo);
    $('#municipio').on('change', function () {
        $('#presidente_municipal').val(titulares[this.value] || '');
    });
    $('#retry-geo').on('click', loadGeo);

    // ==========================================
    // BARRA DE PROGRESO
    // ==========================================

    function update() {

        const complete = $questions.filter(function () {
            const value = $(this).find(':radio:checked').val();
            return value && (value !== 'na' || String($(this).find('textarea').val() || '').trim());
        }).length;

        const percent = $questions.length
            ? Math.round(100 * complete / $questions.length)
            : 0;

        $('.progress')
            .attr('aria-valuenow', percent)
            .find('.progress-bar')
            .css('width', percent + '%');

        $('#progress-label').text(percent + '%');

        $('#count-label').text(
            complete + ' de ' +
            $questions.length +
            ' preguntas completas · avance de captura'
        );
    }

    // ==========================================
    // VALIDACIÓN DE BLOQUES
    // ==========================================

    function validate(index, focus = true) {

        const $p = $panels.eq(index);

        if (!$p.length) {
            return false;
        }

        // Validación de datos generales
        if (index === 0) {

            const $state = $('#estado');
            const $mun = $('#municipio');

            $state.removeClass('is-invalid');
            $mun.removeClass('is-invalid');

            let $bad = null;
            let message = '';

            if (!$state.val()) {

                $bad = $state;
                message = 'Selecciona la entidad federativa.';

            } else if ($mun.prop('disabled')) {

                $bad = $mun;
                message = 'Espera a que se carguen los municipios.';

            } else if (!$mun.val()) {

                $bad = $mun;
                message = 'Selecciona el municipio o alcaldía.';
            }

            if (!$bad) {
                $p.find('input[name]').not('[type=hidden]').each(function () {
                    if (!this.checkValidity()) {
                        $bad = $(this);
                        message = 'Revisa el valor de ' + $p.find('label[for="' + this.id + '"]').text().trim() + '.';
                        return false;
                    }
                });
            }

            if ($bad) {

                if (focus) {
                    $bad.addClass('is-invalid');
                    notice(message);
                    $bad.trigger('focus');
                }

                return false;
            }
        }

        // Validación de las preguntas del bloque
        const missing = [];
        const unjustified = [];

        let $first = null;
        let $target = null;

        $p.find('[data-question]').each(function () {

            const $q = $(this);
            const $checked = $q.find('input[type=radio]:checked');
            const value = $checked.val();
            const $j = $q.find('textarea');

            const number = $q.find('.question-num')
                .text()
                .trim()
                .replace(/\.$/, '') ||
                String($q.attr('data-question'));

            const noAnswer = !$checked.length;

            const noJustification =
                value === 'na' &&
                !String($j.val() || '').trim();

            const ok = !noAnswer && !noJustification;

            $q.toggleClass('error', !ok);

            $q.find('.invalid-feedback').text(
                noAnswer
                    ? 'Selecciona una respuesta para la pregunta ' + number + '.'
                    : noJustification
                        ? 'Captura la justificación obligatoria para la pregunta ' + number + '.'
                        : ''
            );

            $j.toggleClass('is-invalid', noJustification);

            if (noAnswer) {
                missing.push(number);
            }

            if (noJustification) {
                unjustified.push(number);
            }

            if (!ok && !$first) {

                $first = $q;

                $target = noJustification
                    ? $j
                    : $q.find('input[type=radio]').first();
            }
        });

        // Mostrar preguntas pendientes
        if ($first && focus) {

            const messages = [];

            if (missing.length) {
                messages.push(
                    'Preguntas sin respuesta: ' +
                    missing.join(', ') + '.'
                );
            }

            if (unjustified.length) {
                messages.push(
                    'Falta justificar No aplica en: ' +
                    unjustified.join(', ') + '.'
                );
            }

            notice(messages.join(' '));

            $first[0].scrollIntoView({
                block: 'center',
                behavior: 'auto'
            });

            if ($target.length) {
                $target[0].focus({
                    preventScroll: true
                });
            }
        }

        return !$first;
    }

    // ==========================================
    // CONCENTRADO PREVIO AL ENVÍO
    // ==========================================
    // REVISION DE LA CAPTURA
    // ==========================================

    function review() {
        const answered = $questions.filter(function () {
            return $(this).find(':radio:checked').length > 0;
        }).length;
        const completeQuestions = $questions.filter(function () {
            const value = $(this).find(':radio:checked').val();
            return value && (value !== 'na' || String($(this).find('textarea').val() || '').trim());
        }).length;
        const total = $questions.length;
        const $blocks = $('#review-blocks').empty();
        let completedBlocks = 0;

        $panels.slice(0, last).each(function (index) {
            const $panel = $(this);
            const complete = validate(index, false);
            if (complete) completedBlocks++;
            const touched = index === 0
                ? Boolean($('#estado').val() || $('#municipio').val() || $panel.find('input').filter(function () { return this.value !== ''; }).length)
                : $panel.find(':radio:checked').length > 0 || $panel.find('textarea').filter(function () { return this.value.trim(); }).length > 0;
            const status = complete ? 'Completo' : (touched ? 'Incompleto' : 'Pendiente');
            const title = index === 0 ? 'Datos generales' : $panel.find('h2').first().text();
            const $button = $('<button>', {
                type: 'button',
                class: 'review-block',
                'data-review-step': index
            });
            $button.append($('<span>').text(title));
            $button.append($('<span>', {
                class: 'review-badge ' + status.toLowerCase(),
                text: status
            }));
            $blocks.append($button);
        });

        $('#review-estado').text($('#estado option:selected').text());
        $('#review-municipio').text($('#municipio option:selected').text());
        $('#review-presidente').text($('#presidente_municipal').val() || 'Sin registrar');
        $('#review-responsable').text($('#nombre_cargo').val() || 'Sin registrar');
        $('#review-total').text(total);
        $('#review-answered').text(answered);
        $('#review-pending').text(total - answered);
        $('#review-complete').text(completedBlocks + ' de ' + last);
        $('#review-progress').text((total ? Math.round(100 * completeQuestions / total) : 0) + '% de captura');
        $('#send').prop('disabled', preview || completedBlocks !== last || saving || completed);
    }

    $('#review-blocks').on('click', '[data-review-step]', function () {
        show(Number($(this).data('review-step')));
    });

    // ==========================================

    function show(index) {

        if (index < 0 || index > last) {
            return;
        }

        current = index;

        clearNotice();

        $panels
            .addClass('d-none')
            .eq(index)
            .removeClass('d-none');

        $('.step').each(function () {

            const n = Number($(this).data('index'));

            $(this)
                .prop('disabled', n > unlocked)
                .toggleClass('active', n === index)
                .toggleClass('completed', n < index);

            if (n === index) {
                $(this).attr('aria-current', 'step');
            } else {
                $(this).removeAttr('aria-current');
            }
        });

        $('#back').prop('disabled', index === 0);

        $('#next').toggleClass(
            'd-none',
            index === last
        );

        $('#send').toggleClass(
            'd-none',
            index !== last
        );

        if (preview) {
            $('#send').text('Envío deshabilitado en vista previa');
        }

        $('#step-label').text(
            'Paso ' + (index + 1) +
            ' de ' + $panels.length
        );

        if (index === last) {
            review();
        }

        update();
        saveDraft();

        window.scrollTo({
            top: 0,
            behavior: 'auto'
        });
    }

    // ==========================================
    // CAMBIOS EN LAS RESPUESTAS
    // ==========================================

    function updateObservationState($q) {
        const na = $q.find('input[type=radio]:checked').val() === 'na';
        const $label = $q.find('.observation-label');
        const $textarea = $q.find('textarea');

        $label.toggleClass('is-required', na);
        $label.find('.observation-label-text').text(na ? 'Justificación obligatoria' : 'Evidencia u observaciones');
        $label.find('.observation-requirement').text(na ? '* Obligatorio' : '(opcional)');
        $textarea.prop('required', na).attr('aria-required', na ? 'true' : 'false');
        $textarea.attr(
            'placeholder',
            na
                ? 'Explica por qué no aplica. No incluyas datos personales sensibles innecesarios.'
                : 'Describe evidencia u observaciones. No incluyas datos personales sensibles innecesarios.'
        );
    }

    $form.on('change', ':radio', function () {

        const $q = $(this).closest('[data-question]');
        const na = this.value === 'na';

        updateObservationState($q);

        $q.removeClass('error');

        if (!na) {
            $q.find('textarea').removeClass('is-invalid');
        }

        update();
    });

    $('#estado, #municipio').on('change', function () {
        $(this).removeClass('is-invalid');
    });

    $form.on('input change', '[data-step="0"] input', function () {
        $(this).removeClass('is-invalid');
    });

    $form.on('input', 'textarea', function () {

        if (this.value.trim()) {
            $(this).removeClass('is-invalid');
            const $q = $(this).closest('[data-question]');
            if ($q.find(':radio:checked').val() === 'na') {
                $q.removeClass('error');
                $q.find('.invalid-feedback').text('');
            }
        }
    });

    // ==========================================
    // BOTÓN CONTINUAR
    // ==========================================

    $('#next').on('click', function (event) {

        event.preventDefault();

        if (current < last && validate(current)) {

            unlocked = Math.max(unlocked, current + 1);

            show(current + 1);
        }
    });

    // ==========================================
    // BOTÓN ANTERIOR
    // ==========================================

    $('#back').on('click', function (event) {

        event.preventDefault();

        if (current > 0) {
            show(current - 1);
        }
    });

    // ==========================================
    // NAVEGACIÓN DESDE EL MENÚ DE BLOQUES
    // ==========================================

    $('.step').on('click', function (event) {

        event.preventDefault();

        const i = Number($(this).data('index'));

        if (i <= unlocked) {

            if (i === last) {

                for (let j = 0; j < last; j++) {

                    if (!validate(j, false)) {

                        show(j);
                        validate(j);

                        return;
                    }
                }
            }

            show(i);
        }
    });

    // ==========================================
    // ENVÍO DEL CUESTIONARIO MEDIANTE AJAX
    // ==========================================

    function showConfirmation(data) {
        completed = true;
        pendingSubmission = false;
        clearDraft();

        $('#wizard').addClass('d-none');
        $('#done').removeClass('d-none');
        $('#folio').text(data.folio);
        $('#done-estado').text(data.estado);
        $('#done-municipio').text(data.municipio);
        $('#done-fecha').text(data.fecha_registro);
        window.scrollTo(0, 0);
    }

    let checkingSubmission = false;

    function verifySubmission(onUnregistered) {
        if (preview || checkingSubmission || completed) return;
        checkingSubmission = true;
        const token = $form.find('[name="token"]').val();

        $.getJSON($form.data('envio') + '/' + encodeURIComponent(token))
            .done(function (data) {
                csrf(data);
                if (data.registrado) {
                    showConfirmation(data);
                } else if (data.reintento) {
                    notice('No se encontró un registro para este envío. Puedes reintentar con el mismo token.', 'warning');
                    if (onUnregistered) onUnregistered();
                } else {
                    notice('No se encontró un registro y el token ya no está vigente. Verifica el estado antes de iniciar otra encuesta.', 'warning');
                }
            })
            .fail(function (xhr) {
                csrf(xhr.responseJSON);
                notice('No se pudo verificar si el envío fue registrado. Intenta verificarlo de nuevo.');
            })
            .always(function () {
                checkingSubmission = false;
            });
    }

    $form.on('submit', function (event) {

        event.preventDefault();

        if (preview) {
            notice('La vista previa es de solo lectura: el envío está deshabilitado y no se guardan respuestas.');
            return;
        }

        if (saving || completed || current !== last) {
            return;
        }

        // Validar todos los bloques antes de enviar
        for (let i = 0; i < last; i++) {

            if (!validate(i, false)) {

                show(i);
                validate(i);

                return;
            }
        }

        if (pendingSubmission) {
            verifySubmission(sendSurvey);
            return;
        }

        sendSurvey();
    });

    function sendSurvey() {

        saving = true;

        $('#send')
            .prop('disabled', true)
            .text('Guardando...');

        clearNotice();

        pendingSubmission = true;
        saveDraft();

        const formData = $form.serializeArray().filter(function (item) {
            if (!/^j\[/.test(item.name)) {
                return true;
            }
            return String(item.value || '').trim() !== '';
        });

        $.ajax({

            url: $form.attr('action'),
            method: 'POST',
            data: $.param(formData),
            dataType: 'json',
            timeout: 45000

        })
        .done(function (data) {

            csrf(data);

            if (!data.ok) {

                notice(data.error || 'No se pudo guardar.');
                verifySubmission();

                return;
            }

            showConfirmation(data);

        })
        .fail(function (xhr) {

            csrf(xhr.responseJSON);
            if (xhr.status === 422) {
                pendingSubmission = false;
                saveDraft();
                notice(xhr.responseJSON?.error || 'Revisa los datos del formulario.');
            } else {
                notice('No se recibió confirmación. Se verificará si la encuesta fue registrada.', 'warning');
                verifySubmission();
            }

        })
        .always(function () {

            saving = false;

            $('#send')
                .prop('disabled', completed)
                .text('Enviar encuesta');

        });
    }

    // ==========================================
    // PREVENIR PÉRDIDA DE RESPUESTAS
    // ==========================================

    window.addEventListener('beforeunload', function (e) {

        if (!completed && $questions.find(':radio:checked').length) {

            e.preventDefault();
            e.returnValue = '';
        }
    });

    // ==========================================
    // INICIALIZAR FORMULARIO
    // ==========================================

    $questions.each(function () {
        updateObservationState($(this));
    });

    restoring = true;
    show(0);
    restoring = false;
    restoreDraft();

});
