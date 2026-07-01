<?php

namespace Drupal\dcb_notificaciones\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Servicio central de notificaciones DCB.
 */
class NotificacionesService
{

  const ESTADOS_ACTIVOS = ['seleccionado'];

  const DOCUMENTOS_ETAPA = [
    1 => ['foto', 'collage', 'carta_motivacion', 'video', 'notas_aleman'],
    2 => ['compromiso_alumno', 'declaracion_participacion', 'cert_sarampion'],
    3 => ['cert_salud', 'autorizacion_viaje', 'cert_nacimiento', 'foto_pasaporte', 'cert_defuncion'],
  ];

  const CAMPOS_DOCUMENTO = [
    'foto_pasaporte' => 'field_alumn_doc_fotopas',
    'collage' => 'field_alumn_doc_collage',
    'carta_motivacion' => 'field_alumn_doc_carta',
    'video' => 'field_alumn_doc_video',
    'notas_aleman' => 'field_alumn_doc_notas',
    'compromiso_alumno' => 'field_alumn_doc_comp_alu',
    'declaracion_participacion' => 'field_alumn_doc_participacion',
    'cert_sarampion' => 'field_alumn_doc_saramp',
    'cert_salud' => 'field_alumn_doc_salud',
    'autorizacion_viaje' => 'field_alumn_doc_aut_viaj',
    'cert_nacimiento' => 'field_alumn_doc_cert_nac',
    'cert_defuncion' => 'field_alumn_doc_defun',
  ];

  const LABELS_DOCUMENTO = [
    'foto_pasaporte' => 'Foto tipo pasaporte',
    'collage' => 'Collage de fotos a color',
    'carta_motivacion' => 'Carta de presentación y motivación personal',
    'video' => 'Video de presentación personal',
    'notas_aleman' => 'Notas de alemán',
    'compromiso_alumno' => 'Acuerdo de participación y compromiso',
    'declaracion_participacion' => 'Declaración de participación en intercambio',
    'cert_sarampion' => 'Vacuna contra el sarampión',
    'cert_salud' => 'Certificado de salud',
    'autorizacion_viaje' => 'Autorización de viaje para menor de edad',
    'cert_nacimiento' => 'Certificado de nacimiento',
    'cert_defuncion' => 'Certificado de defunción',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected MailManagerInterface $mailManager,
    protected LanguageManagerInterface $languageManager,
    protected LoggerChannelFactoryInterface $loggerFactory,
    protected StateInterface $state,
    protected AccountProxyInterface $currentUser,
  ) {
  }

  // ── Templates ────────────────────────────────────────────────────────────

  public function getTemplates(): array
  {
    $defaults = $this->getDefaultTemplates();
    $saved = $this->state->get('dcb_notificaciones.templates', []);
    return array_merge($defaults, $saved);
  }

  public function getTemplate(string $key): array
  {
    $templates = $this->getTemplates();
    return $templates[$key] ?? [];
  }

  public function saveTemplate(string $key, array $data): void
  {
    $saved = $this->state->get('dcb_notificaciones.templates', []);
    $saved[$key] = $data;
    $this->state->set('dcb_notificaciones.templates', $saved);
  }

