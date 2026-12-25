<?php

class SupsysticTables_Tables_Controller extends SupsysticTables_Core_BaseController
{
  /**
   * Shows the list of the tables.
   * @return RscDtgs_Http_Response
   */
  public function indexAction()
  {
    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();
      $page = 1;
      $perPage = 20;
      $sort = 'id';
      $dir = 'desc';
      $model = $this->getModel('tables');
      $recordsTotal = $model->getTablesCount();
      $tables = $model->getListTbl([
        'orderBy' => $sort,
        'sortOrder' => $dir,
        'rowsLimit' => $perPage,
        'limitStart' => 0,
        'search' => [],
      ]);
      return $this->response('@tables/index.twig', [
        'tables' => $this->prepareAdminListRows($tables),
        'recordsTotal' => $recordsTotal,
        'page' => $page,
        'perPage' => $perPage,
        'sort' => $sort,
        'dir' => $dir,
      ]);
    } catch (Throwable $e) {
      return $this->response('error.twig', ['exception' => $e]);
    }
  }

  /**
   * Validate and creates the new table.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function createAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $title = sanitize_text_field(trim($request->post->get('title')));
    $rowsCount = max(1, (int) $request->post->get('rows'));
    $colsCount = max(1, (int) $request->post->get('cols'));
    $tableType = $this->normalizeWizardValue($request->post->get('table_type'), ['data', 'woocommerce', 'pricing', 'comparison'], 'data');
    $sourceType = $this->normalizeWizardValue($request->post->get('source_type'), ['manual', 'woocommerce', 'csv_excel', 'google_sheets', 'sql_query'], 'manual');
    $updateMode = $this->normalizeWizardValue($request->post->get('update_mode'), ['manual', 'auto'], 'manual');
    $designMode = $this->normalizeWizardValue($request->post->get('design_mode'), ['default', 'custom', 'templates'], 'default');
    $wooAvailable = class_exists('WooCommerce');

    if ($tableType === 'woocommerce' && !$wooAvailable) {
      $tableType = 'data';
      $sourceType = 'manual';
    }

    if ($tableType === 'woocommerce') {
      $sourceType = 'woocommerce';
      $rowsCount = 1;
      $colsCount = 1;
    }

    if ($tableType === 'pricing' || $tableType === 'comparison') {
      $sourceType = 'manual';
      $rowsCount = $tableType === 'pricing' ? max(3, $rowsCount) : max(4, $rowsCount);
      $colsCount = $tableType === 'pricing' ? max(3, $colsCount) : max(4, $colsCount);
    }

    if ($updateMode === 'auto' && !$this->getEnvironment()->isPro()) {
      $updateMode = 'manual';
    }

    if ($designMode === 'templates' && !$this->getEnvironment()->isPro()) {
      $designMode = 'default';
    }
    if (in_array($sourceType, ['google_sheets', 'sql_query'], true) && !$this->getEnvironment()->isPro()) {
      $sourceType = 'manual';
    }
    $dbTableType = $this->getDbTableTypeFromWizard($tableType);

    try {
      if (!$this->isValidTitle($title)) {
        return $this->ajaxError($this->translate('Title can\'t be empty or more than 255 characters'));
      }
      $this->getEnvironment()->getModule('tables')->setIniLimits();
      // Add base settings
      $settings = [
        'tableType' => $dbTableType,
        'sourceType' => $sourceType,
        'updateMode' => $updateMode,
        'designMode' => $designMode,
        'builderPlaceholder' => in_array($tableType, ['pricing', 'comparison'], true),
      ];
      $tableData = ['title' => $title, 'table_type' => $dbTableType, 'settings' => serialize($settings)];

      if ($tableType === 'woocommerce') {
        $tableData['woo_settings'] = serialize([
          'woocommerce' => [
            'enable' => 'on',
            'thumbnail_size' => 'thumbnail',
            'productids' => '',
            'order' => '',
          ],
        ]);
      }

      $tableId = $this->getModel('tables')->add($tableData);

      if ($tableId) {
        $rows = [];

        for ($i = 0; $i < $rowsCount; $i++) {
          array_push($rows, ['cells' => []]);
          for ($j = 0; $j < $colsCount; $j++) {
            array_push($rows[$i]['cells'], [
              'data' => '',
              'calculatedValue' => '',
              'hidden' => '',
              'type' => 'text',
              'formatType' => '',
              'meta' => [],
            ]);
          }
        }
        // Save an empty table's rows to prevent error when the Data Tables script will be executed
        $this->getModel('tables')->setRows($tableId, $rows);
      }
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }

    return $this->ajaxSuccess(['url' => $this->generateUrl('tables', 'view', ['id' => $tableId, 'nonce' => wp_create_nonce('dtgs_nonce')])]);
  }

  /**
   * Removes the table.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function removeAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $id = $this->isAjax() ? $request->post->get('id') : $request->query->get('id');

    try {
      $ids = is_array($id) ? $id : [$id];
      foreach ($ids as $i => $id) {
        $this->getModel('tables')->removeById($id);
      }
    } catch (Throwable $e) {
      if ($this->isAjax()) {
        return $this->ajaxError($e->getMessage());
      }

      return $this->response('error.twig', ['exception' => $e]);
    }

    if ($this->isAjax()) {
      return $this->ajaxSuccess();
    }

    return $this->redirect($this->generateUrl('tables'));
  }

  /**
   * Show the table settings, editor, etc.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function viewAction(RscDtgs_Http_Request $request)
  {
    $this->getEnvironment()->getModule('tables')->setIniLimits();

    /** @var SupsysticTables_Tables_Model_Languages $languages */
    $languages = $this->getModel('languages', 'tables');

    try {
      add_action('admin_enqueue_scripts', function () {
        wp_enqueue_media();
      });
      $id = $request->query->get('id');
      $table = $this->getModel('tables')->getById($id);
    } catch (Throwable $e) {
      return $this->response('error.twig', ['exception' => $e]);
    }
    if ($table && $table->table_type === 'pricing_table') {
      return $this->getEnvironment()->getModule('pricing')->getController()->viewAction($request);
    }
    $table->settings['features']['after_table_loaded_code'] = $this->getModel('tables')->getAfterLoadedCode($table->settings);
    if (is_array($table->settings) && !isset($table->settings['source']['dbValuesAsText'])) {
      // The editor shows the state the page uses (see isDbValuesAsText())
      $table->settings['source']['dbValuesAsText'] = $this->getModel('tables')->isDbValuesAsText($id, $table->settings) ? 'on' : 'off';
    }
    $table->canEditScript = current_user_can('unfiltered_html');

    $settings = get_option($this->getConfig()->get('db_prefix') . 'settings');
    $contactForm = $this->getEnvironment()->getModule('contactForm');
    $contactFormIsInstalled = $contactForm->isInstalled() ? true : false;
    $contactFormList = $contactFormIsInstalled && method_exists($contactForm->getModel(), 'getAllForms') ? $contactForm->getModel()->getAllForms() : [];
    return $this->response('@tables/view.twig', [
      'table' => $table,
      'proGuard' => $this->getModel('proGuard', 'tables')->getWarning($table),
      'wooAvailable' => class_exists('WooCommerce'),
      'attributes' => [
        'cols' => $request->query->get('cols', 5),
        'rows' => $request->query->get('rows', 5),
        'new' => $request->query->get('new', 0),
      ],
      'translations' => $languages->getSelectableTranslations(),
      'settings' => $settings,
      'contact_form' => [
        'install_link' => admin_url('plugin-install.php?s=contact+form+by+supsystic&tab=search&type=term'),
        'create_link' => $contactFormIsInstalled ? $contactForm->findModule('options')->getTabUrl('forms_add_new') : '',
        'is_installed' => $contactFormIsInstalled,
        'forms_list' => $contactFormList,
        'pages_list' => $contactFormIsInstalled ? $this->getPagesListForSelect() : [],
      ],
    ]);
  }

  public function getPagesListForSelect()
  {
    global $wpdb;
    // We are not using wp methods here - as list can be very large - and it can take too much memory
    $allPagesForSelect = [];
    $allPages = $wpdb->get_results("SELECT ID, post_title FROM $wpdb->posts WHERE post_type IN ('page', 'post') AND post_status IN ('publish','draft') ORDER BY post_title ", ARRAY_A);
    $allPagesForSelect[home_url()] = $this->getEnvironment()->translate('Main Home Page');
    if (!empty($allPages)) {
      foreach ($allPages as $p) {
        $allPagesForSelect[get_permalink($p['ID'])] = $p['post_title'];
      }
    }
    return $allPagesForSelect;
  }

  /**
   * Renames the table.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function renameAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $id = $request->post->get('id');
    $title = sanitize_text_field(trim($request->post->get('title')));

    try {
      $this->getModel('tables')->set($id, [
        'title' => $title,
      ]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }

    return $this->ajaxSuccess();
  }

  /**
   * Get Data for AJAX paging.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function getPageRowsAction(RscDtgs_Http_Request $request)
  {
    $id = (int) $request->post->get('id');
    // The front-end nonce is printed on every page, so it only guards against CSRF. Visitors also need the nonce
    // bound to this table, which is printed only where the table itself is rendered.
    if (!$this->_checkNonce($request) && !($this->_checkNonceFrontend($request) && $this->getEnvironment()->getModule('tables')->verifyRowsNonce($request->post->get('rowsNonce'), $id))) {
      die();
    }
    $tables = $this->getModel('tables');

    try {
      $table = $tables->getById($id);
      $this->getEnvironment()->getModule('tables')->setIniLimits();
      $start = $request->post->get('start');
      $length = $request->post->get('length');
      $searchAll = $request->post->get('search');
      if (!is_array($searchAll)) {
        $searchAll = ['value' => ''];
      }
      $columns = $request->post->get('columns');
      $searchParams = $request->post->get('searchParams');
      $searchValue = $request->post->get('searchValue');
      if (isset($searchValue) && $searchValue != '') {
        $searchAll['value'] = $searchValue;
      }
      $searchCols = [];
      if (isset($table->settings['autoIndex']) && $table->settings['autoIndex'] == 'new' && $this->getEnvironment()->isPro() && isset($table->settings['source']) && isset($table->settings['source']['database']) && $table->settings['source']['database'] == 'on') {
        $columns = array_slice($columns, 1);
      }
      if (!empty($columns)) {
        foreach ($columns as $j => $column) {
          if (isset($column['search']) && isset($column['search']['value'])) {
            $search = $column['search']['value'];
            if ($search != '') {
              $list = explode('|', $search);
              if (!in_array('', $list)) {
                $searchCols[$j] = $list;
              }
            }
          }
        }
      }
      $order = $request->post->get('order');
      $orderCol = isset($order[0]) && isset($order[0]['column']) ? $order[0]['column'] : false;
      $orderAsc = isset($order[0]) && isset($order[0]['dir']) && $order[0]['dir'] == 'asc';
      $header = (int) $request->post->get('header');
      $footer = (int) $request->post->get('footer');

      if ($this->isWooCatalogTable($table)) {
        $rows = $this->getEnvironment()->getModule('woocommerce')->getController()->getRowsByPart(
          $id,
          $table->settings,
          $start,
          $length,
          $searchAll['value'] == '' ? false : $searchAll['value'],
          $searchCols,
          $orderCol,
          $orderAsc,
          $searchParams
        );
      } elseif ($this->getEnvironment()->isPro() && isset($table->settings['source']) && isset($table->settings['source']['database']) && $table->settings['source']['database'] == 'on') {
        $core = $this->getEnvironment()->getModule('core');
        $dbTableModel = $core->getModelsFactory()->get('DBTables', 'tables');
        $table->settings['source']['dbValuesAsText'] = $this->getModel('tables')->isDbValuesAsText($id, $table->settings) ? 'on' : 'off';
        $rows = $dbTableModel->getRowsByPart($table->settings, $orderCol, $orderAsc, $start, $length, $searchAll['value'] == '' ? false : $searchAll['value'], $searchCols, $searchParams);
      } else {
        $rows = $tables->getRowsByPart($id, $searchAll['value'] == '' ? false : $searchAll['value'], $searchCols, $orderCol, $orderAsc, $start, $length, $header, $footer, $searchParams, $table, $this->getRowFilter($request, $table));
      }
      $table->rows = $rows['data'];
      $module = $this->getEnvironment()->getModule('tables');
      $module->setIniLimits();
      $module->setDataForPage($table);

      return $this->ajaxSuccess(['draw' => $request->post->get('draw'), 'recordsTotal' => $rows['recordsTotal'], 'recordsFiltered' => $rows['recordsFiltered'], 'rows' => $module->render($id)]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Takes the cells of a row and says if the row stays. PRO fills it in for its column filters.
   * @param RscDtgs_Http_Request $request
   * @param object $table
   * @return callable|null
   */
  protected function getRowFilter(RscDtgs_Http_Request $request, $table)
  {
    return null;
  }

  /**
   * Returns the table columns.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function getColumnsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');

    try {
      return $this->ajaxSuccess(['columns' => $tables->getColumns($id)]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Updates the table columns.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function updateColumnsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');
    $columns = $request->post->get('columns');

    try {
      if (!is_array($columns)) {
        throw new InvalidArgumentException($this->translate('Columns must be an array.'));
      }
      $tables->setColumns($id, $columns);
    } catch (Throwable $e) {
      return $this->ajaxError(sprintf($this->translate('Failed to save table columns: %s'), $e->getMessage()));
    }

    return $this->ajaxSuccess();
  }

  /**
   * Returns count of table rows.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function getCountRowsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();

      return $this->ajaxSuccess([
        'countRows' => $tables->getCountRows($id),
      ]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Returns the table rows.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function getRowsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');
    $limit = $request->post->get('limit');
    $offset = $request->post->get('offset');

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();

      return $this->ajaxSuccess([
        'rows' => $tables->getRows($id, isset($limit) ? $limit : 0, 'ASC', isset($offset) ? $offset : 0),
      ]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Returns just the real row ids for a range of rows, in the same order as
   * getRowsAction(). Used by the paginated editor to learn which row id
   * belongs to which position on a page, so that page can later be saved
   * on its own via updatePageRowsAction() without resaving the whole table.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function getRowIdsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');
    $limit = $request->post->get('limit');
    $offset = $request->post->get('offset');

    try {
      return $this->ajaxSuccess([
        'ids' => $tables->getRowIds($id, isset($limit) ? $limit : 0, isset($offset) ? $offset : 0),
      ]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Saves just one page of rows (identified by their real row id) without
   * touching the rest of the table. Used by the "Save only this page"
   * pagination-save algorithm, as a lighter alternative to resaving/replacing
   * the whole table through updateRowsAction().
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function updatePageRowsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');
    if ($this->isAutoSyncedTable($id)) {
      return $this->ajaxSuccess(['skipped' => 'source']);
    }
    $rowsData = $request->post->get('rows');
    $rows = $this->prepareData($rowsData);

    if (null === $rows || !is_array($rows)) {
      $message = $this->translate('Can\'t decode table rows from JSON.');
      if (function_exists('json_last_error')) {
        $message .= sprintf(/* translators: %d: JSON error code */ $this->translate('Error: %d'), json_last_error());
      }
      return $this->ajaxError($message);
    }

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();

      $rowsById = [];
      foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['id'])) {
          continue;
        }
        $rowId = $row['id'];
        unset($row['id']);
        $rowsById[$rowId] = $row;
      }

      if (empty($rowsById)) {
        throw new InvalidArgumentException($this->translate('No valid row ids were provided to save.'));
      }

      $tables->updateRowsByIds($id, $rowsById);
    } catch (Throwable $e) {
      return $this->ajaxError(sprintf($this->translate('Failed to save table rows: %s'), $e->getMessage()));
    }
    $this->cleanCache($id);
    return $this->ajaxSuccess();
  }

  /**
   * Updates the table rows.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  /**
   * The table takes its data from a Google Sheet or an FTP file (PRO autoimport). The Editor tab is hidden then, and the
   * rows and meta it sends on Save are the ones loaded with the page: writing them would undo the last sync until the
   * next one (PRO 1.15.3 also syncs at intervals or manually).
   * @param int|string $id
   * @return bool
   */
  protected function isAutoSyncedTable($id)
  {
    if (!$this->getEnvironment()->isPro()) {
      return false;
    }
    $importer = $this->getEnvironment()->getModule('importer');
    if (!$importer || !method_exists($importer, 'hasAutoImportSource')) {
      return false;
    }
    $table = $this->getModel('tables')->getById((int) $id);

    return $table && $importer->hasAutoImportSource($table);
  }

  public function updateRowsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = sanitize_text_field($request->post->get('id'));
    $step = sanitize_text_field($request->post->get('step'));
    $last = (bool) $request->post->get('last');
    if ($this->isAutoSyncedTable($id)) {
      return $this->ajaxSuccess(['skipped' => 'source']);
    }
    $rowsData = $request->post->get('rows');
    $rows = $this->prepareData($rowsData);

    // ticket #1024
    if (null === $rows) {
      $message = $this->translate('Can\'t decode table rows from JSON.');

      if (function_exists('json_last_error')) {
        $message .= sprintf(/* translators: %d: JSON error code */ $this->translate('Error: %d'), json_last_error());
      }

      return $this->ajaxError($message);
    }

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();

      if (!empty($step)) {
        $tables->setRowsByPart($id, $rows, $step, $last);
      } else {
        $tables->setRows($id, $rows);
      }
    } catch (Throwable $e) {
      return $this->ajaxError(sprintf($this->translate('Failed to save table rows: %s'), $e->getMessage()));
    }
    $this->cleanCache($id);
    return $this->ajaxSuccess();
  }

  /**
   * Saves the table settings.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function saveSettingsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $id = $request->post->get('id');
    $data = $request->post->get('settings');

    if (!defined('PHP_VERSION_ID')) {
      $version = explode('.', PHP_VERSION);
      define('PHP_VERSION_ID', $version[0] * 10000 + $version[1] * 100 + $version[2]);
    }
    if (PHP_VERSION_ID < 70400) {
      if (get_magic_quotes_gpc()) {
        $data = stripslashes($data);
      }
    }

    parse_str($data, $settings);

    $settings = $this->getModel('tables')->sanitize_array($settings);

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();
      $this->getModel('tables')->set($id, ['settings' => htmlspecialchars(serialize($settings), ENT_QUOTES)]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }

    $this->cleanCache($id);
    return $this->ajaxSuccess();
  }

  /**
   * Renders the table.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function renderAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Module $tables */
    $tables = $this->getEnvironment()->getModule('tables');
    $id = $request->post->get('id');
    $tables->setIniLimits();
    $data = $request->post->get('settings');
    $settings = false;
    if ($data && !empty($data)) {
      if (!defined('PHP_VERSION_ID')) {
        $version = explode('.', PHP_VERSION);
        define('PHP_VERSION_ID', $version[0] * 10000 + $version[1] * 100 + $version[2]);
      }
      if (PHP_VERSION_ID < 70400) {
        if (get_magic_quotes_gpc()) {
          $data = stripslashes($data);
        }
      }

      parse_str($data, $settings);
      // A preview is a page too: the script in it needs the same right as a saved one
      if (!current_user_can('unfiltered_html')) {
        unset($settings['features']['after_table_loaded_code'], $settings['features']['after_table_loaded_script'], $settings['features']['enable_after_table_loaded_script']);
      }
    }
    $preview = $request->post->get('preview');

    $tables->isPreview = $preview && $preview == 1;
    if ($tables->isPreview) {
      $this->cleanCache($id);
    }
    return $this->ajaxSuccess(['table' => $tables->render((int) $id, $settings)]);
  }

  /**
   * Updates table meta (Cells merging, etc)
   * @param \RscDtgs_Http_Request $request
   * @return \RscDtgs_Http_Response
   */
  public function updateMetaAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $id = $request->post->get('id');
    if ($this->isAutoSyncedTable($id)) {
      return $this->ajaxSuccess(['skipped' => 'source']);
    }
    $metaData = $request->post->get('meta');
    $meta = $this->prepareData($metaData);

    // ticket #1024
    if (null === $meta) {
      $message = $this->translate('Can\'t decode table meta from JSON.');

      if (function_exists('json_last_error')) {
        $message .= sprintf(/* translators: %d: JSON error code */ $this->translate('Error: %d'), json_last_error());
      }

      return $this->ajaxError($message);
    }

    try {
      $this->getEnvironment()->getModule('tables')->setIniLimits();
      $tables->setMeta($id, $meta);
    } catch (Throwable $e) {
      return $this->ajaxError(sprintf($this->translate('Failed to save table meta data: %s'), $e->getMessage()));
    }

    return $this->ajaxSuccess();
  }

  public function getMetaAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $id = $request->post->get('id');
    /** @var SupsysticTables_Tables_Model_Tables $tables */
    $tables = $this->getModel('tables');
    $this->getEnvironment()->getModule('tables')->setIniLimits();

    return $this->ajaxSuccess(['meta' => $tables->getMeta($id)]);
  }

  /**
   * Validates the table title.
   * @param string $title
   * @return bool
   */
  protected function isValidTitle($title)
  {
    return is_string($title) && ($title !== '' && strlen($title) < 255);
  }

  protected function normalizeWizardValue($value, array $allowed, $default)
  {
    $value = sanitize_key((string) $value);
    return in_array($value, $allowed, true) ? $value : $default;
  }

  protected function getDbTableTypeFromWizard($tableType)
  {
    switch ($tableType) {
      case 'woocommerce':
        return 'woo_product_table';
      case 'pricing':
        return 'pricing_table';
      case 'comparison':
        return 'comparison_table';
      case 'data':
      default:
        return 'default';
    }
  }

  protected function isWooCatalogTable($table)
  {
    if (!$this->getEnvironment()->isWoo() || $this->getEnvironment()->getModule('woocommerce') === null || !is_object($table)) {
      return false;
    }
    if (!empty($table->table_type) && $table->table_type === 'woo_product_table') {
      return true;
    }
    if (!empty($table->settings) && is_array($table->settings) && !empty($table->settings['tableType']) && $table->settings['tableType'] === 'woo_product_table') {
      return true;
    }

    if (empty($table->woo_settings) || !is_array($table->woo_settings) || empty($table->woo_settings['woocommerce']) || !is_array($table->woo_settings['woocommerce']) || empty($table->woo_settings['woocommerce']['enable'])) {
      return false;
    }

    return in_array($table->woo_settings['woocommerce']['enable'], ['on', '1', 1, true], true);
  }

  public function sendUsageStat($state)
  {
    $apiUrl = 'http://updates.supsystic.com';

    $reqUrl = $apiUrl . '?mod=options&action=saveUsageStat&pl=rcs';
    wp_remote_post($reqUrl, [
      'body' => [
        'site_url' => get_bloginfo('wpurl'),
        'site_name' => get_bloginfo('name'),
        'plugin_code' => 'stb',
        'all_stat' => ['views' => 'review', 'code' => $state],
      ],
    ]);

    return true;
  }

  public function cleanCache($id)
  {
    $cacheDir = $this->getConfig()->get('plugin_cache_tables');
    if (empty($cacheDir)) {
      return;
    }
    // Only allow numeric table IDs to prevent path traversal
    $id = is_string($id) ? trim($id) : $id;
    if (!is_int($id)) {
      if (!is_string($id) || $id === '' || !ctype_digit($id)) {
        return;
      }
      $id = (int) $id;
    }
    $fileName = (string) $id;
    $target = $cacheDir . DIRECTORY_SEPARATOR . $fileName;
    // Final safety: ensure no directory separators sneaked in and path stays within cache dir
    if ($fileName !== basename($fileName)) {
      return;
    }
    if (file_exists($target) && is_file($target)) {
      @unlink($target);
    }
  }

  public function prepareData($data)
  {
    $decodedData = '';

    if (is_array($data)) {
      foreach ($data as $d) {
        $decodedData .= $d;
      }
    } else {
      $decodedData = $data;
    }

    if (!defined('PHP_VERSION_ID')) {
      $version = explode('.', PHP_VERSION);
      define('PHP_VERSION_ID', $version[0] * 10000 + $version[1] * 100 + $version[2]);
    }
    if (PHP_VERSION_ID < 70400) {
      if (get_magic_quotes_gpc()) {
        $decodedData = stripslashes($decodedData);
      }
    }

    $decodedData = json_decode($decodedData, true);

    return $decodedData;
  }

  public function cloneTableAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $tablesModule = $this->getEnvironment()->getModule('tables');
    $tablesModel = $this->getModel('tables');

    $tablesModule->setIniLimits();
    $id = $request->post->get('id');
    $title = $request->post->get('title');
    $clonedTable = $tablesModel->getById($id);
    $clonedTable->rows = $tablesModel->getRows($id);

    try {
      if (!$this->isValidTitle($title)) {
        return $this->ajaxError($this->translate('Title can\'t be empty or more than 255 characters'));
      }
      $tableData = [
        'title' => $title,
        'table_type' => !empty($clonedTable->table_type) ? sanitize_key($clonedTable->table_type) : 'default',
        'settings' => serialize($clonedTable->settings),
        'meta' => serialize($clonedTable->meta),
      ];
      if (!empty($clonedTable->woo_settings)) {
        $wooSettings = $tablesModel->getWooSettings($id);
        $tableData['woo_settings'] = $wooSettings;
      }
      $tableId = $tablesModel->add($tableData);
      $newTableMeta = is_array($clonedTable->meta) ? $clonedTable->meta : [];
      if (isset($clonedTable->meta['css'])) {
        $newTableMeta['css'] = preg_replace('/#supsystic-table-(\d+)/', '#supsystic-table-' . $tableId, $clonedTable->meta['css']);
      }
      $tablesModel->setMeta($tableId, $newTableMeta);
      if (!empty($clonedTable->rows)) {
        $tablesModel->setRows($tableId, $clonedTable->rows);
      }
      $tablesModule->additionalCloningActions($clonedTable, $tableId);

      return $this->ajaxSuccess(['id' => $tableId]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  public function reviewNoticeResponseAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $responseCode = $request->post->get('responseCode');
    $responseType = $request->post->get('responseType');

    $optionname = 'reviewNotice';
    switch ($responseType) {
      case 'wooads':
        $optionname = 'wooAdsNotice';
        break;
      case 'stars':
        $optionname = 'reviewNotice';
        break;
      case 'ai':
        $optionname = 'aiNotice';
        break;
    }    

    $option = $this->getConfig()->get('db_prefix') . $optionname;

    if ($responseCode === 'later') {
      $laterDays = ($responseType === 'ai') ? 1 : 2;
      update_option($option, [
        'time' => time() + 60 * 60 * 24 * $laterDays,
        'shown' => false,
      ]);
    } else {
      update_option($option, [
        'shown' => true,
      ]);
    }

    return $this->ajaxSuccess();
  }

  /**
   * Returns full list of the tables.
   * Uses for adding of shortcode button to TinyMCE Editor.
   *
   * @return RscDtgs_Http_Response
   */
  public function listAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    try {
      $tables = $this->getModel('tables')->getAll([
        'order' => 'ASC',
        'order_by' => 'title',
      ]);
      return $this->ajaxSuccess(['tables' => $tables]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  public function getListForTblAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $data = $request->post->get('data');
    $data = is_array($data) ? $data : [];

    $page = !empty($data['page']) ? max(1, absint($data['page'])) : 1;
    $rowsLimit = !empty($data['rows']) ? min(100, max(1, absint($data['rows']))) : 20;
    $orderBy = !empty($data['sidx']) ? sanitize_key($data['sidx']) : 'id';
    $sortOrder = !empty($data['sord']) ? sanitize_text_field($data['sord']) : 'DESC';
    $search = !empty($data['search']) && is_array($data['search']) ? $data['search'] : [];

    $core = $this->getEnvironment()->getModule('core');
    $model = $core->getModelsFactory()->get('tables');

    // Get total pages count for current request
    $totalCount = $model->getTablesCount($search);
    $totalPages = 0;
    if ($totalCount > 0) {
      $totalPages = ceil($totalCount / $rowsLimit);
    }
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    // Calc limits - to get data only for current set
    $limitStart = $rowsLimit * $page - $rowsLimit; // do not put $limit*($page - 1)
    if ($limitStart < 0) {
      $limitStart = 0;
    }

    $data = $model->getListTbl([
      'orderBy' => $orderBy,
      'sortOrder' => $sortOrder,
      'rowsLimit' => $rowsLimit,
      'limitStart' => $limitStart,
      'search' => $search,
    ]);

    $data = $this->_prepareListForTbl($data);

    return $this->ajaxSuccess([
      'page' => $page,
      'total' => $totalPages,
      'records' => $totalCount,
      'rows' => $data,
    ]);
  }

  /**
   * Server-side data endpoint for the native admin tables list.
   * Returns rendered rows and paging metadata, keeping the first page and
   * every subsequent interaction on the same query path.
   *
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function tablesDataAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }

    $allowedPerPage = [10, 20, 50, 100];
    $allowedSort = ['id', 'title', 'table_type', 'created_at'];
    $page = max(1, absint($request->post->get('page', 1)));
    $requestedPerPage = absint($request->post->get('perPage', 20));
    $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 20;
    $requestedSort = sanitize_key($request->post->get('sort', 'id'));
    $sort = in_array($requestedSort, $allowedSort, true) ? $requestedSort : 'id';
    $dir = strtolower(sanitize_text_field($request->post->get('dir', 'desc'))) === 'asc' ? 'asc' : 'desc';
    $searchText = sanitize_text_field($request->post->get('search', ''));
    $search = ['text_like' => $searchText];

    try {
      $model = $this->getModel('tables');
      $recordsTotal = $model->getTablesCount($search);
      $totalPages = max(1, (int) ceil($recordsTotal / $perPage));
      $page = min($page, $totalPages);
      $tables = $model->getListTbl([
        'orderBy' => $sort,
        'sortOrder' => $dir,
        'rowsLimit' => $perPage,
        'limitStart' => ($page - 1) * $perPage,
        'search' => $search,
      ]);

      $html = $this->getEnvironment()->getTwig()->render('@tables/includes/list_rows.twig', [
        'tables' => $this->prepareAdminListRows($tables),
      ]);

      return $this->ajaxSuccess([
        'html' => $html,
        'recordsTotal' => $recordsTotal,
        'page' => $page,
        'perPage' => $perPage,
        'sort' => $sort,
        'dir' => $dir,
        'search' => $searchText,
      ]);
    } catch (Throwable $e) {
      return $this->ajaxError($e->getMessage());
    }
  }

  /**
   * Adds display-only fields shared by the initial page and SSP responses.
   * Raw titles stay raw so Twig performs the final context-aware escaping.
   *
   * @param array $data
   * @return array
   */
  private function prepareAdminListRows(array $data)
  {
    $tableShortcode = $this->getEnvironment()->getConfig()->get('shortcode_name');

    foreach ($data as $key => $row) {
      $id = absint($row['id']);
      $tableType = !empty($row['table_type']) ? sanitize_key($row['table_type']) : 'default';
      if ($tableType === 'pricing_table') {
        $tableTypeLabel = $this->translate('Pricing Table');
      } elseif ($tableType === 'woo_product_table') {
        $tableTypeLabel = $this->translate('WooCommerce Product Table');
      } else {
        $tableTypeLabel = $this->translate('Data Table');
      }

      $createdLabel = '';
      if (!empty($row['created_at']) && strpos($row['created_at'], '0000-00-00') !== 0) {
        $createdLabel = mysql2date(get_option('date_format'), $row['created_at']);
      }

      $data[$key]['id'] = $id;
      $data[$key]['title'] = isset($row['title']) ? (string) $row['title'] : '';
      $data[$key]['edit_url'] = $this->generateUrl('tables', 'view', [
        'id' => $id,
        'nonce' => wp_create_nonce('dtgs_nonce'),
      ]);
      $data[$key]['type_key'] = $tableType;
      $data[$key]['type_label'] = $tableTypeLabel;
      $data[$key]['created_label'] = $createdLabel;
      $data[$key]['shortcode'] = '[' . $tableShortcode . ' id=' . $id . ']';
      $data[$key]['phpcode'] = sprintf('<?php echo supsystic_tables_get("%d"); ?>', $id);
    }

    return $data;
  }

  public function _prepareListForTbl($data)
  {
    $config = $this->getEnvironment()->getConfig();
    $tableShortcode = $config->get('shortcode_name');

    foreach ($data as $key => $row) {
      $id = $row['id'];
      $shortcode = '[' . esc_attr($tableShortcode) . ' id=' . esc_attr($id) . ']';
      $shortcodePhp = sprintf('<?php echo supsystic_tables_get("%s"); ?>', esc_attr($id)); //ESCAPING OK
      $phpcode = htmlspecialchars($shortcodePhp);
      $titleUrl = '<a href="' . esc_url($this->generateUrl('tables', 'view', ['id' => $id, 'nonce' => wp_create_nonce('dtgs_nonce')])) . '">' . esc_html($row['title']) . " <i class='fa fa-fw fa-pencil'></i></a>";
      $tableType = !empty($row['table_type']) ? sanitize_key($row['table_type']) : 'default';
      $tableTypeLabel = $tableType === 'pricing_table'
        ? $this->translate('Pricing Table')
        : ($tableType === 'woo_product_table' ? $this->translate('WooCommerce Product Table') : $this->translate('Default'));
      $data[$key]['shortcode'] = $shortcode;
      $data[$key]['phpcode'] = $phpcode;
      $data[$key]['title'] = $titleUrl;
      $data[$key]['table_type'] = $tableTypeLabel;
    }
    return $data;
  }
}
