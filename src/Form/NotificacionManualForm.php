<?php

namespace Drupal\dcb_notificaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\dcb_notificaciones\Service\NotificacionesService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario de envío manual de notificaciones.
 */
class NotificacionManualForm extends FormBase
{

  public function __construct(
    protected NotificacionesService $service,
  ) {
  }

  public static function create(ContainerInterface $container): static
  {
    return new static($container->get('dcb_notificaciones.service'));
  }

  public function getFormId(): string
  {
    return 'dcb_notificaciones_manual_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $colegios = $this->service->getColegiosOptions();

    $form['#attached']['library'][] = 'core/drupal.ajax';

    // ── Tipo de notificación ──────────────────────────────────────────────
    $form['tipo'] = [
      '#type' => 'select',
      '#title' => $this->t('Tipo de notificación'),
      '#options' => [
        'apertura' => $this->t('Apertura de etapa'),
        'recordatorio' => $this->t('Recordatorio documentos pendientes'),
        'postulacion_pendiente' => $this->t('Recordatorio postulación pendiente'),
      ],
      '#required' => TRUE,
      '#ajax' => [
        'callback' => '::previewCallback',
        'wrapper' => 'dcb-preview-wrapper',
        'event' => 'change',
      ],
    ];

    // ── Alcance — visible para todos los tipos ────────────────────────────
    $form['alcance'] = [
      '#type' => 'radios',
      '#title' => $this->t('Enviar a'),
      '#options' => [
        'colegio' => $this->t('Solo el colegio seleccionado'),
        'todos' => $this->t('Todos los colegios'),
      ],
      '#default_value' => 'colegio',
      '#ajax' => [
        'callback' => '::previewCallback',
        'wrapper' => 'dcb-preview-wrapper',
        'event' => 'change',
      ],
    ];

    // ── Colegio — oculto cuando alcance = todos ───────────────────────────
    $form['colegio_nid'] = [
      '#type' => 'select',
      '#title' => $this->t('Colegio'),
      '#options' => ['' => $this->t('— Seleccionar —')] + $colegios,
      '#required' => FALSE,
      '#ajax' => [
        'callback' => '::previewCallback',
        'wrapper' => 'dcb-preview-wrapper',
        'event' => 'change',
      ],
      '#states' => [
        'visible' => [':input[name="alcance"]' => ['value' => 'colegio']],
        'required' => [':input[name="alcance"]' => ['value' => 'colegio']],
      ],
    ];

    // ── Etapa — visible para apertura y recordatorio ──────────────────────
    $form['etapa'] = [
      '#type' => 'select',
      '#title' => $this->t('Etapa'),
      '#options' => [
        '' => $this->t('— Seleccionar —'),
        1 => $this->t('Etapa 1'),
        2 => $this->t('Etapa 2'),
        3 => $this->t('Etapa 3'),
      ],
      '#required' => FALSE,
      '#ajax' => [
        'callback' => '::previewCallback',
        'wrapper' => 'dcb-preview-wrapper',
        'event' => 'change',
      ],
      '#states' => [
        'visible' => [
          ':input[name="tipo"]' => [
            ['value' => 'apertura'],
            ['value' => 'recordatorio'],
          ],
        ],
        'required' => [
          ':input[name="tipo"]' => [
            ['value' => 'apertura'],
            ['value' => 'recordatorio'],
          ],
        ],
      ],
    ];

    // ── Preview wrapper ───────────────────────────────────────────────────
    $form['preview_wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'dcb-preview-wrapper'],
    ];

    $colegio_nid = $form_state->getValue('colegio_nid');
    $etapa = $form_state->getValue('etapa');
    $tipo = $form_state->getValue('tipo', 'apertura');
    $alcance = $form_state->getValue('alcance', 'colegio');

    if ($tipo === 'postulacion_pendiente') {

      if ($alcance === 'todos') {
        $resumen = $this->service->getResumenPostulacionesPendientes();
        $con_pendientes = array_filter($resumen, fn($r) => ($r['alumnos_pendientes'] + $r['apod_pendientes']) > 0);
        $total_colegios = count($con_pendientes);
        $total_alumnos = array_sum(array_column($con_pendientes, 'alumnos_pendientes'));
        $total_apod = array_sum(array_column($con_pendientes, 'apod_pendientes'));
        $total_correos = $total_alumnos + $total_apod;

        $form['preview_wrapper']['info'] = [
          '#markup' => '<div class="messages messages--warning">' .
            '<strong>' . $this->t('Resumen del envío:') . '</strong><br>' .
            '📧 ' . $this->t('<strong>@correos correo(s)</strong> en total', ['@correos' => $total_correos]) . '<br>' .
            '🏫 ' . $this->t('<strong>@colegios colegio(s)</strong> afectados', ['@colegios' => $total_colegios]) . '<br>' .
            '🎓 ' . $this->t('<strong>@alumnos alumno(s)</strong> con formulario pendiente', ['@alumnos' => $total_alumnos]) . '<br>' .
            '👤 ' . $this->t('<strong>@apod persona(s) responsable</strong> con formulario pendiente', ['@apod' => $total_apod]) .
            '</div>',
        ];

        if (!empty($con_pendientes)) {
          $rows_detalle = array_map(
            fn($r) => '<li><strong>' . $r['colegio_label'] . '</strong> — ' .
            $r['alumnos_pendientes'] . ' alumno(s), ' .
            $r['apod_pendientes'] . ' persona(s) responsable</li>',
            $con_pendientes
          );
          $form['preview_wrapper']['detalle'] = [
            '#markup' => '<details style="margin-top:8px"><summary style="cursor:pointer;color:#1a3a5c">' .
              $this->t('Ver detalle por colegio') . '</summary><ul style="margin:8px 0 0 20px">' .
              implode('', $rows_detalle) . '</ul></details>',
          ];
        }

      } elseif ($colegio_nid) {
        $colegio = \Drupal::entityTypeManager()->getStorage('node')->load($colegio_nid);
        $alumnos = $this->service->getAlumnosSinPostulacion((int) $colegio_nid);

        $count_alumno = 0;
        $count_apod = 0;
        foreach ($alumnos as $alumno) {
          $estado = $this->service->getEstadoPostulacion($alumno);
          if ($estado['alumno_pendiente'])
            $count_alumno++;
          if ($estado['apoderado_pendiente'])
            $count_apod++;
        }

        $form['preview_wrapper']['info'] = [
          '#markup' => '<div class="messages messages--warning">' .
            '<strong>' . $this->t('Resumen del envío — @colegio:', ['@colegio' => $colegio ? $colegio->label() : '']) . '</strong><br>' .
            '📧 ' . $this->t('<strong>@correos correo(s)</strong> en total', ['@correos' => $count_alumno + $count_apod]) . '<br>' .
            '🎓 ' . $this->t('<strong>@alumnos alumno(s)</strong> con formulario pendiente', ['@alumnos' => $count_alumno]) . '<br>' .
            '👤 ' . $this->t('<strong>@apod persona(s) responsable</strong> con formulario pendiente', ['@apod' => $count_apod]) .
            '</div>',
        ];
      }

      // Vista previa de ambos templates
      $template_alumno = $this->service->getTemplate('postulacion_pendiente');
      $template_apoderado = $this->service->getTemplate('postulacion_pendiente_apoderado');

      if (!empty($template_alumno)) {
        $form['preview_wrapper']['preview_alumno'] = [
          '#type' => 'details',
          '#title' => $this->t('Vista previa — Correo al alumno'),
          '#open' => TRUE,
        ];
        $form['preview_wrapper']['preview_alumno']['subject'] = [
          '#markup' => '<p><strong>' . $this->t('Asunto') . ':</strong> ' . htmlspecialchars($template_alumno['subject']) . '</p>',
        ];
        $form['preview_wrapper']['preview_alumno']['body'] = [
          '#markup' => '<div style="border:1px solid #ddd;padding:16px;border-radius:4px;background:#fafafa">' . $template_alumno['body'] . '</div>',
        ];
      }

      if (!empty($template_apoderado)) {
        $form['preview_wrapper']['preview_apoderado'] = [
          '#type' => 'details',
          '#title' => $this->t('Vista previa — Correo al apoderado (persona responsable)'),
          '#open' => FALSE,
        ];
        $form['preview_wrapper']['preview_apoderado']['subject'] = [
          '#markup' => '<p><strong>' . $this->t('Asunto') . ':</strong> ' . htmlspecialchars($template_apoderado['subject']) . '</p>',
        ];
        $form['preview_wrapper']['preview_apoderado']['body'] = [
          '#markup' => '<div style="border:1px solid #ddd;padding:16px;border-radius:4px;background:#fafafa">' . $template_apoderado['body'] . '</div>',
        ];
      }

    } elseif ($tipo) {

      if ($alcance === 'todos' && $etapa) {
        // Preview para todos los colegios — apertura/recordatorio
        $colegios_list = $this->service->getColegiosOptions();
        $total_colegios = 0;
        $total_alumnos = 0;
        $rows_detalle = [];

        foreach ($colegios_list as $nid => $label) {
          $alumnos_colegio = $this->service->getAlumnosColegio((int) $nid);
          $alumnos_validos = 0;

          foreach ($alumnos_colegio as $alumno) {
            // LÓGICA DE FILTRADO: Si es recordatorio, descartamos a quienes no deban documentos.
            if ($tipo === 'recordatorio') {
              $faltantes = $this->service->getDocumentosPendientes($alumno, $etapa);
              if (empty($faltantes)) {
                continue; // El alumno tiene todo al día, lo saltamos.
              }
            }
            $alumnos_validos++;
          }

          // Solo mostramos el colegio en el detalle si le quedan alumnos con deuda documental.
          if ($alumnos_validos > 0) {
            $total_colegios++;
            $total_alumnos += $alumnos_validos;
            $rows_detalle[] = '<li><strong>' . $label . '</strong> — ' . $alumnos_validos . ' alumno(s) pendientes</li>';
          }
        }

        $form['preview_wrapper']['info'] = [
          '#markup' => '<div class="messages messages--status">' .
            '<strong>' . $this->t('Resumen del envío — Todos los colegios:') . '</strong><br>' .
            '🏫 ' . $this->t('<strong>@colegios colegio(s)</strong> afectados', ['@colegios' => $total_colegios]) . '<br>' .
            '🎓 ' . $this->t('<strong>@alumnos alumno(s)</strong> recibirán esta notificación', ['@alumnos' => $total_alumnos]) .
            '</div>',
        ];

        if (!empty($rows_detalle)) {
          $form['preview_wrapper']['detalle'] = [
            '#markup' => '<details style="margin-top:8px"><summary style="cursor:pointer;color:#1a3a5c">' .
              $this->t('Ver detalle por colegio') . '</summary><ul style="margin:8px 0 0 20px">' .
              implode('', $rows_detalle) . '</ul></details>',
          ];
        } elseif ($tipo === 'recordatorio') {
          // Si luego de filtrar, todos los alumnos de la red tienen sus documentos listos.
          $form['preview_wrapper']['detalle'] = [
             '#markup' => '<p style="color:#3B6D11; font-weight:bold; margin-top:12px;">✅ Todos los alumnos de todos los colegios tienen sus documentos al día para esta etapa.</p>'
          ];
        }

      } elseif ($alcance === 'colegio' && $colegio_nid) {
        // Preview para colegio específico
        $colegio = \Drupal::entityTypeManager()->getStorage('node')->load($colegio_nid);
        $alumnos_brutos = $etapa ? $this->service->getAlumnosColegio((int) $colegio_nid) : [];
        $alumnos = [];

        foreach ($alumnos_brutos as $alumno) {
          // LÓGICA DE FILTRADO: Si es recordatorio, descartamos a quienes no deban documentos.
          if ($tipo === 'recordatorio') {
            $faltantes = $this->service->getDocumentosPendientes($alumno, $etapa);
            if (empty($faltantes)) {
              continue; // El alumno tiene todo al día, lo saltamos.
            }
          }
          $alumnos[] = $alumno;
        }

        if ($etapa && $this->service->yaEnviadoHoy((int) $colegio_nid, (int) $etapa, $tipo)) {
          $form['preview_wrapper']['ya_enviado'] = [
            '#markup' => '<div class="messages messages--warning">' .
              $this->t('⚠️ Ya se envió esta notificación hoy para este colegio y etapa. Activa "Forzar reenvío" si deseas enviarla de nuevo.') .
              '</div>',
          ];
        }

        $form['preview_wrapper']['info'] = [
          '#markup' => '<div class="messages messages--status">' .
            $this->t(
              '<strong>@count alumno(s)</strong> recibirán esta notificación del colegio <strong>@colegio</strong>.',
              ['@count' => count($alumnos), '@colegio' => $colegio ? $colegio->label() : '']
            ) .
            '</div>',
        ];

        // Si luego de filtrar, el colegio no tiene pendientes para esta etapa.
        if (count($alumnos) === 0 && $tipo === 'recordatorio') {
             $form['preview_wrapper']['info']['#markup'] .= '<p style="color:#3B6D11; font-weight:bold; margin-top:8px;">✅ Todos los alumnos de este colegio tienen sus documentos al día para esta etapa.</p>';
        }
      }

      // Vista previa del template
      if ($etapa) {
        $template = $this->service->getTemplate("etapa_{$etapa}_{$tipo}");
        if (!empty($template)) {
          $form['preview_wrapper']['preview'] = [
            '#type' => 'details',
            '#title' => $this->t('Vista previa del correo'),
            '#open' => TRUE,
          ];
          $form['preview_wrapper']['preview']['subject'] = [
            '#markup' => '<p><strong>' . $this->t('Asunto') . ':</strong> ' . htmlspecialchars($template['subject']) . '</p>',
          ];
          $form['preview_wrapper']['preview']['body'] = [
            '#markup' => '<div style="border:1px solid #ddd;padding:16px;border-radius:4px;background:#fafafa">' . $template['body'] . '</div>',
          ];
        }
      }
    }

    // ── Forzar reenvío ────────────────────────────────────────────────────
    $form['forzar'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Forzar reenvío aunque ya se haya enviado hoy'),
      '#default_value' => FALSE,
      '#description' => $this->t('Útil si hubo un error en el envío anterior.'),
    ];

    // ── Acciones ──────────────────────────────────────────────────────────
    $form['actions'] = ['#type' => 'actions'];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Enviar notificación'),
      '#button_type' => 'primary',
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => \Drupal\Core\Url::fromRoute('dcb_notificaciones.dashboard'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  public function previewCallback(array &$form, FormStateInterface $form_state): array
  {
    return $form['preview_wrapper'];
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $colegio_nid = (int) $form_state->getValue('colegio_nid');
    $tipo = $form_state->getValue('tipo');
    $alcance = $form_state->getValue('alcance', 'colegio');
    $forzar = (bool) $form_state->getValue('forzar');
    $resultados = ['enviados' => 0, 'errores' => 0, 'omitidos' => 0];

    if ($tipo === 'postulacion_pendiente') {

      if ($alcance === 'todos') {
        $resumen = $this->service->getResumenPostulacionesPendientes();
        foreach ($resumen as $r) {
          if (($r['alumnos_pendientes'] + $r['apod_pendientes']) > 0) {
            $res = $this->service->enviarRecordatorioPostulacion((int) $r['colegio_nid'], $forzar);
            $resultados['enviados'] += $res['enviados'];
            $resultados['errores'] += $res['errores'];
            $resultados['omitidos'] += $res['omitidos'];
          }
        }
      } else {
        $resultados = $this->service->enviarRecordatorioPostulacion($colegio_nid, $forzar);
      }

    } else {
      $etapa = (int) $form_state->getValue('etapa');

      if ($alcance === 'todos') {
        $colegios = $this->service->getColegiosOptions();
        foreach ($colegios as $nid => $label) {
          $res = $this->service->enviarNotificacion((int) $nid, $etapa, $tipo, NULL, $forzar);
          $resultados['enviados'] += $res['enviados'];
          $resultados['errores'] += $res['errores'];
          $resultados['omitidos'] += $res['omitidos'];
        }
      } else {
        $resultados = $this->service->enviarNotificacion($colegio_nid, $etapa, $tipo, NULL, $forzar);
      }
    }

    if ($resultados['enviados'] > 0) {
      $this->messenger()->addStatus($this->t(
        'Notificación enviada correctamente a @count destinatario(s). @errores error(es). @omitidos omitido(s).',
        ['@count' => $resultados['enviados'], '@errores' => $resultados['errores'], '@omitidos' => $resultados['omitidos']]
      ));
    } else {
      $this->messenger()->addWarning($this->t(
        'No se enviaron notificaciones. @errores error(es). @omitidos omitido(s).',
        ['@errores' => $resultados['errores'], '@omitidos' => $resultados['omitidos']]
      ));
    }

    $form_state->setRedirectUrl(\Drupal\Core\Url::fromRoute('dcb_notificaciones.dashboard'));
  }

}