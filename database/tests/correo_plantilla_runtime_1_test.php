<?php

declare(strict_types=1);

use App\Domain\Mail\ProductTicketEmailTemplatePayload;
use App\Domain\Mail\ProductTicketEmailTemplatePayloadBuilder;
use App\Domain\Mail\ProductTicketEmailTemplateRenderer;
use App\Domain\Mail\ProductTicketEmailTemplateValidationException;
use App\Domain\Mail\RenderedEmail;

return static function (): array {
    $renderer = new ProductTicketEmailTemplateRenderer();
    $builder = new ProductTicketEmailTemplatePayloadBuilder(
        'http://localhost:8000',
        'America/Mexico_City',
        true
    );

    $ticket = static fn (array $overrides = []): array => array_replace([
        'id' => 901,
        'folio' => 'QA-900001',
        'estado' => 'EN_REVISION',
        'empresa_nombre' => 'Empresa QA & Refrigeración',
        'almacen_nombre' => 'Almacén Norte',
        'almacen_codigo' => 'NTE',
        'solicitante_username' => 'qa.user',
        'observaciones_generales' => null,
        'total_partidas' => 2,
        'partidas_aprobadas' => 1,
        'partidas_rechazadas' => 1,
        'cancelado_at' => null,
        'motivo_cancelacion' => null,
        'cancelado_por_username' => null,
        'created_at' => '2026-09-30 10:00:00',
    ], $overrides);

    $line = static fn (int $number, string $state, array $overrides = []): array => array_replace([
        'numero_partida' => $number,
        'estado' => $state,
        'modelo' => 'Modelo QA ' . $number,
        'marca_texto' => 'Marca QA',
        'descripcion' => 'Partida QA ' . $number,
        'proveedor_texto' => 'Proveedor QA',
        'moneda_codigo' => 'MXN',
        'moneda_nombre' => 'Peso mexicano',
        'costo_sugerido' => '1250.00',
        'peso' => '3.50',
        'lleva_serie' => 1,
        'observaciones' => 'Observación QA',
        'motivo_rechazo' => $state === 'RECHAZADA' ? 'La clave SAT requiere corrección.' : null,
        'comentario_resolucion' => $state === 'APROBADA' ? 'Datos autorizados.' : null,
        'resuelto_at' => '2026-09-30 11:00:00',
        'clave_autorizada' => $state === 'APROBADA' ? 'QA-PROD-1' : null,
        'unidad_sat_autorizada_codigo' => $state === 'APROBADA' ? 'H87' : null,
        'unidad_sat_autorizada_nombre' => $state === 'APROBADA' ? 'Pieza' : null,
        'clave_sat_autorizada_codigo' => $state === 'APROBADA' ? '40101704' : null,
        'clave_sat_autorizada_descripcion' => $state === 'APROBADA' ? 'Unidades de condensación' : null,
        'unidad_sat_codigo' => 'H87',
        'unidad_sat_nombre' => 'Pieza',
        'clave_sat_codigo' => '40101704',
        'clave_sat_descripcion' => 'Unidades de condensación',
    ], $overrides);

    $createdLines = [$line(1, 'EN_REVISION'), $line(2, 'EN_REVISION')];

    $inputs = [
        'TICKET_CREADO' => [$ticket(['total_partidas' => 2]), $createdLines],
        'PARTIDA_APROBADA' => [$ticket(), [$line(1, 'APROBADA')]],
        'PARTIDA_RECHAZADA' => [$ticket(), [$line(2, 'RECHAZADA')]],
        'TICKET_RESUELTO_TOTAL' => [
            $ticket(['estado' => 'APROBADO', 'total_partidas' => 2, 'partidas_aprobadas' => 2, 'partidas_rechazadas' => 0]),
            [$line(1, 'APROBADA'), $line(2, 'APROBADA')],
        ],
        'TICKET_RESUELTO_PARCIAL' => [
            $ticket(['estado' => 'RESUELTO_PARCIAL']),
            [$line(1, 'APROBADA'), $line(2, 'RECHAZADA')],
        ],
        'TICKET_CANCELADO' => [
            $ticket([
                'estado' => 'CANCELADO',
                'cancelado_at' => '2026-09-30 12:00:00',
                'motivo_cancelacion' => 'Captura sustituida por una corregida.',
            ]),
            [],
        ],
    ];

    $renders = [];
    foreach ($inputs as $event => [$eventTicket, $eventLines]) {
        $renders[$event] = $renderer->render(
            $event,
            $builder->build($event, $eventTicket, $eventLines, $event === 'PARTIDA_RECHAZADA' ? 1 : 0)
        );
    }

    $expectedSubjects = [
        'TICKET_CREADO' => '[R-ERP] Ticket QA-900001 creado',
        'PARTIDA_APROBADA' => '[R-ERP] Ticket QA-900001: partida 1 aprobada',
        'PARTIDA_RECHAZADA' => '[R-ERP] Ticket QA-900001: partida 2 rechazada',
        'TICKET_RESUELTO_TOTAL' => '[R-ERP] Ticket QA-900001 aprobado',
        'TICKET_RESUELTO_PARCIAL' => '[R-ERP] Ticket QA-900001 resuelto parcialmente',
        'TICKET_CANCELADO' => '[R-ERP] Ticket QA-900001 cancelado',
    ];

    $fails = static function (callable $callback): bool {
        try {
            $callback();
            return false;
        } catch (ProductTicketEmailTemplateValidationException) {
            return true;
        }
    };

    $manual = static function (
        ProductTicketEmailTemplatePayload $source,
        ?string $event = null,
        ?array $ticketData = null,
        ?array $items = null,
        ?int $attachmentsCount = null,
        ?int $totalItems = null,
        ?string $note = null,
        ?string $ctaUrl = null
    ): ProductTicketEmailTemplatePayload {
        return new ProductTicketEmailTemplatePayload(
            $event ?? $source->event,
            $ticketData ?? $source->ticket,
            $source->displayName,
            $items ?? $source->items,
            $attachmentsCount ?? $source->attachmentsCount,
            $totalItems ?? $source->totalItems,
            $note,
            $ctaUrl ?? $source->ctaUrl,
            $source->timezone,
            $source->systemName,
            $source->brandLabel
        );
    };

    $approvedPayload = $builder->build('PARTIDA_APROBADA', $ticket(), [$line(1, 'APROBADA')], 0);
    $createdPayload = $builder->build('TICKET_CREADO', $ticket(), $createdLines, 0);
    $utf8Payload = $builder->build(
        'TICKET_CREADO',
        $ticket([
            'empresa_nombre' => 'ERP Refrigeración',
            'almacen_nombre' => 'Almacén de revisión',
            'observaciones_generales' => '[QA_FIXTURE:CORREO_SMTP]',
        ]),
        [],
        0
    );
    $utf8Render = $renderer->render('TICKET_CREADO', $utf8Payload);
    $configuredBuilder = new ProductTicketEmailTemplatePayloadBuilder(
        'https://qa.example.test',
        'America/Mexico_City',
        false
    );
    $configuredPayload = $configuredBuilder->build('TICKET_CREADO', $ticket(), [], 0);
    $transportSource = file_get_contents(
        BASE_PATH . '/app/Infrastructure/Mail/PHPMailerMailTransport.php'
    ) ?: '';
    $qaGuardSource = file_get_contents(
        BASE_PATH . '/app/Domain/Mail/SmtpQaFixtureIntentService.php'
    ) ?: '';

    $xssItem = $approvedPayload->items[0];
    $xssItem['description'] = 'A&B <script>alert("x")</script> " \' >';
    $xssItem['response'] = '<img src=x onerror=alert(1)>';
    $xssPayload = $manual($approvedPayload, items: [$xssItem], note: '<b>Nota</b>');
    $xssRender = $renderer->render('PARTIDA_APROBADA', $xssPayload);

    $rejectedPayload = $builder->build('PARTIDA_RECHAZADA', $ticket(), [$line(2, 'RECHAZADA')], 1);
    $reasonItem = $rejectedPayload->items[0];
    $reasonItem['reason'] = '<script>motivo</script>';
    $reasonRender = $renderer->render(
        'PARTIDA_RECHAZADA',
        $manual($rejectedPayload, items: [$reasonItem])
    );

    $plainPolicyItem = $approvedPayload->items[0];
    $plainPolicyItem['description'] = 'Texto antes <b>importante</b> texto después';
    $plainPolicyItem['response'] = 'Temperatura < 10°C y presión > 20 psi';
    $plainPolicyRender = $renderer->render(
        'PARTIDA_APROBADA',
        $manual(
            $approvedPayload,
            items: [$plainPolicyItem],
            note: 'Entidad &lt;script&gt; & símbolo "comillas" y ñ'
        )
    );

    $tenLines = [];
    for ($number = 1; $number <= 10; $number++) {
        $tenLines[] = $line($number, 'APROBADA');
    }
    $elevenLines = $tenLines;
    $elevenLines[] = $line(11, 'APROBADA');
    $tenRender = $renderer->render(
        'TICKET_RESUELTO_TOTAL',
        $builder->build(
            'TICKET_RESUELTO_TOTAL',
            $ticket(['estado' => 'APROBADO', 'total_partidas' => 10, 'partidas_aprobadas' => 10, 'partidas_rechazadas' => 0]),
            $tenLines,
            0
        )
    );
    $elevenRender = $renderer->render(
        'TICKET_RESUELTO_TOTAL',
        $builder->build(
            'TICKET_RESUELTO_TOTAL',
            $ticket(['estado' => 'APROBADO', 'total_partidas' => 11, 'partidas_aprobadas' => 11, 'partidas_rechazadas' => 0]),
            $elevenLines,
            0
        )
    );
    $createdOneRender = $renderer->render(
        'TICKET_CREADO',
        $builder->build('TICKET_CREADO', $ticket(['total_partidas' => 1]), [$line(1, 'EN_REVISION')], 0)
    );
    $createdEmptyRender = $renderer->render(
        'TICKET_CREADO',
        $builder->build(
            'TICKET_CREADO',
            $ticket(['total_partidas' => 1]),
            [$line(1, 'EN_REVISION', [
                'modelo' => null,
                'marca_texto' => null,
                'proveedor_texto' => null,
                'moneda_codigo' => null,
                'moneda_nombre' => null,
                'costo_sugerido' => null,
                'peso' => null,
                'lleva_serie' => null,
                'observaciones' => null,
                'unidad_sat_codigo' => null,
                'unidad_sat_nombre' => null,
                'clave_sat_codigo' => null,
                'clave_sat_descripcion' => null,
            ])],
            0
        )
    );
    $createdTenRender = $renderer->render(
        'TICKET_CREADO',
        $builder->build('TICKET_CREADO', $ticket(['total_partidas' => 10]), $tenLines, 0)
    );
    $createdElevenRender = $renderer->render(
        'TICKET_CREADO',
        $builder->build('TICKET_CREADO', $ticket(['total_partidas' => 11]), $elevenLines, 0)
    );
    $createdEdgeRender = $renderer->render(
        'TICKET_CREADO',
        $builder->build(
            'TICKET_CREADO',
            $ticket(['total_partidas' => 1]),
            [$line(1, 'EN_REVISION', [
                'descripcion' => str_repeat('Descripción extensa de partida ', 12),
                'unidad_sat_codigo' => null,
                'unidad_sat_nombre' => null,
                'clave_sat_codigo' => null,
                'clave_sat_descripcion' => null,
            ])],
            0
        )
    );

    $domValid = true;
    if (class_exists(DOMDocument::class)) {
        foreach ($renders as $render) {
            libxml_use_internal_errors(true);
            $document = new DOMDocument();
            $domValid = $document->loadHTML($render->htmlBody, LIBXML_NOWARNING | LIBXML_NOERROR)
                && libxml_get_errors() === [];
            libxml_clear_errors();
            if (!$domValid) {
                break;
            }
        }
    }

    $rendererSource = file_get_contents(BASE_PATH . '/app/Domain/Mail/ProductTicketEmailTemplateRenderer.php') ?: '';
    $allHtml = implode("\n", array_map(static fn (RenderedEmail $mail): string => $mail->htmlBody, $renders));
    $allText = implode("\n", array_map(static fn (RenderedEmail $mail): string => $mail->textBody, $renders));

    $cases = [
        'six_events_render' => count($renders) === 6,
        'subjects_exact' => array_reduce(array_keys($renders), static fn (bool $ok, string $event): bool => $ok && $renders[$event]->subject === $expectedSubjects[$event], true),
        'html_non_empty' => array_reduce($renders, static fn (bool $ok, RenderedEmail $mail): bool => $ok && trim($mail->htmlBody) !== '', true),
        'text_non_empty' => array_reduce($renders, static fn (bool $ok, RenderedEmail $mail): bool => $ok && trim($mail->textBody) !== '', true),
        'html_text_folio_parity' => array_reduce($renders, static fn (bool $ok, RenderedEmail $mail): bool => $ok && str_contains($mail->htmlBody, 'QA-900001') && str_contains($mail->textBody, 'QA-900001'), true),
        'event_sections_match_html_and_text' => str_contains($renders['PARTIDA_APROBADA']->htmlBody, 'DATOS DE APROBACIÓN')
            && str_contains($renders['PARTIDA_APROBADA']->textBody, 'DATOS DE APROBACIÓN')
            && str_contains($renders['TICKET_CANCELADO']->htmlBody, 'ESTADO DEL TICKET')
            && str_contains($renders['TICKET_CANCELADO']->textBody, 'ESTADO DEL TICKET'),
        'company_context_in_html' => str_contains($renders['PARTIDA_APROBADA']->htmlBody, 'Empresa QA &amp; Refrigeración')
            && str_contains($renders['TICKET_RESUELTO_TOTAL']->htmlBody, 'Empresa QA &amp; Refrigeración'),
        'approved_metadata_not_overwritten' => str_contains($renders['PARTIDA_APROBADA']->htmlBody, '>Partida<')
            && str_contains($renders['PARTIDA_APROBADA']->htmlBody, '>Resultado<')
            && str_contains($renders['PARTIDA_APROBADA']->htmlBody, 'Partida 1'),
        'utf8_output' => preg_match('//u', $allHtml . $allText) === 1,
        'utf8_accents_rendered' => preg_match('//u', $utf8Render->htmlBody . $utf8Render->textBody) === 1
            && str_contains($utf8Render->htmlBody, 'ERP REFRIGERACIÓN')
            && str_contains($utf8Render->htmlBody, 'Almacén de revisión')
            && str_contains($utf8Render->textBody, 'Almacén de revisión')
            && str_contains($utf8Render->textBody, 'revisión'),
        'qa_marker_not_rendered' => !str_contains($utf8Render->htmlBody, '[QA_FIXTURE:CORREO_SMTP]')
            && !str_contains($utf8Render->textBody, '[QA_FIXTURE:CORREO_SMTP]'),
        'qa_marker_guard_preserved' => str_contains($qaGuardSource, "public const MARKER = '[QA_FIXTURE:CORREO_SMTP]'")
            && str_contains($qaGuardSource, 'observaciones_generales'),
        'transport_utf8_configured' => str_contains($transportSource, 'PHPMailer::CHARSET_UTF8')
            && str_contains($transportSource, 'PHPMailer::ENCODING_BASE64'),
        'configured_cta_used' => $configuredPayload->ctaUrl === 'https://qa.example.test/tickets/productos/901',
        'folio_wrap_prevented' => str_contains($utf8Render->htmlBody, 'white-space:nowrap;word-break:normal;overflow-wrap:normal'),
        'description_xss_escaped_once' => str_contains($xssRender->htmlBody, 'A&amp;B &lt;script&gt;') && !str_contains($xssRender->htmlBody, '<script>alert'),
        'reason_xss_escaped' => str_contains($reasonRender->htmlBody, '&lt;script&gt;motivo&lt;/script&gt;'),
        'response_xss_escaped' => str_contains($xssRender->htmlBody, '&lt;img src=x onerror=alert(1)&gt;'),
        'note_xss_escaped' => str_contains($xssRender->htmlBody, '&lt;b&gt;Nota&lt;/b&gt;'),
        'plain_script_markup_neutralized' => !str_contains($xssRender->textBody, '<script>')
            && !str_contains($xssRender->textBody, '</script>')
            && str_contains($xssRender->textBody, '&lt;script&gt;alert("x")&lt;/script&gt;'),
        'plain_img_markup_neutralized' => !str_contains($xssRender->textBody, '<img')
            && str_contains($xssRender->textBody, '&lt;img src=x onerror=alert(1)&gt;'),
        'plain_mixed_markup_preserved' => str_contains(
            $plainPolicyRender->textBody,
            'Texto antes &lt;b&gt;importante&lt;/b&gt; texto después'
        ),
        'plain_comparators_neutralized' => str_contains(
            $plainPolicyRender->textBody,
            'Temperatura &lt; 10°C y presión &gt; 20 psi'
        ),
        'plain_existing_entities_preserved' => str_contains(
            $plainPolicyRender->textBody,
            'Entidad &lt;script&gt; & símbolo "comillas" y ñ'
        ) && !str_contains($plainPolicyRender->textBody, '&amp;lt;script&amp;gt;'),
        'plain_reason_markup_neutralized' => str_contains(
            $reasonRender->textBody,
            '&lt;script&gt;motivo&lt;/script&gt;'
        ),
        'plain_no_raw_tag_delimiters' => preg_match(
            '/<\/?[a-z][^>]*>/i',
            $xssRender->textBody . $reasonRender->textBody . $plainPolicyRender->textBody
        ) === 0,
        'plain_cta_unchanged' => str_contains(
            $plainPolicyRender->textBody,
            'http://localhost:8000/tickets/productos/901'
        ),
        'plain_policy_is_idempotent' => !str_contains(
            $plainPolicyRender->textBody,
            '&amp;lt;'
        ),
        'plain_policy_avoids_strip_tags' => !str_contains($rendererSource, 'strip_tags'),
        'crlf_folio_rejected' => $fails(function () use ($renderer, $manual, $createdPayload): void {
            $ticketData = $createdPayload->ticket;
            $ticketData['folio'] = "QA-900001\r\nBcc:x@example.test";
            $renderer->render('TICKET_CREADO', $manual($createdPayload, ticketData: $ticketData));
        }),
        'crlf_item_number_rejected' => $fails(function () use ($renderer, $manual, $approvedPayload): void {
            $items = $approvedPayload->items;
            $items[0]['partida_numero'] = "1\r\nBcc:x@example.test";
            $renderer->render('PARTIDA_APROBADA', $manual($approvedPayload, items: $items));
        }),
        'invalid_event_rejected' => $fails(fn () => $renderer->render('INVALIDO', $manual($createdPayload, event: 'INVALIDO'))),
        'missing_folio_rejected' => $fails(function () use ($renderer, $manual, $createdPayload): void {
            $ticketData = $createdPayload->ticket;
            $ticketData['folio'] = '';
            $renderer->render('TICKET_CREADO', $manual($createdPayload, ticketData: $ticketData));
        }),
        'missing_item_number_rejected' => $fails(function () use ($renderer, $manual, $approvedPayload): void {
            $items = $approvedPayload->items;
            $items[0]['partida_numero'] = '';
            $renderer->render('PARTIDA_APROBADA', $manual($approvedPayload, items: $items));
        }),
        'attachments_zero_hidden' => !str_contains($renders['PARTIDA_APROBADA']->htmlBody, '<strong>Adjuntos</strong>'),
        'attachments_positive_shown' => str_contains($renders['PARTIDA_RECHAZADA']->htmlBody, '<strong>Adjuntos</strong>') && str_contains($renders['PARTIDA_RECHAZADA']->textBody, 'Adjuntos:'),
        'note_empty_hidden' => !str_contains($renders['PARTIDA_APROBADA']->htmlBody, '<strong>Nota</strong>'),
        'response_empty_hidden' => !str_contains($renders['PARTIDA_RECHAZADA']->htmlBody, '<strong>Respuesta:</strong>'),
        'cancel_without_items' => !str_contains($renders['TICKET_CANCELADO']->htmlBody, 'Partida 1'),
        'created_one_item_card' => substr_count($createdOneRender->textBody, 'Resultado:') === 1,
        'created_two_item_cards_keep_order' => substr_count($renders['TICKET_CREADO']->textBody, 'Resultado:') === 2
            && strpos($renders['TICKET_CREADO']->textBody, 'Partida 1:') < strpos($renders['TICKET_CREADO']->textBody, 'Partida 2:'),
        'created_ten_items_all_rendered' => substr_count($createdTenRender->textBody, 'Resultado:') === 10
            && !str_contains($createdTenRender->textBody, 'más partidas'),
        'created_eleven_items_truncated' => substr_count($createdElevenRender->textBody, 'Resultado:') === 10
            && str_contains($createdElevenRender->textBody, '+ 1 partida adicional'),
        'created_sat_fallback_and_no_invented_response' => str_contains($renders['TICKET_CREADO']->textBody, 'Unidad SAT: H87 · Pieza')
            && str_contains($renders['TICKET_CREADO']->textBody, 'Clave SAT: 40101704 · Unidades de condensación')
            && !str_contains($renders['TICKET_CREADO']->textBody, 'Respuesta:')
            && !str_contains($renders['TICKET_CREADO']->textBody, 'Motivo:'),
        'created_long_description_and_empty_optional_fields' => str_contains($createdEdgeRender->textBody, 'Descripción extensa de partida')
            && !str_contains($createdEdgeRender->textBody, 'Unidad SAT:')
            && !str_contains($createdEdgeRender->textBody, 'Clave SAT:'),
        'multiple_items_keep_order' => strpos($renders['TICKET_RESUELTO_TOTAL']->textBody, 'Partida 1:') < strpos($renders['TICKET_RESUELTO_TOTAL']->textBody, 'Partida 2:'),
        'ten_items_all_rendered' => substr_count($tenRender->textBody, 'Resultado:') === 10 && !str_contains($tenRender->textBody, 'más partidas'),
        'eleven_items_truncated' => substr_count($elevenRender->textBody, 'Resultado:') === 10 && str_contains($elevenRender->textBody, 'Mostrando 10 de 11 partidas'),
        'created_eleven_html_truncated' => str_contains($createdElevenRender->htmlBody, '+ 1 partida adicional')
            && substr_count($createdElevenRender->htmlBody, 'class="partida-card"') === 10,
        'total_items_validation' => $fails(fn () => $renderer->render('PARTIDA_APROBADA', $manual($approvedPayload, totalItems: 0))),
        'cta_safe_url' => str_contains($renders['TICKET_CREADO']->htmlBody, 'href="http://localhost:8000/tickets/productos/901"'),
        'preheader_contains_event_context' => str_contains($renders['TICKET_CREADO']->htmlBody, 'Ticket creado · QA-900001 · En revisión'),
        'cta_plain_fallback_present' => substr_count($renders['TICKET_CREADO']->htmlBody, 'http://localhost:8000/tickets/productos/901') >= 2,
        'created_company_hidden' => !str_contains($renders['TICKET_CREADO']->htmlBody, 'Empresa QA')
            && !str_contains($renders['TICKET_CREADO']->textBody, 'Empresa QA'),
        'created_warehouse_visible' => str_contains($renders['TICKET_CREADO']->htmlBody, 'NTE · Almacén Norte')
            && str_contains($renders['TICKET_CREADO']->textBody, 'NTE · Almacén Norte'),
        'created_line_details_visible' => str_contains($renders['TICKET_CREADO']->htmlBody, 'PARTIDAS SOLICITADAS')
            && str_contains($renders['TICKET_CREADO']->htmlBody, 'Modelo QA 1')
            && str_contains($renders['TICKET_CREADO']->htmlBody, '>Costo<')
            && str_contains($renders['TICKET_CREADO']->htmlBody, 'Lleva serie')
            && str_contains($renders['TICKET_CREADO']->textBody, 'Proveedor: Proveedor QA'),
        'created_empty_fields_hidden' => !str_contains($createdEmptyRender->htmlBody, '>Modelo<')
            && !str_contains($createdEmptyRender->htmlBody, '>Marca<')
            && !str_contains($createdEmptyRender->htmlBody, '>Proveedor<')
            && !str_contains($createdEmptyRender->htmlBody, '>Costo<')
            && !str_contains($createdEmptyRender->htmlBody, '>Lleva serie<'),
        'created_serial_humanized' => str_contains($renders['TICKET_CREADO']->htmlBody, '>Sí<')
            && !str_contains($renders['TICKET_CREADO']->htmlBody, '>1<'),
        'created_currency_and_sat_humanized' => str_contains($renders['TICKET_CREADO']->htmlBody, 'MXN · Peso mexicano')
            && str_contains($renders['TICKET_CREADO']->htmlBody, '40101704 · Unidades de condensación'),
        'created_plain_line_details_aligned' => str_contains($renders['TICKET_CREADO']->textBody, 'PARTIDAS SOLICITADAS')
            && str_contains($renders['TICKET_CREADO']->textBody, 'Costo: 1250.00')
            && str_contains($renders['TICKET_CREADO']->textBody, 'Lleva serie: Sí'),
        'unsafe_url_rejected' => $fails(fn () => $renderer->render('TICKET_CREADO', $manual($createdPayload, ctaUrl: 'javascript:alert(1)'))),
        'raw_html_field_rejected' => $fails(function () use ($renderer, $manual, $approvedPayload): void {
            $items = $approvedPayload->items;
            $items[0]['raw_html'] = '<b>x</b>';
            $renderer->render('PARTIDA_APROBADA', $manual($approvedPayload, items: $items));
        }),
        'no_script_tags' => preg_match('/<script\b/i', $allHtml) === 0,
        'no_inline_events' => preg_match('/\son[a-z]+\s*=/i', $allHtml) === 0,
        'no_unexpected_external_refs' => preg_match('/<(?:img|link|script)[^>]+(?:src|href)=["\']https?:/i', $allHtml) === 0,
        'deterministic_output' => $renderer->render('TICKET_CREADO', $createdPayload) == $renderer->render('TICKET_CREADO', $createdPayload),
        'text_uses_crlf' => str_contains($renders['TICKET_CREADO']->textBody, "\r\n") && !preg_match('/(?<!\r)\n/', $renders['TICKET_CREADO']->textBody),
        'tones_controlled' => str_contains($renders['TICKET_RESUELTO_PARCIAL']->htmlBody, '#E5A52B') && str_contains($renders['PARTIDA_RECHAZADA']->htmlBody, '#D53D3D'),
        'branding_present' => str_contains($allHtml, 'ERP REFRIGERACIÓN') && str_contains($allText, 'R-ERP'),
        'no_recipient_logic' => !preg_match('/destinatario_email|resolveRecipients|FILTER_VALIDATE_EMAIL|\$payload->(?:to|cc|bcc)\b/i', $rendererSource),
        'renderer_has_no_db_dependency' => !preg_match('/PDO|ConnectionProvider|Repository/i', $rendererSource),
        'html_document_markers' => array_reduce($renders, static fn (bool $ok, RenderedEmail $mail): bool => $ok && str_starts_with($mail->htmlBody, '<!doctype html>') && str_contains($mail->htmlBody, '<html lang="es">') && str_contains($mail->htmlBody, '<meta charset="UTF-8">') && str_contains($mail->htmlBody, '<meta name="viewport"') && str_contains($mail->htmlBody, '<body'), true),
        'html_dom_valid' => $domValid,
        'preview_semantic_markers' => array_reduce($renders, static fn (bool $ok, RenderedEmail $mail): bool => $ok && str_contains($mail->htmlBody, 'ERP REFRIGERACIÓN') && str_contains($mail->htmlBody, 'Ver ticket') && str_contains($mail->htmlBody, 'Correo automático'), true),
        'no_network_or_secret_runtime' => !preg_match('/curl_|stream_socket|fsockopen|getenv|Env::|PHPMailer|MailTransport/i', $rendererSource),
    ];

    $failed = array_keys(array_filter($cases, static fn (bool $value): bool => !$value));
    if ($failed !== []) {
        throw new RuntimeException('CORREO-PLANTILLA-RUNTIME assertions failed: ' . implode(', ', $failed));
    }

    return [
        'cases' => $cases,
        'case_count' => count($cases),
        'events' => array_keys($renders),
        'html_sha256' => array_map(static fn (RenderedEmail $mail): string => hash('sha256', $mail->htmlBody), $renders),
        'text_sha256' => array_map(static fn (RenderedEmail $mail): string => hash('sha256', $mail->textBody), $renders),
        'network_connections' => 0,
        'real_emails_sent' => 0,
        'secret_resolutions' => 0,
        'database_used' => false,
    ];
};
