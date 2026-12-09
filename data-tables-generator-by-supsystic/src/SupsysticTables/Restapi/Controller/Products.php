<?php

/**
 * Class SupsysticTables_Restapi_Controller_Products
 *
 * WooCommerce product tables: what they can show, creating one (through the table wizard) and changing its settings
 * (columns, titles, products, categories, filters). Free and PRO; the PRO choices need an active PRO licence. The
 * products themselves are changed in WooCommerce.
 *
 * Routes:
 *   GET  /wp-json/supsystic-tables/v1/product-columns
 *   POST /wp-json/supsystic-tables/v1/product-tables
 *   GET  /wp-json/supsystic-tables/v1/tables/{id}/product-table
 *   PUT  /wp-json/supsystic-tables/v1/tables/{id}/product-table
 */
class SupsysticTables_Restapi_Controller_Products extends SupsysticTables_Core_BaseController
{
  /**
   * @param string $namespace
   */
  public function register($namespace)
  {
    $permission = ['SupsysticTables_Restapi_Controller', 'checkPermission'];

    register_rest_route($namespace, '/product-columns', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'choices'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/product-tables', [
      'methods' => WP_REST_Server::CREATABLE,
      'callback' => [$this, 'create'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/product-table', [
      [
        'methods' => WP_REST_Server::READABLE,
        'callback' => [$this, 'show'],
        'permission_callback' => $permission,
      ],
      [
        'methods' => 'PUT, PATCH',
        'callback' => [$this, 'update'],
        'permission_callback' => $permission,
      ],
    ]);
  }

  private function products()
  {
    return new SupsysticTables_Restapi_Products($this->getEnvironment());
  }

  /**
   * GET /product-columns
   */
  public function choices(WP_REST_Request $request)
  {
    try {
      if (!$this->products()->wooActive()) {
        return $this->wooInactive();
      }

      return rest_ensure_response($this->products()->choices());
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * POST /product-tables
   */
  public function create(WP_REST_Request $request)
  {
    try {
      $products = $this->products();
      if (!$products->wooActive()) {
        return $this->wooInactive();
      }
      $input = $request->get_json_params();
      if (!is_array($input)) {
        $input = $request->get_body_params();
      }
      $result = $products->create(is_array($input) ? $input : []);

      return rest_ensure_response([
        'success' => true,
        'table_id' => (int) $result['id'],
        'title' => $result['title'],
        'shortcode' => $result['shortcode'],
        'settings' => $products->read($this->getModel('tables')->getById((int) $result['id'])),
      ]);
    } catch (InvalidArgumentException $e) {
      return $this->invalid($e);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * GET /tables/{id}/product-table
   */
  public function show(WP_REST_Request $request)
  {
    try {
      $table = $this->productTable((int) $request->get_param('id'));
      if ($table instanceof WP_REST_Response) {
        return $table;
      }

      return rest_ensure_response(['table_id' => (int) $table->id, 'pro_active' => $this->products()->isPro()] + $this->products()->read($table));
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * PUT /tables/{id}/product-table
   */
  public function update(WP_REST_Request $request)
  {
    try {
      $table = $this->productTable((int) $request->get_param('id'));
      if ($table instanceof WP_REST_Response) {
        return $table;
      }
      $changes = $request->get_json_params();
      if (!is_array($changes)) {
        $changes = $request->get_body_params();
      }
      $settings = $this->products()->update($table, is_array($changes) ? $changes : []);
      $this->cleanTableCache((int) $table->id);

      return rest_ensure_response(['success' => true, 'table_id' => (int) $table->id] + $settings);
    } catch (InvalidArgumentException $e) {
      return $this->invalid($e);
    } catch (Throwable $e) {
      return $this->restError($e->getMessage(), 500);
    }
  }

  /**
   * The table when it is a product table, else the error answer.
   * @param int $id
   * @return object|WP_REST_Response
   */
  private function productTable($id)
  {
    if (!$this->products()->wooActive()) {
      return $this->wooInactive();
    }
    $table = $this->getModel('tables')->getById($id);
    if (!$table) {
      return $this->restError(sprintf('Table with ID %d not found.', $id), 404);
    }
    if (!isset($table->table_type) || $table->table_type !== 'woo_product_table') {
      return $this->restError('This is not a WooCommerce product table: change it with the table tools (update_table_options, set_rows …).', 422, ['code' => 'not_product_table']);
    }

    return $table;
  }

  private function invalid(InvalidArgumentException $e)
  {
    $message = $e->getMessage();
    $code = strpos($message, 'Data Tables PRO') !== false ? (strpos($message, 'would reset') !== false ? 'pro_settings_would_be_lost' : 'pro_required') : 'invalid_product_table';

    return $this->restError($message, 422, ['code' => $code]);
  }

  private function wooInactive()
  {
    return $this->restError('WooCommerce is not active on this site.', 422, ['code' => 'woocommerce_inactive']);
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
