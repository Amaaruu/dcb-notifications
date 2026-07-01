<?php

namespace Drupal\dcb_notificaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\dcb_notificaciones\Service\NotificacionesService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para crear/editar tareas programadas.
 */
class TareaForm extends FormBase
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
    return 'dcb_notificaciones_tarea_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?string $tarea_id = NULL): array
  {
    $tarea = [];
    $es_edicion = FALSE;

    if ($tarea_id) {
      $tareas = $this->service->getTareas();
      $tarea = $tareas[$tarea_id] ?? [];
      $es_edicion = !empty($tarea);
    }

    $form['tarea_id'] = [
      '#type' => 'hidden',
      '#value' => $tarea_id ?? '',
    ];

    $form['#attached']['library'][] = 'core/drupal.ajax';

    $colegio_nid = $form_state->getValue('colegio_nid') ?? ($tarea['colegio_nid'] ?? '');
    $etapa = $form_state->getValue('etapa') ?? ($tarea['etapa'] ?? '');

    $form['colegio_nid'] = [
      '#type' => 'select',
      '#title' => $this->t('Colegio'),
      '#options' => ['' => $this->t('— Seleccionar —')] + $this->service->getColegiosOptions(),
      '#required' => TRUE,
      '#default_value' => $colegio_nid,
      '#ajax' => [
        'callback' => '::fechasCallback',
        'wrapper' => 'dcb-fechas-wrapper',
        'event' => 'change',
      ],
    ];

    $form['etapa'] = [
      '#type' => 'select',
      '#title' => $this->t('Etapa'),
      '#options' => [
        '' => $this->t('— Seleccionar —'),
        1 => $this->t('Etapa 1'),
        2 => $this->t('Etapa 2'),
        3 => $this->t('Etapa 3'),
      ],
      '#required' => TRUE,
      '#default_value' => $etapa,
      '#ajax' => [
        'callback' => '::fechasCallback',
        'wrapper' => 'dcb-fechas-wrapper',
        'event' => 'change',
      ],
    ];

    $form['tipo'] = [
      '#type' => 'select',
      '#title' => $this->t('Tipo'),
      '#options' => [
        'apertura' => $this->t('Apertura de etapa'),
        'recordatorio' => $this->t('Recordatorio'),
      ],
      '#required' => TRUE,
      '#default_value' => $tarea['tipo'] ?? 'apertura',
    ];

    // Wrapper para fechas con AJAX
    $form['fechas_wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'dcb-fechas-wrapper'],
    ];

    // Precarga fechas desde el colegio si está seleccionado
    $fecha_inicio_sugerida = '';
    $fecha_limite_sugerida = '';
    $info_fechas = '';

    if ($colegio_nid && $etapa) {
      $colegio = \Drupal::entityTypeManager()->getStorage('node')->load($colegio_nid);
      if ($colegio) {
        $inicio_field = "field_colegio_etapa{$etapa}_inicio";
        $limite_field = "field_colegio_etapa{$etapa}_limite";

        if ($colegio->hasField($inicio_field) && $colegio->get($inicio_field)->value) {
          $fecha_inicio_sugerida = $colegio->get($inicio_field)->value;
        }
        if ($colegio->hasField($limite_field) && $colegio->get($limite_field)->value) {
          $fecha_limite_sugerida = $colegio->get($limite_field)->value;
        }

        if ($fecha_inicio_sugerida || $fecha_limite_sugerida) {
          $info_fechas = '<div class="messages messages--status" style="margin-bottom:8px">' .
            $this->t(
              'Fechas del colegio — Inicio: <strong>@inicio</strong> | Límite: <strong>@limite</strong>. Puedes modificarlas si es necesario.',
              [
                '@inicio' => $fecha_inicio_sugerida ? date('d/m/Y', strtotime($fecha_inicio_sugerida)) : '—',
                '@limite' => $fecha_limite_sugerida ? date('d/m/Y', strtotime($fecha_limite_sugerida)) : '—',
              ]
            ) . '</div>';
        } else {
          $info_fechas = '<div class="messages messages--warning" style="margin-bottom:8px">' .
            $this->t(
              'Este colegio no tiene fechas configuradas para la Etapa @etapa. Ingresa la fecha manualmente.',
              ['@etapa' => $etapa]
            ) .
            '</div>';
        }
      }
    }

    if ($info_fechas) {
      $form['fechas_wrapper']['info_fechas'] = [
        '#markup' => $info_fechas,
      ];
    }

    // En rebuild AJAX usar el valor del form_state, si no hay usar sugerida
    $val_disparo = $form_state->getValue('fecha_disparo')
      ?? $tarea['fecha_disparo']
      ?? $fecha_inicio_sugerida;
    $val_limite = $form_state->getValue('fecha_limite_ref')
      ?? $tarea['fecha_limite_ref']
      ?? $fecha_limite_sugerida;

    // Si el campo no fue tocado por el usuario y hay sugerida, usar sugerida
    if ($fecha_inicio_sugerida && !$form_state->getUserInput()) {
      $val_disparo = $fecha_inicio_sugerida;
    }
    if ($fecha_limite_sugerida && !$form_state->getUserInput()) {
      $val_limite = $fecha_limite_sugerida;
    }

    $form['fechas_wrapper']['fecha_disparo'] = [
      '#type' => 'date',
      '#title' => $this->t('Fecha de envío'),
      '#required' => TRUE,
      '#default_value' => $val_disparo,
      '#value' => $val_disparo,
      '#description' => $this->t('El cron ejecutará esta tarea en la fecha indicada.'),
    ];

    $form['fechas_wrapper']['fecha_limite_ref'] = [
      '#type' => 'date',
      '#title' => $this->t('Fecha límite de referencia'),
      '#required' => FALSE,
      '#default_value' => $val_limite,
      '#value' => $val_limite,
      '#description' => $this->t('Opcional. Se mostrará en el correo como fecha límite para subir documentos.'),
    ];

    $form['descripcion'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Descripción (opcional)'),
      '#default_value' => $tarea['descripcion'] ?? '',
      '#maxlength' => 255,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $es_edicion ? $this->t('Guardar cambios') : $this->t('Crear tarea'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => \Drupal\Core\Url::fromRoute('dcb_notificaciones.tareas'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  public function fechasCallback(array &$form, FormStateInterface $form_state): array
  {
    return $form['fechas_wrapper'];
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void
  {
    $tarea_id = $form_state->getValue('tarea_id') ?: NULL;
    $colegio_nid = (int) $form_state->getValue('colegio_nid');
    $etapa = (int) $form_state->getValue('etapa');
    $tipo = $form_state->getValue('tipo');
    $fecha = $form_state->getValue('fecha_disparo');

    if ($colegio_nid && $etapa && $tipo && $fecha) {
      if ($this->service->tareaDuplicada($colegio_nid, $etapa, $tipo, $fecha, $tarea_id)) {
        $form_state->setErrorByName(
          'fecha_disparo',
          $this->t('Ya existe una tarea activa para este colegio, etapa, tipo y fecha.')
        );
      }
    }

    // Fecha no puede ser en el pasado para tareas nuevas
    if (!$tarea_id && $fecha && $fecha < date('Y-m-d')) {
      $form_state->setErrorByName(
        'fecha_disparo',
        $this->t('La fecha de envío no puede ser en el pasado.')
      );
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $tarea_id = $form_state->getValue('tarea_id') ?: NULL;

    $tarea = [
      'id' => $tarea_id,
      'colegio_nid' => $form_state->getValue('colegio_nid'),
      'etapa' => $form_state->getValue('etapa'),
      'tipo' => $form_state->getValue('tipo'),
      'fecha_disparo' => $form_state->getValue('fecha_disparo'),
      'fecha_limite_ref' => $form_state->getValue('fecha_limite_ref'),
      'descripcion' => $form_state->getValue('descripcion'),
      'estado' => 'activa',
      'ejecutada' => FALSE,
      'creada_en' => time(),
    ];

    $this->service->saveTarea($tarea);

    $this->messenger()->addStatus($this->t('Tarea programada guardada correctamente.'));
    $form_state->setRedirectUrl(\Drupal\Core\Url::fromRoute('dcb_notificaciones.tareas'));
  }

}