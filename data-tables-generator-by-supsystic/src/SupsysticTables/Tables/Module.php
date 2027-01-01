<?php

#[AllowDynamicProperties]
class SupsysticTables_Tables_Module extends SupsysticTables_Core_BaseModule
{
  /**
   * Data for render table with single selected cell, rows or columns
   */
  protected $isSingleCell = [];
  protected $isTablePart = [];
  const MAX_PART_COLUMNS = 1024;
  // Version of the files in Tables/assets/css/loaders/ (made from loaders.css by _work/fix/data-tables/perf/split-loaders.py)
  const LOADERS_VERSION = '1.1.0-split-1';
  /**
   * Stands for the bracket of a shortcode shown as text until the table is printed
   */
  const TEXT_BRACKET = "stb-bracket";
  /**
   * Keys of the tables printed on this page, see addOriginKey()
   */
  protected static $originKeys = [];
  /**
   * Data for loading tables' rows from history
   */
  public $isFromHistory = [];
  public $historyData = [];
  /**
   * Check for auto import data from Google Spreadsheet
   */
  protected $checkSpreadsheet = false;
  /**
   * Contains the value of "search" shortcode param for applying it to table
   */
  private $tableSearch = '';
  private $shortAttributes = [];
  /**
   * Variables for appending of table styles to site header
   */
  private $_tablesInPosts = [];
  private $_tablesObj = [];
  private $_tablesStyles = [];

  public $isPreview = false;

  public function getClassicDesignFields()
  {
    return SupsysticTables_Tables_ClassicDesign::fields();
  }

  public function getClassicDesignPresets()
  {
    return SupsysticTables_Tables_ClassicDesign::presets();
  }

  public function getClassicDesignPaletteLibrary()
  {
    return array_merge($this->getClassicDesignPresets(), SupsysticTables_Tables_ClassicDesignLibrary::presets());
  }

  public function getClassicDesignVariables($settings)
  {
    if (!empty($settings['tableType']) && in_array($settings['tableType'], ['woo_product_table', 'pricing_table'], true)) {
      return '';
    }
    return SupsysticTables_Tables_ClassicDesign::variables($settings);
  }

  /**
   * {@inheritdoc}
   */
  public function onInit()
  {
    parent::onInit();

    $dispatcher = $this->getEnvironment()->getDispatcher();
    $dispatcher->on('before_table_render', [$this, 'loadLanguageData']);
    $dispatcher->on('before_table_render', [$this, 'loadLoaderStyle']);
    $dispatcher->on('before_table_render', [$this, 'loadFrontendNonce']);

    $this->registerShortcodes();
    $this->registerTwigTableRender();
    $this->registerMenuItem();
    $this->addTwigHighlighter();
    $this->registerSearchFilter();

    $this->cacheDirectory = $this->getConfig()->get('plugin_cache_tables');

    if ($this->isPluginPage()) {
      // The review request is the Review module's card
      $this->aiNoticeCheck();
      // $this->wooProAddonAds();
    }
    add_action('template_redirect', [$this, 'getDataTablesInPosts']);
    add_action('wp_head', [$this, 'setDataTableStyles']);
    add_action('widgets_init', [$this, 'registerWidget']);
    add_action('shutdown', [$this, 'onShutdown']);
    $dispatcher = $this->getEnvironment()->getDispatcher();
    $dispatcher->on('after_tables_loaded', [$this, 'onAfterLoaded']);
    $this->renderTableProSections();

    add_filter('jetpack_lazy_images_blacklisted_classes', [$this, 'excludeFromLazyLoad'], 999, 1);
  }

  public function getDataTablesInPosts()
  {
    if (empty($this->_tablesInPosts)) {
      global $wp_query;

      $havePostsListing = $wp_query && is_object($wp_query) && isset($wp_query->posts) && is_array($wp_query->posts) && !empty($wp_query->posts);

      if ($havePostsListing) {
        $config = $this->getEnvironment()->getConfig();
        $tableShortcode = $config->get('shortcode_name');

        foreach ($wp_query->posts as $post) {
          if (is_object($post) && isset($post->post_content)) {
            // Get all supsystic table shortcodes
            if (preg_match_all('/\[\s*' . $tableShortcode . '\s+.*\]/iUs', $post->post_content, $matches)) {
              if (!empty($matches[0])) {
                foreach ($matches[0] as $data) {
                  // Find all params in shortcodes we have got
                  preg_match_all('/(?P<KEYS>\w+)\=[\"\']?(?P<VALUES>[^\"\']*)[\"\']?[\s+|\]]/iU', $data, $params);
                  if (!is_array($params['KEYS'])) {
                    $params['KEYS'] = [$params['KEYS']];
                  }
                  if (!is_array($params['VALUES'])) {
                    $params['VALUES'] = [$params['VALUES']];
                  }
                  $table_params = [];
                  foreach ($params['KEYS'] as $key => $val) {
                    if ($val == 'id') {
                      array_push($this->_tablesInPosts, $params['VALUES'][$key]);
                    }
                    $table_params[$val] = $params['VALUES'][$key];
                  }
                }
              }
              //							echo '<pre>';
              //							var_dump($this->_tablesInPosts);
              //							exit;
            }
          }
        }
      }
    }
    return $this->_tablesInPosts;
  }

  public function setDataTableStyles()
  {
    if (!empty($this->_tablesInPosts)) {
      $tablesOnPage = $this->getDataTablesObj();

      foreach ($tablesOnPage as $table) {
        echo $this->addDataTableStyles($table->view_id);
      }
    }
  }

  public function addDataTableStyles($tableViewId)
  {
    $tableObj = is_object($tableViewId) ? $tableViewId : $this->_tablesObj[$tableViewId];
    $styles = '';
    $customStyles = '';

    if (!empty($tableObj->meta) && !empty($tableObj->meta) && isset($tableObj->meta['css'])) {
      $styles = $tableObj->meta['css'];
      $styles = trim(preg_replace('/\/\*.*\*\//Us', '', $styles));
    }
    if (isset($tableObj->settings['styles']) && isset($tableObj->settings['styles']['useCustomStyles'])) {
      $standardFontsList = $this->getStandardFontsList();
      $allFontsList = $this->getFontsList();

      if (isset($tableObj->settings['styles']['headerFontFamily'])) {
        $family = $tableObj->settings['styles']['headerFontFamily'];
        if (in_array($family, $allFontsList) && !in_array($family, $standardFontsList)) {
          $customStyles = '@import url("//fonts.googleapis.com/css?family=' . str_replace(' ', '+', $family) . '");';
        }
      }
      if (isset($tableObj->settings['styles']['cellFontFamily'])) {
        $family = $tableObj->settings['styles']['cellFontFamily'];
        if (in_array($family, $allFontsList) && !in_array($family, $standardFontsList)) {
          $customStyles .= '@import url("//fonts.googleapis.com/css?family=' . str_replace(' ', '+', $family) . '");';
        }
      }
      if (!$this->isPreview) {
        $customCss = $this->getController()->getModel('tables')->sanitizeCss($tableObj->settings['styles']['customCss']);
        $customStyles .= str_replace('supsystic-table-{id}', 'supsystic-table-' . $tableObj->id, $customCss);
      }
    }

    if (!empty($styles) || !empty($customStyles)) {
      array_push($this->_tablesStyles, $tableObj->view_id);
      return $this->getTwig()->render('@tables/styles.twig', [
        'viewId' => $tableObj->view_id,
        'styles' => empty($styles) ? '' : $tableObj->meta['css'],
        'customStyles' => $customStyles,
      ]);
    }
    return '';
  }

  public function setDataForPage($table)
  {
    $table->isDisplayed = false;
    $table->isPageRows = true;
    $this->_tablesObj[$table->view_id] = $table;
  }

  public function getDataTablesObj()
  {
    if (empty($this->_tablesObj)) {
      $core = $this->getEnvironment()->getModule('core'); // @var SupsysticTables_Core_Module $core
      $tables = $core->getModelsFactory()->get('tables'); // @var SupsysticTables_Tables_Model_Tables $tables
      $tablesInPosts = $this->getDataTablesInPosts();

      foreach ($tablesInPosts as $tableId) {
        $tableObj = $tables->getById($tableId);

        if (empty($tableObj)) {
          continue;
        }

        $tableObj->isDisplayed = false;
        $this->_tablesObj[$tableObj->view_id] = $tableObj;
      }
    }
    return $this->_tablesObj;
  }

  /**
   * Add the capability to search in the tables
   */
  public function registerSearchFilter()
  {
    if (!is_admin()) {
      $settings = get_option('supsystic_tbl_settings');

      if (!empty($settings['table_search'])) {
        add_filter('posts_search', [$this, 'globalTablesSearchFilter'], 10, 2);
      }
    }
  }

  public function globalTablesSearchFilter($where, $query)
  {
    if ($query->is_search() && $query->is_main_query()) {
      $search_query = trim(get_search_query());

      if (!empty($search_query)) {
        $core = $this->getEnvironment()->getModule('core');
        $tables = $core->getModelsFactory()->get('tables');
        $tokens = array_filter(explode(' ', $search_query));

        if (!empty($tokens)) {
          $tableIds = $tables->getTableIdsBySearchTokens($tokens);

          if (!empty($tableIds)) {
            $postIds = $tables->getPostIdsByTableIds($tableIds);

            if (!empty($postIds)) {
              global $wpdb;
              $idsStr = implode(',', array_keys($postIds));

              $exact = get_query_var('exact');
              $n = empty($exact) ? '%' : '';
              $where = $wpdb->remove_placeholder_escape($where);

              foreach ($tokens as $token) {
                $old_or = "OR ({$wpdb->posts}.post_content LIKE '{$n}{$token}{$n}')";
                $new_or = $old_or . " OR {$wpdb->posts}.ID IN ({$idsStr}) ";
                $where = str_replace($old_or, $new_or, $where);
              }

              $where = $wpdb->add_placeholder_escape($where);
            }
          }
        }
      }
    }
    return $where;
  }