  public function getDefaultTemplates(): array
  {
    $templates = [];
    foreach ([1, 2, 3] as $etapa) {
      $templates["etapa_{$etapa}_apertura"] = [
        'key' => "etapa_{$etapa}_apertura",
        'label' => "Etapa {$etapa} — Apertura",
        'subject' => "Inicio Etapa {$etapa} — Documentos requeridos para [alumno_nombre]",
        'body' => $this->getDefaultBody($etapa, 'apertura'),
      ];
      $templates["etapa_{$etapa}_recordatorio"] = [
        'key' => "etapa_{$etapa}_recordatorio",
        'label' => "Etapa {$etapa} — Recordatorio",
        'subject' => "Recordatorio Etapa {$etapa} — Documentos pendientes de [alumno_nombre]",
        'body' => $this->getDefaultBody($etapa, 'recordatorio'),
      ];
    }
    $templates['postulacion_pendiente'] = [
      'key' => 'postulacion_pendiente',
      'label' => 'Postulación pendiente — Alumno',
      'subject' => 'Recordatorio — Completa tu información, [alumno_nombre]',
      'body' => "<p>Estimado/a <strong>[alumno_nombre]</strong>,</p>
<p>Te recordamos que aún no has completado tu formulario de postulación para el programa de intercambio del colegio <strong>[colegio_nombre]</strong>.</p>
<p>Por favor completa tu información haciendo clic en el siguiente enlace — tus datos básicos ya estarán precargados:</p>
<p><a href=\"[url_postulacion]\">Completar mi formulario de postulación →</a></p>
<p>Si ya completaste el formulario, ignora este mensaje.</p>
<p>Saludos,<br>Liga Chileno-Alemana — DCB</p>",
    ];

    $templates['postulacion_pendiente_apoderado'] = [
      'key' => 'postulacion_pendiente_apoderado',
      'label' => 'Postulación pendiente — Persona Responsable',
      'subject' => 'Recordatorio — Completar información de Persona Responsable de [alumno_nombre]',
      'body' => "<p>Estimada Persona Responsable,</p>
<p>Le recordamos que aún no ha completado el formulario de persona responsable para <strong>[alumno_nombre]</strong> del colegio <strong>[colegio_nombre]</strong>.</p>
<p>Puede completar la información haciendo clic en el siguiente enlace — sus datos básicos ya estarán precargados:</p>
<p><a href=\"[url_apoderado]\">Completar formulario de persona responsable →</a></p>
<p>Si ya completó el formulario, ignore este mensaje.</p>
<p>Saludos,<br>Liga Chileno-Alemana — DCB</p>",
    ];

    return $templates;
  }

  private function getDefaultBody(int $etapa, string $tipo): string
  {

    if ($tipo === 'apertura') {
      $docs_html = '<ul>' . implode('', array_map(
        fn($d) => '<li>' . (self::LABELS_DOCUMENTO[$d] ?? $d) . '</li>',
        self::DOCUMENTOS_ETAPA[$etapa] ?? []
      )) . '</ul>';

      return "<p>Estimada Persona Responsable,</p>
<p>Le informamos que desde hoy están disponibles los documentos de la <strong>Etapa {$etapa}</strong> para <strong>[alumno_nombre]</strong> del colegio <strong>[colegio_nombre]</strong>.</p>
<p><strong>Documentos a subir:</strong></p>
{$docs_html}
<p><strong>Fecha límite:</strong> [fecha_limite]</p>
<p>Puede subir los documentos accediendo a la plataforma en: <a href=\"[url_plataforma]\">[url_plataforma]</a></p>
<p>Saludos,<br>Liga Chileno-Alemana — DCB</p>";
    }

    return "<p>Estimada Persona Responsable,</p>
<p>Le recordamos que quedan documentos pendientes de la <strong>Etapa {$etapa}</strong> para <strong>[alumno_nombre]</strong>.</p>
<p><strong>Documentos pendientes:</strong></p>
[documentos_pendientes]
<p><strong>Fecha límite:</strong> [fecha_limite]</p>
<p>Por favor suba los documentos a la brevedad en: <a href=\"[url_plataforma]\">[url_plataforma]</a></p>
<p>Saludos,<br>Liga Chileno-Alemana — DCB</p>";
  }

  // ── Envío ─────────────────────────────────────────────────────────────────

  /**
   * Clave única de envío para control de duplicados diarios.
   */
  private function getEnvioKey(int $colegio_nid, int $etapa, string $tipo): string
  {
    return 'dcb_notificaciones.enviado.' . date('Y-m-d') . ".{$colegio_nid}.{$etapa}.{$tipo}";
  }

  /**
   * Verifica si ya se envió esta combinación hoy.
   */
  public function yaEnviadoHoy(int $colegio_nid, int $etapa, string $tipo): bool
  {
    return (bool) $this->state->get($this->getEnvioKey($colegio_nid, $etapa, $tipo), FALSE);
  }

  /**
   * Marca como enviado hoy.
   */
  private function marcarEnviadoHoy(int $colegio_nid, int $etapa, string $tipo): void
  {
    $key = $this->getEnvioKey($colegio_nid, $etapa, $tipo);
    $this->state->set($key, time());
    // Auto-limpiar claves de días anteriores
    $this->limpiarEnviosAntiguos();
  }

