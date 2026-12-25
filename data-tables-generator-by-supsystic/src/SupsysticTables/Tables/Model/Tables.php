<?php

class SupsysticTables_Tables_Model_Tables extends SupsysticTables_Core_BaseModel
{
  const SCRIPT_KEY = 'after_table_loaded_code';
  const OLD_SCRIPT_KEY = 'after_table_loaded_script';

  private $tableHistoryModel = null;
  private $allowedHtml = [];
  private $tablesTableColumns = [];
  private $tablesSchemasChecked = [];
  /** @var string[] MySQL charsets of the columns written, see fitToColumn() */
  private $columnCharsets = [];

  public function add(array $fields)
  {
    $fields = $this->fitTableFields($this->filterFieldsByTablesSchema($fields));
    return parent::add($fields);
  }

  public function set($id, array $fields)
  {
    $fields = $this->filterFieldsByTablesSchema($fields);
    if (count($fields) === 0) {
      return;
    }
    if (isset($fields['settings'])) {
      $fields['settings'] = $this->keepAfterLoadedScript($fields['settings'], $id);
    }
    $fields = $this->fitTableFields($fields);

    return parent::set($id, $fields);
  }

  /**
   * Title, settings and meta in the charset of their columns (B135, B166): on old sites the columns may keep latin1 or
   * cp1251, and WordPress refuses the whole query for one character they can not hold ("£" in cp1251). Settings and meta
   * are stored serialized, so the characters are replaced inside the values, before serializing; onTablesGet() and
   * getMeta() turn them back.
   * @param array $fields
   * @return array
   */
  private function fitTableFields(array $fields)
  {
    if (isset($fields['title']) && is_string($fields['title'])) {
      $fields['title'] = $this->fitToColumn($fields['title'], $this->getTable('tables'), 'title');
    }
    foreach (['settings', 'meta'] as $column) {
      if (isset($fields[$column])) {
        $fields[$column] = $this->fitSerialized($fields[$column], $column);
      }
    }

    return $fields;
  }

  /**
   * @param mixed $stored A value as it is stored: htmlspecialchars(serialize($value), ENT_QUOTES)
   * @param string $column Column of the tables table
   * @return mixed
   */
  private function fitSerialized($stored, $column)
  {
    $table = $this->getTable('tables');
    if (!is_string($stored) || !preg_match('/[^\x00-\x7F]/', $stored) || !$this->columnNeedsFit($table, $column)) {
      return $stored;
    }
    $value = @unserialize($this->fixIncorrectSerialize(htmlspecialchars_decode($stored, ENT_QUOTES)), ['allowed_classes' => false]);
    if (!is_array($value)) {
      return $stored;
    }
    $fitted = $this->fitToColumn($value, $table, $column);

    return $fitted === $value ? $stored : htmlspecialchars(serialize($fitted), ENT_QUOTES);
  }

  public function ensureTablesSchema()
  {
    $tableName = $this->getTable('tables');
    if (isset($this->tablesSchemasChecked[$tableName])) {
      return true;
    }
    if ((int) get_option($this->environment->getConfig()->get('db_prefix') . 'tables_schema_version', 0) >= SupsysticTables::TABLES_SCHEMA_VERSION) {
      $this->tablesSchemasChecked[$tableName] = true;
      return true;
    }
    $columns = $this->getTablesTableColumns(true);
    if (!is_array($columns) || count($columns) === 0) {
      return false;
    }

    $changed = false;
    if (!in_array('table_type', $columns, true)) {
      $this->safeQuery("ALTER TABLE {$tableName} ADD COLUMN `table_type` VARCHAR(64) NOT NULL DEFAULT 'default' AFTER `title`");
      $changed = true;
    }
    if (!in_array('woo_settings', $columns, true)) {
      $this->safeQuery("ALTER TABLE {$tableName} ADD COLUMN `woo_settings` TEXT NULL AFTER `settings`");
      $changed = true;
    }
    if (!in_array('history_settings', $columns, true)) {
      $afterColumn = in_array('woo_settings', $columns, true) || $this->tablesColumnExists('woo_settings', true) ? 'woo_settings' : 'settings';
      $this->safeQuery("ALTER TABLE {$tableName} ADD COLUMN `history_settings` TEXT NULL AFTER `{$afterColumn}`");
      $changed = true;
    }

    if ($changed) {
      $columns = $this->getTablesTableColumns(true);
    }

    if (in_array('table_type', $columns, true) && in_array('woo_settings', $columns, true)) {
      $this->safeQuery(
        "UPDATE {$tableName}
         SET `table_type` = 'woo_product_table'
         WHERE `table_type` = 'default'
           AND `woo_settings` IS NOT NULL
           AND `woo_settings` LIKE '%s:6:\"enable\";s:2:\"on\"%'"
      );
    }

    $this->tablesSchemasChecked[$tableName] = true;
    return true;
  }

