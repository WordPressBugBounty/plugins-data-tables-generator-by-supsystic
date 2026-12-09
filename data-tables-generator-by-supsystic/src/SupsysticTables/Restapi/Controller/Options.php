<?php

/**
 * Class SupsysticTables_Restapi_Controller_Options
 *
 * Table options, cell formatting and hidden rows/columns (free and PRO; the PRO options need an active PRO licence).
 * Data sources, custom JavaScript and editing on the site are not changed here (see SupsysticTables_Restapi_Options).
 *
 * Routes:
 *   GET /wp-json/supsystic-tables/v1/options-map
 *   GET /wp-json/supsystic-tables/v1/tables/{id}/options
 *   PUT /wp-json/supsystic-tables/v1/tables/{id}/options
 *   PUT /wp-json/supsystic-tables/v1/tables/{id}/cells/format
 *   PUT /wp-json/supsystic-tables/v1/tables/{id}/cells/visibility
 */
class SupsysticTables_Restapi_Controller_Options extends SupsysticTables_Core_BaseController
{
  /**
   * @param string $namespace
   */
  public function register($namespace)
  {
    $permission = ['SupsysticTables_Restapi_Controller', 'checkPermission'];

    register_rest_route($namespace, '/options-map', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'optionsMap'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/options', [
      [
        'methods' => WP_REST_Server::READABLE,
        'callback' => [$this, 'getOptions'],
        'permission_callback' => $permission,
      ],
      [
        'methods' => 'PUT, PATCH',
        'callback' => [$this, 'updateOptions'],
        'permission_callback' => $permission,
        'args' => [
          'options' => ['type' => 'object', 'required' => true],
        ],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/cells/format', [
      'methods' => 'PUT, PATCH',
      'callback' => [$this, 'formatCells'],
      'permission_callback' => $permission,
      'args' => [
        'range' => ['type' => 'string', 'required' => true],
        'format' => ['type' => 'object', 'required' => true],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/cells/visibility', [
      'methods' => 'PUT, PATCH',
      'callback' => [$this, 'setVisibility'],
      'permission_callback' => $permission,
      'args' => [
        'rows' => ['type' => 'array', 'default' => []],
        'columns' => ['type' => 'array', 'default' => []],
        'mode' => ['type' => 'string', 'default' => 'hidden'],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/cells/merge', [
      'methods' => 'PUT, PATCH',
      'callback' => [$this, 'mergeCells'],
      'permission_callback' => $permission,
      'args' => [
        'range' => ['type' => 'string', 'required' => true],
        'merge' => ['type' => 'boolean', 'default' => true],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/sizes', [
      'methods' => 'PUT, PATCH',
      'callback' => [$this, 'setSizes'],
      'permission_callback' => $permission,
      'args' => [
        'columns' => ['type' => 'object', 'default' => []],
        'rows' => ['type' => 'object', 'default' => []],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/conditional-formats', [
      [
        'methods' => WP_REST_Server::READABLE,
        'callback' => [$this, 'listConditions'],
        'permission_callback' => $permission,
      ],
      [
        'methods' => WP_REST_Server::CREATABLE,
        'callback' => [$this, 'addCondition'],
        'permission_callback' => $permission,
        'args' => [
          'rule' => ['type' => 'object', 'required' => true],
        ],
      ],
      [
        'methods' => WP_REST_Server::DELETABLE,
        'callback' => [$this, 'deleteConditions'],
        'permission_callback' => $permission,
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/conditional-formats/(?P<number>\d+)', [
      'methods' => WP_REST_Server::DELETABLE,
      'callback' => [$this, 'deleteConditions'],
      'permission_callback' => $permission,
    ]);
  }

  private function conditions()
  {
    return new SupsysticTables_Restapi_Conditions($this->getEnvironment());
  }

  /**
   * PUT /tables/{id}/cells/merge
   */
  public function mergeCells(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      if (($blocked = $this->rowsBlocked($id)) !== null) {
        return $blocked;
      }
      $result = $this->cells()->merge($id, (string) $request->get_param('range'), (bool) $request->get_param('merge'));
      $this->cleanTableCache($id);
      $answer = ['success' => true, 'table_id' => $id, 'merged_cells' => $result['merged']];
      if ($result['note'] !== '') {
        $answer['note'] = $result['note'];
      }

      return $this->answer($id, $answer);
    } catch (InvalidArgumentException $e) {
      return $this->restError($e->getMessage(), 422, ['code' => 'invalid_range']);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * PUT /tables/{id}/sizes
   */
  public function setSizes(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $columns = (array) $request->get_param('columns');
      $rows = (array) $request->get_param('rows');
      if (!$columns && !$rows) {
        return $this->restError('Give columns {"A": "120px"} and/or rows {"1": 40}.', 422, ['code' => 'invalid_sizes']);
      }
      if ($rows && ($blocked = $this->rowsBlocked($id)) !== null) {
        return $blocked;
      }
      $model = $this->getModel('tables');
      if (!$model->getById($id)) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      $result = $this->cells()->sizes($id, $columns, $rows);
      $notes = [];
      if ($columns) {
        // The widths apply only without "auto width" (Tables/views/shortcode.twig)
        $settings = $model->getSettings($id);
        $settings = is_array($settings) ? $settings : [];
        if (!empty($settings['features']['auto_width'])) {
          unset($settings['features']['auto_width']);
          $model->set($id, ['settings' => htmlspecialchars(serialize($model->sanitize_array($settings)), ENT_QUOTES)]);
          $notes[] = 'auto_width is now off: column widths apply only without it.';
        }
        if (!empty($settings['styling']['compact']) && isset($settings['tableWidthType']) && $settings['tableWidthType'] === 'auto') {
          $notes[] = 'The table is compact with table_width auto: set table_width to "100%" (or px) for the column widths to apply.';
        }
      }
      $this->cleanTableCache($id);
      $answer = ['success' => true, 'table_id' => $id] + $result;
      if ($notes) {
        $answer['notes'] = $notes;
      }

      return rest_ensure_response($answer);
    } catch (InvalidArgumentException $e) {
      return $this->restError($e->getMessage(), 422, ['code' => 'invalid_sizes']);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * GET /tables/{id}/conditional-formats
   */
  public function listConditions(WP_REST_Request $request)
  {
    return $this->conditionsAnswer($request, function ($id) {
      return $this->conditions()->rules($id);
    });
  }

  /**
   * POST /tables/{id}/conditional-formats
   */
  public function addCondition(WP_REST_Request $request)
  {
    return $this->conditionsAnswer($request, function ($id) use ($request) {
      $rule = $request->get_param('rule');

      return $this->conditions()->add($id, is_array($rule) ? $rule : []);
    }, true);
  }

  /**
   * DELETE /tables/{id}/conditional-formats[/{number}]
   */
  public function deleteConditions(WP_REST_Request $request)
  {
    return $this->conditionsAnswer($request, function ($id) use ($request) {
      return $this->conditions()->delete($id, (int) $request->get_param('number'));
    }, true);
  }

  private function conditionsAnswer(WP_REST_Request $request, callable $fn, $write = false)
  {
    try {
      $id = (int) $request->get_param('id');
      $table = $this->getModel('tables')->getById($id);
      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      if (!$this->conditions()->available()) {
        return $this->restError('Conditional formatting is available in Data Tables PRO (with an active licence).', 422, ['code' => 'pro_required']);
      }
      $source = $this->views()->describeSource($table);
      if (in_array($source['type'], ['pricing', 'woocommerce_products'], true)) {
        return $this->restError('Conditional formatting is for data tables. ' . $source['note'], 422, ['code' => 'not_supported']);
      }
      $rules = $fn($id);
      if ($write) {
        $this->cleanTableCache($id);
      }

      return rest_ensure_response(['success' => true, 'table_id' => $id, 'rules' => $rules]);
    } catch (InvalidArgumentException $e) {
      return $this->restError($e->getMessage(), 422, ['code' => strpos($e->getMessage(), 'Data Tables PRO') !== false ? 'pro_required' : 'invalid_rule']);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  private function options()
  {
    return new SupsysticTables_Restapi_Options($this->getEnvironment());
  }

  private function cells()
  {
    return new SupsysticTables_Restapi_Cells($this->getEnvironment());
  }

  private function views()
  {
    return new SupsysticTables_Restapi_Views($this->getEnvironment());
  }

  /**
   * GET /options-map
   */
  public function optionsMap(WP_REST_Request $request)
  {
    try {
      return rest_ensure_response($this->options()->publicMap());
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * GET /tables/{id}/options
   */
  public function getOptions(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $model = $this->getModel('tables');
      $table = $model->getById($id);
      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      $settings = $model->getSettings($id);
      $meta = $model->getMeta($id);
      $source = $this->views()->describeSource($table);
      $out = [
        'table_id' => $id,
        'pro_active' => $this->options()->isPro(),
        'source' => $source,
        'options' => $this->options()->read(is_array($settings) ? $settings : [], is_array($meta) ? $meta : []),
      ];
      if (in_array($source['type'], ['manual', 'google_sheets', 'ftp'], true)) {
        $out['visibility'] = $this->cells()->hiddenSummary($id);
        $out['layout'] = $this->cells()->layoutSummary($id);
        if ($this->conditions()->available()) {
          $out['conditional_formats'] = count($this->conditions()->rules($id));
        }
      }

      return rest_ensure_response($out);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * PUT /tables/{id}/options
   */
  public function updateOptions(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $model = $this->getModel('tables');
      $table = $model->getById($id);
      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      $source = $this->views()->describeSource($table);
      if ($source['type'] === 'pricing') {
        return $this->restError('A pricing table has its own design: change it in the pricing editor. ' . $source['note'], 422, ['code' => 'not_supported']);
      }
      $changes = $request->get_param('options');
      if (!is_array($changes) || !$changes) {
        return $this->restError('Give options: {name: value}. get_options_map lists them.', 422, ['code' => 'invalid_options']);
      }
      $settings = $model->getSettings($id);
      $settings = is_array($settings) ? $settings : [];
      $meta = $model->getMeta($id);
      $meta = is_array($meta) ? $meta : [];

      $options = $this->options();
      $result = $options->apply($settings, $meta, $changes);
      if ($result['errors']) {
        $proOnly = count(array_filter($result['errors'], function ($m) {
          return strpos($m, 'Data Tables PRO') !== false;
        })) === count($result['errors']);

        return $this->restError('Nothing was changed: ' . implode(' ', array_map(function ($name, $m) {
          return $name . ': ' . $m;
        }, array_keys($result['errors']), $result['errors'])), 422, ['code' => $proOnly ? 'pro_required' : 'invalid_options', 'errors' => $result['errors']]);
      }
      // Never through this route, whatever the options did (defence in depth)
      if (SupsysticTables_Restapi_Options::protectedChanges($settings, $result['settings'])) {
        return $this->restError(SupsysticTables_Restapi_Options::PROTECTED_NOTE, 422, ['code' => 'protected_setting']);
      }

      $new = $model->sanitize_array($result['settings']);
      $model->set($id, ['settings' => htmlspecialchars(serialize($new), ENT_QUOTES)]);
      if ($result['meta'] !== $meta) {
        $model->setMeta($id, $result['meta']);
      }
      foreach ($result['cell_formats'] as $type => $format) {
        $this->retargetCellFormats($id, $type, $format);
      }
      $this->cleanTableCache($id);

      $stored = $model->getSettings($id);
      // Only what changed (the asked options and the ones they switched on); get_table_options has them all
      $before = $options->read($settings, $meta);
      $after = $options->read(is_array($stored) ? $stored : [], $result['meta']);
      $changed = [];
      foreach ($after as $name => $value) {
        if (array_key_exists($name, $changes) || $before[$name] !== $value) {
          $changed[$name] = $value;
        }
      }
      $response = [
        'success' => true,
        'table_id' => $id,
        'options' => $changed,
      ];
      if ($result['notes']) {
        $response['notes'] = $result['notes'];
      }

      return rest_ensure_response($response);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * PUT /tables/{id}/cells/format
   */
  public function formatCells(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      if (($blocked = $this->rowsBlocked($id)) !== null) {
        return $blocked;
      }
      $format = $request->get_param('format');
      if (!is_array($format) || !$format) {
        return $this->restError('Give format: {bold, color, align, type, …}.', 422, ['code' => 'invalid_format']);
      }
      $settings = $this->getModel('tables')->getSettings($id);
      $result = $this->cells()->format($id, (string) $request->get_param('range'), $format, is_array($settings) ? $settings : [], $this->options()->isPro());
      $this->cleanTableCache($id);

      return $this->answer($id, ['success' => true, 'table_id' => $id] + $result);
    } catch (InvalidArgumentException $e) {
      return $this->restError($e->getMessage(), 422, ['code' => strpos($e->getMessage(), 'Data Tables PRO') !== false ? 'pro_required' : 'invalid_format']);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * PUT /tables/{id}/cells/visibility
   */
  public function setVisibility(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      if (($blocked = $this->rowsBlocked($id)) !== null) {
        return $blocked;
      }
      $result = $this->cells()->visibility($id, (array) $request->get_param('rows'), (array) $request->get_param('columns'), (string) $request->get_param('mode'));
      $this->cleanTableCache($id);

      return $this->answer($id, ['success' => true, 'table_id' => $id] + $result);
    } catch (InvalidArgumentException $e) {
      return $this->restError($e->getMessage(), 422, ['code' => 'invalid_visibility']);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * Formatting changes the stored rows: tables whose rows come from a database, WooCommerce or a pricing builder
   * have none.
   */
  private function rowsBlocked($id)
  {
    $table = $this->getModel('tables')->getById((int) $id);
    if (!$table) {
      return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
    }
    $source = $this->views()->describeSource($table);
    if (!$source['rows_editable']) {
      return $this->restError('This table does not keep its own rows. ' . $source['note'], 422, ['code' => 'read_only_source', 'source' => $source]);
    }

    return null;
  }

  /**
   * The answer of a cell change, with a warning for tables a sync replaces.
   */
  private function answer($id, array $data)
  {
    $table = $this->getModel('tables')->getById((int) $id);
    $source = $table ? $this->views()->describeSource($table) : null;
    if ($source && in_array($source['type'], ['google_sheets', 'ftp'], true)) {
      $data['warning'] = 'The next sync replaces the rows and with them this formatting. ' . $source['note'];
    }

    return rest_ensure_response($data);
  }

  /**
   * The editor writes the table's currency/percent format into every cell of that type on save; so does the API.
   */
  private function retargetCellFormats($id, $type, $format)
  {
    $model = $this->getModel('tables');
    $changed = [];
    foreach ($model->getRowsWithId((int) $id) as $rowId => $row) {
      $touched = false;
      foreach ((isset($row['cells']) && is_array($row['cells']) ? $row['cells'] : []) as $c => $cell) {
        if (is_array($cell) && isset($cell['formatType']) && $cell['formatType'] === $type && (!isset($cell['format']) || $cell['format'] !== $format)) {
          $row['cells'][$c]['format'] = $format;
          $touched = true;
        }
      }
      if ($touched) {
        $changed[$rowId] = $row;
      }
    }
    if ($changed) {
      $model->updateRowsByIds((int) $id, $changed);
    }
  }

  private function cleanTableCache($id)
  {
    $tables = $this->getEnvironment()->getModule('tables');
    if ($tables && method_exists($tables->getController(), 'cleanCache')) {
      $tables->getController()->cleanCache((int) $id);
    }
  }

  private function restError($message, $status = 500, array $extra = [])
  {
    return new WP_REST_Response(array_merge(['success' => false, 'message' => $message], $extra), $status);
  }
}