  /**
   * Limpia registros de envío de días anteriores.
   */
  private function limpiarEnviosAntiguos(): void
  {
    $hoy = date('Y-m-d');
    $claves = $this->state->get('dcb_notificaciones.envio_keys', []);
    $vigentes = [];
    foreach ($claves as $key) {
      // Mantener solo claves de hoy
      if (str_contains($key, $hoy)) {
        $vigentes[] = $key;
      } else {
        $this->state->delete($key);
      }
    }
    $this->state->set('dcb_notificaciones.envio_keys', $vigentes);
  }

  /**
   * Registra la clave de envío del día.
   */
  private function registrarEnvioKey(int $colegio_nid, int $etapa, string $tipo): void
  {
    $key = $this->getEnvioKey($colegio_nid, $etapa, $tipo);
    $claves = $this->state->get('dcb_notificaciones.envio_keys', []);
    if (!in_array($key, $claves)) {
      $claves[] = $key;
      $this->state->set('dcb_notificaciones.envio_keys', $claves);
    }
  }

  public function enviarNotificacion(int $colegio_nid, int $etapa, string $tipo = 'apertura', ?string $fecha_limite_override = NULL, bool $forzar = FALSE): array
  {
    $alumnos = $this->getAlumnosColegio($colegio_nid);
    $colegio = $this->entityTypeManager->getStorage('node')->load($colegio_nid);
    $template = $this->getTemplate("etapa_{$etapa}_{$tipo}");
    $resultados = ['enviados' => 0, 'errores' => 0, 'omitidos' => 0];

    // Control de doble envío — saltar si ya se envió hoy (salvo que se fuerce)
    if (!$forzar && $this->yaEnviadoHoy($colegio_nid, $etapa, $tipo)) {
      $this->loggerFactory->get('dcb_notificaciones')->warning(
        'Envío omitido — ya se envió hoy: colegio @colegio, etapa @etapa, tipo @tipo.',
        ['@colegio' => $colegio ? $colegio->label() : $colegio_nid, '@etapa' => $etapa, '@tipo' => $tipo]
      );
      $resultados['omitidos'] = count($alumnos);
      return $resultados;
    }

    if (empty($template)) {
      $this->loggerFactory->get('dcb_notificaciones')->error(
        'Template no encontrado: etapa_@etapa_@tipo',
        ['@etapa' => $etapa, '@tipo' => $tipo]
      );
      return $resultados;
    }

    // Fecha límite: usar override si viene de la tarea, sino del colegio
    $fecha_limite = $fecha_limite_override
      ? date('d/m/Y', strtotime($fecha_limite_override))
      : $this->getFechaLimite($colegio, $etapa);

    foreach ($alumnos as $alumno) {
      $apoderado = $alumno->get('field_alumn_apoderado')->entity;
      if (!$apoderado) {
        $resultados['omitidos']++;
        continue;
      }

      $email = $apoderado->hasField('field_apod_email')
        ? $apoderado->get('field_apod_email')->value
        : NULL;

      if (!$email) {
        $resultados['omitidos']++;
        continue;
      }

      // Para recordatorio — verificar documentos pendientes
      $pendientes = [];
      if ($tipo === 'recordatorio') {
        // Pendientes de etapa actual
        $pendientes = $this->getDocumentosPendientes($alumno, $etapa);
        // Pendientes de etapas anteriores (más urgentes — van primero)
        for ($e = 1; $e < $etapa; $e++) {
          $pend_ant = $this->getDocumentosPendientes($alumno, $e);
          if (!empty($pend_ant)) {
            $pendientes = array_merge($pend_ant, $pendientes);
          }
        }
        if (empty($pendientes)) {
          $resultados['omitidos']++;
          continue;
        }
      }

      $tokens = [
        '[alumno_nombre]' => $alumno->label(),
        '[colegio_nombre]' => $colegio ? $colegio->label() : '',
        '[fecha_limite]' => $fecha_limite,
        '[url_plataforma]' => \Drupal::request()->getSchemeAndHttpHost(),
        '[documentos_pendientes]' => !empty($pendientes)
          ? '<ul>' . implode('', array_map(
            fn($d) => '<li>' . (self::LABELS_DOCUMENTO[$d] ?? $d) . '</li>',
            $pendientes
          )) . '</ul>'
          : '',
      ];

      $subject = str_replace(array_keys($tokens), array_values($tokens), $template['subject']);
      $body = str_replace(array_keys($tokens), array_values($tokens), $template['body']);

      $result = $this->mailManager->mail(
        'dcb_notificaciones',
        "etapa_{$etapa}_{$tipo}",
        $email,
        $this->languageManager->getDefaultLanguage()->getId(),
        ['subject' => $subject, 'body' => $body],
        NULL,
        TRUE
      );

      if ($result['result']) {
        $resultados['enviados']++;
      } else {
        $resultados['errores']++;
      }
    }

    // Marcar como enviado hoy para evitar duplicados
    $this->marcarEnviadoHoy($colegio_nid, $etapa, $tipo);
    $this->registrarEnvioKey($colegio_nid, $etapa, $tipo);

    // Registrar en historial
    $this->registrarHistorial($colegio_nid, $etapa, $tipo, $resultados, 'manual');

    $this->loggerFactory->get('dcb_notificaciones')->info(
      'Notificación @tipo etapa @etapa — colegio @colegio: @enviados enviados, @errores errores, @omitidos omitidos.',
      [
        '@tipo' => $tipo,
        '@etapa' => $etapa,
        '@colegio' => $colegio ? $colegio->label() : $colegio_nid,
        '@enviados' => $resultados['enviados'],
        '@errores' => $resultados['errores'],
        '@omitidos' => $resultados['omitidos'],
      ]
    );

    return $resultados;
  }

