<?php

namespace Drupal\dcb_notificaciones\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\dcb_notificaciones\Service\NotificacionesService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Url;

/**
 * Controlador principal de notificaciones DCB.
 */
class NotificacionesController extends ControllerBase
{

  public function __construct(
    protected NotificacionesService $service,
  ) {
  }

  public static function create(ContainerInterface $container): static
  {
    return new static($container->get('dcb_notificaciones.service'));
  }

  /**
   * Dashboard principal.
   */
  public function dashboard(): array
  {
    $tareas = $this->service->getTareas();
    $colegios = $this->service->getColegiosOptions();
    $historial = $this->service->getHistorial(5);

    $tareas_activas = count(array_filter($tareas, fn($t) => ($t['estado'] ?? 'activa') === 'activa' && empty($t['ejecutada'])));
    $tareas_ejecutadas = count(array_filter($tareas, fn($t) => !empty($t['ejecutada'])));
    $tareas_pausadas = count(array_filter($tareas, fn($t) => ($t['estado'] ?? '') === 'pausada'));

    $build = [];

    // ── Estadísticas ──────────────────────────────────────────────────────
    $build['stats'] = [
      '#type' => 'container',
      '#attributes' => ['style' => 'display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap'],
    ];

    foreach ([
      ['label' => $this->t('Colegios'), 'value' => count($colegios), 'color' => '#1a3a5c'],
      ['label' => $this->t('Tareas activas'), 'value' => $tareas_activas, 'color' => '#2a5a8c'],
      ['label' => $this->t('Tareas ejecutadas'), 'value' => $tareas_ejecutadas, 'color' => '#3B6D11'],
      ['label' => $this->t('Tareas pausadas'), 'value' => $tareas_pausadas, 'color' => '#854F0B'],
    ] as $i => $stat) {
      $build['stats']["stat_{$i}"] = [
        '#markup' => '<div style="background:' . $stat['color'] . ';color:#fff;padding:16px 24px;border-radius:8px;min-width:140px;text-align:center">' .
          '<div style="font-size:32px;font-weight:700">' . $stat['value'] . '</div>' .
          '<div style="font-size:12px;opacity:0.85;margin-top:4px">' . $stat['label'] . '</div>' .
          '</div>',
      ];
    }

    // ── Accesos rápidos ───────────────────────────────────────────────────
    $build['accesos_title'] = ['#markup' => '<h3 style="margin-bottom:12px">' . $this->t('Accesos rápidos') . '</h3>'];
    $build['accesos'] = [
      '#type' => 'container',
      '#attributes' => ['style' => 'display:flex;gap:12px;margin-bottom:32px;flex-wrap:wrap'],
    ];

    foreach ([
      ['title' => $this->t('✉️ Enviar notificación'), 'route' => 'dcb_notificaciones.enviar'],
      ['title' => $this->t('🗓️ Tareas programadas'), 'route' => 'dcb_notificaciones.tareas'],
      ['title' => $this->t('📝 Templates'), 'route' => 'dcb_notificaciones.templates'],
      ['title' => $this->t('📋 Historial'), 'route' => 'dcb_notificaciones.historial'],
      ['title' => $this->t('⏰ Recordatorios automáticos'), 'route' => 'dcb_notificaciones.recordatorios'],
    ] as $i => $acceso) {
      $build['accesos']["acceso_{$i}"] = [
        '#type' => 'link',
        '#title' => $acceso['title'],
        '#url' => Url::fromRoute($acceso['route']),
        '#attributes' => ['class' => ['button', 'button--primary'], 'style' => 'text-decoration:none'],
      ];
    }

    // ── Postulaciones pendientes ──────────────────────────────────────────
    // Cambiar a TRUE cuando esté listo para producción
    $mostrar_postulacion_pendiente = TRUE;

    if ($mostrar_postulacion_pendiente) {
      $build['postulacion_title'] = ['#markup' => '<h3 style="margin-bottom:12px;margin-top:32px">' . $this->t('Postulaciones pendientes por colegio') . '</h3>'];

      $resumen = $this->service->getResumenPostulacionesPendientes();
      $rows_postul = [];
      foreach ($resumen as $r) {
        $rows_postul[] = [
          $r['colegio_label'],
          $r['total'],
          ['data' => ['#markup' => '<strong style="color:#854F0B">' . $r['alumnos_pendientes'] . '</strong>']],
          ['data' => ['#markup' => '<strong style="color:#854F0B">' . $r['apod_pendientes'] . '</strong>']],
          [
            'data' => [
              '#markup' => '<a href="' .
                \Drupal\Core\Url::fromRoute('dcb_notificaciones.enviar', [], [
                  'query' => ['colegio' => $r['colegio_nid'], 'tipo_especial' => 'postulacion_pendiente'],
                ])->toString() .
                '" class="button button--small">' . $this->t('Enviar recordatorio') . '</a>',
            ],
          ],
        ];
      }

      if (empty($rows_postul)) {
        $build['postulacion_ok'] = ['#markup' => '<p class="description">' . $this->t('✅ Todos los formularios de postulación están completos.') . '</p>'];
      } else {
        $build['postulacion_table'] = [
          '#type' => 'table',
          '#header' => [
            $this->t('Colegio'),
            $this->t('Total alumnos'),
            $this->t('Alumnos pendientes'),
            $this->t('Apoderados pendientes'),
            $this->t('Acción'),
          ],
          '#rows' => $rows_postul,
        ];
      }
    }

    // ── Últimos envíos ────────────────────────────────────────────────────
    $build['historial_title'] = ['#markup' => '<h3 style="margin-bottom:12px">' . $this->t('Últimos envíos') . '</h3>'];

    if (empty($historial)) {
      $build['historial_empty'] = ['#markup' => '<p class="description">' . $this->t('No hay envíos registrados aún.') . '</p>'];
    } else {
      $colegios_map = $this->service->getColegiosOptions();
      $rows = [];
      foreach ($historial as $h) {
        $rows[] = [
          date('d/m/Y H:i', $h['fecha']),
          $colegios_map[$h['colegio_nid']] ?? $h['colegio_nid'],
          $this->t('Etapa @e', ['@e' => $h['etapa']]),
          $h['tipo'] === 'apertura' ? $this->t('Apertura') : $this->t('Recordatorio'),
          $h['origen'] === 'manual' ? $this->t('Manual') : $this->t('Cron'),
          $h['uid_nombre'] ?? '',
          $h['total_enviados'] . ' / ' . ($h['total_enviados'] + $h['total_errores'] + $h['total_omitidos']),
        ];
      }
      $build['historial_table'] = [
        '#type' => 'table',
        '#header' => [
          $this->t('Fecha'),
          $this->t('Colegio'),
          $this->t('Etapa'),
          $this->t('Tipo'),
          $this->t('Origen'),
          $this->t('Usuario'),
          $this->t('Enviados/Total'),
        ],
        '#rows' => $rows,
      ];
      $build['ver_historial'] = [
        '#type' => 'link',
        '#title' => $this->t('Ver historial completo →'),
        '#url' => Url::fromRoute('dcb_notificaciones.historial'),
        '#attributes' => ['style' => 'display:block;margin-top:8px'],
      ];
    }

    return $build;
  }