  /**
   * Returns table column by index.
   * @param int $id Table id
   * @param int $index Column index
   * @return stdClass|null
   */
  public function getColumn($id, $index)
  {
    $query = $this->getColumnQuery($id)->where($this->getField('columns', 'index'), '=', (int) $index);

    $column = $this->db->get_row($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    return $column;
  }

  /**
   * Returns the array of the NOT extended tables
   *
   * @return null|array
   */
  public function getList()
  {
    $query = $this->getQueryBuilder()
      ->select('*')
      ->from($this->db->prefix . 'supsystic_tbl_tables')
      ->orderBy('id')
      ->order('DESC');

    return $this->db->get_results($query->build());
  }

  /**
   * Returns tables as id => label pairs, ready for a <select> dropdown
   * (classic widget, Elementor widget, Gutenberg block).
   *
   * @return array
   */
  public function getOptionsForSelect()
  {
    $options = [];

    foreach ((array) $this->getList() as $table) {
      if (empty($table->id)) {
        continue;
      }

      $title = !empty($table->title) ? wp_strip_all_tags($table->title) : sprintf(/* translators: %d: table id */ __('Table #%d', 'data-tables-generator-by-supsystic'), $table->id);
      $options[(int) $table->id] = sprintf('%s (ID: %d)', $title, (int) $table->id);
    }

    return $options;
  }

  public function getListTbl($params)
  {
    global $wpdb;
    $this->ensureTablesSchema();

    $textLike = !empty($params['search']['text_like']) ? sanitize_text_field($params['search']['text_like']) : '';
    $requestedOrderBy = !empty($params['orderBy']) ? sanitize_key($params['orderBy']) : 'id';
    $hasTableType = $this->tablesColumnExists('table_type');
    $allowedOrderBy = [
      'id' => 'id',
      'title' => 'title',
      'created_at' => 'created_at',
    ];
    if ($hasTableType) {
      $allowedOrderBy['table_type'] = 'table_type';
    }
    $orderBy = isset($allowedOrderBy[$requestedOrderBy]) ? $allowedOrderBy[$requestedOrderBy] : 'id';
    $sortOrder = !empty($params['sortOrder']) && strtoupper($params['sortOrder']) === 'ASC' ? 'ASC' : 'DESC';
    $rowsLimit = !empty($params['rowsLimit']) ? min(100, max(1, absint($params['rowsLimit']))) : 20;
    $limitStart = !empty($params['limitStart']) ? max(0, absint($params['limitStart'])) : 0;

    $wild = '%';
    $textLike = $wild . $wpdb->esc_like($textLike) . $wild;

    $select = $hasTableType ? '*' : "*, 'default' AS `table_type`";
    if ($hasTableType) {
      $prepare = $wpdb->prepare("SELECT {$select} FROM {$wpdb->prefix}supsystic_tbl_tables WHERE `id` LIKE %s OR `title` LIKE %s OR `table_type` LIKE %s ORDER BY `{$orderBy}` {$sortOrder} LIMIT %d OFFSET %d", $textLike, $textLike, $textLike, $rowsLimit, $limitStart);
    } else {
      $prepare = $wpdb->prepare("SELECT {$select} FROM {$wpdb->prefix}supsystic_tbl_tables WHERE `id` LIKE %s OR `title` LIKE %s ORDER BY `{$orderBy}` {$sortOrder} LIMIT %d OFFSET %d", $textLike, $textLike, $rowsLimit, $limitStart);
    }
    $results = $wpdb->get_results($prepare, ARRAY_A);
    return $results;
  }

  public function getTablesCount($search = [])
  {
    global $wpdb;
    $this->ensureTablesSchema();

    $textLike = !empty($search['text_like']) ? sanitize_text_field($search['text_like']) : '';
    $hasTableType = $this->tablesColumnExists('table_type');

    if ($textLike === '') {
      $query = $this->getQueryBuilder()
        ->select('COUNT(*)')
        ->from($this->db->prefix . 'supsystic_tbl_tables');

      return (int) $this->db->get_var($query->build());
    }

    $wild = '%';
    $textLike = $wild . $wpdb->esc_like($textLike) . $wild;

    if ($hasTableType) {
      $prepare = $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}supsystic_tbl_tables WHERE `id` LIKE %s OR `title` LIKE %s OR `table_type` LIKE %s",
        $textLike,
        $textLike,
        $textLike
      );
    } else {
      $prepare = $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}supsystic_tbl_tables WHERE `id` LIKE %s OR `title` LIKE %s",
        $textLike,
        $textLike
      );
    }

    return (int) $wpdb->get_var($prepare);
  }

  /**
   * Returns an array of the table columns.
   * @param int $id Table id
   * @return string[]
   */
  public function getColumns($id)
  {
    $query = $this->getColumnQuery($id)->orderBy($this->getField('columns', 'index'));

    $columns = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    if (count($columns) > 0) {
      foreach ($columns as $index => $column) {
        $columns[$index] = $column->title;
      }
    }

    return $columns;
  }

  /**
   * Adds a new column to the table.
   * @param int $id Table id
   * @param array|object $column Column data (index, title)
   */
  public function addColumn($id, $column)
  {
    if (!is_array($column) && !is_object($column)) {
      throw new InvalidArgumentException(sprintf('Second parameter must be an array or an instance of the stdClass, %s given.', gettype($column)));
    }

    $column = (array) $column;
    if (!array_key_exists('table_id', $column)) {
      $column['table_id'] = (int) $id;
    }

    foreach ((array) $column as $key => $value) {
      unset($column[$key]);
      $column[$this->getField('columns', $key)] = $value;
    }

    $query = $this->getQueryBuilder()->insertInto($this->getTable('columns'))->fields(array_keys($column))->values(array_values($column));

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  /**
   * Updates column data.
   * @param int $id Table id
   * @param int $index Column index
   * @param array|object $column Column data
   */
  public function setColumn($id, $index, $column)
  {
    if (!is_array($column) && !is_object($column)) {
      throw new InvalidArgumentException(sprintf('Second parameter must be an array or an instance of the stdClass, %s given.', gettype($column)));
    }

    $column = (array) $column;

    $query = $this->getQueryBuilder()->update($this->getTable('columns'))->fields(array_keys($column))->values(array_values($column))->where($this->getField('columns', 'table_id'), '=', (int) $id)->andWhere($this->getField('columns', 'index'), '=', (int) $index);

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  /**
   * Removes old columns and set a net columns for the table.
   * @param int $id Table id
   * @param array $columns An array of the columns with data.
   */
  public function setColumns($id, array $columns)
  {
    if (count($columns) === 0) {
      throw new InvalidArgumentException(__('Too few columns.', 'data-tables-generator-by-supsystic'));
    }

    try {
      $this->removeColumns($id);

      foreach ($columns as $index => $column) {
        if (is_string($column)) {
          $column = ['title' => $column];
        }

        $column = (array) $column;

        if (is_array($column) && !array_key_exists('index', $column)) {
          $column['index'] = $index;
        }

        $this->addColumn($id, (array) $column);
      }
    } catch (Throwable $e) {
      throw new RuntimeException(sprintf(/* translators: %s: error message */ __('Failed to set columns: %s', 'data-tables-generator-by-supsystic'), $e->getMessage()));
    }
  }

  /**
   * Removes table columns.
   * @param int $id Table id
   */
  public function removeColumns($id)
  {
    $query = $this->getQueryBuilder()->deleteFrom($this->getTable('columns'))->where('table_id', '=', (int) $id);

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  /**
   * Adds a row to the table.
   * @param int $id Table id
   * @param array $data An array of the row data
   * @return int
   */
  public function addRow($id, array $data)
  {
    $data = $this->fitToColumn($this->prepareRowsData($data), $this->getTable('rows'), 'data');

    $query = $this->getQueryBuilder()->insertInto($this->getTable('rows'))->fields($this->getField('rows', 'table_id'), $this->getField('rows', 'data'))->values((int) $id, serialize($data));

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    return $this->db->insert_id;
  }

  public function stripos_arr($haystack, $needle)
  {
    if (!is_array($needle)) {
      $needle = [$needle];
    }
    foreach ($needle as $what) {
      if (is_string($haystack) && ($pos = stripos($haystack, $what)) !== false) {
        return $pos;
      }
    }
    return false;
  }

  public function sanitize_array(&$array)
  {
    foreach ($array as $key => &$value) {
      if ($key === self::SCRIPT_KEY || $key === self::OLD_SCRIPT_KEY) {
        // Code stays as written, and only those who may publish unfiltered HTML can send it
        if (!is_string($value) || !current_user_can('unfiltered_html')) {
          unset($array[$key]);
        }
      } elseif ($key === 'customCss' && is_string($value)) {
        // CSS is not HTML: HTML filtering would break selectors like "a > b".
        $value = $this->sanitizeCss($value);
      } elseif (!is_array($value)) {
        $value = $this->sanitizeString($value);
      } else {
        self::sanitize_array($value);
      }
    }
    return $array;
  }

  /**
   * @return string The script of "Execute JS Script After Table Load" when it is switched on
   */
  public function getAfterLoadedScript($settings)
  {
    if (!isset($settings['features']['enable_after_table_loaded_script']) || $settings['features']['enable_after_table_loaded_script'] !== 'on') {
      return '';
    }

    return $this->getAfterLoadedCode($settings);
  }

  /**
   * @return string The code as written. Versions before 1.16.01 kept it in Base64 under the old key: it is read
   * here only for tables not saved since then, and the next save stores plain text.
   */
  public function getAfterLoadedCode($settings)
  {
    $features = isset($settings['features']) && is_array($settings['features']) ? $settings['features'] : [];
    if (isset($features[self::SCRIPT_KEY])) {
      return (string) $features[self::SCRIPT_KEY];
    }
    if (!empty($features[self::OLD_SCRIPT_KEY]) && is_string($features[self::OLD_SCRIPT_KEY])) {
      $code = base64_decode($features[self::OLD_SCRIPT_KEY], true);

      return $code === false ? '' : $code;
    }

    return '';
  }

  /**
   * Every save of settings comes through set(), the ones PRO makes too.
   * A user without the right to change the script can't change it and doesn't lose the one the table has.
   * @param string $settings The settings in the stored format
   * @return string The settings to store
   */
  private function keepAfterLoadedScript($settings, $id)
  {
    if (!is_string($settings) || current_user_can('unfiltered_html')) {
      return $settings;
    }
    $decoded = unserialize($this->fixIncorrectSerialize(htmlspecialchars_decode($settings, ENT_QUOTES)), ['allowed_classes' => false]);
    if (!is_array($decoded)) {
      return $settings;
    }
    $table = $this->getById((int) $id);
    $stored = $table && is_array($table->settings) && isset($table->settings['features']) ? $table->settings['features'] : [];
    $features = isset($decoded['features']) && is_array($decoded['features']) ? $decoded['features'] : [];
    foreach ([self::SCRIPT_KEY, self::OLD_SCRIPT_KEY, 'enable_after_table_loaded_script'] as $key) {
      unset($features[$key]);
      if (isset($stored[$key])) {
        $features[$key] = $stored[$key];
      }
    }
    if ($features) {
      $decoded['features'] = $features;
    }

    return htmlspecialchars(serialize($decoded), ENT_QUOTES);
  }

  public function sanitizeString($str)
  {
    $allowedHtml = $this->getAllowedHtml();
    if (!empty($str) && is_string($str)) {
      // Decode every layer of entity encoding BEFORE wp_kses(), so the filter sees the real
      // markup. The final decode is kept (stored values stay exactly as before), but it may
      // not create markup: entity-encoded text used to come back as live tags here.
      $str = $this->decodeAllEntities($str);
      $str = wp_kses($str, $allowedHtml);
      $str = str_replace('"&#039;', '&#39;', $str);
      $str = str_replace('&#039;"', '&#39;', $str);
      $str = $this->decodeWithoutNewMarkup($str, html_entity_decode($str, ENT_COMPAT));
    }
    return $str;
  }

  /**
   * Returns $decoded unless decoding $filtered produced a new tag opening ("<" followed by a
   * letter, "/", "!" or "?"; "2 < 4" is plain text); in that case it is filtered again.
   */
  private function decodeWithoutNewMarkup($filtered, $decoded)
  {
    $tagStart = '/<[a-zA-Z\/!?]/';
    if (preg_match_all($tagStart, $decoded) > preg_match_all($tagStart, $filtered)) {
      return wp_kses($decoded, $this->getAllowedHtml());
    }
    return $decoded;
  }

  /**
   * Custom CSS is printed inside a <style> element, where HTML filtering does not apply
   * (it would turn "a > b" into "a &gt; b"). CSS never needs "<", and without it the
   * value cannot close the <style> element.
   */
  public function sanitizeCss($css)
  {
    return str_replace('<', '', $this->decodeAllEntities((string) $css));
  }

  /**
   * Settings printed as raw HTML (description, signature) or inside <style> (custom CSS).
   * Applied on output too, so values saved by older versions and preview settings are safe.
   */
  public function sanitizeOutputSettings($settings)
  {
    if (!is_array($settings)) {
      return $settings;
    }
    foreach (['descriptionText', 'signatureText'] as $key) {
      if (isset($settings['elements'][$key]) && is_string($settings['elements'][$key])) {
        $settings['elements'][$key] = $this->sanitizeString($settings['elements'][$key]);
      }
    }
    if (isset($settings['styles']['customCss']) && is_string($settings['styles']['customCss'])) {
      $settings['styles']['customCss'] = $this->sanitizeCss($settings['styles']['customCss']);
    }
    return $settings;
  }

  /**
   * Decodes entities repeatedly until the string no longer changes (each pass shortens it,
   * so this always ends), which removes any number of nested encoding layers.
   * ENT_COMPAT keeps single quotes encoded exactly as before: row data is stored through
   * queries that rely on "'" never reaching SQL unencoded.
   */
  private function decodeAllEntities($str)
  {
    $str = (string) $str;
    do {
      $previous = $str;
      $str = html_entity_decode($str, ENT_COMPAT | ENT_HTML401, 'UTF-8');
    } while ($str !== $previous);
    return $str;
  }

  private function getAllowedHtml()
  {
    if (empty($this->allowedHtml)) {
      $allowedHtml = wp_kses_allowed_html();
      $newAllowedHtml = [
        'li' => [
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'ul' => [
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'ol' => [
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'i' => [
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'img' => [
          'src' => 1,
          'style' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'class' => 1,
          'alt' => 1,
          'class' => 1,
          'alignnone' => 1,
          'size-full' => 1,
          'wp-image-3300' => 1,
        ],
        'video' => [
          'src' => 1,
          'style' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'class' => 1,
          'poster' => 1,
          'autoplay' => 1,
          'controls' => 1,
          'crossorigin' => 1,
          'autobuffer' => 1,
          'buffered' => 1,
          'played' => 1,
          'loop' => 1,
          'muted' => 1,
          'preload' => 1,
        ],
        'track' => [
          'src' => 1,
          'kind' => 1,
          'label' => 1,
          'srclang' => 1,
        ],
        'source' => [
          'src' => 1,
          'type' => 1,
        ],
        'audio' => [
          'src' => 1,
          'style' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'class' => 1,
          'autoplay' => 1,
          'controls' => 1,
          'crossorigin' => 1,
          'loop' => 1,
          'muted' => 1,
          'preload' => 1,
        ],
        'iframe' => [
          'src' => 1,
          'style' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'class' => 1,
          'title' => 1,
          'allow' => 1,
          'allowfullscreen' => 1,
          'allowpaymentrequest' => 1,
          'csp' => 1,
          'height' => 1,
          'loading' => 1,
          'name' => 1,
          'referrerpolicy' => 1,
          'sandbox' => 1,
        ],
        'br' => [],
        'a' => [
          'target' => 1,
          'href' => 1,
          'download' => 1,
          'hreflang' => 1,
          'media' => 1,
          'rel' => 1,
          'type' => 1,
          'link' => 1,
          'style' => 1,
          'class' => 1,
          'data-quantity' => 1,
          'data-product_id' => 1,
          'data-product_sku' => 1,
          'add_to_cart_button ajax_add_to_cart' => 1,
          'ajax_add_to_cart' => 1,
          'add_to_cart_button' => 1,
        ],
        'href' => [
          'class' => 1,
          'data-quantity' => 1,
          'data-product_id' => 1,
          'data-product_sku' => 1,
          'add_to_cart_button ajax_add_to_cart' => 1,
          'ajax_add_to_cart' => 1,
          'add_to_cart_button' => 1,
        ],
        'hr' => [
          'align' => 1,
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'p' => [
          'style' => 1,
          'class' => 1,
          'id' => 1,
        ],
        'sup' => [],
        'sub' => [],
        'button' => [
          'autocomplete' => 1,
          'style' => 1,
          'class' => 1,
          'autofocus' => 1,
          'id' => 1,
          'utocomplete' => 1,
          'disabled' => 1,
          'form' => 1,
          'formenctype' => 1,
          'formmethod' => 1,
          'formnovalidate' => 1,
          'name' => 1,
          'formtarget' => 1,
          'type' => 1,
          'value' => 1,
        ],
      ];
      $allowedDiv = [
        'div' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'title' => 1,
          'id' => 1,
        ],
        'small' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'span' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'pre' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'p' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'br' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'hr' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'hgroup' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h1' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h2' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h3' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h4' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h5' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'h6' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'ul' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'ol' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'li' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'dl' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'dt' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'dd' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'strong' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'em' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'b' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'i' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'u' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'img' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'src' => 1,
          'alt' => 1,
        ],
        'a' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
          'href' => 1,
        ],
        'abbr' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'address' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'blockquote' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'area' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'audio' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'video' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'form' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'fieldset' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'label' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'input' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'value' => 1,
          'type' => 1,
          'id' => 1,
        ],
        'textarea' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'caption' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'table' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'tbody' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'td' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'tfoot' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'th' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'thead' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'tr' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'iframe' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'select' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,
        ],
        'option' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,

          'selected' => 1,
          'data-number' => 1,
          'value' => 1,
        ],
        'alt' => [
          'style' => 1,
          'title' => 1,
          'align' => 1,
          'class' => 1,
          'width' => 1,
          'height' => 1,
          'id' => 1,

          'selected' => 1,
          'data-number' => 1,
          'value' => 1,
        ],
      ];
      $ar1 = array_merge($allowedHtml, $newAllowedHtml);
      $ar2 = array_merge($allowedDiv, $ar1);

      $this->allowedHtml = $ar2;
    }
    return $this->allowedHtml;
  }

  public function prepareRowsData($data, $compress = true)
  {
    if (!is_array($data)) {
      $data = [];
    }
    if (!empty($data['cells'])) {
      $keys = [
        'd' => 'data',
        'cv' => 'calculatedValue',
        'fv' => 'formattedValue',
        'h' => 'hidden',
        'hc' => 'hiddenCell',
        'ic' => 'invisibleCell',
        't' => 'type',
        'f' => 'format',
        'bt' => 'baseType',
        'ft' => 'formatType',
        'do' => 'dateOrder',
        'm' => 'meta',
        'c' => 'comment',
      ];

      if ($compress) {
        foreach ($data['cells'] as &$cell) {
          if (isset($cell['comment']) && isset($cell['comment']['value'])) {
            $cell['comment']['value'] = htmlspecialchars($cell['comment']['value'], ENT_QUOTES);
          }
          if (!empty($cell['calculatedValue'])) {
            $cell['calculatedValue'] = htmlspecialchars((string) $cell['calculatedValue'], ENT_QUOTES);
          }
          if (!empty($cell['formattedValue'])) {
            $cell['formattedValue'] = htmlspecialchars((string) $cell['formattedValue'], ENT_QUOTES);
          }
          $cell['data'] = htmlspecialchars((string) $cell['data'], ENT_QUOTES);
          if (isset($cell['source']) && is_array($cell['source'])) {
            foreach ($cell['source'] as $i => $v) {
              $cell['source'][$i] = htmlspecialchars((string) $v, ENT_QUOTES);
            }
          }
        }
        foreach ($data['cells'] as &$cell) {
          foreach ($keys as $key => $val) {
            if (array_key_exists($val, $cell)) {
              $cell[$key] = $this->sanitizeString($cell[$val]);
              unset($cell[$val]);
            }
          }
        }
      } else {
        foreach ($data['cells'] as &$cell) {
          foreach ($keys as $key => $val) {
            if (array_key_exists($key, $cell)) {
              $cell[$val] = $this->sanitizeString($cell[$key]);
              unset($cell[$key]);
            }
          }
        }
        foreach ($data['cells'] as &$cell) {
          if (isset($cell['comment']) && isset($cell['comment']['value'])) {
            $cell['comment']['value'] = $this->decodePreparedCellValue($cell['comment']['value']);
          }
          if (!empty($cell['calculatedValue'])) {
            $cell['calculatedValue'] = $this->decodePreparedCellValue($cell['calculatedValue']);
          }
          if (!empty($cell['formattedValue'])) {
            $cell['formattedValue'] = $this->decodePreparedCellValue($cell['formattedValue']);
          }
          $cell['data'] = $this->decodePreparedCellValue($cell['data']);
          if (isset($cell['source']) && is_array($cell['source'])) {
            foreach ($cell['source'] as $i => $v) {
              $cell['source'][$i] = $this->decodePreparedCellValue($v);
            }
          }
        }
      }
    } else {
      $data['cells'] = [];
    }

    return $data;
  }

  private function decodePreparedCellValue($value)
  {
    $value = (string) $value;
    // The value was filtered before; decoding must not turn escaped text into new markup.
    return $this->decodeWithoutNewMarkup($value, html_entity_decode(htmlspecialchars_decode($value, ENT_QUOTES), ENT_QUOTES, 'UTF-8'));
  }

  /**
   * Returns all table rows
   * @param int $id Table id
   * @param int $limit limit
   * @param bool $asc
   * @param int $offset offset
   * @return array
   */
  public function getRows($id, $limit = 0, $asc = true, $offset = 0)
  {
    $query = $this->getQueryBuilder()->select($this->getField('rows', 'data'))->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'));

    if ($limit != 0) {
      $query
        ->order($asc ? 'ASC' : 'DESC')
        ->limit((int) $limit)
        ->offset((int) $offset);
    }

    $rows = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    if (count($rows) > 0) {
      foreach ($rows as $index => $row) {
        $rows[$index] = @unserialize($row->data, ['allowed_classes' => false]);
      }
    }

    foreach ($rows as &$row) {
      $row = $this->prepareRowsData($row, false);
    }

    return $rows;
  }

  /**
   * Returns the ids of the table rows only, in the same order as getRows().
   * Used by the editor's per-page save feature to know which real row id
   * corresponds to which position on the currently displayed page, without
   * touching the widely-used getRows() response shape.
   * @param int $id Table id
   * @param int $limit limit
   * @param int $offset offset
   * @return int[]
   */
  public function getRowIds($id, $limit = 0, $offset = 0)
  {
    $query = $this->getQueryBuilder()->select($this->getField('rows', 'id'))->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'));

    if ($limit != 0) {
      $query->limit((int) $limit)->offset((int) $offset);
    }

    $rows = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    $ids = [];
    foreach ($rows as $row) {
      $ids[] = (int) $row->id;
    }

    return $ids;
  }

  /**
   * Updates a set of existing rows in place, by their real row id, without
   * touching any other row of the table. Unlike setRows()/setRowsByPart()
   * (which replace the whole table's rows), this never deletes anything, so
   * it is safe to call for just a single page of a paginated editor.
   * @param int $tableId Table id
   * @param array $rowsById [ rowId => rowDataArray, ... ]
   */
  public function updateRowsByIds($tableId, array $rowsById)
  {
    $tableId = (int) $tableId;

    foreach ($rowsById as $rowId => $rowData) {
      $rowId = (int) $rowId;
      if ($rowId <= 0 || !is_array($rowData)) {
        continue;
      }

      $data = $this->prepareRowsData($rowData);

      // Scoped to table_id so a forged/foreign row id can never overwrite
      // another table's data.
      $update = $this->getQueryBuilder()
        ->update($this->getTable('rows'))
        ->where('id', '=', $rowId)
        ->andWhere($this->getField('rows', 'table_id'), '=', $tableId)
        ->set(['data' => serialize($data)]);

      $this->db->query($update->build());

      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }
    }
  }

  /**
   * Returns table rows with Id
   * @return array
   */
  public function getRowsWithId($id, $limit = 0, $asc = true, $offset = 0, $raw = false)
  {
    $query = $this->getQueryBuilder()->select('id, data')->from($this->getTable('rows'))->where('table_id', '=', (int) $id);

    if ($limit != 0) {
      $query
        ->order($asc ? 'ASC' : 'DESC')
        ->limit((int) $limit)
        ->offset((int) $offset);
    }
    $result = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    $rows = [];
    if (count($result) > 0) {
      foreach ($result as $index => $row) {
        $rows[$row->id] = @unserialize($row->data, ['allowed_classes' => false]);
      }
    }
    if (!$raw) {
      foreach ($rows as &$row) {
        $row = $this->prepareRowsData($row, false);
      }
    }

    return $rows;
  }

  /**
   * Returns needed table rows
   * @return array
   */
  public function getNeededRows($id, &$settings, $isSSP, $attributes = false, $export = false)
  {
    $source = $this->environment->isPro() && isset($settings['source']) ? $settings['source'] : '';
    if (isset($source['database']) && $source['database'] == 'on' && isset($source['dbTable'])) {
      $core = $this->environment->getModule('core');
      $dbTableModel = $core->getModelsFactory()->get('DBTables', 'tables');
      $settings['source']['dbValuesAsText'] = $this->isDbValuesAsText($id, $settings) ? 'on' : 'off';
      return $dbTableModel->getRowsData($settings, false, $attributes);
    }
    if ($this->environment->isWoo() && $this->environment->getModule('woocommerce') !== null) {
      $table = $this->getWooSettings($id);
      $tableSettings = is_string($table) ? @unserialize($table, ['allowed_classes' => false]) : [];
      $tableType = !empty($settings['tableType']) ? sanitize_key($settings['tableType']) : 'default';
      if ($tableType !== 'woo_product_table') {
        $dbTableType = $this->getTableType($id);
        if ($dbTableType === 'woo_product_table') {
          $tableType = $dbTableType;
        }
      }

      if ($tableType === 'woo_product_table' || $this->isWooSettingsEnabled($tableSettings)) {
        $settings['tableType'] = 'woo_product_table';
        if ($this->environment->getModule('woocommerce')->getController()) {
          return $this->environment->getModule('woocommerce')->getController()->getRows($id, $settings, false, false, false, $export);
        }
      }
    }
    if ($isSSP) {
      $cntHead = 1;
      $footers = [];
      if (isset($settings['elements']['head']) && $settings['elements']['head'] == 'on' && isset($settings['headerRowsCount']) && $settings['headerRowsCount'] > 0) {
        $headers = $this->getRows($id, $settings['headerRowsCount']);
      } else {
        $headers = $this->getRows($id, $cntHead);
      }
      if (isset($settings['elements']['foot']) && $settings['elements']['foot'] == 'on' && isset($settings['customFooter']) && $settings['customFooter'] == 'on' && isset($settings['footerRowsCount']) && $settings['footerRowsCount'] > 0) {
        $footers = $this->getRows($id, $settings['footerRowsCount'], false);
      }
      return array_merge($headers, $footers);
    }

    return $this->getRows($id);
  }

  /**
   * Returns needed table rows
   * @return array
   */
  public function getRowsByIds($id, &$settings, $ids, $attributes = false)
  {
    $source = $this->environment->isPro() && isset($settings['source']) ? $settings['source'] : '';

    if (isset($source['database']) && $source['database'] == 'on' && isset($source['dbTable'])) {
      $core = $this->environment->getModule('core');
      $dbTableModel = $core->getModelsFactory()->get('DBTables', 'tables');
      $settings['source']['dbValuesAsText'] = $this->isDbValuesAsText($id, $settings) ? 'on' : 'off';
      return $dbTableModel->getRowsData($settings, $ids, $attributes);
    }

    $bodyStop = $this->getCountRows($id);
    $bodyStart = 0;
    $offset = $bodyStart;
    $limit = 1000;
    $rows = [];
    $cnt = sizeof($ids);

    $query = $this->getQueryBuilder()->select($this->getField('rows', 'data'))->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'))->limit($limit);
    do {
      $query->offset($offset);
      $results = $this->db->get_results($query->build());
      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }

      foreach ($results as $i => $row) {
        $data = @unserialize($row->data, ['allowed_classes' => false]);
        if (!is_array($data)) {
          continue;
        }
        $index = array_search($data['cells'][0]['y'] ?? null, $ids);
        if ($index !== false) {
          $rows[$index] = $this->prepareRowsData($data, false);
        }
      }
      unset($results);
      $offset += $limit;
      if (sizeof($rows) >= $cnt) {
        break;
      }
    } while ($offset < $bodyStop);
    ksort($rows);
    return $rows;
  }

  /**
   * Returns count table rows
   * @return int
   */
  public function getCountRows($id)
  {
    $query = $this->getQueryBuilder()->select('count(*)')->from($this->getTable('rows'))->where('table_id', '=', (int) $id);

    $count = $this->db->get_row($query->build(), ARRAY_N);

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    return $count[0];
  }

  /**
   * Calc rows for AJAX page
   * @return array
   */
  public function getRowsByPart($id, $searchAll, $searchCols, $orderCol, $orderAsc, $start, $length, $header, $footer, $searchParams, $table, $rowFilter = null)
  {
    $sort = $orderCol !== false;
    $sorter = [];
    $search = sizeof($searchCols) > 0 || $searchAll !== false || $rowFilter !== null;
    $isWord = isset($searchParams['strictMatching']) && $searchParams['strictMatching'] == 'on';
    if ($isWord) {
      $searchAll = '~\b' . preg_quote($searchAll, '~') . '~i';
    }

    $rawData = !$sort && !$search;

    $recordsTotal = $this->getCountRows($id);
    $bodyStart = $header;
    $bodyStop = $recordsTotal - $footer - 1;
    $recordsTotal = $recordsTotal - $header - $footer;

    $query = $this->getQueryBuilder()->select('id, data')->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'));

    if ($rawData) {
      $recordsFiltered = $recordsTotal;
      $offset = $header + $start;

      if ((int) $length === -1) {
        //for all option in pagination
        $limit = $bodyStop;
      } else {
        $limit = $offset + $length - 1 > $bodyStop ? $bodyStop - $offset + 1 : $length;
      }

      $query->limit($limit)->offset($offset);
    } else {
      $printed = $this->getPrintedColumns($id, is_array($table->settings) ? $table->settings : []);
      $searchable = array_flip(array_filter($printed, 'is_int'));
      $orderCell = $sort && isset($printed[(int) $orderCol]) ? $printed[(int) $orderCol] : null;
      $offset = $bodyStart;
      $limit = 1000;
      $query->limit($limit);
      do {
        $query->offset($offset);
        $rows = $this->db->get_results($query->build());

        if ($this->db->last_error) {
          throw new RuntimeException($this->db->last_error);
        }

        foreach ($rows as $i => $row) {
          $values = $this->prepareRowsData(@unserialize($row->data, ['allowed_classes' => false]), false);

          $cells = $values['cells'];
          $filterCols = true;

          foreach ($searchCols as $j => $s) {
            if (!isset($printed[$j])) {
              continue;
            }
            if (!$this->searchInValue(isset($cells[$printed[$j]]['data']) ? $cells[$printed[$j]]['data'] : '', $s)) {
              $filterCols = false;
              break;
            }
          }
          if (!$filterCols || ($rowFilter !== null && !call_user_func($rowFilter, $cells))) {
            continue;
          }

          $filterAll = $searchAll === false;
          if (!$filterAll) {
            foreach ($cells as $j => $cell) {
              if (!isset($searchable[$j])) {
                continue;
              }
              $filterAll = $isWord ? preg_match($searchAll, $cell['data']) == 1 : stripos($cell['data'], $searchAll) !== false;
              if ($filterAll) {
                break;
              }
            }
          }
          if ($filterAll) {
            // The index column has no cell of its own: it keeps the order of the rows
            $sorter[$row->id] = $orderCell === null ? (int) $row->id : (isset($cells[$orderCell]['data']) ? $cells[$orderCell]['data'] : '');
          }
        }
        unset($rows);
        $offset += $limit;
      } while ($offset < $bodyStop);

      $recordsFiltered = count($sorter);
      if ($sort) {
        if ($orderAsc) {
          asort($sorter);
        } else {
          arsort($sorter);
        }
      }
      if ($start > 0 || $length > 0) {
        $sorter = array_slice($sorter, $start, $length, true);
      }
      $list = '0,';
      $num = 0;
      foreach ($sorter as $i => $v) {
        $list .= $i . ',';
        $sorter[$i] = $num;
        $num++;
      }

      $query = $this->getQueryBuilder()
        ->select('id, data')
        ->from($this->getTable('rows'))
        ->where('table_id', '=', (int) $id)
        ->andWhere('id', 'IN', substr($list, 0, -1));
    }

    $rows = $this->db->get_results($query->build());
    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }

    $num = 0;
    $data = [];
    foreach ($rows as $i => $row) {
      $values = $this->prepareRowsData(@unserialize($row->data, ['allowed_classes' => false]), false);

      $rowId = $row->id;
      $n = $sort ? $sorter[$rowId] : $num++;
      $data[$n] = $values;
    }

    if ($sort) {
      ksort($data);
    }
    return ['data' => $data, 'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered];
  }
  /**
   * The browser counts the columns it prints: the index column is one more, and a hidden cell is one less
   * (unless the table is set to search by hidden fields, then those cells are printed too).
   * @param int $id Table id
   * @param array $settings Settings of the table
   * @return array Number of a printed column => number of its cell, null for the index column.
   */
  private function getPrintedColumns($id, array $settings)
  {
    $columns = isset($settings['autoIndex']) && $settings['autoIndex'] === 'new' ? [null] : [];
    $printHidden = isset($settings['searching']['searchByHiddenField']) && $settings['searching']['searchByHiddenField'] === 'on';
    $rows = $this->getRows($id, 1);
    $cells = isset($rows[0]['cells']) && is_array($rows[0]['cells']) ? $rows[0]['cells'] : [];
    foreach ($cells as $index => $cell) {
      if ($printHidden || empty($cell['hiddenCell'])) {
        $columns[] = (int) $index;
      }
    }

    return $columns;
  }

  /**
   * Walks through the cells of all rows of the table body, part by part.
   * @param int $id Table id
   * @param int $header Rows in the header
   * @param int $footer Rows in the footer
   * @param callable $callback Takes the cells of a row
   */
  public function eachBodyRow($id, $header, $footer, $callback)
  {
    $stop = $this->getCountRows($id) - (int) $footer;
    $offset = (int) $header;
    $limit = 1000;
    $query = $this->getQueryBuilder()->select('id, data')->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'))->limit($limit);
    while ($offset < $stop) {
      $query->offset($offset);
      $rows = $this->db->get_results($query->build());
      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }
      foreach ($rows as $index => $row) {
        if ($offset + $index >= $stop) {
          break;
        }
        $values = $this->prepareRowsData(@unserialize($row->data, ['allowed_classes' => false]), false);
        call_user_func($callback, isset($values['cells']) ? $values['cells'] : []);
      }
      if (count($rows) < $limit) {
        break;
      }
      $offset += $limit;
    }
  }

  private function searchInValue($value, $searchs)
  {
    foreach ($searchs as $i => $search) {
      if (stripos($value, $search) !== false) {
        return true;
      }
    }
    return false;
  }

  /**
   * Sets the part of rows for the table
   * @param int $id Table id
   * @param array $rows An array of the rows
   */
  public function setRowsByPart($id, array $rows, $step, $last)
  {
    if (count($rows) === 0) {
      throw new InvalidArgumentException(__('Too few rows.', 'data-tables-generator-by-supsystic'));
    }
    $option_name = $this->environment->getConfig()->get('db_prefix') . 'last_row_id_' . $id;

    try {
      if (!($lastRowId = get_option($option_name))) {
        $query = $this->getQueryBuilder()
          ->select('MAX(' . $this->getField('rows', 'id') . ') as max')
          ->from($this->getTable('rows'))
          ->where($this->getField('rows', 'table_id'), '=', (int) $id);

        $lastRowId = $this->db->get_results($query->build());
        $lastRowId = $lastRowId[0]->max;
        update_option($option_name, $lastRowId);
      }
      $this->removeRowsByPart($id, $lastRowId, $step, $last);

      foreach ($rows as $row) {
        $this->addRow($id, $row);
      }

      if (!empty($last)) {
        // The call above already ran with $last=true (no LIMIT), so every row
        // with id <= $lastRowId is already gone; nothing left to clean up here.
        delete_option($option_name);
      }
    } catch (Throwable $e) {
      throw new RuntimeException(sprintf(/* translators: %s: error message */ __('Failed to set rows: %s', 'data-tables-generator-by-supsystic'), $e->getMessage()));
    }
  }

  public function removeRowsByPart($id, $lastRowId, $step, $last = false)
  {
    $query = $this->getQueryBuilder()->deleteFrom($this->getTable('rows'))->where($this->getField('rows', 'table_id'), '=', (int) $id)->andWhere($this->getField('rows', 'id'), '<=', (int) $lastRowId);

    if (!$last) {
      $query->limit((int) $step);
    }

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  public function removeLastRows($id, $count)
  {
    if ($count <= 0) {
      return;
    }

    $query = $this->getQueryBuilder()
      ->select('MAX(' . $this->getField('rows', 'id') . ') as max')
      ->from($this->getTable('rows'))
      ->where($this->getField('rows', 'table_id'), '=', (int) $id);

    $lastRowId = $this->db->get_row($query->build(), ARRAY_N);

    $query = $this->getQueryBuilder()->deleteFrom($this->getTable('rows'))->where($this->getField('rows', 'table_id'), '=', (int) $id)->andWhere($this->getField('rows', 'id'), '>', (int) ($lastRowId[0] - $count));

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  public function removeLastColumns($id, $from)
  {
    if ($from <= 0) {
      return;
    }

    $totalRows = $this->getCountRows($id);

    $query = $this->getQueryBuilder()->select('id, data')->from($this->getTable('rows'))->where('table_id', '=', (int) $id)->orderBy($this->getField('rows', 'id'));

    $limit = 400;
    $offset = 0;
    do {
      $query->limit($limit)->offset($offset);
      $rows = $this->db->get_results($query->build());

      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }

      foreach ($rows as $i => $row) {
        $values = @unserialize($row->data, ['allowed_classes' => false]);
        if (!is_array($values)) {
          continue;
        }
        if (!isset($values['cells']) || !is_array($values['cells'])) {
          $values['cells'] = [];
        }
        array_splice($values['cells'], $from);
        $this->updateRow($row->id, $values);
      }
      unset($rows);
      $offset += $limit;
    } while ($offset < $totalRows);
  }

  /**
   * Sets the rows for the table
   * @param int $id Table id
   * @param array $rows An array of the rows
   */
  public function setRows($id, array $rows, $remove = true)
  {
    if (count($rows) === 0) {
      throw new InvalidArgumentException(__('Too few rows.', 'data-tables-generator-by-supsystic'));
    }
    if (!$remove) {
      $this->addRows($id, $rows);
      return;
    }

    // The new rows are written first and the old ones are taken out only when all of them are in: a write that fails
    // half way (a value the database refuses, a lost connection) keeps the table as it was (B134). Rows are read in
    // the order of their ids, so the new rows take the places of the old ones.
    $oldIds = $this->getRowIds($id);
    $this->addRows($id, $rows, function () use ($id, $oldIds) {
      $this->deleteRowsById($id, $oldIds);
    });
  }

  /**
   * Adds rows to the table all together or not at all: in a transaction where the engine has them, and the rows
   * written so far are taken out by hand where it has not (MyISAM).
   * @param int $id Table id
   * @param array $rows
   * @param callable|null $afterInsert Runs in the same transaction after the rows are in
   * @return int[] Ids of the new rows
   */
  public function addRows($id, array $rows, $afterInsert = null)
  {
    $newIds = [];
    $this->transactionStart();
    try {
      foreach ($rows as $row) {
        $newIds[] = (int) $this->addRow($id, (array) $row);
      }
      if (is_callable($afterInsert)) {
        call_user_func($afterInsert);
      }
      $this->transactionCommit();
    } catch (Throwable $e) {
      $this->transactionRollback();
      try {
        $this->deleteRowsById($id, $newIds);
      } catch (Throwable $ignored) {
        // Nothing more can be done here; the first error is the one to report
      }
      throw new RuntimeException(sprintf(/* translators: %s: error message */ __('Failed to set rows: %s', 'data-tables-generator-by-supsystic'), $e->getMessage()));
    }

    return $newIds;
  }

  /**
   * Deletes the given rows of the table.
   * @param int $id Table id
   * @param int[] $rowIds
   */
  public function deleteRowsById($id, array $rowIds)
  {
    $rowIds = array_values(array_filter(array_map('intval', $rowIds)));
    foreach (array_chunk($rowIds, 500) as $chunk) {
      $this->db->query($this->db->prepare('DELETE FROM ' . $this->getTable('rows') . ' WHERE table_id = %d AND id IN (' . implode(',', $chunk) . ')', (int) $id));
      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }
    }
  }

  /**
   * The row at the given place of the table (0 = the first row), with its id.
   * @param int $id Table id
   * @param int $index
   * @return array|null ['id' => row id, 'row' => row data], or null when there is no such row
   */
  public function getRowAt($id, $index)
  {
    $ids = $this->getRowIds($id, 1, max(0, (int) $index));
    if (empty($ids)) {
      return null;
    }
    $data = $this->db->get_var($this->db->prepare('SELECT data FROM ' . $this->getTable('rows') . ' WHERE id = %d', (int) $ids[0]));
    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
    $row = @unserialize((string) $data, ['allowed_classes' => false]);

    return ['id' => (int) $ids[0], 'row' => $this->prepareRowsData(is_array($row) ? $row : [], false)];
  }

  /**
   * Values of a database table (PRO source "Database") are printed as text: no HTML, no shortcodes, so a table that
   * shows what visitors write (form entries of another plugin) can not carry a script (B110). The table setting
   * source.dbValuesAsText decides; without it the tables made after 1.18.2 have it on and the older ones off, so
   * their output stays as it was until the option is switched on.
   * @param int $id
   * @param array $settings
   * @return bool
   */
  public function isDbValuesAsText($id, $settings)
  {
    if (is_array($settings) && isset($settings['source']['dbValuesAsText'])) {
      return $settings['source']['dbValuesAsText'] === 'on';
    }
    $fromId = (int) get_option($this->environment->getConfig()->get('db_prefix') . 'db_text_from_id', 0);

    return $fromId > 0 && (int) $id >= $fromId;
  }

  /**
   * The settings without the logins and passwords of the FTP import and of the external database: the REST API (and the
   * AI agents on top of it) never gets them (B137).
   * @param array $settings
   * @param string[] $hidden Gets the paths that had a value
   * @return array
   */
  public function hideSecretSettings(array $settings, &$hidden = [])
  {
    $hidden = [];
    foreach (['features.import.ftp.login', 'features.import.ftp.password', 'source.dbLogin', 'source.dbPassword', 'source.dbName'] as $path) {
      $keys = explode('.', $path);
      $last = array_pop($keys);
      $node = &$settings;
      foreach ($keys as $key) {
        if (!isset($node[$key]) || !is_array($node[$key])) {
          unset($node);
          continue 2;
        }
        $node = &$node[$key];
      }
      if (isset($node[$last]) && $node[$last] !== '') {
        $node[$last] = '';
        $hidden[] = $path;
      }
      unset($node);
    }

    return $settings;
  }

  /**
   * The text a column of the plugin's tables can hold. Tables made on old sites may keep their text in latin1, cp1251
   * or utf8 (3 bytes) instead of utf8mb4, and WordPress refuses the whole query when one character does not fit
   * (B135). Such characters are kept as HTML entities (&#10003;), the way WordPress keeps emoji in utf8 tables; the
   * page shows them as before. Columns in utf8mb4 get the text as it is.
   * @param mixed $value A string, or an array of them (any depth)
   * @param string $table
   * @param string $column
   * @return mixed
   */
  public function fitToColumn($value, $table, $column)
  {
    if (!$this->columnNeedsFit($table, $column)) {
      return $value;
    }

    return $this->fitValue($value, $this->getColumnCharset($table, $column));
  }

  /**
   * Turns back the entities fitToColumn() made: only the characters the column can not hold, so a value reads as it was
   * typed. Columns in utf8mb4 are left alone.
   * @param mixed $value A string, or an array of them (any depth)
   * @param string $table
   * @param string $column
   * @return mixed
   */
  public function unfitFromColumn($value, $table, $column)
  {
    if (!$this->columnNeedsFit($table, $column)) {
      return $value;
    }

    return $this->unfitValue($value, $this->getColumnCharset($table, $column));
  }

  /**
   * @param string $table
   * @param string $column
   * @return bool The column can not hold every character
   */
  private function columnNeedsFit($table, $column)
  {
    $charset = $this->getColumnCharset($table, $column);

    return $charset !== '' && $charset !== 'utf8mb4' && $charset !== 'binary';
  }

  /**
   * @param string $table
   * @param string $column
   * @return string MySQL charset of the column, '' when unknown
   */
  private function getColumnCharset($table, $column)
  {
    $key = $table . '.' . $column;
    if (!isset($this->columnCharsets[$key])) {
      $charset = method_exists($this->db, 'get_col_charset') ? $this->db->get_col_charset($table, $column) : false;
      $this->columnCharsets[$key] = is_string($charset) ? strtolower($charset) : '';
    }

    return $this->columnCharsets[$key];
  }

  /**
   * @param mixed $value
   * @param string $charset MySQL charset of the column
   * @return mixed
   */
  private function unfitValue($value, $charset)
  {
    if (is_array($value)) {
      foreach ($value as $k => $v) {
        $value[$k] = $this->unfitValue($v, $charset);
      }
      return $value;
    }
    if (!is_string($value) || strpos($value, '&#') === false || !function_exists('mb_chr')) {
      return $value;
    }
    $self = $this;
    $result = preg_replace_callback('/&#(\d{3,7});/', function ($match) use ($self, $charset) {
      $code = (int) $match[1];
      $char = $code > 127 && $code <= 0x10ffff && ($code < 0xd800 || $code > 0xdfff) ? mb_chr($code, 'UTF-8') : false;
      // Only what fitValue() would have written: a character the column can hold was typed as an entity on purpose
      return is_string($char) && $self->fitsColumnCharset($char, $charset) === false ? $char : $match[0];
    }, $value);

    return is_string($result) ? $result : $value;
  }

  /**
   * @param string $char One UTF-8 character
   * @param string $charset MySQL charset
   * @return bool
   */
  public function fitsColumnCharset($char, $charset)
  {
    return $this->fitValue($char, $charset) === $char;
  }

  /**
   * @param mixed $value
   * @param string $charset MySQL charset of the column
   * @return mixed
   */
  private function fitValue($value, $charset)
  {
    if (is_array($value)) {
      foreach ($value as $k => $v) {
        $value[$k] = $this->fitValue($v, $charset);
      }
      return $value;
    }
    if (!is_string($value) || !preg_match('/[^\x00-\x7F]/', $value)) {
      return $value;
    }
    if ($charset === 'utf8' || $charset === 'utf8mb3') {
      // Only the characters outside the Basic Multilingual Plane (emoji and the like) need 4 bytes
      $fitted = preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($match) {
        return '&#' . mb_ord($match[0], 'UTF-8') . ';';
      }, $value);
      return is_string($fitted) ? $fitted : $value;
    }
    $encodings = [
      'latin1' => 'Windows-1252', 'cp1252' => 'Windows-1252', 'cp1251' => 'Windows-1251', 'cp1250' => 'Windows-1250', 'cp1256' => 'Windows-1256', 'cp1257' => 'Windows-1257',
      'latin2' => 'ISO-8859-2', 'latin5' => 'ISO-8859-9', 'latin7' => 'ISO-8859-13', 'greek' => 'ISO-8859-7', 'hebrew' => 'ISO-8859-8', 'koi8r' => 'KOI8-R', 'koi8u' => 'KOI8-U',
      'ascii' => 'ASCII', 'sjis' => 'SJIS', 'cp932' => 'SJIS-win', 'ujis' => 'EUC-JP', 'eucjpms' => 'eucJP-win', 'euckr' => 'EUC-KR', 'gb2312' => 'EUC-CN', 'gbk' => 'CP936', 'big5' => 'BIG-5',
    ];
    if (!isset($encodings[$charset]) || !function_exists('mb_convert_encoding') || !function_exists('mb_ord')) {
      return $value;
    }
    $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) {
      return $value;
    }
    $encoding = $encodings[$charset];
    $fitted = '';
    foreach ($chars as $char) {
      if (strlen($char) === 1) {
        $fitted .= $char;
        continue;
      }
      $back = @mb_convert_encoding((string) @mb_convert_encoding($char, $encoding, 'UTF-8'), 'UTF-8', $encoding);
      $fitted .= $back === $char ? $char : '&#' . mb_ord($char, 'UTF-8') . ';';
    }

    return $fitted;
  }

  public function setRowsImport($id, array $rows)
  {
    if (count($rows) === 0) {
      throw new InvalidArgumentException(__('Too few rows.', 'data-tables-generator-by-supsystic'));
    }

    try {
      // if($remove) {
      // 	$this->removeRows($id);
      // }

      foreach ($rows as $row) {
        $this->addRow($id, $row);
      }
    } catch (Throwable $e) {
      throw new RuntimeException(sprintf(/* translators: %s: error message */ __('Failed to set rows: %s', 'data-tables-generator-by-supsystic'), $e->getMessage()));
    }
  }

  /**
   * Update the rows by id
   */
  public function updateRow($id, $data, $raw = false)
  {
    if ($raw) {
      $data = $this->prepareRowsData($data);
    }
    $data = $this->fitToColumn($data, $this->getTable('rows'), 'data');
    $update = $this->getQueryBuilder()
      ->update($this->getTable('rows'))
      ->where('id', '=', (int) $id)
      ->set(['data' => serialize($data)]);

    $this->db->query($update->build());
    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  /**
   * Removes all table rows.
   * @param int $id Table id
   */
  public function removeRows($id)
  {
    $query = $this->getQueryBuilder()->deleteFrom($this->getTable('rows'))->where($this->getField('rows', 'table_id'), '=', (int) $id);

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  public function setMeta($id, array $meta)
  {
    $meta = $this->fitToColumn($meta, $this->getTable('tables'), 'meta');
    $query = $this->getQueryBuilder()
      ->update($this->getTable())
      ->where('id', '=', (int) $id)
      ->set(['meta' => htmlspecialchars(serialize($meta), ENT_QUOTES)]);

    $this->db->query($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
  }

  /**
   * Callback for SupsysticTables_Tables_Model_Tables::get()
   * @see SupsysticTables_Tables_Model_Tables::get()
   * @param object|null $table Table data
   * @return object|null
   */
  public function onTablesGet($table)
  {
    if (null === $table) {
      return $table;
    }

    $table->view_id = $table->id . '_' . mt_rand(1, 99999);
    $table->table_type = !empty($table->table_type) ? sanitize_key($table->table_type) : 'default';
    if (isset($table->title) && is_string($table->title)) {
      $table->title = $this->unfitFromColumn($table->title, $this->getTable('tables'), 'title');
    }
    $table->columns = $this->getColumns($table->id);

    $table->settings = htmlspecialchars_decode((string) $table->settings, ENT_QUOTES);
    $table->settings = $this->fixIncorrectSerialize($table->settings);
    $table->settings = unserialize($table->settings, ['allowed_classes' => false]);
    if (is_array($table->settings)) {
      $table->settings = $this->unfitFromColumn($table->settings, $this->getTable('tables'), 'settings');
    }
    if (is_array($table->settings) && (empty($table->settings['tableType']) || ($table->table_type !== 'default' && $table->settings['tableType'] !== $table->table_type))) {
      $table->settings['tableType'] = $table->table_type;
    }

    // rev 41
    if (property_exists($table, 'meta')) {
      $table->meta = htmlspecialchars_decode((string) $table->meta, ENT_QUOTES);
      $table->meta = $this->fixIncorrectSerialize($table->meta);
      $table->meta = unserialize($table->meta, ['allowed_classes' => false]);
      if (is_array($table->meta)) {
        $table->meta = $this->unfitFromColumn($table->meta, $this->getTable('tables'), 'meta');
      }
    }

    return $table;
  }

  public function onTablesGetPro($table)
  {
    // This method load twice all rows in backend second call go via ajax.
    // Need to fix.
    if (null === $table) {
      return $table;
    }
    if (!empty($table->history_settings)) {
      $table->historySettings = htmlspecialchars_decode((string) $table->history_settings);
      $table->historySettings = $this->fixIncorrectSerialize($table->historySettings);
      $table->historySettings = unserialize($table->historySettings, ['allowed_classes' => false]);
    }
    if (!empty($table->woo_settings)) {
      $table->woo_settings = htmlspecialchars_decode((string) $table->woo_settings);
      $table->woo_settings = $this->fixIncorrectSerialize($table->woo_settings);
      $table->woo_settings = unserialize($table->woo_settings, ['allowed_classes' => false]);
      if ($this->isWooSettingsEnabled($table->woo_settings)) {
        $table->table_type = 'woo_product_table';
        if (is_array($table->settings)) {
          $table->settings['tableType'] = 'woo_product_table';
        }
      }
    }

    return $table;
  }

  private function isWooSettingsEnabled($wooSettings)
  {
    if (!is_array($wooSettings) || empty($wooSettings['woocommerce']) || !is_array($wooSettings['woocommerce']) || empty($wooSettings['woocommerce']['enable'])) {
      return false;
    }

    return in_array($wooSettings['woocommerce']['enable'], ['on', '1', 1, true], true);
  }

  /**
   * Filter for SupsysticTables_Tables_Model_Tables::getAll()
   * @see SupsysticTables_Tables_Model_Tables::getAll()
   * @param object[] $tables An array of the tables data
   * @return object[]
   */
  public function onTablesGetAll($tables)
  {
    if (null === $tables || (is_array($tables) && count($tables) === 0)) {
      return $tables;
    }

    return array_map([$this, 'onTablesGet'], $tables);
  }

  /**
   * Callback for SupsysticTables_Core_BaseModel::removeById()
   * @see SupsysticTables_Core_BaseModel::removeById()
   * @param int $id Table id
   * @return object|null
   */
  public function onTablesRemove($id)
  {
    if (empty($id)) {
      return null;
    }

    $this->removeRows($id);

    return null;
  }

  /**
   * {@inheritdoc}
   *
   * Adds filters for the methods get() and getAll().
   */
  public function onInstanceReady()
  {
    parent::onInstanceReady();

    $dispatcher = $this->environment->getDispatcher();

    $dispatcher->on('tables_get', [$this, 'onTablesGet']);
    $dispatcher->on('tables_get', [$this, 'onTablesGetPro']);
    $dispatcher->on('tables_remove', [$this, 'onTablesRemove']);
    // No reason to fetch all data from all tables when we need only tables list
    // $dispatcher->on('tables_get_all', array($this, 'onTablesGetAll'));
  }

  protected function getColumnQuery($id)
  {
    return $this->getQueryBuilder()->select($this->getField('columns', 'title'))->from($this->getTable('columns'))->where('table_id', '=', (int) $id);
  }
  public function fixIncorrectSerialize($string)
  {
    $string = (string) $string;
    // at first, check if "fixing" is really needed at all. After that, security checkup.
    if (@!unserialize($string, ['allowed_classes' => false]) && preg_match('/^[aOs]:/', $string)) {
      $string = preg_replace_callback(
        '/s\:(\d+)\:\"(.*?)\";/s',
        function ($matches) {
          return 's:' . strlen($matches[2]) . ':"' . $matches[2] . '";';
        },
        $string,
      );
    }
    return $string;
  }
  public function getSettings($id)
  {
    $query = $this->getQueryBuilder()->select($this->getField('tables', 'settings'))->from($this->getTable('tables'))->where('id', '=', (int) $id);

    $result = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
    if (!empty($result)) {
      $result = $result[0]->settings;
      $resultWithSlashes = htmlspecialchars_decode((string) $result, ENT_QUOTES);
      $resultWithSlashes = $this->fixIncorrectSerialize($resultWithSlashes);
      $result = unserialize($resultWithSlashes, ['allowed_classes' => false]);
      if (is_array($result)) {
        $result = $this->unfitFromColumn($result, $this->getTable('tables'), 'settings');
      }
    }
    return $result;
  }

  public function getMeta($id)
  {
    $query = $this->getQueryBuilder()->select($this->getField('tables', 'meta'))->from($this->getTable('tables'))->where('id', '=', (int) $id);

    $result = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
    if (!empty($result)) {
      $result = $result[0]->meta;
      $resultWithSlashes = htmlspecialchars_decode((string) $result, ENT_QUOTES);
      $resultWithSlashes = $this->fixIncorrectSerialize($resultWithSlashes);
      $result = unserialize($resultWithSlashes, ['allowed_classes' => false]);
      if (is_array($result)) {
        $result = $this->unfitFromColumn($result, $this->getTable('tables'), 'meta');
      }
    }

    return $result;
  }

  /**
   * @param $tableIds
   *
   * @return array
   */
  public function getPostIdsByTableIds($tableIds)
  {
    $postIds = [];
    $query = $this->getQueryBuilder()
      ->select('*')
      ->from($this->db->prefix . 'posts')
      ->where('post_content', 'LIKE', '%[supsystic-tables%')
      ->andWhere('post_type', '=', 'post')
      ->andWhere('post_status', '=', 'publish')
      ->orWhere('post_type', '=', 'page')
      ->andWhere('post_status', '=', 'publish')
      ->andWhere('post_content', 'LIKE', '%[supsystic-tables%')
      ->orderBy('id')
      ->order('ASC');
    $postsWithTables = $this->db->get_results($query->build());

    if ($postsWithTables) {
      foreach ($postsWithTables as $parsingPost) {
        $content = $parsingPost->post_content;

        if (preg_match_all('|\[supsystic-tables\s+id=[\'"]?(\d+)[\'"]?\s*?\]|', $content, $matches)) {
          array_shift($matches);
          foreach ($matches[0] as $matchedTableId) {
            if (in_array($matchedTableId, $tableIds)) {
              $postIds[$parsingPost->ID]['tables'][] = $matchedTableId;
            }
          }
        }
      }
    }
    return $postIds;
  }

  /**
   * @param array $tokens
   *
   * @return array
   */
  public function getTableIdsBySearchTokens($tokens)
  {
    global $wpdb;
    $tempIds = [];
    $step = 0;
    foreach ($tokens as $token) {
      $token = $wpdb->esc_like(sanitize_text_field($token));
      $step++;
      $query = $this->getQueryBuilder()
        ->select('DISTINCT table_id')
        ->from($this->getTable('rows'))
        ->where('data', 'LIKE', "%{$token}%");
      $tables = $this->db->get_results($query->build());

      if ($this->db->last_error) {
        throw new RuntimeException($this->db->last_error);
      }

      foreach ($tables as $table) {
        $id = $table->table_id;
        if ($step == 1) {
          $tempIds[$id] = 1;
        } elseif (isset($tempIds[$id])) {
          $tempIds[$id]++;
        }
      }
    }

    $tableIds = [];
    foreach ($tempIds as $id => $flag) {
      if ($flag == $step) {
        array_push($tableIds, $id);
      }
    }
    return $tableIds;
  }

  /**
   * Returns all table rows where data LIKE
   * @param int $id Table id
   * @return array
   */
  public function getRowsLike($id, $tokens)
  {
    global $wpdb;

    $firstToken = $wpdb->esc_like(sanitize_text_field(array_shift($tokens)));
    $query = $this->getQueryBuilder()
      ->select($this->getField('rows', '*'))
      ->from($this->getTable('rows'))
      ->where('data', 'LIKE', "%{$firstToken}%")
      ->orderBy($this->getField('rows', 'id'));

    foreach ($tokens as $token) {
      $token = $wpdb->esc_like(sanitize_text_field(trim($token)));
      $query->orWhere('data', 'LIKE', "%{$token}%");
    }
    $query->andWhere('table_id', '=', (int) $id);
    $rows = $this->db->get_results($query->build());

    if ($this->db->last_error) {
      throw new RuntimeException($this->db->last_error);
    }
    return $rows;
  }

  public function tablesColumnExists($column, $refresh = false)
  {
    $column = sanitize_key($column);
    $columns = $this->getTablesTableColumns($refresh);

    return is_array($columns) && in_array($column, $columns, true);
  }

  private function getTablesTableColumns($refresh = false)
  {
    global $wpdb;
    $tableName = $this->getTable('tables');
    if (isset($this->tablesTableColumns[$tableName]) && !$refresh) {
      return $this->tablesTableColumns[$tableName];
    }
    $columns = $wpdb->get_col("DESC {$tableName}", 0);

    $this->tablesTableColumns[$tableName] = is_array($columns) ? $columns : [];
    return $this->tablesTableColumns[$tableName];
  }

  private function filterFieldsByTablesSchema(array $fields)
  {
    $this->ensureTablesSchema();
    $columns = $this->getTablesTableColumns();

    if (!is_array($columns) || count($columns) === 0) {
      return $fields;
    }

    foreach (array_keys($fields) as $field) {
      if (!in_array($field, $columns, true)) {
        unset($fields[$field]);
      }
    }

    return $fields;
  }

  // Fix for compatibility with old pro versions
  private function getTableHistoryModel()
  {
    if (!$this->tableHistoryModel) {
      $core = $this->environment->getModule('core');
      $this->tableHistoryModel = $core->getModelsFactory()->get('history', 'tables');
    }
    return $this->tableHistoryModel;
  }

  public function getAllTableHistory($tableId)
  {
    return $this->getTableHistoryModel()->getAllTableHistory($tableId);
  }

  public function getUserTableHistory($userId, $tableId, $period = null)
  {
    return $this->getTableHistoryModel()->getUserTableHistory($userId, $tableId, $period = null);
  }

  public function _checkUserTableHistoryByPeriod($tableId, $history, $period = null)
  {
    return $this->getTableHistoryModel()->_checkUserTableHistoryByPeriod($tableId, $history, $period = null);
  }

  public function updateUserTableHistory($userId, $tableId, $data, $period = null)
  {
    return $this->getTableHistoryModel()->updateUserTableHistory($userId, $tableId, $data, $period = null);
  }

  public function createUserTableHistory($userId, $tableId)
  {
    return $this->getTableHistoryModel()->createUserTableHistory($userId, $tableId);
  }

  public function _afterSimpleGet($historyTable)
  {
    return $this->getTableHistoryModel()->_afterSimpleGet($historyTable);
  }

  public function getHistorySettings($id)
  {
    return $this->getTableHistoryModel()->getHistorySettings($id);
  }

  public function setHistorySettings($id, $settings)
  {
    return $this->getTableHistoryModel()->setHistorySettings($id, $settings);
  }

  public function getWooSettings($id)
  {
    $this->ensureTablesSchema();
    if (!$this->tablesColumnExists('woo_settings')) {
      return '';
    }

    $query = $this->getQueryBuilder()->select($this->getField('tables', 'woo_settings'))->from($this->getTable('tables'))->where('id', '=', (int) $id);

    $rows = $this->db->get_var($query->build());
    return $rows;
  }

  public function getTableType($id)
  {
    $this->ensureTablesSchema();
    if (!$this->tablesColumnExists('table_type')) {
      return 'default';
    }

    $query = $this->getQueryBuilder()->select($this->getField('tables', 'table_type'))->from($this->getTable('tables'))->where('id', '=', (int) $id);
    $type = $this->db->get_var($query->build());

    return !empty($type) ? sanitize_key($type) : 'default';
  }
}