  // ── Historial (State) ─────────────────────────────────────────────────────

  public function registrarHistorial(int $colegio_nid, int $etapa, string $tipo, array $resultados, string $origen = 'manual'): void
  {
    $historial = $this->state->get('dcb_notificaciones.historial', []);
    $historial[] = [
      'fecha' => time(),
      'colegio_nid' => $colegio_nid,
      'etapa' => $etapa,
      'tipo' => $tipo,
      'uid' => $this->currentUser->id(),
      'uid_nombre' => $this->currentUser->getDisplayName(),
      'total_enviados' => $resultados['enviados'],
      'total_errores' => $resultados['errores'],
      'total_omitidos' => $resultados['omitidos'],
      'origen' => $origen,
    ];
    // Mantener solo los últimos 500 registros para no inflar el State
    if (count($historial) > 500) {
      $historial = array_slice($historial, -500);
    }
    $this->state->set('dcb_notificaciones.historial', $historial);
  }

  public function getHistorial(int $limit = 50): array
  {
    $historial = $this->state->get('dcb_notificaciones.historial', []);
    // Ordenar por fecha descendente
    usort($historial, fn($a, $b) => $b['fecha'] <=> $a['fecha']);
    return array_slice($historial, 0, $limit);
  }

  public function clearHistorial(): void
  {
    $this->state->delete('dcb_notificaciones.historial');
  }

  // ── Tareas programadas ────────────────────────────────────────────────────

  public function getTareas(): array
  {
    return $this->state->get('dcb_notificaciones.tareas', []);
  }

  public function saveTarea(array $tarea): string
  {
    $tareas = $this->getTareas();
    $id = $tarea['id'] ?? uniqid('tarea_');
    $tarea['id'] = $id;
    $tareas[$id] = $tarea;
    $this->state->set('dcb_notificaciones.tareas', $tareas);
    return $id;
  }

  public function deleteTarea(string $id): void
  {
    $tareas = $this->getTareas();
    unset($tareas[$id]);
    $this->state->set('dcb_notificaciones.tareas', $tareas);
  }

  public function setTareaEstado(string $id, string $estado): void
  {
    $tareas = $this->getTareas();
    if (isset($tareas[$id])) {
      $tareas[$id]['estado'] = $estado;
      $this->state->set('dcb_notificaciones.tareas', $tareas);
    }
  }

  public function tareaDuplicada(int $colegio_nid, int $etapa, string $tipo, string $fecha, ?string $excluir_id = NULL): bool
  {
    foreach ($this->getTareas() as $id => $tarea) {
      if ($excluir_id && $id === $excluir_id)
        continue;
      if (
        (int) $tarea['colegio_nid'] === $colegio_nid &&
        (int) $tarea['etapa'] === $etapa &&
        $tarea['tipo'] === $tipo &&
        $tarea['fecha_disparo'] === $fecha &&
        ($tarea['estado'] ?? 'activa') !== 'eliminada' &&
        empty($tarea['ejecutada'])
      ) {
        return TRUE;
      }
    }
    return FALSE;
  }