  /**
   * Renders the table
   * @param int $id
   * @return string
   */
  public function render($id, $settings = false)
  {
    if ($this->disallowIndexing($id)) {
      return;
    }
    $cachePath = $this->cacheDirectory . DIRECTORY_SEPARATOR . $id;

    $environment = $this->getEnvironment();
    $dispatcher = $environment->getDispatcher();
    $twig = $environment->getTwig();
    $core = $environment->getModule('core'); // @var SupsysticTables_Core_Module $core
    $tables = $core->getModelsFactory()->get('tables'); // @var SupsysticTables_Tables_Model_Tables $tables
    $table = null;

    if (!$this->isSingleCell && !$this->isTablePart) {
      foreach ($this->_tablesObj as $view_id => $tbl) {
        if ($tbl->id == $id && !$tbl->isDisplayed) {
          $this->_tablesObj[$view_id]->isDisplayed = true;
          $table = $this->_tablesObj[$view_id];
          break;
        }
      }
    }
    $table = $table ? $table : $tables->getById($id);

    if (!$table) {
      return sprintf($environment->translate('The table with ID %d not exists.'), $id);
    }
    if ($table->table_type === 'pricing_table') {
      return $environment->getModule('pricing')->render($table);
    }
    $table->isDB = $environment->isPro() && !$this->isSingleCell && !$this->isTablePart && isset($table->settings['source']) && isset($table->settings['source']['database']) && $table->settings['source']['database'] == 'on';

    if ($settings) {
      if ($table->isDB) {
        $settings['source'] = $table->settings['source'];
      }
      $settings['disableCache'] = 'on';
      $table->settings = $settings;
    }
    $table->isWooProductTable = $this->isWooProductTable($table);
    if ($table->isWooProductTable && !class_exists('WooCommerce')) {
      return '';
    }
    if ($table->isWooProductTable) {
      $table->settings = $this->normalizeWooProductTableFrontendSettings($table->settings);
    }
    $table->settings = $tables->sanitizeOutputSettings($table->settings);
    $table->isSSP = !$this->isSingleCell && !$this->isTablePart && isset($table->settings['features']['paging']) && $table->settings['features']['paging'] == 'on' && isset($table->settings['serverSideProcessing']) && $table->settings['serverSideProcessing'] == 'on';

    if (!isset($table->isPageRows)) {
      $table->isPageRows = false;
    }

    if ($this->checkSpreadsheet && !$table->isPageRows && $environment->isPro() && $environment->isModule('importer')) {
      $freshTable = $tables->getById($id);
      if ($freshTable) {
        $table = $freshTable;
        $table->isDB = $environment->isPro() && !$this->isSingleCell && !$this->isTablePart && isset($table->settings['source']) && isset($table->settings['source']['database']) && $table->settings['source']['database'] == 'on';
        $table->isWooProductTable = $this->isWooProductTable($table);
        if ($table->isWooProductTable) {
          $table->settings = $this->normalizeWooProductTableFrontendSettings($table->settings);
        }
        $table->isSSP = !$this->isSingleCell && !$this->isTablePart && isset($table->settings['features']['paging']) && $table->settings['features']['paging'] == 'on' && isset($table->settings['serverSideProcessing']) && $table->settings['serverSideProcessing'] == 'on';
        $table->isPageRows = false;
      }
    }

    $activeAutoImportSource = '';
    if ($environment->isPro() && $environment->isModule('importer')) {
      $activeAutoImportSource = $environment->getModule('importer')->getActiveAutoImportSource($table);
    }
    $shouldAutoImportSource = $activeAutoImportSource !== '' && (!is_admin() || !$environment->isModule('tables', 'view') || $activeAutoImportSource !== 'ftp');
    $hasAutoImportSource = $shouldAutoImportSource && !$table->isPageRows && $activeAutoImportSource !== '';
    $this->checkSpreadsheet = $hasAutoImportSource || ($this->checkSpreadsheet && !$table->isPageRows);

    if (!$table->isWooProductTable && !$table->isSSP && !isset($table->settings['disableCache']) && empty($this->tableSearch) && !$this->isSingleCell && !$this->isTablePart && !$this->checkSpreadsheet && !$this->isFromHistory && file_exists($cachePath) && $this->getEnvironment()->isProd()) {
      $cached = (string) file_get_contents($cachePath);
      // Markup cached by a version before 1.18.1 is rendered again, see addOriginKey()
      if (strpos($cached, ' stb-rendered="1" ') !== false) {
        // Connect scripts and styles depending on table settings and table's cells settings for table cache
        $dispatcher->apply('before_table_render', [$table]);
        $dispatcher->apply('before_table_render_from_cache', [$table]);
        return $cached;
      }
    }
    $syncError = '';
    if ($this->checkSpreadsheet) {
      try {
        $this->getEnvironment()->getModule('importer')->autoUpdateTableFromSource($id, $table);
      } catch (Throwable $e) {
        // The table shows the rows of the last sync. Why the sync failed is for the users of the plugin only (PRO 1.15.3
        // throws only to them, older PRO to everyone).
        $syncError = $e->getMessage();
      }
      // Reload the whole table object after source import to avoid rendering stale settings/meta/rows state.
      $reloadedTable = $tables->getById($id);
      if ($reloadedTable) {
        $table = $reloadedTable;
        $table->isDB = $environment->isPro() && !$this->isSingleCell && !$this->isTablePart && isset($table->settings['source']) && isset($table->settings['source']['database']) && $table->settings['source']['database'] == 'on';
        $table->isWooProductTable = $this->isWooProductTable($table);
        if ($table->isWooProductTable) {
          if (!class_exists('WooCommerce')) {
            return '';
          }
          $table->settings = $this->normalizeWooProductTableFrontendSettings($table->settings);
        }
        $table->isSSP = !$this->isSingleCell && !$this->isTablePart && isset($table->settings['features']['paging']) && $table->settings['features']['paging'] == 'on' && isset($table->settings['serverSideProcessing']) && $table->settings['serverSideProcessing'] == 'on';
        if (!isset($table->isPageRows)) {
          $table->isPageRows = false;
        }
      } else {
        $table->meta = $tables->getMeta($id);
      }
    }
    if (!$table->isPageRows) {
      try {
        $table->rows = $tables->getNeededRows($id, $table->settings, $table->isSSP, $this->shortAttributes);
      } catch (Throwable $e) {
        $this->isSingleCell = $this->isTablePart = $this->isFromHistory = $this->historyData = [];
        $this->checkSpreadsheet = false;
        $this->shortAttributes = [];
        return sprintf($this->translate('Failed to get table rows: %s'), $e->getMessage());
      }
      $this->shortAttributes = [];

      if (isset($table->meta['columnsWidth'])) {
        $columnsTotalWidth = array_sum($table->meta['columnsWidth']);

        if ($columnsTotalWidth) {
          foreach ($table->meta['columnsWidth'] as &$value) {
            $value = round(($value / $columnsTotalWidth) * 100, 4);
          }
        }
      }
    }

    if (!$environment->isPro()) {
      $table->settings['styling']['lightboxImg'] = '';
    }
    if ($this->isSingleCell) {
      // Unset unneeded elements and features
      unset($table->settings['elements']['head']);
      unset($table->settings['elements']['foot']);
      unset($table->settings['elements']['caption']);
      unset($table->settings['features']['ordering']);
      unset($table->settings['features']['paging']);
      unset($table->settings['features']['searching']);
      unset($table->settings['features']['after_table_loaded_script'], $table->settings['features']['after_table_loaded_code']);

      $table->meta['css'] =
        $table->meta['css'] .
        '#supsystic-table-' .
        $table->view_id .
        ' #supsystic-table-' .
        $id .
        ' { margin-left: 0; }' .
        '#supsystic-table-' .
        $table->view_id .
        ' #supsystic-table-' .
        $id .
        ',
				#supsystic-table-' .
        $table->view_id .
        ' #supsystic-table-' .
        $id .
        ' th,
				#supsystic-table-' .
        $table->view_id .
        ' #supsystic-table-' .
        $id .
        ' td { width: auto !important; min-width: 100px; }';

      foreach ($table->rows as $key => $row) {
        if ($this->isSingleCell['row'] === $key + 1) {
          foreach ($row['cells'] as $index => $cell) {
            if ($this->isSingleCell['col'] === $index + 1) {
              // For correct work of saving data through editable fields
              $table->rows[$key]['cells'][$index]['row'] = $key + 1;
              $table->rows[$key]['cells'][$index]['col'] = $index;

              // Because we can not calculate value after removing all unneeded cells
              if (!empty($table->rows[$key]['cells'][$index]['calculatedValue'])) {
                $table->rows[$key]['cells'][$index]['data'] = $table->rows[$key]['cells'][$index]['calculatedValue'];
              }
            } else {
              unset($table->rows[$key]['cells'][$index]);
            }
          }
        } else {
          unset($table->rows[$key]);
        }
      }
    }
    if ($this->isTablePart) {
      $partRows = array_flip($this->isTablePart['row']);
      $partCols = array_flip($this->isTablePart['col']);
      foreach ($table->rows as $key => $row) {
        if (empty($partRows) || isset($partRows[$key + 1])) {
          foreach ($row['cells'] as $index => $cell) {
            if (empty($partCols) || isset($partCols[$index + 1])) {
              // For correct work of saving data through editable fields
              $table->rows[$key]['cells'][$index]['row'] = $key + 1;
              $table->rows[$key]['cells'][$index]['col'] = $index;

              // Because we can not calculate value after removing all unneeded cells
              if (!empty($table->rows[$key]['cells'][$index]['calculatedValue'])) {
                $table->rows[$key]['cells'][$index]['data'] = $table->rows[$key]['cells'][$index]['calculatedValue'];
              }
            } elseif (!empty($this->isTablePart['col'])) {
              unset($table->rows[$key]['cells'][$index]);
            }
          }
        } elseif (!empty($this->isTablePart['row'])) {
          unset($table->rows[$key]);
        }
      }
    }
    if (!empty($table->meta['mergedCells'])) {
      unset($table->settings['features']['ordering']);
    }
    foreach ($table->rows as $key => $row) {
      if (isset($row['cells']) && !empty($row['cells'])) {
        foreach ($row['cells'] as $index => $cell) {
          if ($this->isFromHistory) {
            if (!empty($this->isFromHistory[$key]['cells'][$index]) && in_array('data', array_keys($this->isFromHistory[$key]['cells'][$index]))) {
              $table->rows[$key]['cells'][$index]['data'] = $this->isFromHistory[$key]['cells'][$index]['data'];
            }
            if (!empty($this->isFromHistory[$key]['cells'][$index]) && in_array('calculatedValue', array_keys($this->isFromHistory[$key]['cells'][$index]))) {
              $table->rows[$key]['cells'][$index]['calculatedValue'] = $this->isFromHistory[$key]['cells'][$index]['calculatedValue'];
            }
          }
          $table->rows[$key]['cells'][$index]['data'] = $this->getCellOutput($table, $table->rows[$key]['cells'][$index]);
          if (isset($table->rows[$key]['cells'][$index]['calculatedValue']) && is_string($table->rows[$key]['cells'][$index]['calculatedValue'])) {
            $calculated = $table->rows[$key]['cells'][$index]['calculatedValue'];
            $table->rows[$key]['cells'][$index]['calculatedValue'] = $this->keepShortcodeText($calculated, $calculated);
          }
        }
      }
    }
    $table->mirrorFooter = $this->getMirrorFooter($table);
    $table->history = (bool) $this->isFromHistory;
    $table->history_data = $this->historyData;
    $table->encoded_title = htmlspecialchars($table->title, ENT_QUOTES);

    // Fix for some crashed logo links
    if (!empty($table->settings['exportLogo']['src']) && strpos($table->settings['exportLogo']['src'], 'http') === false) {
      // Try to fix link
      if (strpos($table->settings['exportLogo']['src'], '/wp-content') === 0) {
        $table->settings['exportLogo']['src'] = home_url($table->settings['exportLogo']['src']);
      }
    }
    // Connect scripts and styles depending on table settings and table's cells settings
    $dispatcher->apply('before_table_render', [$table]);
    if ($table->isSSP) {
      $table->rowsNonce = $this->getRowsNonce($id);
      $dispatcher->apply('before_table_render_ssp', [$table]);
    }
    $searchValue = '';

    if (!empty($this->tableSearch)) {
      $table->search_value = $this->tableSearch;
      // clean variable for correct render of other tables on the page
      $this->tableSearch = '';
    }

    $renderData = $twig->render($this->getShortcodeTemplate(), ['table' => $table, 'is_feed' => is_feed()]);
    $renderData = preg_replace('/\s+/iu', ' ', trim($renderData));
    // Not "&#91;": do_shortcode() turns that into "[" again
    $renderData = str_replace(self::TEXT_BRACKET, '&#x5B;', (string) $renderData);

    $tablesStyles = is_array($this->_tablesStyles) ? $this->_tablesStyles : [$this->_tablesStyles];
    if (!in_array($table->view_id, $tablesStyles)) {
      $renderData = $this->addDataTableStyles($table) . $renderData;
    }
    // After the spaces of the page are collapsed above: line breaks matter in a script
    if (!$this->isSingleCell && !$table->isPageRows) {
      $renderData = $this->getAfterLoadedScriptTag($table, $tables) . $renderData;
    }
    if (!$table->isWooProductTable && !$this->isSingleCell && !$this->isTablePart && !$this->checkSpreadsheet && !$this->isFromHistory && isset($this->cacheDirectory)) {
      file_put_contents($cachePath, $renderData);
    }
    // clean variables for correct render of other tables on the page
    $this->isSingleCell = $this->isTablePart = $this->isFromHistory = $this->historyData = [];
    $this->checkSpreadsheet = false;

    if ($syncError !== '' && is_user_logged_in() && $this->getController()->_currentUserCanUsePlugin()) {
      $renderData = '<p class="stb-sync-error" role="alert" style="margin:0 0 10px;padding:8px 12px;border-left:4px solid #d63638;background:#fcf0f1;color:#3c434a;font-size:13px;line-height:1.5;">' . esc_html($syncError) . ' <em style="color:#646970;">' . esc_html($this->translate('Visitors see the table with the data of the last successful sync. Only the users who can edit tables see this note.')) . '</em></p>' . $renderData;
    }

    return $renderData;
  }

