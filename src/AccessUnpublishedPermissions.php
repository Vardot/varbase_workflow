<?php

declare(strict_types=1);

namespace Drupal\varbase_workflow;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\access_unpublished\AccessUnpublished;

/**
 * Grants Access Unpublished permissions for the configured entity types.
 */
class AccessUnpublishedPermissions {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Grants permissions for every entity type enabled in the module settings.
   */
  public function autoGrant(): void {
    $vw_settings = $this->configFactory->get('varbase_workflow.settings')->get('limited_applicable_entity_types');

    foreach ($this->entityTypeManager->getDefinitions() as $definition) {
      if (!empty($vw_settings[$definition->id()])) {
        $this->grant('anonymous', $definition->id());
        $this->grant('authenticated', $definition->id());
      }
    }
  }

  /**
   * Grants Access Unpublished permissions for a user role.
   */
  public function grant(string $user_role, string $definition_id = '', string $bundle = ''): void {
    $role = $this->entityTypeManager->getStorage('user_role')->load($user_role);
    if (!$role) {
      return;
    }

    $vw_settings = $this->configFactory->get('varbase_workflow.settings')->get('limited_applicable_entity_types');

    $permissions = [];
    foreach ($this->entityTypeManager->getDefinitions() as $definition) {
      if (($definition_id == '' || $definition->id() == $definition_id)
        && $this->moduleHandler->moduleExists('access_unpublished')
        && AccessUnpublished::applicableEntityType($definition)
        && !empty($vw_settings[$definition_id])) {

        $permission = 'access_unpublished ' . $definition->id();
        if ($definition->get('bundle_entity_type')) {
          if ($bundle == '') {
            $bundles = $this->entityTypeManager->getStorage($definition->getBundleEntityType())->loadMultiple();
            foreach ($bundles as $bundle_entity) {
              $permissions[] = $permission . ' ' . $bundle_entity->id();
            }
          }
          else {
            $permissions[] = $permission . ' ' . $bundle;
          }
        }
        else {
          $permissions[] = $permission;
        }
      }
    }

    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }

    $role->save();
  }

}