  public function procesarTareasProgramadas(): void
  {
    $tareas = $this->getTareas();
    $hoy = date('Y-m-d');

    foreach ($tareas as $id => &$tarea) {
      if (($tarea['estado'] ?? 'activa') !== 'activa')
        continue;
      if (($tarea['fecha_disparo'] ?? '') !== $hoy)
        continue;
      if (!empty($tarea['ejecutada']))
        continue;

      $fecha_limite_override = $tarea['fecha_limite_ref'] ?? NULL;

      $resultados = $this->enviarNotificacion(
        (int) $tarea['colegio_nid'],
        (int) $tarea['etapa'],
        $tarea['tipo'] ?? 'apertura',
        $fecha_limite_override,
        FALSE // no forzar — respeta el control de doble envío
      );

      $tarea['ejecutada'] = TRUE;
      $tarea['ejecutada_en'] = time();
      $tarea['resultado'] = $resultados;

      // Registrar como cron en el historial
      $this->registrarHistorial(
        (int) $tarea['colegio_nid'],
        (int) $tarea['etapa'],
        $tarea['tipo'] ?? 'apertura',
        $resultados,
        'cron'
      );
    }

    $this->state->set('dcb_notificaciones.tareas', $tareas);
  }

  public function procesarRecordatorios(): void
  {
    $config = $this->state->get('dcb_notificaciones.recordatorios_config', []);
    if (empty($config['activo']))
      return;

    $dias_antes = (int) ($config['dias_antes'] ?? 7);
    $fecha_aviso = date('Y-m-d', strtotime("+{$dias_antes} days"));

    $colegios = $this->entityTypeManager->getStorage('node')
      ->loadByProperties(['type' => 'colegio', 'status' => 1]);

    foreach ($colegios as $colegio) {
      for ($etapa = 1; $etapa <= 3; $etapa++) {
        $limite_field = "field_colegio_etapa{$etapa}_limite";
        if (!$colegio->hasField($limite_field))
          continue;
        $fecha_limite = $colegio->get($limite_field)->value;
        if ($fecha_limite !== $fecha_aviso)
          continue;

        $resultados = $this->enviarNotificacion($colegio->id(), $etapa, 'recordatorio');
        $this->registrarHistorial($colegio->id(), $etapa, 'recordatorio', $resultados, 'cron_recordatorio');
      }
    }
  }

  // ── Postulación pendiente ─────────────────────────────────────────────────

  /**
   * Retorna emails que tienen submission de postulación de alumno.
   */
  private function getEmailsConPostulacionAlumno(): array
  {
    $subs = $this->entityTypeManager
      ->getStorage('webform_submission')
      ->loadByProperties(['webform_id' => 'formulario_de_postulacion_de_alu']);

    $emails = [];
    foreach ($subs as $sub) {
      $data = $sub->getData();
      if (!empty($data['email'])) {
        $emails[] = strtolower(trim($data['email']));
      }
    }
    return array_unique($emails);
  }

  /**
   * Verifica si el apoderado completó el formulario para un alumno específico.
   * Modificado: Verifica tanto el formulario inicial como el de cambio de Persona Responsable.
   */
  private function apoderadoCompletoPorAlumno(string $email_apod, string $email_alumno): bool
  {
    // Agregamos ambos Webforms a la consulta para escanearlos al mismo tiempo
    $webform_ids = [
      'formulario_de_postulacion_person',
      'form_cambio_persona_responsable'
    ];

    $subs = $this->entityTypeManager
      ->getStorage('webform_submission')
      ->loadByProperties(['webform_id' => $webform_ids]);

    foreach ($subs as $sub) {
      $data = $sub->getData();
      $webform_id = $sub->getWebform()->id();

      // Caso 1: Si es el formulario original, requerimos match en ambos correos (PR y Alumno)
      if ($webform_id === 'formulario_de_postulacion_person') {
        if (
          strtolower(trim($data['email_apoderado'] ?? '')) === strtolower($email_apod) &&
          strtolower(trim($data['correo_alumno'] ?? '')) === strtolower($email_alumno)
        ) {
          return TRUE;
        }
      } 
      // Caso 2: Si es el formulario de cambio de PR, este solo pide el email del apoderado.
      // Así evitamos el falso positivo y el envío duplicado a quienes ya hicieron el cambio.
      elseif ($webform_id === 'form_cambio_persona_responsable') {
        if (strtolower(trim($data['email_apoderado'] ?? '')) === strtolower($email_apod)) {
          return TRUE;
        }
      }
    }
    
    return FALSE;
  }

