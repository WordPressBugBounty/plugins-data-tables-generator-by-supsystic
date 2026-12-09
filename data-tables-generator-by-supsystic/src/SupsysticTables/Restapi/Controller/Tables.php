<?php

/**
 * Class SupsysticTables_Restapi_Controller_Tables
 *
 * Read-only table endpoints (FREE). Write operations are provided by the
 * Data Tables Generator PRO when its license is active.
 *
 * Routes:
 *   GET  /wp-json/supsystic-tables/v1/tables
 *   GET  /wp-json/supsystic-tables/v1/tables/{id}
 */
class SupsysticTables_Restapi_Controller_Tables extends SupsysticTables_Core_BaseController
{
  /**
   * @param string $namespace
   */
  public function register($namespace)
  {
    $permission = ['SupsysticTables_Restapi_Controller', 'checkPermission'];

    // Collection
    register_rest_route($namespace, '/tables', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'index'],
      'permission_callback' => $permission,
      'args' => [
        'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
        'per_page' => ['type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100],
        'search' => ['type' => 'string', 'default' => ''],
      ],
    ]);

    // Single item
    register_rest_route($namespace, '/tables/(?P<id>\d+)', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'show'],
      'permission_callback' => $permission,
      'args' => [
        'include_data' => ['type' => 'boolean', 'default' => true],
      ],
    ]);

    // What a pricing table and a WooCommerce product table show (read-only, for the MCP tools of AI assistants)
    register_rest_route($namespace, '/tables/(?P<id>\d+)/pricing', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'pricing'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/products', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'products'],
      'permission_callback' => $permission,
      'args' => [
        'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
        'per_page' => ['type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 500],
        'search' => ['type' => 'string', 'default' => ''],
      ],
    ]);
  }

  /**
   * GET /tables/{id}/pricing
   */
  public function pricing(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $table = $this->getModel('tables')->getById($id);
      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      $views = new SupsysticTables_Restapi_Views($this->getEnvironment());
      if (!$views->isPricing($table)) {
        return $this->restError('This is not a pricing table: read it with get_table or get_rows.', 422);
      }

      return rest_ensure_response(['table_id' => $id, 'title' => $table->title] + $views->pricingPlans($table));
    } catch (Throwable $e) {
      return $this->restError($e->getMessage());
    }
  }

  /**
   * GET /tables/{id}/products
   */
  public function products(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $table = $this->getModel('tables')->getById($id);
      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }
      $views = new SupsysticTables_Restapi_Views($this->getEnvironment());
      if (!$views->isProducts($table)) {
        return $this->restError('This is not a WooCommerce product table: read it with get_table or get_rows.', 422);
      }
      $data = $views->productRows($table, (int) $request->get_param('page'), (int) $request->get_param('per_page'), (string) $request->get_param('search'));

      return rest_ensure_response(['table_id' => $id, 'title' => $table->title] + $data);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 422);
    }
  }

  /**
   * GET /tables
   */
  public function index(WP_REST_Request $request)
  {
    try {
      $tablesModel = $this->getModel('tables');
      $page = (int) $request->get_param('page');
      $perPage = (int) $request->get_param('per_page');
      $search = (string) $request->get_param('search');
      $offset = ($page - 1) * $perPage;

      if (!empty($search)) {
        $rows = $tablesModel->getListTbl([
          'search' => ['text_like' => $search],
          'orderBy' => 'id',
          'sortOrder' => 'DESC',
          'rowsLimit' => $perPage,
          'limitStart' => $offset,
        ]);
        $total = count(
          $tablesModel->getListTbl([
            'search' => ['text_like' => $search],
            'orderBy' => 'id',
            'sortOrder' => 'DESC',
            'rowsLimit' => 99999,
            'limitStart' => 0,
          ]),
        );
      } else {
        $all = $tablesModel->getAll(['order' => 'DESC', 'order_by' => 'id', 'limit' => $perPage, 'offset' => $offset]);
        $rows = $all;
        $total = $tablesModel->getTablesCount();
      }

      $tables = [];
      foreach ((array) $rows as $row) {
        $tables[] = $this->formatTableMeta($row);
      }

      return rest_ensure_response([
        'data' => $tables,
        'total' => (int) $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
      ]);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage());
    }
  }

  /**
   * GET /tables/{id}
   */
  public function show(WP_REST_Request $request)
  {
    try {
      $id = (int) $request->get_param('id');
      $includeData = (bool) $request->get_param('include_data');
      $tablesModel = $this->getModel('tables');
      $table = $tablesModel->getById($id);

      if (!$table) {
        return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
      }

      return rest_ensure_response($this->formatTable($table, $includeData));
    } catch (Throwable $e) {
      return $this->restError($e->getMessage());
    }
  }

  // -------------------------------------------------------------------------
  // Helpers
  // -------------------------------------------------------------------------

  private function formatTableMeta($table)
  {
    $table = (object) $table;
    return [
      'id' => (int) $table->id,
      'title' => $table->title,
      'created_at' => isset($table->created_at) ? $table->created_at : null,
      'shortcode' => '[supsystic-tables id="' . (int) $table->id . '"]',
      'type' => isset($table->table_type) && $table->table_type !== '' ? (string) $table->table_type : 'default',
    ];
  }

  private function formatTable($table, $includeData = true)
  {
    $result = $this->formatTableMeta($table);

    $settings = [];
    if (!empty($table->settings)) {
      $decoded = is_string($table->settings) ? @unserialize($table->settings, ['allowed_classes' => false]) : $table->settings;
      $settings = is_array($decoded) ? $decoded : [];
    }
    $hidden = [];
    $result['settings'] = $this->getModel('tables')->hideSecretSettings($settings, $hidden);
    $result['hidden_settings'] = $hidden;
    // Where the rows come from and whether they may be changed (pricing and product tables are read with their own tools)
    $result['source'] = (new SupsysticTables_Restapi_Views($this->getEnvironment()))->describeSource($table);

    $meta = [];
    if (!empty($table->meta)) {
      $decoded = is_string($table->meta) ? @unserialize($table->meta, ['allowed_classes' => false]) : $table->meta;
      $meta = is_array($decoded) ? $decoded : [];
    }
    $result['meta'] = $meta;

    if ($includeData) {
      $tablesModel = $this->getModel('tables');
      $result['rows'] = $tablesModel->getRows((int) $table->id);
      $result['cols'] = $tablesModel->getColumns((int) $table->id);
    }

    return $result;
  }

  private function restError($message, $status = 500)
  {
    return new WP_REST_Response(['success' => false, 'message' => $message], $status);
  }
}
