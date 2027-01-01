<?php

/**
 * One look for every admin page of Data Tables, the same as Photo Gallery by Supsystic: a light top bar with the
 * light / dark switch, the sections as a rail along the page, buttons, fields, checkboxes, lists, dialogs and the
 * colors of the editors. The stylesheets are printed after the plugin's own ones, so the same selectors win.
 * The choice of the look is app/templates/layout.twig (data-dtgs-theme on .supsystic-plugin).
 */
class SupsysticTables_Design_Module extends SupsysticTables_Core_BaseModule
{
  public function onInit()
  {
    parent::onInit();

    if (is_admin() && $this->getEnvironment()->isPluginPage()) {
      // Late, so it is printed after the stylesheets of the modules
      add_action('admin_enqueue_scripts', [$this, 'enqueueAssets'], 100);
    }
  }

  public function enqueueAssets()
  {
    $dir = dirname(__FILE__) . '/assets/';
    $url = plugin_dir_url(__FILE__) . 'assets/';
    $version = $this->getEnvironment()->getConfig()->get('plugin_version') . '-ds-';
    wp_enqueue_style('dtgs-admin-design', $url . 'css/admin.css', [], $version . (int) @filemtime($dir . 'css/admin.css'));
    wp_enqueue_style('dtgs-admin-dark', $url . 'css/dark.css', ['dtgs-admin-design'], $version . (int) @filemtime($dir . 'css/dark.css'));
    wp_enqueue_script('dtgs-admin-design', $url . 'js/admin.js', ['jquery'], $version . (int) @filemtime($dir . 'js/admin.js'), true);
  }
}