  /**
   * Lista de tareas programadas.
   */
  public function tareas(): array
  {
    $tareas = $this->service->getTareas();
    $colegios = $this->service->getColegiosOptions();
    $rows = [];

    foreach ($tareas as $tarea) {
      $estado = $tarea['estado'] ?? 'activa';
      $ejecutada = !empty($tarea['ejecutada']);

      $estado_label = match (TRUE) {
        $ejecutada => '<span style="color:#3B6D11;font-weight:600">' . $this->t('✅ Ejecutada') . '</span>',
        $estado === 'pausada' => '<span style="color:#854F0B;font-weight:600">' . $this->t('⏸ Pausada') . '</span>',
        default => '<span style="color:#1a3a5c;font-weight:600">' . $this->t('▶ Activa') . '</span>',
      };

      $acciones_html = '';
      if (!$ejecutada) {
        if ($estado === 'activa') {
          $acciones_html .= '<a href="' . Url::fromRoute(
            'dcb_notificaciones.tarea_accion',
            ['tarea_id' => $tarea['id'], 'accion' => 'pausar']
          )->toString() .
            '" class="button button--small">' . $this->t('Pausar') . '</a> ';
        } else {
          $acciones_html .= '<a href="' . Url::fromRoute(
            'dcb_notificaciones.tarea_accion',
            ['tarea_id' => $tarea['id'], 'accion' => 'reanudar']
          )->toString() .
            '" class="button button--small">' . $this->t('Reanudar') . '</a> ';
        }
      }
      $acciones_html .= '<a href="' . Url::fromRoute(
        'dcb_notificaciones.tarea_accion',
        ['tarea_id' => $tarea['id'], 'accion' => 'eliminar']
      )->toString() .
        '" class="button button--small button--danger" onclick="return confirm(\'' .
        $this->t('¿Eliminar esta tarea?') . '\')">' . $this->t('Eliminar') . '</a>';

      $rows[] = [
        $colegios[$tarea['colegio_nid']] ?? $tarea['colegio_nid'],
        $this->t('Etapa @e', ['@e' => $tarea['etapa']]),
        $tarea['tipo'] === 'apertura' ? $this->t('Apertura') : $this->t('Recordatorio'),
        $tarea['fecha_disparo'] ?? '',
        $tarea['fecha_limite_ref'] ?? '—',
        $tarea['descripcion'] ?? '',
        !empty($tarea['ejecutada_en']) ? date('d/m/Y H:i', $tarea['ejecutada_en']) : '—',
        ['data' => ['#markup' => $estado_label]],
        ['data' => ['#markup' => $acciones_html]],
      ];
    }

    return [
      '#type' => 'container',
      'header' => [
        '#markup' => '<div style="margin-bottom:16px">' .
          '<a href="' . Url::fromRoute('dcb_notificaciones.tarea_nueva')->toString() .
          '" class="button button--primary">' . $this->t('+ Nueva tarea') . '</a></div>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Colegio'),
          $this->t('Etapa'),
          $this->t('Tipo'),
          $this->t('Fecha envío'),
          $this->t('Fecha límite ref.'),
          $this->t('Descripción'),
          $this->t('Ejecutada'),
          $this->t('Estado'),
          $this->t('Acciones'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t(
          'No hay tareas programadas. <a href="@url">Crear una nueva</a>.',
          ['@url' => Url::fromRoute('dcb_notificaciones.tarea_nueva')->toString()]
        ),
        '#caption' => $this->t('Tareas programadas de notificación'),
      ],
    ];
  }

