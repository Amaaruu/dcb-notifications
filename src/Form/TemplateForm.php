<?php

namespace Drupal\dcb_notificaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\dcb_notificaciones\Service\NotificacionesService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para editar templates de notificación.
 */
class TemplateForm extends FormBase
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
    return 'dcb_notificaciones_template_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?string $key = NULL): array
  {
    $template = $this->service->getTemplate($key ?? '');

    if (empty($template)) {
      $this->messenger()->addError($this->t('Template no encontrado.'));
      return $form;
    }

    $form['key'] = ['#type' => 'hidden', '#value' => $key];

    $form['info'] = [
      '#markup' => '<div class="messages messages--info">' .
        $this->t('Variables disponibles: <code>[alumno_nombre]</code>, <code>[colegio_nombre]</code>, <code>[fecha_limite]</code>, <code>[url_plataforma]</code>, <code>[url_postulacion]</code> (postulación alumno), <code>[url_apoderado]</code> (postulación persona responsable), <code>[documentos_pendientes]</code> (solo recordatorios).') .
        '</div>',
    ];

    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Asunto del correo'),
      '#required' => TRUE,
      '#default_value' => $template['subject'] ?? '',
      '#maxlength' => 255,
    ];

    $form['body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Cuerpo del correo'),
      '#required' => TRUE,
      '#default_value' => $template['body'] ?? '',
      '#rows' => 15,
      '#description' => $this->t('Puedes usar HTML básico: &lt;p&gt;, &lt;strong&gt;, &lt;a&gt;, &lt;br&gt;.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Guardar template'),
      '#button_type' => 'primary',
    ];
    $form['actions']['reset'] = [
      '#type' => 'submit',
      '#value' => $this->t('Restaurar por defecto'),
      '#submit' => ['::resetTemplate'],
      '#button_type' => 'danger',
      '#limit_validation_errors' => [],
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => \Drupal\Core\Url::fromRoute('dcb_notificaciones.templates'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $key = $form_state->getValue('key');
    $data = [
      'subject' => $form_state->getValue('subject'),
      'body' => $form_state->getValue('body'),
    ];

    $existing = $this->service->getTemplate($key);
    $data = array_merge($existing, $data);
    $this->service->saveTemplate($key, $data);

    $this->messenger()->addStatus($this->t('Template guardado correctamente.'));
    $form_state->setRedirectUrl(\Drupal\Core\Url::fromRoute('dcb_notificaciones.templates'));
  }

  public function resetTemplate(array &$form, FormStateInterface $form_state): void
  {
    $key = $form_state->getValue('key');
    $defaults = $this->service->getDefaultTemplates();

    if (isset($defaults[$key])) {
      $this->service->saveTemplate($key, $defaults[$key]);
      $this->messenger()->addStatus($this->t('Template restaurado al valor por defecto.'));
    }

    $form_state->setRedirectUrl(\Drupal\Core\Url::fromRoute('dcb_notificaciones.templates'));
  }

}