<?php

/**
 * Class SupsysticTables_Restapi_Controller_PricingEdit
 *
 * Creating and editing pricing tables (free; the monthly/yearly switcher and the premium themes need PRO).
 *
 * Routes:
 *   GET    /wp-json/supsystic-tables/v1/pricing-templates
 *   POST   /wp-json/supsystic-tables/v1/pricing-tables
 *   PUT    /wp-json/supsystic-tables/v1/tables/{id}/pricing
 *   POST   /wp-json/supsystic-tables/v1/tables/{id}/pricing/plans
 *   PUT    /wp-json/supsystic-tables/v1/tables/{id}/pricing/plans/{number}
 *   DELETE /wp-json/supsystic-tables/v1/tables/{id}/pricing/plans/{number}
 */
class SupsysticTables_Restapi_Controller_PricingEdit extends SupsysticTables_Core_BaseController
{
  /**
   * @param string $namespace
   */
  public function register($namespace)
  {
    $permission = ['SupsysticTables_Restapi_Controller', 'checkPermission'];

    register_rest_route($namespace, '/pricing-templates', [
      'methods' => WP_REST_Server::READABLE,
      'callback' => [$this, 'templates'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/pricing-tables', [
      'methods' => WP_REST_Server::CREATABLE,
      'callback' => [$this, 'create'],
      'permission_callback' => $permission,
      'args' => [
        'plans' => ['type' => 'array', 'required' => true],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/pricing', [
      'methods' => 'PUT, PATCH',
      'callback' => [$this, 'updateTable'],
      'permission_callback' => $permission,
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/pricing/plans', [
      'methods' => WP_REST_Server::CREATABLE,
      'callback' => [$this, 'addPlan'],
      'permission_callback' => $permission,
      'args' => [
        'plan' => ['type' => 'object', 'required' => true],
        'position' => ['type' => 'integer', 'default' => 0],
      ],
    ]);
    register_rest_route($namespace, '/tables/(?P<id>\d+)/pricing/plans/(?P<number>\d+)', [
      [
        'methods' => 'PUT, PATCH',
        'callback' => [$this, 'updatePlan'],
        'permission_callback' => $permission,
        'args' => [
          'changes' => ['type' => 'object', 'required' => true],
        ],
      ],
      [
        'methods' => WP_REST_Server::DELETABLE,
        'callback' => [$this, 'deletePlan'],
        'permission_callback' => $permission,
      ],
    ]);
  }

  private function editor()
  {
    return new SupsysticTables_Restapi_PricingEdit($this->getEnvironment());
  }

  /**
   * GET /pricing-templates
   */
  public function templates(WP_REST_Request $request)
  {
    return $this->run(function () {
      return ['templates' => $this->editor()->templates(), 'switcher_available' => !empty($this->getEnvironment()->getModule('pricing')->getCapabilities()['toggle'])];
    });
  }

  /**
   * POST /pricing-tables
   */
  public function create(WP_REST_Request $request)
  {
    return $this->run(function () use ($request) {
      $params = $request->get_json_params();
      $params = is_array($params) && $params ? $params : $request->get_params();
      $id = $this->editor()->create(array_intersect_key((array) $params, array_flip(['title', 'template', 'plans', 'hover_animation', 'billing'])));

      return $this->answer($id, ['created' => true]);
    });
  }

  /**
   * PUT /tables/{id}/pricing
   */
  public function updateTable(WP_REST_Request $request)
  {
    return $this->run(function () use ($request) {
      $id = (int) $request->get_param('id');
      $params = $request->get_json_params();
      $params = is_array($params) ? $params : [];
      if (isset($params['title'])) {
        $title = trim(sanitize_text_field((string) $params['title']));
        if ($title === '') {
          throw new InvalidArgumentException('title: give a text.');
        }
        $this->requirePricing($id);
        $this->getModel('tables')->set($id, ['title' => $title]);
        unset($params['title']);
      }
      if ($params) {
        $this->editor()->updateTable($id, $params);
      }

      return $this->answer($id);
    });
  }

  /**
   * POST /tables/{id}/pricing/plans
   */
  public function addPlan(WP_REST_Request $request)
  {
    return $this->run(function () use ($request) {
      $id = (int) $request->get_param('id');
      $plan = $request->get_param('plan');
      $this->editor()->addPlan($id, is_array($plan) ? $plan : [], (int) $request->get_param('position'));

      return $this->answer($id);
    });
  }

  /**
   * PUT /tables/{id}/pricing/plans/{number}
   */
  public function updatePlan(WP_REST_Request $request)
  {
    return $this->run(function () use ($request) {
      $id = (int) $request->get_param('id');
      $changes = $request->get_param('changes');
      if (!is_array($changes) || !$changes) {
        throw new InvalidArgumentException('changes: give the plan keys to change, e.g. {"price": "$29"}.');
      }
      $this->editor()->updatePlan($id, (int) $request->get_param('number'), $changes);

      return $this->answer($id);
    });
  }

  /**
   * DELETE /tables/{id}/pricing/plans/{number}
   */
  public function deletePlan(WP_REST_Request $request)
  {
    return $this->run(function () use ($request) {
      $id = (int) $request->get_param('id');
      $this->editor()->deletePlan($id, (int) $request->get_param('number'));

      return $this->answer($id);
    });
  }

  private function requirePricing($id)
  {
    $table = $this->getModel('tables')->getById((int) $id);
    if (!$table || !isset($table->table_type) || $table->table_type !== 'pricing_table') {
      throw new InvalidArgumentException('This is not a pricing table.');
    }

    return $table;
  }

  /**
   * The table as get_pricing_table reads it, after a change.
   */
  private function answer($id, array $extra = [])
  {
    $this->cleanTableCache($id);
    $table = $this->getModel('tables')->getById((int) $id);
    $plans = (new SupsysticTables_Restapi_Views($this->getEnvironment()))->pricingPlans($table);
    $shortcode = $this->getConfig()->get('shortcode_name') ?: 'supsystic-tables';

    return array_merge(['success' => true, 'table_id' => (int) $id, 'title' => (string) $table->title, 'shortcode' => '[' . $shortcode . ' id=' . (int) $id . ']'], $extra, $plans);
  }

  private function run(callable $fn)
  {
    try {
      return rest_ensure_response($fn());
    } catch (InvalidArgumentException $e) {
      $message = $e->getMessage();
      $code = strpos($message, 'Data Tables PRO') !== false ? 'pro_required' : ($message === 'This is not a pricing table.' ? 'not_pricing_table' : 'invalid_pricing');

      return new WP_REST_Response(['success' => false, 'code' => $code, 'message' => $message], 422);
    } catch (Throwable $e) {
      return new WP_REST_Response(['success' => false, 'message' => $e->getMessage()], 500);
    }
  }

  private function cleanTableCache($id)
  {
    $tables = $this->getEnvironment()->getModule('tables');
    if ($tables && method_exists($tables->getController(), 'cleanCache')) {
      $tables->getController()->cleanCache((int) $id);
    }
  }
}