  /**
   * Retorna alumnos que tienen al menos un formulario pendiente (alumno o apoderado).
   */
  public function getAlumnosSinPostulacion(int $colegio_nid): array
  {
    $alumnos = $this->getAlumnosColegio($colegio_nid);
    $emails_alumno_completos = $this->getEmailsConPostulacionAlumno();

    return array_filter($alumnos, function ($alumno) use ($emails_alumno_completos) {
      $email_alumno = strtolower(trim($alumno->get('field_alumn_email')->value ?? ''));
      $apoderado = $alumno->get('field_alumn_apoderado')->entity;
      $email_apod = $apoderado
        ? strtolower(trim($apoderado->get('field_apod_email')->value ?? ''))
        : '';

      $alumno_pendiente = $email_alumno && !in_array($email_alumno, $emails_alumno_completos);
      $apoderado_pendiente = $email_apod && $email_alumno
        && !$this->apoderadoCompletoPorAlumno($email_apod, $email_alumno);

      return $alumno_pendiente || $apoderado_pendiente;
    });
  }

  /**
   * Verifica el estado de postulación de un alumno específico.
   */
  public function getEstadoPostulacion($alumno): array
  {
    $emails_alumno_completos = $this->getEmailsConPostulacionAlumno();

    $email_alumno = strtolower(trim($alumno->get('field_alumn_email')->value ?? ''));
    $apoderado = $alumno->get('field_alumn_apoderado')->entity;
    $email_apod = $apoderado
      ? strtolower(trim($apoderado->get('field_apod_email')->value ?? ''))
      : '';

    return [
      'alumno_pendiente' => $email_alumno && !in_array($email_alumno, $emails_alumno_completos),
      'apoderado_pendiente' => $email_apod && $email_alumno
        && !$this->apoderadoCompletoPorAlumno($email_apod, $email_alumno),
      'email_alumno' => $alumno->get('field_alumn_email')->value ?? '',
      'email_apoderado' => $apoderado?->get('field_apod_email')->value ?? '',
    ];
  }

  /**
   * Envía recordatorio de postulación pendiente — Opción C:
   * solo envía el correo que corresponde según quién tiene formulario pendiente.
   */
  public function enviarRecordatorioPostulacion(int $colegio_nid, bool $forzar = FALSE): array
  {
    $alumnos = $this->getAlumnosSinPostulacion($colegio_nid);
    $colegio = $this->entityTypeManager->getStorage('node')->load($colegio_nid);
    $resultados = ['enviados' => 0, 'errores' => 0, 'omitidos' => 0];

    if (!$forzar && $this->yaEnviadoHoy($colegio_nid, 0, 'postulacion_pendiente')) {
      $resultados['omitidos'] = count($alumnos) * 2;
      return $resultados;
    }

    $template_alumno = $this->getTemplate('postulacion_pendiente');
    $template_apoderado = $this->getTemplate('postulacion_pendiente_apoderado');
    $langcode = $this->languageManager->getDefaultLanguage()->getId();

    foreach ($alumnos as $alumno) {
      $estado = $this->getEstadoPostulacion($alumno);

      $tokens = [
        '[alumno_nombre]' => $alumno->label(),
        '[colegio_nombre]' => $colegio ? $colegio->label() : '',
        '[url_plataforma]' => \Drupal::request()->getSchemeAndHttpHost(),
        '[url_postulacion]' => $this->getUrlPostulacion($alumno),
        '[url_apoderado]' => $this->getUrlApoderado($alumno),
      ];

      // ── Correo al alumno — solo si su formulario está pendiente ──────────
      if ($estado['alumno_pendiente'] && $estado['email_alumno']) {
        $subject = str_replace(array_keys($tokens), array_values($tokens), $template_alumno['subject']);
        $body = str_replace(array_keys($tokens), array_values($tokens), $template_alumno['body']);

        $result = $this->mailManager->mail(
          'dcb_notificaciones',
          'postulacion_pendiente',
          $estado['email_alumno'],
          $langcode,
          ['subject' => $subject, 'body' => $body],
          NULL,
          TRUE
        );
        $result['result'] ? $resultados['enviados']++ : $resultados['errores']++;
      } else {
        $resultados['omitidos']++;
      }

      // ── Correo al apoderado — solo si su formulario está pendiente ────────
      if ($estado['apoderado_pendiente'] && $estado['email_apoderado']) {
        $subject = str_replace(array_keys($tokens), array_values($tokens), $template_apoderado['subject']);
        $body = str_replace(array_keys($tokens), array_values($tokens), $template_apoderado['body']);

        $result = $this->mailManager->mail(
          'dcb_notificaciones',
          'postulacion_pendiente_apoderado',
          $estado['email_apoderado'],
          $langcode,
          ['subject' => $subject, 'body' => $body],
          NULL,
          TRUE
        );
        $result['result'] ? $resultados['enviados']++ : $resultados['errores']++;
      } else {
        $resultados['omitidos']++;
      }
    }

    $this->marcarEnviadoHoy($colegio_nid, 0, 'postulacion_pendiente');
    $this->registrarEnvioKey($colegio_nid, 0, 'postulacion_pendiente');
    $this->registrarHistorial($colegio_nid, 0, 'postulacion_pendiente', $resultados, 'manual');

    return $resultados;
  }