  /**
   * Lista de templates.
   */
  public function templates(): array
  {
    $templates = $this->service->getTemplates();
    $rows = [];

    foreach ($templates as $key => $template) {
      $rows[] = [
        $template['label'] ?? $key,
        $template['subject'] ?? '',
        [
          'data' => [
            '#markup' => '<a href="' . Url::fromRoute(
              'dcb_notificaciones.template_edit',
              ['key' => $key]
            )->toString() . '" class="button button--small">' .
              $this->t('Editar') . '</a>',
          ],
        ],
      ];
    }

    return [
      '#type' => 'table',
      '#header' => [$this->t('Template'), $this->t('Asunto'), $this->t('Acciones')],
      '#rows' => $rows,
      '#empty' => $this->t('No hay templates disponibles.'),
    ];
  }

  /**
   * Historial de envíos.
   */
  public function historial(): array
  {
    $historial = $this->service->getHistorial(200);
    $colegios = $this->service->getColegiosOptions();
    $rows = [];

    foreach ($historial as $h) {
      $rows[] = [
        date('d/m/Y H:i', $h['fecha']),
        $colegios[$h['colegio_nid']] ?? $h['colegio_nid'],
        $this->t('Etapa @e', ['@e' => $h['etapa']]),
        $h['tipo'] === 'apertura' ? $this->t('Apertura') : $this->t('Recordatorio'),
        match ($h['origen'] ?? 'manual') {
          'cron' => $this->t('Cron (tarea)'),
          'cron_recordatorio' => $this->t('Cron (recordatorio)'),
          default => $this->t('Manual'),
        },
        $h['uid_nombre'] ?? '—',
        $h['total_enviados'],
        $h['total_errores'],
        $h['total_omitidos'],
      ];
    }

    return [
      '#type' => 'container',
      'acciones' => [
        '#markup' => '<div style="margin-bottom:16px">' .
          '<a href="' . Url::fromRoute('dcb_notificaciones.historial_limpiar')->toString() .
          '" class="button button--danger" onclick="return confirm(\'' .
          $this->t('¿Limpiar todo el historial? Esta acción no se puede deshacer.') .
          '\')">' . $this->t('Limpiar historial') . '</a></div>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Fecha'),
          $this->t('Colegio'),
          $this->t('Etapa'),
          $this->t('Tipo'),
          $this->t('Origen'),
          $this->t('Usuario'),
          $this->t('Enviados'),
          $this->t('Errores'),
          $this->t('Omitidos'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No hay registros en el historial.'),
        '#caption' => $this->t('Historial de envíos (últimos 200)'),
      ],
    ];
  }

  /**
   * Acción sobre una tarea.
   */
  public function tareaAccion(string $tarea_id, string $accion): RedirectResponse
  {
    $url = Url::fromRoute('dcb_notificaciones.tareas')->toString();

    match ($accion) {
      'pausar' => $this->service->setTareaEstado($tarea_id, 'pausada'),
      'reanudar' => $this->service->setTareaEstado($tarea_id, 'activa'),
      'eliminar' => $this->service->deleteTarea($tarea_id),
      default => NULL,
    };

    $msg = match ($accion) {
      'pausar' => $this->t('Tarea pausada.'),
      'reanudar' => $this->t('Tarea reanudada.'),
      'eliminar' => $this->t('Tarea eliminada.'),
      default => $this->t('Acción ejecutada.'),
    };

    $this->messenger()->addStatus($msg);
    return new RedirectResponse($url);
  }

  /**
   * Limpiar historial.
   */
  public function limpiarHistorial(): RedirectResponse
  {
    $this->service->clearHistorial();
    $this->messenger()->addStatus($this->t('Historial limpiado correctamente.'));
    return new RedirectResponse(Url::fromRoute('dcb_notificaciones.historial')->toString());
  }

}