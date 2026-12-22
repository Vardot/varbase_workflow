<?php

declare(strict_types=1);

namespace Drupal\varbase_workflow\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\varbase_workflow\AccessUnpublishedPermissions;
use Vardot\Entity\EntityDefinitionUpdateManager;

/**
 * Hook implementations for the Varbase Workflow module.
 */
class VarbaseWorkflowHooks {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected ThemeManagerInterface $themeManager,
    protected ClassResolverInterface $classResolver,
    protected AccessUnpublishedPermissions $accessUnpublishedPermissions,
  ) {}

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, $form_id): void {
    // Node type forms: add the workflow selection dropdown.
    if ($form_id == 'node_type_add_form' || $form_id == 'node_type_edit_form') {
      $default_workflow_option = '_none';
      $content_moderation_workflow_options = ['_none' => $this->t('- none -')];
      $workflows = $this->configFactory->listAll('workflows.workflow.');
      foreach ($workflows as $workflow) {
        $content_moderation_workflow_options[$workflow] = $this->configFactory->get($workflow)->get('label');
        if ($workflow == 'workflows.workflow.varbase_simple_workflow'
          && $default_workflow_option == '_none') {
          $default_workflow_option = 'workflows.workflow.varbase_simple_workflow';
        }
      }

      $workflows_configuration_page = Link::fromTextAndUrl($this->t('Workflows configuration page'), new Url('entity.workflow.collection'));
      $form['workflow']['content_moderation_workflow'] = [
        '#type' => 'select',
        '#title' => $this->t('Content moderation workflow'),
        '#default_value' => $default_workflow_option,
        '#options' => $content_moderation_workflow_options,
        '#description' => $this->t('Select the workflow you would like to use for this content type. Once selected, you can only change it for this content type from the @link.', ['@link' => $workflows_configuration_page->toString()]),
      ];

      if ($form_id == 'node_type_add_form') {
        foreach (array_keys($form['actions']) as $action) {
          if ($action != 'preview' && isset($form['actions'][$action]['#type']) && $form['actions'][$action]['#type'] === 'submit') {
            $form['actions'][$action]['#submit'][] = [$this, 'nodeTypeAddFormSubmit'];
          }
        }
      }
      else {
        $form['workflow']['content_moderation_workflow']['#attributes']['readonly'] = 'readonly';
        $form['workflow']['content_moderation_workflow']['#attributes']['disabled'] = 'disabled';
        $form['workflow']['content_moderation_workflow']['#default_value'] = '_none';
        $node_type = $form_state->getFormObject()->getEntity()->get('type');
        foreach ($workflows as $workflow) {
          $workflow_type_settings = $this->configFactory->get($workflow)->get('type_settings');
          if (isset($workflow_type_settings['entity_types']['node'])
            && in_array($node_type, $workflow_type_settings['entity_types']['node'])) {
            $form['workflow']['content_moderation_workflow']['#default_value'] = $workflow;
          }
        }
      }
    }
    // Content forms: improve the moderation state interface.
    elseif (preg_match('/^node_.*._form$/', $form_id) && isset($form['moderation_state'])) {
      if (isset($form['publish_state'])) {
        $form['publish_state']['#access'] = FALSE;
        $form['publish_state']['widget'][0]['#default_value'] = 'published';
      }

      if (isset($form['unpublish_state'])) {
        $form['unpublish_state']['#access'] = FALSE;
        $form['unpublish_state']['widget'][0]['#default_value'] = 'archived';
      }

      // Move the moderation status to actions when the Gin admin theme.
      $active_theme = $this->themeManager->getActiveTheme();
      $base_themes = (array) $active_theme->getBaseThemeExtensions();
      if ($active_theme->getName() === 'gin' || array_key_exists('gin', $base_themes)) {
        $form['moderation_state_sticky_form'] = $form['moderation_state'];
        $form['moderation_state_sticky_form']['#group'] = 'status';
        $form['actions']['submit']['#value'] = $this->t('Save as');
        $form['#attached']['library'][] = 'varbase_workflow/moderation-state';
      }
    }
  }

  /**
   * Submit callback: adds a new content type to the selected workflow.
   */
  public function nodeTypeAddFormSubmit(array &$form, FormStateInterface $form_state): void {
    $node_type = $form_state->getFormObject()->getEntity()->get('type');
    $content_moderation_workflow = $form_state->getFormObject()->getEntity()->get('content_moderation_workflow');

    if (empty($content_moderation_workflow) || $content_moderation_workflow == '_none') {
      return;
    }

    $config = $this->configFactory->getEditable($content_moderation_workflow);
    $workflow_type_settings = $config->get('type_settings');
    if (!isset($workflow_type_settings['entity_types'])) {
      return;
    }

    $workflow_type_settings['entity_types']['node'] ??= [];
    if (!in_array($node_type, $workflow_type_settings['entity_types']['node'])) {
      $workflow_type_settings['entity_types']['node'][] = $node_type;
      $config->set('type_settings', $workflow_type_settings)->save(TRUE);
    }

    // Fix any mismatched entity and field definitions.
    $this->classResolver
      ->getInstanceFromDefinition(EntityDefinitionUpdateManager::class)
      ->applyUpdates();
  }

  /**
   * Implements hook_entity_bundle_create().
   */
  #[Hook('entity_bundle_create')]
  public function entityBundleCreate($entity_type_id, $bundle): void {
    $this->accessUnpublishedPermissions->grant('anonymous', $entity_type_id, $bundle);
    $this->accessUnpublishedPermissions->grant('authenticated', $entity_type_id, $bundle);
  }

}