  /**
   * Resumen de postulaciones pendientes por colegio (validación por par apoderado+alumno).
   */
  public function getResumenPostulacionesPendientes(): array
  {
    $colegios = $this->entityTypeManager->getStorage('node')
      ->loadByProperties(['type' => 'colegio', 'status' => 1]);
    $emails_alumno_completos = $this->getEmailsConPostulacionAlumno();
    $resumen = [];

    foreach ($colegios as $colegio) {
      $alumnos = $this->getAlumnosColegio($colegio->id());
      $alumnos_pendientes = 0;
      $apod_pendientes = 0;

      foreach ($alumnos as $alumno) {
        $email_alumno = strtolower(trim($alumno->get('field_alumn_email')->value ?? ''));
        $apoderado = $alumno->get('field_alumn_apoderado')->entity;
        $email_apod = $apoderado
          ? strtolower(trim($apoderado->get('field_apod_email')->value ?? ''))
          : '';

        if ($email_alumno && !in_array($email_alumno, $emails_alumno_completos)) {
          $alumnos_pendientes++;
        }
        if ($email_apod && $email_alumno && !$this->apoderadoCompletoPorAlumno($email_apod, $email_alumno)) {
          $apod_pendientes++;
        }
      }

      if (count($alumnos) > 0 && ($alumnos_pendientes > 0 || $apod_pendientes > 0)) {
        $resumen[] = [
          'colegio_nid' => $colegio->id(),
          'colegio_label' => $colegio->label(),
          'total' => count($alumnos),
          'alumnos_pendientes' => $alumnos_pendientes,
          'apod_pendientes' => $apod_pendientes,
        ];
      }
    }

    usort(
      $resumen,
      fn($a, $b) =>
      ($b['alumnos_pendientes'] + $b['apod_pendientes']) <=>
      ($a['alumnos_pendientes'] + $a['apod_pendientes'])
    );
    return $resumen;
  }

  /**
   * Genera el enlace al formulario de postulación con datos precargados.
   */
  private function getUrlPostulacion($alumno): string
  {
    $apoderado = $alumno->get('field_alumn_apoderado')->entity;

    // RUT — usar value que devuelve formato formateado (ej: 23.563.234-9)
    $rut_field = $alumno->get('field_alumn_rut');
    $rut_valor = !$rut_field->isEmpty() ? ($rut_field->value ?? '') : '';

    $params = array_filter([
      'rut' => $rut_valor,
      'nombres' => $alumno->get('field_alumn_nombres')->value ?? '',
      'apellido_paterno' => $alumno->get('field_alumn_apellido_paterno')->value ?? '',
      'apellido_materno' => $alumno->get('field_alumn_apellido_materno')->value ?? '',
      'email' => $alumno->get('field_alumn_email')->value ?? '',
      'movil' => $alumno->get('field_alumn_movil')->value ?? '',
      'colegio' => $alumno->get('field_alumn_colegio')->target_id ?? '',
      'colegio_texto_alternativo' => $alumno->get('field_alumn_colegio_texto')->value ?? '',
      'email_apoderado' => $apoderado?->get('field_apod_email')->value ?? '',
      'movil_apoderado' => $apoderado?->get('field_apod_movil')->value ?? '',
      'nombres_apoderado' => $apoderado?->get('field_apod_nombre')->value ?? '',
      'apellido_paterno_apoderado' => $apoderado?->get('field_apod_ap_paterno')->value ?? '',
      'apellido_materno_apoderado' => $apoderado?->get('field_apod_ap_materno')->value ?? '',
    ]);

    $base_url = \Drupal::request()->getSchemeAndHttpHost();
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();

    return $base_url . '/' . $langcode . '/form/postulacion?' . http_build_query($params);
  }

