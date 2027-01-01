<?php

class SupsysticTables_Core_Module extends SupsysticTables_Core_BaseModule
{
  /**
   * @var SupsysticTables_Core_ModelsFactory
   */
  protected $modelsFactory;

  private $mainRequestRoute;

  private $mainRequestAction;

  private $mainRequestError = '';

  private $frontendMethods = [
    'ajax' => [
      'tables' => ['saveEditableFields', 'getPageRows', 'getColumnFilterData', 'saveEditableFieldsFile', 'deleteEditableFieldsFile', 'sendTableToEmail'],
      'woocommerce' => ['productsAddToCart'],
    ],
    'post' => [
      'importer' => ['import'],
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public function onInit()
  {
    parent::onInit();

    $path = dirname(dirname(dirname(dirname(__FILE__))));
    $url = plugins_url(basename($path));
    $config = $this->getEnvironment()->getConfig();

    $config->add('plugin_url', $url);
    $config->add('plugin_path', $path);

    $this->registerMainRequestHandler();
    $this->registerTwigFunctions();
    $this->update();

    // Runs after the plugin's own submenu items are registered (both use
    // the default admin_menu priority), so the whole list is gone by the
    // time WordPress renders the sidebar.
    add_action('admin_menu', [$this, 'removeDefaultSubMenu'], 999);
  }

  public function enquieAjaxUrl()
  {
    wp_localize_script('tables-core', 'ajax_obj', [
      'ajaxurl' => admin_url('admin-ajax.php'),
    ]);
    // The list of tables the plugin printed, see SupsysticTables_Tables_Module::addOriginKey()
    wp_add_inline_script('tables-core', 'if(Object.prototype.toString.call(window.stbTableKeys)!=="[object Object]")window.stbTableKeys={};', 'before');
  }

  public function addCommonPluginData()
  {
    $environment = $this->getEnvironment();

    $jsData = [
      'ajaxurl' => admin_url('admin-ajax.php'),
      'siteUrl' => get_bloginfo('wpurl') . '/',
      'pluginsUrl' => plugins_url(),
      'isAdmin' => is_admin(),
    ];
    if (is_admin()) {
      $jsData['isPro'] = $environment->isPro();
      $jsData['isWooCatalogEnabled'] = $environment->isWoo() && $environment->getModule('woocommerce') !== null;
      $jsData['isWooAdvanced'] = $environment->isPro();
      $jsData['isWooPro'] = $jsData['isWooCatalogEnabled'];
    }
    wp_localize_script('jquery', 'SDT_DATA', $jsData);
  }

  public function addFontsData()
  {
    $standardFontsList = [];
    $allFontsList = [];
    if ($this->getEnvironment()->isPro()) {
      $tablesModule = $this->getModule('tables');
      $standardFontsList = $tablesModule->getStandardFontsList();
      $allFontsList = $tablesModule->getFontsList();
    }
    wp_localize_script('tables-core', 'g_stbStandartFontsList', $standardFontsList);
    wp_localize_script('tables-core', 'g_stbAllFontsList', $allFontsList);
  }

  public function loadDataTablesNonces()
  {
    $userCanEdit = false;
    // No roles in the setting (or damaged data) means that only administrators get the token
    $alowedRoles = SupsysticTables_Core_BaseController::getAccessRoles();
    $current_user = wp_get_current_user();
    if ($alowedRoles && $current_user && is_array($current_user->roles)) {
      foreach ($current_user->roles as $role) {
        if (is_string($role) && in_array($role, $alowedRoles, true)) {
          $userCanEdit = true;
        }
      }
    }

    $environment = $this->getEnvironment();
    $path = $environment->getConfig()->get('plugin_url') . '/app/assets/js/dtgsnonce.js';
    if (is_admin() && (current_user_can('manage_options') || current_user_can('administrator') || $userCanEdit)) {
      $nonce = wp_create_nonce('dtgs_nonce');
      wp_register_script('dtgs_nonce', $path, [], '0.01', true);
      wp_enqueue_script('dtgs_nonce');
      wp_add_inline_script('dtgs_nonce', 'var DTGS_NONCE = "' . $nonce . '"');
    }
    if (!is_admin()) {
      $nonce = wp_create_nonce('dtgs_nonce_frontend');
      wp_register_script('dtgs_nonce_frontend', $path, [], '0.01', true);
      wp_add_inline_script('dtgs_nonce_frontend', 'var DTGS_NONCE_FRONTEND = "' . $nonce . '"');
      // Up to 1.18.2 every page of the site loaded it. It is for the tables, so it comes with them (see
      // SupsysticTables_Tables_Module::loadFrontendNonce()); on every page only with "Load tables by AJAX", where a
      // table can come after the page.
      $settings = get_option('supsystic_tbl_settings');
      if (is_array($settings) && !empty($settings['load_by_ajax_enabled'])) {
        wp_enqueue_script('dtgs_nonce_frontend');
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function afterUiLoaded(SupsysticTables_Ui_Module $ui)
  {
    parent::afterUiLoaded($ui);

    $environment = $this->getEnvironment();
    $cachingAllowed = $environment->isProd();
    $pluginVersion = $environment->getConfig()->get('plugin_version');
    $hookName = 'admin_enqueue_scripts';
    $dynamicHookName = is_admin() ? $hookName : 'wp_enqueue_scripts';

    /* jQuery */
    $ui->add($ui->createScript('jquery')->setHookName($dynamicHookName));

    $ui->add($ui->createScript('jquery-ui-dialog')->setHookName($hookName));

    $ui->add($ui->createScript('jquery-contextmenu')->setHookName($dynamicHookName)->setModuleSource($this, 'js/lib/jquery.contextMenu.min.js')->setVersion('2.6.4'));

    $ui->add($ui->createStyle('jquery-contextmenu')->setHookName($dynamicHookName)->setModuleSource($this, 'css/lib/jquery.contextMenu.min.css')->setVersion('2.6.4'));

    /* Core script with common functions in supsystic.Tables namespace */
    $ui->add($ui->createScript('tables-core')->setHookName($dynamicHookName)->setModuleSource($this, 'js/core.js')->addDependency('jquery')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-layout-3-cf6-i18n-h1-cfs2'));

    add_action('wp_enqueue_scripts', [$this, 'enquieAjaxUrl'], 999);
    add_action($dynamicHookName, [$this, 'addCommonPluginData'], 999);
    add_action($dynamicHookName, [$this, 'addFontsData'], 999);
    add_action($dynamicHookName, [$this, 'loadDataTablesNonces'], 1);


    $ui->add($ui->createStyle('supsystic-tables-base')->setHookName($hookName)->setModuleSource($this, 'css/base.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-shared-shell-8'));

    /* Tooltipster */
    $ui->add($ui->createStyle('tables-tooltipster')->setHookName($hookName)->setModuleSource($this, 'css/tooltipster.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion));

    $ui->add($ui->createScript('tables-tooltipster')->setHookName($hookName)->setModuleSource($this, 'js/jquery.tooltipster.min.js')->addDependency('jquery')->setCachingAllowed(true)->setVersion($pluginVersion));

    /* Chosen */
    $ui->add($ui->createStyle('tables-chosen')->setHookName($hookName)->setLocalSource('css/chosen.min.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-rtl-1'));

    $ui->add($ui->createScript('tables-chosen')->setHookName($hookName)->setLocalSource('js/plugins/chosen.jquery.min.js')->addDependency('jquery')->setCachingAllowed(true)->setVersion('1.4.2'));

    /* iCheck */
    $ui->add($ui->createScript('tables-iCheck')->setHookName($hookName)->setLocalSource('js/plugins/icheck.min.js')->addDependency('jquery')->setCachingAllowed(true)->setVersion('1.0.2'));

    /* Supsystic UI (its global box-sizing rules are kept off the WP admin menu and admin bar: plugins/.claude/fix/shared/suptablesui-global-box-sizing.md) */
    $ui->add($ui->createStyle('supTablesUI')->setHookName($hookName)->setLocalSource('css/libraries/supsystic/suptablesui.min.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-admin-chrome-1'));

    $ui->add($ui->createStyle('tables-ui-inputs')->setHookName($hookName)->setLocalSource('css/libraries/supsystic/inputs.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion));

    $ui->add($ui->createStyle('tables-ui-buttons')->setHookName($hookName)->setLocalSource('css/libraries/supsystic/buttons.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion));

    $ui->add($ui->createStyle('tables-ui-forms')->setHookName($hookName)->setLocalSource('css/libraries/supsystic/forms.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion));

    $ui->add($ui->createStyle('supsystic-font-awesome')->setHookName($hookName)->setLocalSource('css/libraries/fontawesome/font-awesome.min.css')->setCachingAllowed($cachingAllowed)->setVersion('4.7.0'));

    $ui->add($ui->createStyle('tables-ui-styles')->setHookName($hookName)->setLocalSource('css/supsystic-ui.css')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-rtl-1-gl2'));

    $ui->add($ui->createScript('tables-ui')->setHookName($hookName)->setLocalSource('js/supsystic.ui.js')->addDependency('jquery')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion . '-toggles-1'));

    // The Tables index uses its own native SSP list. Keep jqGrid available
    // only for legacy index screens in other modules that still require it.
    if ($environment->isAction('index') && !$environment->isModule('tables')) {
      $appAssetsPath = plugin_dir_path(dirname(dirname(dirname(__FILE__)))) . 'app/assets/';
      $locale = $environment->getLangCode2Letter();
      $locale = file_exists($appAssetsPath . 'js/i18n/grid.locale-' . $locale . '.js') ? $locale : 'en';

      $ui->add($ui->createStyle('jqgrid-css')->setHookName($hookName)->setLocalSource('css/libraries/jqGrid/ui.jqgrid.css')->setCachingAllowed($cachingAllowed)->setVersion('4.7.0'));
      $ui->add(
        $ui
          ->createScript('jquery-jqGrid-locale')
          ->setHookName($hookName)
          ->setLocalSource('js/i18n/grid.locale-' . $locale . '.js')
          ->addDependency('jquery')
          ->setCachingAllowed($cachingAllowed)
          ->setVersion($pluginVersion),
      );
      $ui->add($ui->createScript('jquery-jqGrid')->setHookName($hookName)->setLocalSource('js/libraries/jqGrid/jquery.jqGrid.min.js')->addDependency('jquery')->setCachingAllowed($cachingAllowed)->setVersion($pluginVersion));
    }
  }

  /**
   * Returns the models factory
   * @return SupsysticTables_Core_ModelsFactory
   */
  public function getModelsFactory()
  {
    if (!$this->modelsFactory) {
      $this->modelsFactory = new SupsysticTables_Core_ModelsFactory($this->getEnvironment());
    }

    return $this->modelsFactory;
  }

  /**
   * The plugin's own in-page sidebar (.supsystic-navigation) already
   * duplicates every link WordPress would otherwise render as the native
   * flyout submenu under our top-level menu icon, so drop that whole WP
   * submenu list instead of showing both.
   */
  public function removeDefaultSubMenu()
  {
    global $submenu;
    if (is_admin()) {
      unset($submenu[$this->getEnvironment()->getMenu()->getMenuSlug()]);
    }
  }

  /**
   * Parse all requests on backend and frontend.
   * @return mixed
   */
  public function parseMainRequest()
  {
    $request = $this->getRequest();
    $this->setMainRequestRoute($request->post->get('route'));
    $this->setMainRequestAction($request->post->get('action'));
  }

  public function setMainRequestRoute($route)
  {
    $this->mainRequestRoute = $route;
  }

  public function getMainRequestRoute()
  {
    return $this->mainRequestRoute;
  }

  public function setMainRequestAction($action)
  {
    $this->mainRequestAction = $action;
  }

  public function getMainRequestAction()
  {
    return $this->mainRequestAction;
  }

  public function getMainRequestError()
  {
    return $this->mainRequestError;
  }

  public function setMainRequestError($error)
  {
    $this->mainRequestError = $error;
  }

  public function getFrontendMethods($type = false)
  {
    if (!empty($type)) {
      return !empty($this->frontendMethods[$type]) ? $this->frontendMethods[$type] : false;
    }
    return $this->frontendMethods;
  }

  /**
   * Handles the ajax requests and returns the response.
   * @return mixed
   */
  public function handleAjaxRequest()
  {
    $this->handleMainRequest(true);
  }

  public function handlePostRequest()
  {
    $this->handleMainRequest();
  }

  private function handleMainRequest($isAjax = false)
  {
    $environment = $this->getEnvironment();
    $request = $this->getRequest();
    $route = $this->getMainRequestRoute();
    $isDebug = defined('WP_DEBUG') && WP_DEBUG;
    $isError = false;

    if (!is_array($route)) {
      $isError = true;
      $message = $environment->translate('Invalid route specified.');
      $this->throwHandleMainRequestError($message, $isAjax, $isDebug);
      return;
    }
    if (!array_key_exists('module', $route)) {
      $isError = true;
      $message = $environment->translate('Invalid route specified: missing "module" key.');
      $this->throwHandleMainRequestError($message, $isAjax, $isDebug);
      return;
    }
    $moduleName = sanitize_key($route['module']);
    $actionName = $isAjax ? 'indexAction' : '';

    if (array_key_exists('action', $route)) {
      $actionName = sanitize_key($route['action']) . 'Action';
    }

    $module = $environment->getModule($moduleName);

    if (!$module) {
      $isError = true;
      $message = sprintf($environment->translate('You are requested to the non-existing module "%s".'), $moduleName);
      $this->throwHandleMainRequestError($message, $isAjax, $isDebug);
      return;
    }
    if (!method_exists($module->getController(), $actionName)) {
      $isError = true;
      $message = sprintf($environment->translate('You are requested to the non-existing route: %s::%s'), $moduleName, $actionName);
      $this->throwHandleMainRequestError($message, $isAjax, $isDebug);
      return;
    }
    if ($isAjax && !$this->isFrontendRoute($route, 'ajax')) {
      // WordPress opens wp_ajax_ hooks to every logged-in user, so a route that is not a front-end one needs the plugin rights
      $controller = $module->getController();
      if (!method_exists($controller, '_currentUserCanUsePlugin') || !$controller->_currentUserCanUsePlugin()) {
        wp_send_json_error(['message' => $environment->translate('You are not allowed to do this.')], 403);
        return;
      }
    }
    if ($isAjax) {
      $request->headers->add('X_REQUESTED_WITH', 'XMLHttpRequest');
    }
    if ($isAjax || (!$isAjax && !$isError)) {
      return call_user_func_array([$module->getController(), $actionName], [$request]);
    }
  }

  /**
   * Is the route one of the front-end ones (the same exact match that registers them for visitors)?
   * @param array $route
   * @param string $type ajax|post
   * @return bool
   */
  private function isFrontendRoute($route, $type)
  {
    if (empty($this->frontendMethods[$type]) || !isset($route['module'], $route['action']) || !is_string($route['module']) || !is_string($route['action'])) {
      return false;
    }

    return isset($this->frontendMethods[$type][$route['module']]) && in_array($route['action'], $this->frontendMethods[$type][$route['module']], true);
  }

  private function throwHandleMainRequestError($message, $isAjax, $isDebug)
  {
    if ($isAjax) {
      wp_send_json_error(['message' => $message]);
    } else {
      if ($isDebug) {
        $this->setMainRequestError($message);
      }
    }
  }

  public function buildProUrl(array $parameters = [])
  {
    $config = $this->getEnvironment()->getConfig();
    $homepage = $config->get('plugin_homepage');
    $campaign = $config->get('campaign');

    if (!array_key_exists('utm_source', $parameters)) {
      $parameters['utm_source'] = 'plugin';
    }

    if (!array_key_exists('utm_campaign', $parameters)) {
      $parameters['utm_campaign'] = $campaign;
    }

    return $homepage . '?' . http_build_query($parameters);
  }
  public function getCdnUrl()
  {
    return '';
  }

  public function addPregReplaceFilter($input, $regexp, $replace)
  {
    return preg_replace($regexp, $replace, $input);
  }

  public function noticeMagicQuotes()
  {
    $message = sprintf(
      /* translators: 1: directive name, 2: opening link tag, 3: closing link tag */
      $this->getEnvironment()->translate('Your PHP configuration has enabled "%s" directive. This is deprecated directive and we are can not guarantee that the plugin will work properly. To turn off this directive check the %s tutorial %s.'),
      '<strong>magic_quotes_gpc</strong>',
      '<a href="http://php.net/manual/en/security.magicquotes.disabling.php" target="_blank">',
      '<sup><i class="fa fa-fw fa-external-link"></i></sup></a>',
    );

    echo wp_kses('<div class="error"><p>' . esc_html($message) . '</p></div>');
  }

  /**
   * Registers the ajax request handler
   */
  private function registerMainRequestHandler()
  {
    $this->parseMainRequest();
    $route = $this->getMainRequestRoute();
    $action = $this->getMainRequestAction();
    $config = $this->getEnvironment()->getConfig();
    $action_name = 'wp_ajax_' . $config['plugin_menu']['menu_slug'];
    $ajaxFrontendMethods = $this->getFrontendMethods('ajax');
    $postFrontendMethods = $this->getFrontendMethods('post');
    $isFrontendAjax = false;
    $isFrontendPost = false;

    // Ajax handler (for backend and frontend)
    if (is_array($route) && !empty($route) && !empty($ajaxFrontendMethods)) {
      foreach ($ajaxFrontendMethods as $module => $actions) {
        if (isset($route['module']) && $module == $route['module']) {
          if (isset($route['action']) && in_array($route['action'], $actions)) {
            $isFrontendAjax = true;
          }
        }
      }
    }
    if ($isFrontendAjax && !is_user_logged_in()) {
      $action_name = 'wp_ajax_nopriv_' . $config['plugin_menu']['menu_slug'];
    }
    add_action($action_name, [$this, 'handleAjaxRequest']);

    // Post handler (for frontend only)
    if ($action == $config['plugin_menu']['menu_slug'] && is_array($route) && !empty($route) && !empty($postFrontendMethods)) {
      foreach ($postFrontendMethods as $module => $actions) {
        if (isset($route['module']) && $module == $route['module']) {
          if (isset($route['action']) && in_array($route['action'], $actions)) {
            $isFrontendPost = true;
          }
        }
      }
    }
    if (!is_admin() && $isFrontendPost) {
      add_action('init', [$this, 'handlePostRequest']);
    }
  }

  /**
   * Updates the plugin database if it is needed.
   */
  private function update()
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();

    $this->ensureTablesSchema();

    $optionName = $config->get('hooks_prefix') . 'plugin_version';
    $currentVersion = $config->get('plugin_version');
    $oldVersion = get_option($optionName);

    if (version_compare($oldVersion, $currentVersion) === -1) {
      if ($oldVersion !== false) {
        // Existing site updating, not a fresh install - skip the one-time
        // Overview landing of a new install (see SupsysticTables::resolveDefaultModule()).
        update_option('supsystic_tbl_default_page_visited', 1);
      }

      $this->cleanTablesCache();
      // Elementor keeps the markup of its accordion, tabs and some other widgets for a day, tables in them included: an old
      // table has no mark of the printed tables (see SupsysticTables_Tables_Module::addOriginKey())
      delete_post_meta_by_key('_elementor_element_cache');
      update_option($optionName, $currentVersion);
    }

    $this->fixTables();

    $revision = [
      'current' => (int) $config->get('revision'),
      'installed' => (int) get_option($config->get('revision_key'), -1),
    ];

    if ($revision['current'] <= $revision['installed']) {
      return;
    }

    $this->makeDbUpdate($revision);
  }

  /**
   * One-time repairs of the plugin's database tables (option supsystic_tbl_db_fixes), in the admin or cron only:
   * - B138: tables made on a server with explicit_defaults_for_timestamp OFF (MySQL 5.7, MariaDB before 10.10) got
   *   "ON UPDATE CURRENT_TIMESTAMP" on created_at, so every save changed the creation time. It is taken off; the
   *   times already changed can not be brought back.
   * - B135: tables of old installs in utf8 (3 bytes) go to utf8mb4 when WordPress itself uses it, the way WordPress
   *   converts its own tables (maybe_convert_table_to_utf8mb4() converts only utf8 tables, never latin1 or others).
   *   Tables of 50 MB and more stay as they are: the text that does not fit is kept as HTML entities instead
   *   (SupsysticTables_Tables_Model_Tables::fitToColumn()).
   */
  private function fixTables()
  {
    if (!(is_admin() || wp_doing_cron())) {
      return;
    }
    global $wpdb;
    $dbPrefix = $this->getEnvironment()->getConfig()->get('db_prefix');
    $prefix = $wpdb->prefix . $dbPrefix;

    // B110: database tables made from now on print their values as text; the ones made before keep their output
    if (get_option($dbPrefix . 'db_text_from_id', false) === false) {
      $maxId = (int) $wpdb->get_var('SELECT MAX(id) FROM `' . esc_sql($prefix . 'tables') . '`');
      add_option($dbPrefix . 'db_text_from_id', $maxId + 1);
    }

    $option = $dbPrefix . 'db_fixes';
    if ((int) get_option($option, 0) >= 1) {
      return;
    }
    update_option($option, 1);
    $suppress = $wpdb->suppress_errors(true);

    $tablesTable = $prefix . 'tables';
    $create = $wpdb->get_row('SHOW CREATE TABLE `' . esc_sql($tablesTable) . '`', ARRAY_N);
    if (is_array($create) && isset($create[1]) && preg_match('/`created_at`[^\n]*on update/i', $create[1])) {
      $wpdb->query('ALTER TABLE `' . esc_sql($tablesTable) . '` MODIFY `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    if ($wpdb->charset === 'utf8mb4') {
      if (!function_exists('maybe_convert_table_to_utf8mb4')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      }
      $tables = $wpdb->get_results($wpdb->prepare('SELECT TABLE_NAME AS name, DATA_LENGTH + INDEX_LENGTH AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like($prefix) . '%'));
      foreach ((array) $tables as $table) {
        if ((int) $table->size < 50 * MB_IN_BYTES && function_exists('maybe_convert_table_to_utf8mb4')) {
          maybe_convert_table_to_utf8mb4($table->name);
        }
      }
    }

    $wpdb->suppress_errors($suppress);
  }

  private function makeDbUpdate($revision)
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();

    /** @var SupsysticTables_Core_Model_Core $core */
    $core = $this->getModelsFactory()->get('core');
    $updatesPath = $this->getLocation() . '/updates';

    for ($i = $revision['installed']; $i <= $revision['current']; $i++) {
      $file = $updatesPath . '/rev-' . $i . '.sql';

      if (!file_exists($file)) {
        continue;
      }

      try {
        $core->updateFromFile($file);
      } catch (Throwable $e) {
        if (!$environment->isPluginPage()) {
          return;
        }

        wp_die(sprintf('Failed to update plugin database. Reason: %s', esc_html($e->getMessage())));
      }
    }

    update_option($config->get('revision_key'), $revision['current']);
  }

  private function ensureTablesSchema()
  {
    $schemaOption = $this->getEnvironment()->getConfig()->get('db_prefix') . 'tables_schema_version';
    if ((int) get_option($schemaOption, 0) >= SupsysticTables::TABLES_SCHEMA_VERSION) {
      return;
    }

    if (!function_exists('dbDelta')) {
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }

    $this->ensureTablesSchemaForCurrentBlog();
  }

  private function ensureTablesSchemaForCurrentBlog()
  {
    global $wpdb;

    /** @var SupsysticTables_Core_Model_Core $core */
    $core = $this->getModelsFactory()->get('core');
    $dbPrefix = $this->getEnvironment()->getConfig()->get('db_prefix');
    $tablesTable = $wpdb->prefix . $dbPrefix . 'tables';
    $wooColumnsTable = $wpdb->prefix . $dbPrefix . 'woo_columns';
    $schemaOption = $dbPrefix . 'tables_schema_version';

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tablesTable))) !== $tablesTable) {
      return;
    }

    $columns = $wpdb->get_col("DESC {$tablesTable}", 0);
    if ((int) get_option($schemaOption) >= 2 && is_array($columns) && in_array('table_type', $columns, true) && in_array('woo_settings', $columns, true)) {
      return;
    }

    $charsetCollate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $wooColumnsTable (
      `id` INT(11) NOT NULL AUTO_INCREMENT,
      `columns_name` VARCHAR(128) NULL DEFAULT NULL,
      `columns_nice_name` VARCHAR(128) NULL DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) $charsetCollate";
    $core->delta($sql);

    if (is_array($columns) && !in_array('table_type', $columns, true)) {
      $core->safeQuery("ALTER TABLE {$tablesTable} ADD COLUMN `table_type` VARCHAR(64) NOT NULL DEFAULT 'default' AFTER `title`");
      $columns[] = 'table_type';
    }
    if (is_array($columns) && !in_array('woo_settings', $columns, true)) {
      $core->safeQuery("ALTER TABLE {$tablesTable} ADD COLUMN `woo_settings` TEXT NULL AFTER `settings`");
      $columns[] = 'woo_settings';
    }

    if (is_array($columns) && in_array('table_type', $columns, true) && in_array('woo_settings', $columns, true)) {
      $core->safeQuery(
        "UPDATE {$tablesTable}
         SET `table_type` = 'woo_product_table'
         WHERE `table_type` = 'default'
           AND `woo_settings` IS NOT NULL
           AND `woo_settings` LIKE '%s:6:\"enable\";s:2:\"on\"%'"
      );
    }

    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wooColumnsTable}") > 0) {
      update_option($dbPrefix . 'woo_schema_version', 1);
      update_option($schemaOption, 2);
      return;
    }

    $wooColumns = [
      ['id', 'ID'],
      ['product_title', 'Name'],
      ['sku', 'SKU'],
      ['thumbnail', 'Thumbnail'],
      ['categories', 'Categories'],
      ['price', 'Price'],
      ['attribute', 'Attribute'],
      ['description', 'Summary'],
      ['add_to_cart', 'Buy'],
      ['reviews', 'Reviews'],
      ['date', 'Date'],
    ];

    foreach ($wooColumns as $wooColumn) {
      $wpdb->insert(
        $wooColumnsTable,
        [
          'columns_name' => $wooColumn[0],
          'columns_nice_name' => $wooColumn[1],
        ],
        ['%s', '%s'],
      );
    }

    update_option($dbPrefix . 'woo_schema_version', 1);
    update_option($schemaOption, 2);
  }

  public function getPluginDirectoryUrl($path)
  {
    return plugin_dir_url($this->getEnvironment()->getPluginPath() . '/index.php') . '/' . $path;
  }

  private function registerTwigFunctions()
  {
    $twig = $this->getEnvironment()->getTwig();

    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('plugin_directory_url', [$this, 'getPluginDirectoryUrl']));
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('build_pro_url', [$this, 'buildProUrl']));
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('translate', [$this, 'translate']));
    // The texts a site owner may write in the table settings (Woo labels, the texts of the table controls): their own
    // text as it is; empty or our stock English default = '' (the template then shows our translation)
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('user_text', [$this, 'userText']));
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('language_override', [$this, 'languageOverride']));
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('woo_column_name', [$this, 'wooColumnName']));
    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('woo_columns_config', [$this, 'wooColumnsConfig']));
    if (function_exists('dump') && $this->getEnvironment()->isDev()) {
      $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('dump', 'dump'));
    }
    if (function_exists('preg_replace')) {
      $twig->addFilter(new Twig_SupTwgDtgs_SimpleFilter('preg_replace', [$this, 'addPregReplaceFilter']));
    }
    $config = $this->getEnvironment()->getConfig();
    $twig->addGlobal('DTGS_PLUGIN_URL', DTGS_PLUGIN_URL);
    $twig->addGlobal('DTGS_PLUGIN_VERSION', $config->get('plugin_version'));
    $twig->addGlobal('DTGS_PLUGIN_NAME', $config->get('plugin_name'));
    global $current_user;
    if ($current_user):
      $twig->addGlobal('DTGS_USER_NAME', $current_user->user_firstname . ' ' . $current_user->user_lastname);
      $twig->addGlobal('DTGS_USER_EMAIL', $current_user->user_email);
    endif;
    $twig->addGlobal('DTGS_WEBSITE', get_bloginfo('url'));
    $twig->addGlobal('_wpnonce', wp_create_nonce('supsystic-tables'));
  }

  /**
   * A text the site owner may write in the settings: '' when it is empty or one of our stock English defaults (a table
   * saved with the default kept), else the owner's own text exactly as written.
   * @param mixed $value
   * @param string ...$stock
   * @return string
   */
  public function userText($value, ...$stock)
  {
    $text = is_scalar($value) ? trim((string) $value) : '';
    if ($text === '') {
      return '';
    }
    foreach ($stock as $default) {
      if ($text === trim((string) $default)) {
        return '';
      }
    }
    return (string) $value;
  }

  /**
   * The texts of a table's controls the owner wrote (Settings › Language and the Woo labels): a stock English default
   * kept there counts as not written, so the table shows the texts of its language instead. English: as they are.
   * @param mixed $override key => text (emptyTable, info, lengthMenu, search…)
   * @return array
   */
  public function languageOverride($override)
  {
    $override = is_array($override) ? $override : [];
    $locale = class_exists('SupsysticTablesI18n') ? SupsysticTablesI18n::locale() : (string) determine_locale();
    if (strtolower((string) strtok($locale, '_')) === 'en') {
      return $override;
    }
    $stock = [
      'emptyTable' => ['No data available in table'],
      'info' => ['Showing _START_ to _END_ of _TOTAL_ entries'],
      'infoEmpty' => ['Showing 0 to 0 of 0 entries'],
      'infoFiltered' => ['(filtered from _MAX_ total entries)'],
      'lengthMenu' => ['Show _MENU_ entries'],
      'search' => ['Search:', 'Search'],
      'previous' => ['Previous'],
      'next' => ['Next'],
      'zeroRecords' => ['No matching records are found', 'No matching records found'],
      'exportLabel' => ['Save as'],
    ];
    foreach ($stock as $key => $defaults) {
      if (isset($override[$key]) && is_scalar($override[$key]) && $this->userText($override[$key], ...$defaults) === '') {
        $override[$key] = '';
      }
    }
    return $override;
  }

  /**
   * A WooCommerce column name: one of the stock names the plugin ships (Name, Price, Buy…) in the plugin's language,
   * anything else (a name the owner wrote) as it is
   * @param mixed $name
   * @return string
   */
  public function wooColumnName($name)
  {
    $name = is_scalar($name) ? (string) $name : '';
    $stock = [
      'ID' => __('ID', 'data-tables-generator-by-supsystic'),
      'Name' => __('Name', 'data-tables-generator-by-supsystic'),
      'SKU' => __('SKU', 'data-tables-generator-by-supsystic'),
      'Thumbnail' => __('Thumbnail', 'data-tables-generator-by-supsystic'),
      'Categories' => __('Categories', 'data-tables-generator-by-supsystic'),
      'Price' => __('Price', 'data-tables-generator-by-supsystic'),
      'Attribute' => __('Attribute', 'data-tables-generator-by-supsystic'),
      'Summary' => _x('Summary', 'WooCommerce column: the short description of a product', 'data-tables-generator-by-supsystic'),
      'Buy' => __('Buy', 'data-tables-generator-by-supsystic'),
      'Reviews' => __('Reviews', 'data-tables-generator-by-supsystic'),
      'Date' => __('Date', 'data-tables-generator-by-supsystic'),
    ];
    return isset($stock[trim($name)]) ? $stock[trim($name)] : $name;
  }

  /**
   * The columns of a WooCommerce product table (the saved JSON) for the site: a stock column name with no display
   * name of the owner's is shown in the plugin's language. Only what is printed changes.
   * @param mixed $order JSON string or array
   * @return string JSON
   */
  public function wooColumnsConfig($order)
  {
    $columns = is_array($order) ? $order : json_decode((string) $order, true);
    if (!is_array($columns)) {
      return is_string($order) ? $order : '';
    }
    foreach ($columns as $i => $column) {
      if (!is_array($column)) {
        continue;
      }
      // the label the site shows (tables.view.woo.pro.js getWooConfiguredColumnLabel): the shown display name, else
      // original_name, else the display name, else the header. Only the stock names are translated.
      $ownName = !empty($column['show_display_name']) && isset($column['display_name']) && trim((string) $column['display_name']) !== '';
      if ($ownName) {
        continue;
      }
      foreach (['original_name', 'name'] as $key) {
        if (isset($column[$key]) && is_scalar($column[$key])) {
          $columns[$i][$key] = $this->wooColumnName($column[$key]);
        }
      }
    }
    return (string) wp_json_encode($columns);
  }

  private function cleanTablesCache()
  {
    $cachePath = $this->getConfig()->get('plugin_cache_tables');
    if ($cachePath) {
      array_map('unlink', glob("$cachePath/*"));
    }
  }
}