  /**
   * The cell value as it is printed. A value with "%3C" holds URL-encoded markup (the file fields of PRO store it so):
   * decoding makes new markup, so it passes the same filter as a cell that is saved.
   * @param object $table
   * @param array $cell
   * @return string
   */
  protected function getCellOutput($table, array $cell)
  {
    $data = isset($cell['data']) ? (string) $cell['data'] : '';
    if (strpos($data, '%3C') !== false) {
      $data = $this->getEnvironment()->getModule('core')->getModelsFactory()->get('tables')->sanitizeString(urldecode($data));
    }

    return $this->keepShortcodeText($data, do_shortcode($data));
  }

  /**
   * [[name]] is a shortcode shown as text (values typed by visitors are stored so). It must stay text also where the content
   * gets one more round of shortcodes after the table: in a block, an Elementor widget or another shortcode.
   * @param string $value Stored value
   * @param string $output Its markup
   * @return string
   */
  protected function keepShortcodeText($value, $output)
  {
    if (strpos($value, '[[') === false || strpos($output, '[') === false || empty($GLOBALS['shortcode_tags'])) {
      return $output;
    }
    $tags = implode('|', array_map('preg_quote', array_keys($GLOBALS['shortcode_tags'])));

    return (string) preg_replace('/\[(?=\[*\/?(?:' . str_replace('/', '\/', $tags) . ')(?![\w-]))/', self::TEXT_BRACKET, $output);
  }

  /**
   * The script of "Execute JS Script After Table Load", as readable code on the page.
   * The table runs this function when it is ready (see showTable in core.js).
   */
  private function getAfterLoadedScriptTag($table, $tables)
  {
    $code = $tables->getAfterLoadedScript($table->settings);
    if (trim($code) === '') {
      return '';
    }
    // A closing tag or a comment opening inside the code must not end this element
    $code = str_ireplace(['</script', '<!--'], ['<\/script', '<\!--'], $code);
    $script = '(window.stbAfterTableLoaded = window.stbAfterTableLoaded || {})[' . (int) $table->id . "] = function () {\n" . $code . "\n};";

    return function_exists('wp_get_inline_script_tag') ? wp_get_inline_script_tag($script) : '<script>' . $script . "</script>\n";
  }

  /**
   * Nonce bound to one table. It is printed only where the table is rendered with server-side processing,
   * so a front-end request for the table's rows proves that the table was shown to the visitor.
   * @param int $id
   * @return string
   */
  public function getRowsNonce($id)
  {
    return wp_create_nonce('dtgs_table_rows_' . (int) $id);
  }

  /**
   * @param mixed $nonce
   * @param int $id
   * @return bool
   */
  public function verifyRowsNonce($nonce, $id)
  {
    return is_string($nonce) && $nonce !== '' && wp_verify_nonce($nonce, 'dtgs_table_rows_' . (int) $id) !== false;
  }

  private function normalizeWooProductTableFrontendSettings($settings)
  {
    $settings = is_array($settings) ? $settings : [];
    $defaults = [
      'tableType' => 'woo_product_table',
      'elements' => [],
      'features' => [],
      'styling' => [],
      'searching' => [],
      'tableLoader' => [],
      'tableWidth' => '100',
      'tableWidthType' => '%',
      'responsiveMode' => 1,
      'language' => [
        'file' => 'default',
      ],
    ];

    return array_replace_recursive($defaults, $settings, ['tableType' => 'woo_product_table']);
  }

  private function _getTblLink($id)
  {
    return "<a class='tblEditLink' href=" . $this->getController()->generateUrl('tables', 'view', ['id' => $id, 'nonce' => wp_create_nonce('dtgs_nonce')]) . " style='display:inline-block;'>" . $this->getEnvironment()->translate('Edit Table') . '</a>';
  }

  public function getMirrorFooter($table)
  {
      $footer = [];
  
      if (!in_array('customFooter', $table->settings)) {
          $headerRowsCount = !empty($table->settings['headerRowsCount']) ? (int)$table->settings['headerRowsCount'] : 1;
          $footer = array_slice($table->rows, 0, $headerRowsCount);

      foreach ($footer as $key => $row) {
        foreach ($row['cells'] as $index => $cell) {
          if (!empty($table->meta['mergedCells'])) {
            foreach ($table->meta['mergedCells'] as $m) {
              if ($m['row'] == $key && $m['col'] == $index && $m['rowspan'] > 1) {
                $newKey = $key + $m['rowspan'] - 1;
                $footer[$newKey]['cells'][$index] = $cell;
                $footer[$newKey]['cells'][$index]['rewrite'] = [
                  'rowspan' => $m['rowspan'],
                  'colspan' => $m['colspan'],
                  'display' => true,
                ];
                $footer[$key]['cells'][$index]['rewrite'] = [
                  'rowspan' => 1,
                  'colspan' => 1,
                  'display' => false,
                ];
              }
            }
          }
        }
      }
      $footer = array_reverse($footer);
    }
    return $footer;
  }

  private function _getTypeFormats($table)
  {
    $formats = [
      'number' => [
        'decimals' => [
          'count' => 0,
          'sep' => '',
        ],
        'thousands' => [
          'sep' => ',',
        ],
      ],
      'currency' => [
        'decimals' => [
          'count' => 2,
          'sep' => '.',
        ],
        'thousands' => [
          'sep' => '',
        ],
      ],
      'percent' => [
        'decimals' => [
          'count' => 0,
          'sep' => '',
        ],
      ],
      'date' => [
        'format' => 'd.m.Y',
      ],
      'time' => [
        'format' => 'H:i',
      ],
    ];

    if (!empty($table->settings['useNumberFormat']) && $table->settings['useNumberFormat']) {
      $numberFormat = $table->settings['numberFormat'];
      $percentFormat = $table->settings['percentFormat'];
      $currencyFormat = $table->settings['currencyFormat'];
      $dateFormat = $table->settings['dateFormat'];
      $timeDurationFormat = $table->settings['timeDurationFormat'];

      // number format
      if (strpos($numberFormat, '.') !== false) {
        $aNumberFormat = explode('.', $numberFormat);
        $formats['number'] = [
          'decimals' => [
            'count' => strlen(end($aNumberFormat)),
            'sep' => '.',
          ],
        ];
      }
      if (strpos($numberFormat, ',') !== false) {
        $formats['number']['thousands'] = [
          'sep' => ',',
        ];
      }

      // currency format
      if (strpos($currencyFormat, '.') !== false) {
        $aNumberFormat = explode('.', $currencyFormat);
        $formats['currency'] = [
          'decimals' => [
            'count' => strlen(end($aNumberFormat)),
            'sep' => '.',
          ],
        ];
      }
      if (strpos($currencyFormat, ',') !== false) {
        $formats['currency']['thousands'] = [
          'sep' => ',',
        ];
      }

      // percent format
      if (strpos($percentFormat, '.') !== false) {
        $aPercentFormat = explode('.', str_replace('%', '', $percentFormat));
        $formats['percent'] = [
          'decimals' => [
            'count' => strlen(end($aPercentFormat)),
            'sep' => '.',
          ],
        ];
      } elseif (strpos($percentFormat, ',') !== false) {
        $aPercentFormat = explode(',', $percentFormat);
        $formats['percent'] = [
          'decimals' => [
            'count' => strlen(end($aPercentFormat)),
            'sep' => ',',
          ],
        ];
      }

      // date format
      if ($dateFormat) {
        $formats['date']['format'] = strtr($dateFormat, [
          'YYYY-MM-DD' => 'Y-m-d',
          'DD.MM.YYYY' => 'd.m.Y',
          'HH:mm' => 'H:i',
          'hh:mm a' => 'h:i a',
        ]);
      }

      // time duration format
      if ($timeDurationFormat) {
        $formats['time']['format'] = strtr($timeDurationFormat, [
          'HH:mm' => 'H:i',
          'hh:mm a' => 'h:i a',
        ]);
      }
    }

    return $formats;
  }

  /**
   * Renders the value of single cell
   * @param int $tableId
   * @param int $tableRowId
   * @param int $tableColId
   * @return string
   */
  public function renderCellValue($tableId, $tableRowId, $tableColId)
  {
    $value = $this->translate('No value');
    $environment = $this->getEnvironment();
    $core = $environment->getModule('core');
    $tables = $core->getModelsFactory()->get('tables');
    $table = $tables->getById($tableId);
    $formats = $this->_getTypeFormats($table);
    $table = null;

    try {
      $rows = $tables->getRows($tableId);
    } catch (Throwable $e) {
      return $this->ajaxError(sprintf($this->translate('Failed to get table rows: %s'), $e->getMessage()));
    }

    if (!empty($rows)) {
      foreach ($rows as $key => $row) {
        if ($key == $tableRowId - 1) {
          if (isset($row['cells']) && !empty($row['cells'])) {
            foreach ($row['cells'] as $index => $cell) {
              if ($index == $tableColId - 1) {
                if (!empty($rows[$key]['cells'][$index]['calculatedValue'])) {
                  $value = $rows[$key]['cells'][$index]['calculatedValue'];
                } else {
                  $value = $rows[$key]['cells'][$index]['data'];
                }
                if ($cell['formatType']) {
                  switch ($cell['formatType']) {
                    case 'date':
                      $value = date($formats['date']['format'], strtotime($value));
                      break;
                      // case 'percent':
                      // case 'percent-convert':
                      //     $value = number_format($value * 100, $formats['percent']['decimals']['count'], $formats['percent']['decimals']['sep'], ''). '%';
                      //     break;
                    case 'currency':
                      $value = number_format($value, $formats['currency']['decimals']['count'], $formats['currency']['decimals']['sep'], $formats['currency']['thousands']['sep']);
                      break;
                    case 'time_duration':
                      $value = date($formats['time']['format'], strtotime($value));
                      break;
                      // default:
                      //     if (is_numeric($value)) {
                      //         $value = number_format($value, $formats['number']['decimals']['count'], $formats['number']['decimals']['sep'], $formats['number']['thousands']['sep']);
                      //     }
                      //     break;
                  }
                } else {
                  if (is_numeric($value)) {
                    $value = number_format($value, $formats['number']['decimals']['count'], $formats['number']['decimals']['sep'], $formats['number']['thousands']['sep']);
                  }
                }
              }
            }
          }
        }
      }
    }

    return $value;
  }

  /**
   * Returns shortcode template name.
   * @return string
   */
  public function getShortcodeTemplate()
  {
    return '@tables/shortcode.twig';
  }

  /**
   * Whether the table is a pricing table. Unknown (no such table, an old schema) counts as not pricing, so such a
   * table keeps the assets it always had.
   *
   * @param int $tableId
   * @return bool
   */
  protected function isPricingTable($tableId)
  {
    static $types = [];
    $tableId = (int) $tableId;
    if (!array_key_exists($tableId, $types)) {
      global $wpdb;
      $name = $wpdb->prefix . $this->getEnvironment()->getConfig()->get('db_prefix') . 'tables';
      $suppress = $wpdb->suppress_errors(true);
      $types[$tableId] = $wpdb->get_var($wpdb->prepare("SELECT table_type FROM {$name} WHERE id = %d", $tableId));
      $wpdb->suppress_errors($suppress);
    }
    return $types[$tableId] === 'pricing_table';
  }

  public function doShortcode($attributes)
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();

    if (!array_key_exists('id', $attributes)) {
      return sprintf($environment->translate('Mandatory attribute "id" is not specified. Shortcode usage example: [%s id="{table_id}"]'), $config->get('shortcode_name'));
    }
    $tableId = (int) $attributes['id'];
    if ($tableId < 1) {
      return '';
    }
    if (!empty($attributes['search'])) {
      $this->tableSearch = $attributes['search'];
    }
    $ui = $environment->getModule('ui');
    // A pricing table brings its own styles and script; the DataTables files (~1.5 MB) are only for the other tables (B069)
    $assets = $this->isPricingTable($tableId) ? [] : array_filter($ui->getAssets(), [$this, 'filterAssets']);