  /**
   * Genera el enlace al formulario de persona responsable con datos precargados.
   */
  private function getUrlApoderado($alumno): string
  {
    $apoderado = $alumno->get('field_alumn_apoderado')->entity;

    $rut_apod_field = $apoderado?->get('field_apod_rut');
    $rut_apod = (!$rut_apod_field || $rut_apod_field->isEmpty()) ? '' : ($rut_apod_field->value ?? '');

    $nombre_completo_alumno = implode(' ', array_filter([
      $alumno->get('field_alumn_nombres')->value ?? '',
      $alumno->get('field_alumn_apellido_paterno')->value ?? '',
      $alumno->get('field_alumn_apellido_materno')->value ?? '',
    ]));

    $rut_alumno_field = $alumno->get('field_alumn_rut');
    $rut_alumno = !$rut_alumno_field->isEmpty() ? ($rut_alumno_field->value ?? '') : '';

    $params = array_filter([
      'rut_apoderado' => $rut_apod,
      'nombres_apoderado' => $apoderado?->get('field_apod_nombre')->value ?? '',
      'apellido_paterno_apoderado' => $apoderado?->get('field_apod_ap_paterno')->value ?? '',
      'apellido_materno_apoderado' => $apoderado?->get('field_apod_ap_materno')->value ?? '',
      'email_apoderado' => $apoderado?->get('field_apod_email')->value ?? '',
      'movil_apoderado' => $apoderado?->get('field_apod_movil')->value ?? '',
      'nombre_completo_alumno' => $nombre_completo_alumno,
      'rut_alumno_a' => $rut_alumno,
      'correo_alumno' => $alumno->get('field_alumn_email')->value ?? '',
    ]);

    $base_url = \Drupal::request()->getSchemeAndHttpHost();
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();

    return $base_url . '/' . $langcode . '/form/persona-responsable?' . http_build_query($params);
  }

  public function getAlumnosColegio(int $colegio_nid): array
  {
    $nids = $this->entityTypeManager->getStorage('node')
      ->getQuery()
      ->condition('type', 'alumno')
      ->condition('field_alumn_colegio', $colegio_nid)
      ->accessCheck(FALSE)
      ->execute();

    if (empty($nids))
      return [];

    $alumnos = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

    return array_filter($alumnos, function ($alumno) {
      $state = $alumno->get('moderation_state')->value ?? '';
      return in_array($state, self::ESTADOS_ACTIVOS);
    });
  }

  public function getDocumentosPendientes($alumno, int $etapa): array
  {
    $pendientes = [];
    $docs_etapa = self::DOCUMENTOS_ETAPA[$etapa] ?? [];

    foreach ($docs_etapa as $doc_key) {
      $campo = self::CAMPOS_DOCUMENTO[$doc_key] ?? NULL;
      if (!$campo || !$alumno->hasField($campo))
        continue;

      // Todos los documentos se tratan igual — archivo
      if ($alumno->get($campo)->isEmpty()) {
        $pendientes[] = $doc_key;
      }
    }

    return $pendientes;
  }

  public function getFechaLimite($colegio, int $etapa): string
  {
    if (!$colegio)
      return '';
    $field = "field_colegio_etapa{$etapa}_limite";
    if (!$colegio->hasField($field))
      return '';
    $value = $colegio->get($field)->value;
    if (!$value)
      return '';
    return date('d/m/Y', strtotime($value));
  }

  public function getColegiosOptions(): array
  {
    $colegios = $this->entityTypeManager->getStorage('node')
      ->loadByProperties(['type' => 'colegio', 'status' => 1]);
    $options = [];
    foreach ($colegios as $colegio) {
      $options[$colegio->id()] = $colegio->label();
    }
    asort($options);
    return $options;
  }

}