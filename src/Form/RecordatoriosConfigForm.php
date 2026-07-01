<?php

namespace Drupal\dcb_notificaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario de configuración de recordatorios automáticos.
 */
class RecordatoriosConfigForm extends FormBase
{

    public function __construct(
        protected StateInterface $state,
    ) {
    }

    public static function create(ContainerInterface $container): static
    {
        return new static($container->get('state'));
    }

    public function getFormId(): string
    {
        return 'dcb_notificaciones_recordatorios_form';
    }

    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $config = $this->state->get('dcb_notificaciones.recordatorios_config', []);

        $form['info'] = [
            '#markup' => '<div class="messages messages--info">' .
                $this->t('Los recordatorios automáticos se envían via cron cuando la fecha límite de una etapa está próxima. Solo se envían a apoderados con documentos pendientes.') .
                '</div>',
        ];

        $form['activo'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Activar recordatorios automáticos'),
            '#default_value' => $config['activo'] ?? FALSE,
        ];

        $form['dias_antes'] = [
            '#type' => 'number',
            '#title' => $this->t('Días antes del límite para enviar recordatorio'),
            '#default_value' => $config['dias_antes'] ?? 7,
            '#min' => 1,
            '#max' => 30,
            '#required' => TRUE,
            '#description' => $this->t('Ejemplo: 7 = se envía 7 días antes de la fecha límite de cada etapa.'),
            '#states' => [
                'visible' => [':input[name="activo"]' => ['checked' => TRUE]],
            ],
        ];

        $form['incluir_etapas_anteriores'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Incluir documentos pendientes de etapas anteriores en el recordatorio'),
            '#default_value' => $config['incluir_etapas_anteriores'] ?? TRUE,
            '#description' => $this->t('Si está activo, el recordatorio menciona todos los documentos pendientes, no solo los de la etapa actual.'),
            '#states' => [
                'visible' => [':input[name="activo"]' => ['checked' => TRUE]],
            ],
        ];

        $form['actions'] = ['#type' => 'actions'];
        $form['actions']['submit'] = [
            '#type' => 'submit',
            '#value' => $this->t('Guardar configuración'),
            '#button_type' => 'primary',
        ];

        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state): void
    {
        $this->state->set('dcb_notificaciones.recordatorios_config', [
            'activo' => (bool) $form_state->getValue('activo'),
            'dias_antes' => (int) $form_state->getValue('dias_antes'),
            'incluir_etapas_anteriores' => (bool) $form_state->getValue('incluir_etapas_anteriores'),
        ]);

        $this->messenger()->addStatus($this->t('Configuración de recordatorios guardada.'));
    }

}