    if (count($assets) > 0) {
      foreach ($assets as $asset) {
        add_action('wp_footer', [$asset, 'load']);
      }
    }

    if (!is_admin() && is_user_logged_in()) {
      $show_edit_link = false;
      $user = wp_get_current_user();
      $roles = is_array($user->roles) ? $user->roles : [$user->roles];
      // Only the roles of the "access_roles" setting (none when it is missing or damaged), compared exactly
      $accessRoles = SupsysticTables_Core_BaseController::getAccessRoles();
      if (!empty($roles) && !empty($accessRoles)) {
        foreach ($roles as $role) {
          if (is_string($role) && in_array($role, $accessRoles, true)) {
            $show_edit_link = $this->_getTblLink($tableId);
            break;
          }
        }
      }

      if (!$show_edit_link && current_user_can('manage_options')) {
        $show_edit_link = $this->_getTblLink($tableId);
      }

      if ($show_edit_link) {
        $ui->localizeScript('tables-core', 'g_stbTblEditLink_' . $tableId, [$show_edit_link]);
      }
    }

    $this->shortAttributes = $attributes;
    return $this->addOriginKey($this->render($tableId));
  }

  /**
   * core.js starts only the tables the plugin printed, never a table written by hand in a post: that would let a user who can
   * only write posts run the script over attributes of their choice. The template prints the attribute "stb-rendered", which
   * WordPress never keeps in the content of users without unfiltered_html. The key is for themes that run wp_kses over the
   * finished output: it is new on every request and listed in the page. The markup can come from the cache of the plugin, so
   * the template holds a placeholder (the first one belongs to the table itself).
   * @param mixed $html
   * @return mixed
   */
  public function addOriginKey($html)
  {
    $placeholder = 'data-stb-key="SUPORIGINKEY"';
    $position = is_string($html) ? strpos($html, $placeholder) : false;
    if ($position === false) {
      return $html;
    }
    $key = wp_generate_password(20, false);
    self::$originKeys[$key] = 1;
    if (!has_action('wp_footer', [__CLASS__, 'printOriginKeys'])) {
      add_action('wp_footer', [__CLASS__, 'printOriginKeys'], 100);
    }

    return substr_replace($html, 'data-stb-key="' . $key . '"', $position, strlen($placeholder));
  }

  public static function printOriginKeys()
  {
    if (self::$originKeys) {
      $script = '(function(w){var k=w.stbTableKeys;w.stbTableKeys=Object.assign(Object.prototype.toString.call(k)==="[object Object]"?k:{},' . wp_json_encode(self::$originKeys) . ')})(window);';
      echo function_exists('wp_get_inline_script_tag') ? wp_get_inline_script_tag($script) : '<script>' . $script . "</script>\n";
    }
  }

  public function doValueShortcode($attributes)
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();
    $shortcode = $config->get('shortcode_value_name');

    if (!array_key_exists('id', $attributes) || !array_key_exists('row', $attributes) || !array_key_exists('col', $attributes)) {
      return $environment->translate('There are not all shortcode\'s attributes specified. Usage example') . ':<br />' . sprintf('[%s id="{table id}" row="{row number}" col="{column number}"]', $shortcode);
    }
    return $this->renderCellValue((int) $attributes['id'], (int) $attributes['row'], (int) $this->_lettersToNumbers($attributes['col']));
  }

  public function doCellShortcode($attributes)
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();
    $shortcode = $config->get('shortcode_cell_name');

    if (!array_key_exists('id', $attributes) || !array_key_exists('row', $attributes) || !array_key_exists('col', $attributes)) {
      return $environment->translate('There are not all shortcode attributes specified. Usage example') . ':<br />' . sprintf('[%s id="{table id}" row="{row number}" col="{column number}"]', $shortcode);
    }
    $ui = $environment->getModule('ui');
    $assets = array_filter($ui->getAssets(), [$this, 'filterAssets']);

    if (count($assets) > 0) {
      foreach ($assets as $asset) {
        add_action('wp_footer', [$asset, 'load']);
      }
    }
    $this->isSingleCell = ['row' => (int) $attributes['row'], 'col' => (int) $this->_lettersToNumbers($attributes['col'])];

    return $this->addOriginKey($this->render((int) (int) $attributes['id']));
  }

  public function doTablePartShortcode($attributes)
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();
    $shortcode = $config->get('shortcode_row_name');

    if (!array_key_exists('id', $attributes) || (!array_key_exists('row', $attributes) && !array_key_exists('col', $attributes))) {
      return $environment->translate('There are not all shortcode attributes specified. Usage example') . ':<br />' . sprintf('[%s id="{table id}" row="{row numbers splitted by comma}" col="{column numbers splitted by comma}"]', $shortcode);
    }
    $ui = $environment->getModule('ui');
    $assets = array_filter($ui->getAssets(), [$this, 'filterAssets']);

    if (count($assets) > 0) {
      foreach ($assets as $asset) {
        add_action('wp_footer', [$asset, 'load']);
      }
    }

    $rowCount = $environment->getModule('core')->getModelsFactory()->get('tables')->getCountRows((int) $attributes['id']);
    $this->isTablePart = [
      'row' => $this->getPartItems(isset($attributes['row']) ? $attributes['row'] : '', $rowCount, false),
      'col' => $this->getPartItems(isset($attributes['col']) ? $attributes['col'] : '', self::MAX_PART_COLUMNS, true),
    ];

    return $this->addOriginKey($this->render((int) $attributes['id']));
  }

  /**
   * The rows or columns named in the table part shortcode: "1-5,7" or "A-C,E".
   * A range stops at the size of the table, so it costs nothing beyond what the table has.
   * @param string $list The value of the attribute
   * @param int $limit The last number that exists
   * @param bool $letters Columns can be named by letters
   * @return array Empty only for an empty attribute: that means the whole table
   */
  private function getPartItems($list, $limit, $letters)
  {
    $items = [];
    $parts = array_slice(array_filter(array_map('trim', explode(',', (string) $list)), 'strlen'), 0, self::MAX_PART_COLUMNS);
    foreach ($parts as $part) {
      if (strpos($part, '-') === false) {
        $items[] = $letters ? $this->_lettersToNumbers($part) : $part;
        continue;
      }
      $ends = array_map('trim', explode('-', $part));
      $format = $letters ? '/^(\d+|[A-Za-z]{1,3})$/' : '/^\d+$/';
      if (count($ends) !== 2 || !preg_match($format, $ends[0]) || !preg_match($format, $ends[1])) {
        continue;
      }
      $from = (int) ($letters ? $this->_lettersToNumbers($ends[0]) : $ends[0]);
      $to = (int) ($letters ? $this->_lettersToNumbers($ends[1]) : $ends[1]);
      if ($from > $to) {
        list($from, $to) = [$to, $from];
      }
      for ($item = max(1, $from), $last = min($to, (int) $limit); $item <= $last; $item++) {
        $items[] = $item;
      }
    }
    // Named but not in the table: nothing to show, which is not the same as showing all of it
    return !$items && $parts ? [0] : $items;
  }

  protected function registerShortcodes()
  {
    $config = $this->getEnvironment()->getConfig();

    add_shortcode($config->get('shortcode_name'), [$this, 'doShortcode']);
    add_shortcode($config->get('shortcode_part_name'), [$this, 'doTablePartShortcode']);
    add_shortcode($config->get('shortcode_cell_name'), [$this, 'doCellShortcode']);
    add_shortcode($config->get('shortcode_value_name'), [$this, 'doValueShortcode']);
  }

  public function registerWidget()
  {
    register_widget('SupsysticTables_Widget');
    // The block widget editor offers the plugin's block, so the same widget is not offered again through "Legacy
    // Widget". Placed widgets keep working and stay editable; the classic widget screen still lists it.
    add_filter('widget_types_to_hide_from_legacy_widget_block', [$this, 'hideLegacyWidget']);
  }

  /**
   * @param string[] $types
   * @return string[]
   */
  public function hideLegacyWidget($types)
  {
    $types = (array) $types;
    if (!in_array('tables_widget', $types, true)) {
      $types[] = 'tables_widget';
    }
    return $types;
  }

  private function registerTwigTableRender()
  {
    $twig = $this->getEnvironment()->getTwig();
    $callable = [$this, 'render'];

    $twig->addFunction(new Twig_SupTwgDtgs_SimpleFunction('render_table', $callable, ['is_safe' => ['html']]));
  }

  private function addTwigHighlighter()
  {
    $twig = $this->getEnvironment()->getTwig();

    $twig->addFilter(new Twig_SupTwgDtgs_SimpleFilter('highlight', 'highlight_string', ['is_safe' => ['html']]));
  }

  /**
   * Returns only not loaded assets
   * @param \SupsysticTables_Ui_Asset $asset
   * @return bool
   */
  public function filterAssets(SupsysticTables_Ui_Asset $asset)
  {
    return !$asset->isLoaded() && 'wp_enqueue_scripts' === $asset->getHookName();
  }

  /**
   * {@inheritdoc}
   */
  public function afterUiLoaded(SupsysticTables_Ui_Module $ui)
  {
    parent::afterUiLoaded($ui);
    $environment = $this->getEnvironment();
    $pricing = $environment->getModule('pricing');
    if ($pricing && $pricing->isPricingTableView()) {
      return;
    }
    $version = $environment->getConfig()->get('plugin_version');
    $cachingAllowed = $environment->isProd();
    $coreModulePath = untrailingslashit(plugin_dir_url(dirname(__FILE__)) . 'Core');
    $hookName = 'admin_enqueue_scripts';
    $dynamicHookName = is_admin() ? $hookName : 'wp_enqueue_scripts';
    $isWooProductTableView = $this->isWooProductTableView();

    // Styles
    // The editor's animation picker shows all the loading animations: loaders.css (240 KB). Until 1.18.2 every page with a
    // table loaded it too. The site gets the default spinner here and the one animation of each table from loadLoaderStyle().
    // With Settings › "Load tables by AJAX" a table can come after the page: such sites keep all of them.
    $commonSettings = get_option('supsystic_tbl_settings');
    if (is_admin() || (is_array($commonSettings) && !empty($commonSettings['load_by_ajax_enabled']))) {
      $ui->add($ui->createStyle('supsystic-tables-tables-loaders-css')->setHookName($dynamicHookName)->setModuleSource($this, 'css/loaders.css')->setVersion('1.1.0')->setCachingAllowed($cachingAllowed));
    } else {
      $ui->add($ui->createStyle('supsystic-tables-tables-loaders-css')->setHookName($dynamicHookName)->setModuleSource($this, 'css/loaders/base.css')->setVersion(self::LOADERS_VERSION)->setCachingAllowed($cachingAllowed));
    }

    $ui->add($ui->createStyle('supsystic-tables-shortcode-css')->setHookName($dynamicHookName)->setModuleSource($this, 'css/tables.shortcode.css')->setVersion($version . '-icons-1')->setCachingAllowed($cachingAllowed));
    $ui->add($ui->createStyle('supsystic-tables-classic-design-css')->setHookName($dynamicHookName)->setModuleSource($this, 'css/tables.classic-design.css')->setVersion($version . '-classic-8')->setCachingAllowed($cachingAllowed));
    $ui->add($ui->createScript('supsystic-tables-classic-design-frontend')->setHookName($dynamicHookName)->setModuleSource($this, 'js/tables.classic-design.frontend.js')->addDependency('jquery')->setVersion($version . '-classic-4')->setCachingAllowed($cachingAllowed));

    // Scripts
    if (!$isWooProductTableView) {
      $this->loadRuleJS($ui);

      $this->loadHandsontable($ui);

      $this->loadEyeconColorpicker($ui);

      $this->loadJqueryToolbar($ui);

      $this->loadAceCssEditor($ui);
    }

    $this->loadDataTables($ui);

    if ($environment->isPro() && !$isWooProductTableView) {
      $this->loadFeatherLight($ui);
    }

    $ui->add($ui->createScript('supsystic-tables-datatables-numeral')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/numeral.min.js')->setVersion($version)->setCachingAllowed(true)->addDependency('jquery')->addDependency('supsystic-tables-datatables-js'));

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/jquery.dataTables.min.js')
        ->setVersion('1.10.23')
        ->setCachingAllowed(true)
        ->addDependency('jquery'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-shortcode')
        ->setHookName($dynamicHookName)
        ->setModuleSource($this, 'js/tables.shortcode.js')
        ->setVersion($version)
        ->setCachingAllowed($cachingAllowed)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js')
        ->addDependency('supsystic-tables-datatables-numeral'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-notify')
        ->setHookName($dynamicHookName)
        ->setSource($environment->getConfig()->get('plugin_url') . '/app/assets/js/notify.js')
        ->setVersion($version)
        ->setCachingAllowed($cachingAllowed)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js')
        ->addDependency('supsystic-tables-datatables-numeral'),
    );

    /* Backend scripts */

    if ($environment->isModule('tables')) {
      $ui->add($ui->createScript('jquery-ui-autocomplete')->setHookName($hookName));

      if ($environment->isAction('index')) {
        $listAssetVersion = $version . '-native-ssp-10';
        $ui->add($ui->createScript('supsystic-tables-tables-index-list')->setHookName($hookName)->setModuleSource($this, 'js/tables.admin.list.js')->setCachingAllowed($cachingAllowed)->setVersion($listAssetVersion)->addDependency('jquery-ui-dialog'));
        $ui->add($ui->createStyle('supsystic-tables-modals-ui-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.modals-ui.css')->setCachingAllowed($cachingAllowed)->setVersion($version . '-modals-3-gl1'));
        $ui->add($ui->createStyle('supsystic-tables-tables-index-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.index.css')->setCachingAllowed($cachingAllowed)->setVersion($listAssetVersion));
        $ui->add($ui->createStyle('jquery-slider')->setHookName($hookName)->setLocalSource('css/jquery-slider.css')->setCachingAllowed($cachingAllowed)->setVersion($version));
        $ui->add($ui->createStyle('jquery-ui-min')->setHookName($hookName)->setLocalSource('css/jquery-ui.min.css')->setCachingAllowed($cachingAllowed)->setVersion($version));
        /*$ui->add(
                    $ui->createStyle('jquery-ui-structure')
                        ->setHookName($hookName)
                        ->setLocalSource('css/jquery-ui.structure.min.css')
                        ->setCachingAllowed($cachingAllowed)
                        ->setVersion($version)
                );*/
        $ui->add($ui->createStyle('jquery-ui-theme')->setHookName($hookName)->setLocalSource('css/jquery-ui.theme.min.css')->setCachingAllowed($cachingAllowed)->setVersion($version));
      }

      if ($environment->isAction('view')) {
        $ui->add($ui->createStyle('supsystic-tables-tables-view')->setHookName($hookName)->setModuleSource($this, 'css/tables.view.css')->setCachingAllowed($cachingAllowed)->setVersion($version . '-gl1'));
        $ui->add($ui->createStyle('supsystic-tables-modals-ui-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.modals-ui.css')->setCachingAllowed($cachingAllowed)->setVersion($version . '-modals-9-gl1'));
        $ui->add($ui->createStyle('supsystic-tables-header-ui-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.header-ui.css')->addDependency('supsystic-tables-tables-view')->setCachingAllowed($cachingAllowed)->setVersion($version . '-header-ui-8-gl2'));
        $ui->add($ui->createScript('supsystic-tables-header-ui-js')->setHookName($hookName)->setModuleSource($this, 'js/tables.header-ui.js')->addDependency('jquery')->setCachingAllowed($cachingAllowed)->setVersion($version . '-header-ui-7'));

        $ui->add($ui->createScript('supsystic-tables-tables-model')->setHookName($hookName)->setModuleSource($this, 'js/tables.model.js')->setCachingAllowed($cachingAllowed)->setVersion($version . '-rows-1'));

        if ($isWooProductTableView) {
          $ui->add(
            $ui
              ->createScript('supsystic-tables-tables-view-woo-product')
              ->setHookName($hookName)
              ->setModuleSource($this, 'js/tables.view.woo-product.js')
              ->setDependencies(['jquery', 'jquery-ui-dialog', 'tables-core', 'supsystic-tables-tables-model'])
              ->setCachingAllowed($cachingAllowed)
              ->setVersion($version . '-woo-ui-3'),
          );
          $ui->add($ui->createStyle('supsystic-tables-classic-design-admin-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.classic-design.admin.css')->setVersion($version . '-gl1')->setCachingAllowed($cachingAllowed));
          $ui->add($ui->createStyle('supsystic-tables-settings-ui-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.settings-ui.css')->addDependency('supsystic-tables-header-ui-css')->setVersion($version . '-settings-ui-13-gl1')->setCachingAllowed($cachingAllowed));
          $ui->add($ui->createScript('supsystic-tables-settings-ui-js')->setHookName($hookName)->setModuleSource($this, 'js/tables.settings-ui.js')->addDependency('jquery')->setVersion($version . '-settings-ui-12')->setCachingAllowed($cachingAllowed));
          return;
        }

        // WordPress Media Library JavaScript APIs
        add_action($hookName, [$this, 'loadMediaScripts']);

        // Styles
        $ui->add($ui->createStyle('supsystic-tables-tables-editor-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.editor.css')->setCachingAllowed($cachingAllowed)->setVersion($version . '-gl1'));

        // Scripts
        $ui->add($ui->createScript('supsystic-tables-moment-duration-js')->setHookName($hookName)->setModuleSource($this, 'libraries/moment-duration-format.js')->setCachingAllowed(true)->setVersion('1.3.0')->addDependency('moment'));
        $ui->add($ui->createScript('supsystic-tables-slimscroll-js')->setHookName($hookName)->setModuleSource($this, 'libraries/slimscroll.min.js')->setCachingAllowed(true)->setVersion('1.3.8'));

        $ui->add($ui->createScript('supsystic-tables-editor-init-js')->setHookName($hookName)->setModuleSource($this, 'js/editor/tables.editor.js')->setCachingAllowed($cachingAllowed)->setVersion($version . '-range-1'));

        $ui->add($ui->createScript('supsystic-tables-editor-toolbar-js')->setHookName($hookName)->setModuleSource($this, 'js/editor/tables.editor.toolbar.js')->setCachingAllowed($cachingAllowed)->setVersion($version));

        $ui->add($ui->createScript('supsystic-tables-editor-formula-js')->setHookName($hookName)->setModuleSource($this, 'js/editor/tables.editor.formula.js')->setCachingAllowed($cachingAllowed)->setVersion($version)->addDependency('jquery-ui-autocomplete'));

        $ui->add($ui->createScript('supsystic-tables-tables-view')->setHookName($hookName)->setModuleSource($this, 'js/tables.view.js')->addDependency('supsystic-tables-editor-init-js')->setCachingAllowed($cachingAllowed)->setVersion($version . '-source-4'));
        $ui->add($ui->createStyle('supsystic-tables-classic-design-admin-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.classic-design.admin.css')->setVersion($version . '-classic-4-gl1')->setCachingAllowed($cachingAllowed));
        $ui->add($ui->createScript('supsystic-tables-classic-design-admin-js')->setHookName($hookName)->setModuleSource($this, 'js/tables.classic-design.js')->addDependency('supsystic-tables-tables-view')->setVersion($version . '-classic-8')->setCachingAllowed($cachingAllowed));
        // Table settings layout: section tabs, cards, search, PRO tab (free)
        $ui->add($ui->createStyle('supsystic-tables-settings-ui-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.settings-ui.css')->setDependencies(['supsystic-tables-header-ui-css', 'supsystic-tables-classic-design-admin-css'])->setVersion($version . '-settings-ui-13-gl1')->setCachingAllowed($cachingAllowed));
        $ui->add($ui->createScript('supsystic-tables-settings-ui-js')->setHookName($hookName)->setModuleSource($this, 'js/tables.settings-ui.js')->addDependency('supsystic-tables-classic-design-admin-js')->setVersion($version . '-settings-ui-12')->setCachingAllowed($cachingAllowed));
        if (!$environment->isPro()) {
          // PRO showcase on the Diagrams and Table History tabs of the free version
          $ui->add($ui->createStyle('supsystic-tables-pro-showcase-css')->setHookName($hookName)->setModuleSource($this, 'css/tables.pro-showcase.css')->setVersion($version . '-showcase-11-gl1')->setCachingAllowed($cachingAllowed));
          $ui->add($ui->createScript('supsystic-tables-pro-showcase-js')->setHookName($hookName)->setModuleSource($this, 'js/tables.pro-showcase.js')->addDependency('jquery')->setVersion($version . '-showcase-11')->setCachingAllowed($cachingAllowed));
        }
      }
    }
  }

  public function loadMediaScripts()
  {
    wp_enqueue_media();
  }

  protected function isWooProductTableView()
  {
    if (!is_admin() || !$this->getEnvironment()->isModule('tables', 'view')) {
      return false;
    }

    $tableId = isset($_GET['id']) ? absint($_GET['id']) : 0;
    if (!$tableId) {
      return false;
    }

    global $wpdb;
    $tableName = $wpdb->prefix . $this->getEnvironment()->getConfig()->get('db_prefix') . 'tables';
    $columns = $wpdb->get_col("DESC {$tableName}", 0);
    if (!is_array($columns)) {
      return false;
    }

    $select = [
      in_array('table_type', $columns, true) ? '`table_type`' : "'default' AS `table_type`",
      in_array('woo_settings', $columns, true) ? '`woo_settings`' : 'NULL AS `woo_settings`',
    ];
    $table = $wpdb->get_row($wpdb->prepare('SELECT ' . implode(', ', $select) . " FROM {$tableName} WHERE `id` = %d", $tableId));

    if (!is_object($table)) {
      return false;
    }
    if (!empty($table->table_type) && $table->table_type === 'woo_product_table') {
      return true;
    }

    $wooSettings = !empty($table->woo_settings) ? @unserialize($table->woo_settings, ['allowed_classes' => false]) : [];
    return is_array($wooSettings) && !empty($wooSettings['woocommerce']) && is_array($wooSettings['woocommerce']) && !empty($wooSettings['woocommerce']['enable']) && in_array($wooSettings['woocommerce']['enable'], ['on', '1', 1, true], true);
  }

  private function loadDataTables(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';
    $frontendHookName = 'wp_enqueue_scripts';
    $dynamicHookName = is_admin() ? $hookName : $frontendHookName;
    $coreModulePath = untrailingslashit(plugin_dir_url(dirname(__FILE__)) . 'Core');
    $tablesModulePath = untrailingslashit(plugin_dir_url(dirname(__FILE__)) . 'Tables');

    // The Elementor widget and Gutenberg block render a table outside of the
    // plugin's own admin page (Elementor's editor ajax round-trip, Gutenberg's
    // block-renderer REST preview), both of which are is_admin()=true / non
    // "tables" module requests that this guard would otherwise skip - leaving
    // tables.shortcode.js without its DataTables dependency and the table
    // stuck on its loading spinner. Those integrations force this filter true
    // for their own render.
    if (is_admin() && !$this->getEnvironment()->isModule('tables') && !apply_filters('supsystic_tables_force_load_display_assets', false)) {
      return;
    }

    $ui->add(
      $ui
        ->createStyle('supsystic-tables-datatables-css')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/css/lib/jquery.dataTables.min.css')
        ->setVersion('1.10.23')
        ->setCachingAllowed(true),
    );

    $ui->add(
      $ui
        ->createStyle('supsystic-tables-datatables-responsive-css')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/css/lib/responsive.dataTables.min.css')
        ->setVersion('2.0.5')
        ->setCachingAllowed(true),
    );

    $ui->add(
      $ui
        ->createStyle('supsystic-tables-datatables-fixed-columns-css')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/css/lib/fixedColumns.dataTables.min.css')
        ->setVersion('3.2.3')
        ->setCachingAllowed(true),
    );

    $ui->add(
      $ui
        ->createStyle('supsystic-tables-datatables-fixed-headers-css')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/css/lib/fixedHeader.dataTables.min.css')
        ->setVersion('3.1.3')
        ->setCachingAllowed(true),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/jquery.dataTables.min.js')
        ->setVersion('1.10.23')
        ->setCachingAllowed(true)
        ->addDependency('jquery'),
    );

    $ui->add(
      $ui
        ->createScript('intl.js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/intl.js')
        ->setVersion('1.10.23')
        ->setCachingAllowed(true)
        ->addDependency('jquery'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-responsive-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/dataTables.responsive.min.js')
        ->setVersion('2.0.2')
        ->setCachingAllowed(true)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-fixed-columns-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/dataTables.fixedColumns.min.js')
        ->setVersion('3.2.2')
        ->setCachingAllowed(true)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-fixed-headers-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/dataTables.fixedHeader.min.js')
        ->setVersion('3.2.2')
        ->setCachingAllowed(true)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-extensions-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/dataTables.customExtensions.js')
        ->setVersion('1.10.11')
        ->setCachingAllowed(true)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js'),
    );

    $ui->add($ui->createScript('moment')->setHookName($dynamicHookName)->setCachingAllowed(true));

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datetime-moment-js')
        ->setHookName($dynamicHookName)
        ->setSource($tablesModulePath . '/assets/libraries/datetime-moment.js')
        ->setCachingAllowed(true)
        ->setVersion('2.8.4')
        ->addDependency('jquery')
        ->addDependency('moment')
        ->addDependency('supsystic-tables-datatables-js'),
    );

    $ui->add(
      $ui
        ->createScript('supsystic-tables-datatables-natural-sort-js')
        ->setHookName($dynamicHookName)
        ->setSource($coreModulePath . '/assets/js/lib/natural.js')
        ->setVersion('1.10.11')
        ->setCachingAllowed(true)
        ->addDependency('jquery')
        ->addDependency('supsystic-tables-datatables-js'),
    );
  }

  private function loadFeatherLight(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';
    $dynamicHookName = is_admin() ? $hookName : 'wp_enqueue_scripts';

    if (is_admin() && !$this->getEnvironment()->isModule('tables', 'view')) {
      return;
    }

    $ui->add($ui->createScript('supsystic-tables-featherlight-js')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/featherlight/featherlight.min.js')->setCachingAllowed(true)->addDependency('jquery')->setVersion('1.7.13-safe-1'));

    $ui->add($ui->createStyle('supsystic-tables-tables-featherlight-css')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/featherlight/featherlight.min.css')->setCachingAllowed(true)->setVersion('1.7.13'));
  }

  private function loadRuleJS(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';
    $dynamicHookName = is_admin() ? $hookName : 'wp_enqueue_scripts';

    if (is_admin() && !$this->getEnvironment()->isModule('tables', 'view')) {
      return;
    }

    $version = $this->getEnvironment()->getConfig()->get('plugin_version') . '-safe-1';

    $ui->add($ui->createScript('supsystic-tables-rulejs-libs-js')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/ruleJS/ruleJS.lib.full.js')->setVersion($version));

    $ui->add($ui->createScript('supsystic-tables-rulejs-parser-js')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/ruleJS/parser.js'));

    $ui->add($ui->createScript('supsystic-tables-rulejs-js')->setHookName($dynamicHookName)->setModuleSource($this, 'libraries/ruleJS/ruleJS.js')->setVersion($version));
  }

  private function loadHandsontable(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';

    if (!is_admin() || (is_admin() && !$this->getEnvironment()->isModule('tables', 'view'))) {
      return;
    }

    // Styles
    $ui->add($ui->createStyle('supsystic-tables-handsontable-css')->setHookName($hookName)->setModuleSource($this, 'libraries/handsontable/handsontable.full.min.css')->setCachingAllowed(true)->setVersion('7.1.1'));

    $ui->add($ui->createStyle('supsystic-tables-rulejs-hot-css')->setHookName($hookName)->setModuleSource($this, 'libraries/ruleJS/handsontable.formula.css'));

    // Scripts
    $ui->add($ui->createScript('supsystic-tables-handsontable-js')->setHookName($hookName)->setModuleSource($this, 'libraries/handsontable/handsontable.min.js')->setCachingAllowed(true)->setVersion('7.1.1'));

    $ui->add($ui->createScript('supsystic-tables-rulejs-hot-js')->setHookName($hookName)->setModuleSource($this, 'libraries/ruleJS/handsontable.formula.js')->addDependency('supsystic-tables-handsontable-js')->setVersion($this->getEnvironment()->getConfig()->get('plugin_version') . '-formula-shift-1'));
  }

  private function loadEyeconColorpicker(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';

    if (!is_admin() || (is_admin() && !$this->getEnvironment()->isModule('tables', 'view'))) {
      return;
    }

    $ui->add($ui->createStyle('supsystic-tables-colorpicker-css')->setHookName($hookName)->setModuleSource($this, 'libraries/colorpicker/colorpicker.css')->setVersion('1.0.1-classic')->setCachingAllowed(true));

    $ui->add($ui->createScript('supsystic-tables-colorpicker-js')->setHookName($hookName)->setModuleSource($this, 'libraries/colorpicker/colorpicker.js')->setVersion('1.0.1-classic')->setCachingAllowed(true));
  }

  private function loadJqueryToolbar(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';

    if (!is_admin() || (is_admin() && !$this->getEnvironment()->isModule('tables', 'view'))) {
      return;
    }

    $ui->add($ui->createStyle('supsystic-tables-toolbar-css')->setHookName($hookName)->setModuleSource($this, 'libraries/toolbar/jquery.toolbars.css')->setCachingAllowed(true));

    $ui->add($ui->createScript('supsystic-tables-toolbar-js')->setHookName($hookName)->setModuleSource($this, 'libraries/toolbar/jquery.toolbar.js')->setCachingAllowed(true));
  }

  private function loadAceCssEditor(SupsysticTables_Ui_Module $ui)
  {
    $hookName = 'admin_enqueue_scripts';

    if (!is_admin() || (is_admin() && !$this->getEnvironment()->isModule('tables', 'view'))) {
      return;
    }

    $ui->add($ui->createScript('supsystic-tables-ace-editor-js')->setHookName($hookName)->setModuleSource($this, 'js/ace/ace.js')->setCachingAllowed(true)->setVersion('1.2.5'));

    $ui->add($ui->createScript('supsystic-tables-ace-editor-mode-js')->setHookName($hookName)->setModuleSource($this, 'js/ace/mode-css.js')->addDependency('supsystic-tables-ace-editor-js'));

    $ui->add($ui->createScript('supsystic-tables-ace-editor-theme-js')->setHookName($hookName)->setModuleSource($this, 'js/ace/theme-monokai.js')->addDependency('supsystic-tables-ace-editor-js'));
  }

  /**
   * The token of the table requests on the site (export, editable fields, server-side rows): with the table, see
   * SupsysticTables_Core_Module::loadDataTablesNonces(). A listener of the "before_table_render" filter: returns the table.
   * @param object $table
   * @return object
   */
  public function loadFrontendNonce($table)
  {
    if (!is_admin()) {
      wp_enqueue_script('dtgs_nonce_frontend');
    }
    return $table;
  }

  /**
   * The loading animation a table shows on the site: the file of that animation only (1-7 KB, Tables/assets/css/loaders/),
   * loaded with the table. The default spinner is in loaders/base.css, which comes with the other display assets.
   * A listener of the "before_table_render" filter (also called by PRO's charts): returns the table.
   * @param object $table
   * @return object
   */
  public function loadLoaderStyle($table)
  {
    if (is_admin() || !is_object($table) || empty($table->settings['tableLoader']['iconName'])) {
      return $table;
    }
    $name = (string) $table->settings['tableLoader']['iconName'];
    if ($name === 'default' || !preg_match('/^[a-z0-9-]{1,60}$/', $name) || !is_file(__DIR__ . '/assets/css/loaders/' . $name . '.css')) {
      return $table;
    }
    wp_enqueue_style('supsystic-tables-loader-' . $name, plugin_dir_url(__FILE__) . 'assets/css/loaders/' . $name . '.css', ['supsystic-tables-tables-loaders-css'], self::LOADERS_VERSION);
    return $table;
  }

  public function loadLanguageData($table)
  {
    // Table Language (texts of the controls: search, pagination, info): a language, the visitor's browser, English, or
    // Default = the plugin's language (Settings › Plugin language: the site's language on the site, the user's in the
    // admin). A table saved without the option is Default too.
    {
      $tableLang = !empty($table->settings['language']['file']) ? $table->settings['language']['file'] : 'default';
      $langModel = $this->getModule('tables')->getController()->getModel('languages', 'tables');
      $langList = $langModel->getDefaultLanguages();
      $langData = $langModel->getLanguagesData();
      if ($tableLang == 'default' && class_exists('SupsysticTablesI18n')) {
        $tableLang = $langModel->getLanguageForLocale(SupsysticTablesI18n::locale());
      }

      if ($tableLang == 'browser') {
        $browserLangs = explode(',', sanitize_text_field($_SERVER['HTTP_ACCEPT_LANGUAGE']));

        foreach ($browserLangs as $locale) {
          $lang = substr($locale, 0, 2);

          if (!empty($langList[$locale])) {
            $tableLang = $langList[$locale];
            break;
          }
          if (!empty($langList[$lang])) {
            $tableLang = $langList[$lang];
            break;
          }
        }
      }
      if (!empty($langData[$tableLang])) {
        if (is_admin()) {
          $table->settings['translation'] = $langData[$tableLang];
        } else {
          $this->getEnvironment()->getModule('ui')->localizeScript('tables-core', 'g_stbTblLangData', $langData[$tableLang]);
        }
      }
    }

    return $table;
  }

  public function getFontsList()
  {
    return [
      'ABeeZee',
      'Abel',
      'Abril Fatface',
      'Aclonica',
      'Acme',
      'Actor',
      'Adamina',
      'Advent Pro',
      'Aguafina Script',
      'Akronim',
      'Aladin',
      'Aldrich',
      'Alef',
      'Alegreya',
      'Alegreya SC',
      'Alegreya Sans',
      'Alegreya Sans SC',
      'Alex Brush',
      'Alfa Slab One',
      'Alice',
      'Alike',
      'Alike Angular',
      'Allan',
      'Allerta',
      'Allerta Stencil',
      'Allura',
      'Almendra',
      'Almendra Display',
      'Almendra SC',
      'Amarante',
      'Amaranth',
      'Amatic SC',
      'Amethysta',
      'Amiri',
      'Anaheim',
      'Andada',
      'Andika',
      'Angkor',
      'Annie Use Your Telescope',
      'Anonymous Pro',
      'Antic',
      'Antic Didone',
      'Antic Slab',
      'Anton',
      'Arapey',
      'Arbutus',
      'Arbutus Slab',
      'Architects Daughter',
      'Archivo Black',
      'Archivo Narrow',
      'Arimo',
      'Arizonia',
      'Armata',
      'Artifika',
      'Arvo',
      'Asap',
      'Asset',
      'Astloch',
      'Asul',
      'Atomic Age',
      'Aubrey',
      'Audiowide',
      'Autour One',
      'Average',
      'Average Sans',
      'Averia Gruesa Libre',
      'Averia Libre',
      'Averia Sans Libre',
      'Averia Serif Libre',
      'Bad Script',
      'Balthazar',
      'Bangers',
      'Basic',
      'Battambang',
      'Baumans',
      'Bayon',
      'Belgrano',
      'Belleza',
      'BenchNine',
      'Bentham',
      'Berkshire Swash',
      'Bevan',
      'Bigelow Rules',
      'Bigshot One',
      'Bilbo',
      'Bilbo Swash Caps',
      'Biryani',
      'Bitter',
      'Black Ops One',
      'Bokor',
      'Bonbon',
      'Boogaloo',
      'Bowlby One',
      'Bowlby One SC',
      'Brawler',
      'Bree Serif',
      'Bubblegum Sans',
      'Bubbler One',
      'Buenard',
      'Butcherman',
      'Butterfly Kids',
      'Cabin',
      'Cabin Condensed',
      'Cabin Sketch',
      'Caesar Dressing',
      'Cagliostro',
      'Calligraffitti',
      'Cambay',
      'Cambo',
      'Candal',
      'Cantarell',
      'Cantata One',
      'Cantora One',
      'Capriola',
      'Cardo',
      'Carme',
      'Carrois Gothic',
      'Carrois Gothic SC',
      'Carter One',
      'Caudex',
      'Cedarville Cursive',
      'Ceviche One',
      'Changa One',
      'Chango',
      'Chau Philomene One',
      'Chela One',
      'Chelsea Market',
      'Chenla',
      'Cherry Cream Soda',
      'Cherry Swash',
      'Chewy',
      'Chicle',
      'Chivo',
      'Cinzel',
      'Cinzel Decorative',
      'Clicker Script',
      'Coda',
      'Codystar',
      'Combo',
      'Comfortaa',
      'Coming Soon',
      'Concert One',
      'Condiment',
      'Content',
      'Contrail One',
      'Convergence',
      'Cookie',
      'Copse',
      'Corben',
      'Courgette',
      'Cousine',
      'Coustard',
      'Covered By Your Grace',
      'Crafty Girls',
      'Creepster',
      'Crete Round',
      'Crimson Text',
      'Croissant One',
      'Crushed',
      'Cuprum',
      'Cutive',
      'Cutive Mono',
      'Damion',
      'Dancing Script',
      'Dangrek',
      'Dawning of a New Day',
      'Days One',
      'Dekko',
      'Delius',
      'Delius Swash Caps',
      'Delius Unicase',
      'Della Respira',
      'Denk One',
      'Devonshire',
      'Dhurjati',
      'Didact Gothic',
      'Diplomata',
      'Diplomata SC',
      'Domine',
      'Donegal One',
      'Doppio One',
      'Dorsa',
      'Dosis',
      'Dr Sugiyama',
      'Droid Sans',
      'Droid Sans Mono',
      'Droid Serif',
      'Duru Sans',
      'Dynalight',
      'EB Garamond',
      'Eagle Lake',
      'Eater',
      'Economica',
      'Ek Mukta',
      'Electrolize',
      'Elsie',
      'Elsie Swash Caps',
      'Emblema One',
      'Emilys Candy',
      'Engagement',
      'Englebert',
      'Enriqueta',
      'Erica One',
      'Esteban',
      'Euphoria Script',
      'Ewert',
      'Exo',
      'Exo 2',
      'Expletus Sans',
      'Fanwood Text',
      'Fascinate',
      'Fascinate Inline',
      'Faster One',
      'Fasthand',
      'Fauna One',
      'Federant',
      'Federo',
      'Felipa',
      'Fenix',
      'Finger Paint',
      'Fira Mono',
      'Fira Sans',
      'Fjalla One',
      'Fjord One',
      'Flamenco',
      'Flavors',
      'Fondamento',
      'Fontdiner Swanky',
      'Forum',
      'Francois One',
      'Freckle Face',
      'Fredericka the Great',
      'Fredoka One',
      'Freehand',
      'Fresca',
      'Frijole',
      'Fruktur',
      'Fugaz One',
      'GFS Didot',
      'GFS Neohellenic',
      'Gabriela',
      'Gafata',
      'Galdeano',
      'Galindo',
      'Gentium Basic',
      'Gentium Book Basic',
      'Geo',
      'Geostar',
      'Geostar Fill',
      'Germania One',
      'Gidugu',
      'Gilda Display',
      'Give You Glory',
      'Glass Antiqua',
      'Glegoo',
      'Gloria Hallelujah',
      'Goblin One',
      'Gochi Hand',
      'Gorditas',
      'Goudy Bookletter 1911',
      'Graduate',
      'Grand Hotel',
      'Gravitas One',
      'Great Vibes',
      'Griffy',
      'Gruppo',
      'Gudea',
      'Gurajada',
      'Habibi',
      'Halant',
      'Hammersmith One',
      'Hanalei',
      'Hanalei Fill',
      'Handlee',
      'Hanuman',
      'Happy Monkey',
      'Headland One',
      'Henny Penny',
      'Herr Von Muellerhoff',
      'Hind',
      'Holtwood One SC',
      'Homemade Apple',
      'Homenaje',
      'IM Fell DW Pica',
      'IM Fell DW Pica SC',
      'IM Fell Double Pica',
      'IM Fell Double Pica SC',
      'IM Fell English',
      'IM Fell English SC',
      'IM Fell French Canon',
      'IM Fell French Canon SC',
      'IM Fell Great Primer',
      'IM Fell Great Primer SC',
      'Iceberg',
      'Iceland',
      'Imprima',
      'Inconsolata',
      'Inder',
      'Indie Flower',
      'Inika',
      'Irish Grover',
      'Istok Web',
      'Italiana',
      'Italianno',
      'Jacques Francois',
      'Jacques Francois Shadow',
      'Jaldi',
      'Jim Nightshade',
      'Jockey One',
      'Jolly Lodger',
      'Josefin Sans',
      'Josefin Slab',
      'Joti One',
      'Judson',
      'Julee',
      'Julius Sans One',
      'Junge',
      'Jura',
      'Just Another Hand',
      'Just Me Again Down Here',
      'Kalam',
      'Kameron',
      'Kantumruy',
      'Karla',
      'Karma',
      'Kaushan Script',
      'Kavoon',
      'Kdam Thmor',
      'Keania One',
      'Kelly Slab',
      'Kenia',
      'Khand',
      'Khmer',
      'Khula',
      'Kite One',
      'Knewave',
      'Kotta One',
      'Koulen',
      'Kranky',
      'Kreon',
      'Kristi',
      'Krona One',
      'Kurale',
      'La Belle Aurore',
      'Laila',
      'Lakki Reddy',
      'Lancelot',
      'Lateef',
      'Lato',
      'League Script',
      'Leckerli One',
      'Ledger',
      'Lekton',
      'Lemon',
      'Libre Baskerville',
      'Life Savers',
      'Lilita One',
      'Lily Script One',
      'Limelight',
      'Linden Hill',
      'Lobster',
      'Lobster Two',
      'Londrina Outline',
      'Londrina Shadow',
      'Londrina Sketch',
      'Londrina Solid',
      'Lora',
      'Love Ya Like A Sister',
      'Loved by the King',
      'Lovers Quarrel',
      'Luckiest Guy',
      'Lusitana',
      'Lustria',
      'Macondo',
      'Macondo Swash Caps',
      'Magra',
      'Maiden Orange',
      'Mako',
      'Mallanna',
      'Mandali',
      'Marcellus',
      'Marcellus SC',
      'Marck Script',
      'Margarine',
      'Marko One',
      'Marmelad',
      'Martel',
      'Martel Sans',
      'Marvel',
      'Mate',
      'Mate SC',
      'Maven Pro',
      'McLaren',
      'Meddon',
      'MedievalSharp',
      'Medula One',
      'Megrim',
      'Meie Script',
      'Merienda',
      'Merienda One',
      'Merriweather',
      'Merriweather Sans',
      'Metal',
      'Metal Mania',
      'Metamorphous',
      'Metrophobic',
      'Michroma',
      'Milonga',
      'Miltonian',
      'Miltonian Tattoo',
      'Miniver',
      'Miss Fajardose',
      'Modak',
      'Modern Antiqua',
      'Molengo',
      'Monda',
      'Monofett',
      'Monoton',
      'Monsieur La Doulaise',
      'Montaga',
      'Montez',
      'Montserrat',
      'Montserrat Alternates',
      'Montserrat Subrayada',
      'Moul',
      'Moulpali',
      'Mountains of Christmas',
      'Mouse Memoirs',
      'Mr Bedfort',
      'Mr Dafoe',
      'Mr De Haviland',
      'Mrs Saint Delafield',
      'Mrs Sheppards',
      'Muli',
      'Mystery Quest',
      'NTR',
      'Neucha',
      'Neuton',
      'New Rocker',
      'News Cycle',
      'Niconne',
      'Nixie One',
      'Nobile',
      'Nokora',
      'Norican',
      'Nosifer',
      'Nothing You Could Do',
      'Noticia Text',
      'Noto Sans',
      'Noto Serif',
      'Nova Cut',
      'Nova Flat',
      'Nova Mono',
      'Nova Oval',
      'Nova Round',
      'Nova Script',
      'Nova Slim',
      'Nova Square',
      'Numans',
      'Nunito',
      'Odor Mean Chey',
      'Offside',
      'Old Standard TT',
      'Oldenburg',
      'Oleo Script',
      'Oleo Script Swash Caps',
      'Open Sans',
      'Oranienbaum',
      'Orbitron',
      'Oregano',
      'Orienta',
      'Original Surfer',
      'Oswald',
      'Over the Rainbow',
      'Overlock',
      'Overlock SC',
      'Ovo',
      'Oxygen',
      'Oxygen Mono',
      'PT Mono',
      'PT Sans',
      'PT Sans Caption',
      'PT Sans Narrow',
      'PT Serif',
      'PT Serif Caption',
      'Pacifico',
      'Palanquin',
      'Palanquin Dark',
      'Paprika',
      'Parisienne',
      'Passero One',
      'Passion One',
      'Pathway Gothic One',
      'Patrick Hand',
      'Patrick Hand SC',
      'Patua One',
      'Paytone One',
      'Peddana',
      'Peralta',
      'Permanent Marker',
      'Petit Formal Script',
      'Petrona',
      'Philosopher',
      'Piedra',
      'Pinyon Script',
      'Pirata One',
      'Plaster',
      'Play',
      'Playball',
      'Playfair Display',
      'Playfair Display SC',
      'Podkova',
      'Poiret One',
      'Poller One',
      'Poly',
      'Pompiere',
      'Pontano Sans',
      'Port Lligat Sans',
      'Port Lligat Slab',
      'Pragati Narrow',
      'Prata',
      'Preahvihear',
      'Press Start 2P',
      'Princess Sofia',
      'Prociono',
      'Prosto One',
      'Puritan',
      'Purple Purse',
      'Quando',
      'Quantico',
      'Quattrocento',
      'Quattrocento Sans',
      'Questrial',
      'Quicksand',
      'Quintessential',
      'Qwigley',
      'Racing Sans One',
      'Radley',
      'Rajdhani',
      'Raleway',
      'Raleway Dots',
      'Ramabhadra',
      'Ramaraja',
      'Rambla',
      'Rammetto One',
      'Ranchers',
      'Rancho',
      'Ranga',
      'Rationale',
      'Ravi Prakash',
      'Redressed',
      'Reenie Beanie',
      'Revalia',
      'Ribeye',
      'Ribeye Marrow',
      'Righteous',
      'Risque',
      'Roboto',
      'Roboto Condensed',
      'Roboto Slab',
      'Rochester',
      'Rock Salt',
      'Rokkitt',
      'Romanesco',
      'Ropa Sans',
      'Rosario',
      'Rosarivo',
      'Rouge Script',
      'Rozha One',
      'Rubik Mono One',
      'Rubik One',
      'Ruda',
      'Rufina',
      'Ruge Boogie',
      'Ruluko',
      'Rum Raisin',
      'Ruslan Display',
      'Russo One',
      'Ruthie',
      'Rye',
      'Sacramento',
      'Sail',
      'Salsa',
      'Sanchez',
      'Sancreek',
      'Sansita One',
      'Sarina',
      'Sarpanch',
      'Satisfy',
      'Scada',
      'Scheherazade',
      'Schoolbell',
      'Seaweed Script',
      'Sevillana',
      'Seymour One',
      'Shadows Into Light',
      'Shadows Into Light Two',
      'Shanti',
      'Share',
      'Share Tech',
      'Share Tech Mono',
      'Shojumaru',
      'Short Stack',
      'Siemreap',
      'Sigmar One',
      'Signika',
      'Signika Negative',
      'Simonetta',
      'Sintony',
      'Sirin Stencil',
      'Six Caps',
      'Skranji',
      'Slabo 13px',
      'Slabo 27px',
      'Slackey',
      'Smokum',
      'Smythe',
      'Sniglet',
      'Snippet',
      'Snowburst One',
      'Sofadi One',
      'Sofia',
      'Sonsie One',
      'Sorts Mill Goudy',
      'Source Code Pro',
      'Source Sans Pro',
      'Source Serif Pro',
      'Special Elite',
      'Spicy Rice',
      'Spinnaker',
      'Spirax',
      'Squada One',
      'Sree Krushnadevaraya',
      'Stalemate',
      'Stalinist One',
      'Stardos Stencil',
      'Stint Ultra Condensed',
      'Stint Ultra Expanded',
      'Stoke',
      'Strait',
      'Sue Ellen Francisco',
      'Sumana',
      'Sunshiney',
      'Supermercado One',
      'Suranna',
      'Suravaram',
      'Suwannaphum',
      'Swanky and Moo Moo',
      'Syncopate',
      'Tangerine',
      'Taprom',
      'Tauri',
      'Teko',
      'Telex',
      'Tenali Ramakrishna',
      'Tenor Sans',
      'Text Me One',
      'The Girl Next Door',
      'Tienne',
      'Timmana',
      'Tinos',
      'Titan One',
      'Titillium Web',
      'Trade Winds',
      'Trocchi',
      'Trochut',
      'Trykker',
      'Tulpen One',
      'Ubuntu',
      'Ubuntu Condensed',
      'Ubuntu Mono',
      'Ultra',
      'Uncial Antiqua',
      'Underdog',
      'Unica One',
      'UnifrakturMaguntia',
      'Unkempt',
      'Unlock',
      'Unna',
      'VT323',
      'Vampiro One',
      'Varela',
      'Varela Round',
      'Vast Shadow',
      'Vesper Libre',
      'Vibur',
      'Vidaloka',
      'Viga',
      'Voces',
      'Volkhov',
      'Vollkorn',
      'Voltaire',
      'Waiting for the Sunrise',
      'Wallpoet',
      'Walter Turncoat',
      'Warnes',
      'Wellfleet',
      'Wendy One',
      'Wire One',
      'Yanone Kaffeesatz',
      'Yellowtail',
      'Yeseva One',
      'Yesteryear',
      'Zeyada',
    ];
  }

  public function getStandardFontsList()
  {
    return ['Georgia', 'Palatino Linotype', 'Times New Roman', 'Arial', 'Helvetica', 'Arial Black', 'Gadget', 'Comic Sans MS', 'Impact', 'Charcoal', 'Lucida Sans Unicode', 'Lucida Grande', 'Tahoma', 'Geneva', 'Trebuchet MS', 'Verdana', 'Geneva', 'Courier New', 'Courier', 'Lucida Console', 'Monaco'];
  }

  private function registerMenuItem()
  {
    $environment = $this->getEnvironment();
    $menu = $environment->getMenu();
    $plugin_menu = $this->getConfig()->get('plugin_menu');
    $capability = $plugin_menu['capability'];

    $item = $menu->createSubmenuItem();
    $item
      ->setCapability($capability)
      ->setMenuSlug($menu->getMenuSlug() . '#add')
      ->setMenuTitle($environment->translate('Add table'))
      ->setModuleName('tables')
      ->setPageTitle($environment->translate('Add table'));
    // Avoid conflicts with old vendor version
    if (method_exists($item, 'setSortOrder')) {
      $item->setSortOrder(20);
    }

    $menu->addSubmenuItem('add_table', $item);

    $item = $menu->createSubmenuItem();
    $item
      ->setCapability($capability)
      ->setMenuSlug($menu->getMenuSlug() . '&module=tables')
      ->setMenuTitle($environment->translate('Tables'))
      ->setModuleName('tables')
      ->setPageTitle($environment->translate('Tables'));
    // Avoid conflicts with old vendor version
    if (method_exists($item, 'setSortOrder')) {
      $item->setSortOrder(30);
    }

    $menu->addSubmenuItem('tables', $item);

    // We change Settings submenu position
    if ($menu->getSubmenuItem('settings')) {
      $settings = $menu->getSubmenuItem('settings');
      $menu->deleteSubmenuItem('settings');
      $menu->addSubmenuItem('settings', $settings);
    }
  }

  public function disallowIndexing($id)
  {
    $core = $this->getEnvironment()->getModule('core');
    $tables = $core->getModelsFactory()->get('tables');
    $settings = $tables->getSettings($id);

    if (!$settings) {
      return false;
    }
    if (!isset($settings['disallowIndexing'])) {
      return false;
    }
    $userAgent = (string) $this->getRequest()->headers->get('USER_AGENT');
    $pattern =
      '/(abachobot|acoon|aesop_com_spiderman|ah-ha.com crawler|appie|arachnoidea|architextspider|atomz|baidu|bing|bot|deepindex|esismartspider|ezresult|fast-webcrawler|feed|fido|fluffy the spider|gigabot|google|googlebot|gulliver|gulper|gulper|henrythemiragorobot|http|ia_archiver|jeevesteoma|kit-fireball|linkwalker|lnspiderguy|lycos_spider|mantraagent|mediapartners|msn|nationaldirectory-superspider|nazilla|openbot|openfind piranha,shark|robozilla|scooter|scrubby|search|slurp|sogou|sohu|soso|spider|tarantula|teoma_agent1|test|uk searcher spider|validator|w3c_validator|wdg_validator|webaltbot|webcrawler|websitepulse|wget|winona|yahoo|yodao|zyborg)/i';
    return (bool) preg_match($pattern, $userAgent);
  }

  public function aiNoticeCheck()
  {
    $option = $this->config('db_prefix') . 'aiNotice';
    $notice = get_option($option);
    if (!$notice) {
      update_option($option, [
        'time' => time() + 60 * 60 * 24 * 2,
        'shown' => false,
      ]);
    } elseif ($notice['shown'] === false && time() > $notice['time']) {
      add_action('admin_notices', [$this, 'showAiNotice']);
    }
  }

  public function showAiNotice()
  {
    print wp_kses_post($this->getTwig()->render('@tables/notice/ai.twig'));
  }

  public function wooProAddonAds()
  {
    $option = $this->config('db_prefix') . 'wooAdsNotice';
    $notice = get_option($option);
    if (!$notice) {
      update_option($option, [
        'time' => time() - 1000,
        'shown' => false,
      ]);
    } elseif ($notice['shown'] === false && time() > $notice['time']) {
      add_action('admin_notices', [$this, 'showWooAdsNotice']);
    }
  }

  public function showWooAdsNotice()
  {
    print wp_kses_post($this->getTwig()->render('@tables/notice/wooAds.twig'));
  }

  public function setIniLimits()
  {
    // Override local and wp limits
    if (strlen(ini_get('memory_limit')) < 4) {
      ini_set('memory_limit', '12000M');
    }
    if (strlen(ini_get('connect_timeout')) < 2) {
      ini_set('connect_timeout', 24000);
    }
    if (strlen(ini_get('max_execution_time')) < 2) {
      ini_set('max_execution_time', 24000);
    }
    if (strlen(ini_get('max_input_time')) < 2) {
      ini_set('max_input_time', 24000);
    }
  }

  /**
   * Executes after module loaded.
   */
  public function onAfterLoaded()
  {
    $config = $this->getEnvironment()->getConfig();
  }

  /**
   * Call wp footer manualy on broken themes to ensure than scripts are loaded
   */
  public function onShutdown()
  {
    $settings = get_option('supsystic_tbl_settings');
    if (empty($settings['disable_wp_footer_fix']) && !is_admin() && did_action('after_setup_theme') && did_action('get_footer') && !did_action('wp_footer')) {
      wp_footer();
    }
  }

  /**
   * Runs the callbacks after the table editor tabs rendered.
   */
  private function renderTableProSections()
  {
    $dispatcher = $this->getEnvironment()->getDispatcher();

    $dispatcher->on('tabs_rendered', [$this, 'afterTabsRendered']);
    $dispatcher->on('tabs_content_rendered', [$this, 'afterTabsContentRendered']);
  }

  /**
   * Renders the "TableHistory", "Source" and "AI" tabs.
   * @param \stdClass $table Current table
   */
  public function afterTabsRendered($table = null)
  {
    if ($this->isWooProductTable($table)) {
      return;
    }

    $twig = $this->getEnvironment()->getTwig();
    $twig->display('@tables/partials/historyTab.twig', []);
    $twig->display('@tables/partials/sourceTab.twig', []);
    $twig->display('@tables/partials/aiTab.twig', []);
  }

  /**
   * Renders the "TableHistory", "Source" and "AI" tabs content.
   * @param \stdClass $table Current table
   */
  public function afterTabsContentRendered($table)
  {
    if ($this->isWooProductTable($table)) {
      return;
    }

    $twig = $this->getEnvironment()->getTwig();
    $dispatcher = $this->getEnvironment()->getDispatcher();

    $twig->display($dispatcher->apply('table_history_tabs_content_template', ['@tables/partials/historyTabContent.twig']), $dispatcher->apply('table_history_tabs_content_data', [['table' => $table]]));
    $twig->display($dispatcher->apply('table_source_tabs_content_template', ['@tables/partials/sourceTabContent.twig']), $dispatcher->apply('table_source_tabs_content_data', [['table' => $table]]));
    $twig->display($dispatcher->apply('table_ai_tabs_content_template', ['@tables/partials/aiTabContent.twig']), $dispatcher->apply('table_ai_tabs_content_data', [['table' => $table, 'ai' => $this->getAiConnection()]]));
  }

  /**
   * How an AI assistant connects to this site, for the "AI" tab.
   * @return array
   */
  private function getAiConnection()
  {
    return [
      'mcpUrl' => 'https://mcp.supsystic.com/dt/mcp',
      'guideUrl' => 'https://supsystic.com/documentation/data-table-ai-setup-guide/',
      'siteUrl' => home_url(),
      'passwordsUrl' => admin_url('profile.php#application-passwords-section'),
      'passwordsAvailable' => function_exists('wp_is_application_passwords_available') && wp_is_application_passwords_available(),
    ];
  }

  private function isWooProductTable($table)
  {
    if (!is_object($table)) {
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

  public function getShortcodesList()
  {
    $environment = $this->getEnvironment();
    $config = $environment->getConfig();
    $dispatcher = $environment->getDispatcher();
    $shortcodes = [
      'shortcode' => [
        'name' => $config->get('shortcode_name'),
        'label' => $environment->translate('Table Shortcode'),
        'attrs' => '',
      ],
      'part_shortcode' => [
        'name' => $config->get('shortcode_part_name'),
        'label' => $environment->translate('Table Part Shortcode'),
        'attrs' => 'row=1-3 col=A,B',
      ],
      'cell_shortcode' => [
        'name' => $config->get('shortcode_cell_name'),
        'label' => $environment->translate('Cell Shortcode'),
        'attrs' => 'row=1 col=A',
      ],
      'value_shortcode' => [
        'name' => $config->get('shortcode_value_name'),
        'label' => $environment->translate('Value Shortcode'),
        'attrs' => 'row=1 col=A',
      ],
      'php_code' => [
        'name' => $config->get('shortcode_name'),
        'label' => $environment->translate('PHP code'),
        'attrs' => '',
      ],
    ];

    if ($this->getEnvironment()->isPro()) {
      // it should be here for compatibility with old pro versions
      $shortcodes['history_shortcode'] = [
        'name' => $config->get('shortcode_name'),
        'label' => $environment->translate('History Shortcode'),
        'attrs' => 'use_history=1',
      ];
      $shortcodes['sql_shortcode'] = [
        'name' => $config->get('shortcode_name'),
        'label' => $environment->translate('SQL Shortcode'),
        'attrs' => 'sql1=1 sql2="yes"',
      ];
    }

    return $dispatcher->apply('table-shortcodes-list', [$shortcodes]);
  }

  public function additionalCloningActions($clonedTable, $newTableId)
  {
    return $clonedTable;
  }

  public function excludeFromLazyLoad($classes)
  {
    array_push($classes, 'stbSkipLazy');
    return $classes;
  }
}

require_once 'Model/widget.php';

