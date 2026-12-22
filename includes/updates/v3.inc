<?php

/**
 * @file
 * Contains varbase_workflow_update_10###(s) hook updates for 3.0.x.
 */

use Drupal\varbase_workflow\AccessUnpublishedPermissions;

/**
 * Issue #3406041: Add Access Unpublished module.
 */
function varbase_workflow_update_103001() {
  if (!\Drupal::moduleHandler()->moduleExists('access_unpublished')) {

    // Install the Access Unpublished module.
    \Drupal::service('module_installer')->install(['access_unpublished'], FALSE);
  }

  // Grant the Site Admin user role with generate token permissions.
  $site_admin = \Drupal::entityTypeManager()->getStorage('user_role')->loadOverrideFree('site_admin');
  if ($site_admin) {
    $site_admin->grantPermissions(['access tokens overview', 'renew token', 'delete token'])->save();
  }

  // Auto grant access unpublished for limited applicable entity types.
  \Drupal::service(AccessUnpublishedPermissions::class)->autoGrant();
}
