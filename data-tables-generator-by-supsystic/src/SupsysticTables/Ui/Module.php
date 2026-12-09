<?php

class SupsysticTables_Ui_Module extends SupsysticTables_Core_BaseModule
{
  /** @var  SupsysticTables_Ui_AssetInterface[] */
  private $assets;

  /** @var array Values for scripts that were not registered yet: [handle => [object name => data]] */
  private $pendingLocalizations = [];

  /**
   * {@inheritdoc}
   */
  public function onInit()
  {
    parent::onInit();

    $this->assets = [];
  }

  /**
   * {@inheritdoc}
   */
  public function afterModulesLoaded()
  {
    parent::afterModulesLoaded();
    $this->loadAssets();
  }

  /**
   * Returns Assets.
   * @return SupsysticTables_Ui_AssetInterface[]
   */
  public function getAssets()
  {
    return $this->assets;
  }

  /**
   * Sets Assets.
   * @param SupsysticTables_Ui_AssetInterface[] $assets
   */
  public function setAssets(array $assets)
  {
    if (count($assets) === 0) {
      $this->assets = [];
    }

    foreach ($assets as $asset) {
      $this->add($asset);
    }
  }

  /**
   * Adds the asset to the queue.
   * @param SupsysticTables_Ui_AssetInterface $asset
   * @return SupsysticTables_Ui_Module
   */
  public function add(SupsysticTables_Ui_AssetInterface $asset)
  {
    $this->assets[] = $asset;

    return $this;
  }

  /**
   * Creates new asset.
   * @param string $type Asset type (script or style)
   * @param string|null $handle Asset handle
   * @return SupsysticTables_Ui_AssetInterface|SupsysticTables_Ui_Asset
   */
  public function create($type, $handle = null)
  {
    $types = ['script', 'style'];

    if (!in_array($type, $types, true)) {
      throw new InvalidArgumentException(sprintf('Invalid asset type "%s". Type must be one of this: %s', $type, implode(', ', $types)));
    }

    $className = 'SupsysticTables_Ui_Style';
    if ($type === 'script') {
      $className = 'SupsysticTables_Ui_Script';
    }

    /** @var SupsysticTables_Ui_Asset $asset */
    $asset = new $className();

    if ($handle) {
      $asset->setHandle($handle);
    }

    return $asset;
  }

  /**
   * Creates new script.
   * @param string|null $handle Script handle
   * @return SupsysticTables_Ui_AssetInterface|SupsysticTables_Ui_Asset
   */
  public function createScript($handle = null)
  {
    return $this->create('script', $handle);
  }

  /**
   * Creates new style.
   * @param string|null $handle Style handle
   * @return SupsysticTables_Ui_AssetInterface|SupsysticTables_Ui_Asset
   */
  public function createStyle($handle = null)
  {
    return $this->create('style', $handle);
  }

  /**
   * Loads the assets
   */
  public function loadAssets()
  {
    if (count($this->assets) === 0) {
      return;
    }

    // See the matching comment in SupsysticTables_Tables_Module::loadDataTables():
    // the Elementor widget and Gutenberg block need this plugin's display
    // assets on admin pages that aren't the plugin's own (Elementor's editor,
    // the post/widgets/site editor screens), which this isPluginPage() gate
    // would otherwise skip entirely.
    $isPluginPage = $this->getEnvironment()->isPluginPage() || apply_filters('supsystic_tables_force_load_display_assets', false);
    foreach ($this->assets as $asset) {
      if ('admin_enqueue_scripts' !== $asset->getHookName() || $isPluginPage) {
        $asset->register();
      }
    }
  }

  /**
   * wp_localize_script() for values made while a table is printed. A block theme prints the content before wp_head, so the
   * plugin's scripts are not registered yet then (they are on wp_enqueue_scripts) and WordPress drops the values: the
   * editable fields never started (B153). Such values are kept and added once the script is registered. A classic theme
   * registers the scripts before the content: nothing changes there.
   * @param string $handle
   * @param string $objectName
   * @param array $data
   * @return bool
   */
  public function localizeScript($handle, $objectName, $data)
  {
    if (wp_script_is($handle, 'registered')) {
      return wp_localize_script($handle, $objectName, $data);
    }
    if (!$this->pendingLocalizations) {
      // After the scripts are registered (priority 10), before the head and footer scripts are printed
      add_action('wp_enqueue_scripts', [$this, 'addPendingLocalizations'], PHP_INT_MAX);
      add_action('wp_footer', [$this, 'addPendingLocalizations'], 19);
    }
    // A later value of the same name replaces the earlier one, as the later "var" of repeated wp_localize_script() calls does
    $this->pendingLocalizations[$handle][$objectName] = $data;

    return true;
  }

  /**
   * Adds the kept values to their scripts that are registered now.
   */
  public function addPendingLocalizations()
  {
    foreach ($this->pendingLocalizations as $handle => $objects) {
      if (!wp_script_is($handle, 'registered')) {
        continue;
      }
      foreach ($objects as $objectName => $data) {
        wp_localize_script($handle, $objectName, $data);
      }
      unset($this->pendingLocalizations[$handle]);
    }
  }

  /**
   * Checks is user logged in
   */
  public function getCurrentUserInfo()
  {
    if (!function_exists('wp_get_current_user')) {
      $this->loadPlugins();
    }
    return wp_get_current_user();
  }
  public function isUserLoggedIn()
  {
    if (!function_exists('wp_get_current_user') || !function_exists('is_user_logged_in')) {
      $this->loadPlugins();
    }
    return is_user_logged_in();
  }

  public function loadPlugins()
  {
    // require_once(ABSPATH. 'wp-includes/pluggable.php');
  }
}
