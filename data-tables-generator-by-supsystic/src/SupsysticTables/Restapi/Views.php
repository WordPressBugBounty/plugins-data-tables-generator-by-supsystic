<?php

/**
 * Class SupsysticTables_Restapi_Views
 *
 * What a table shows, read for the REST API (and the MCP tools of AI assistants), for every kind of table:
 * where its data comes from, the plans of a pricing table, the products of a WooCommerce product table.
 * Shared by the read-only API of the free plugin and the full API of PRO.
 */
class SupsysticTables_Restapi_Views
{
  /** @var RscDtgs_Environment */
  private $environment;

  public function __construct($environment)
  {
    $this->environment = $environment;
  }

  /**
   * @param object $table
   * @return bool
   */
  public function isPricing($table)
  {
    return isset($table->table_type) && $table->table_type === 'pricing_table';
  }

  /**
   * @param object $table
   * @return bool
   */
  public function isProducts($table)
  {
    if (isset($table->table_type) && $table->table_type === 'woo_product_table') {
      return true;
    }
    $woo = isset($table->woo_settings) && is_array($table->woo_settings) ? $table->woo_settings : [];

    return !empty($woo['woocommerce']['enable']) && in_array($woo['woocommerce']['enable'], ['on', '1', 1, true], true);
  }

  /**
   * Where the data the table shows comes from, so an assistant knows what it may change.
   * @param object $table
   * @return array type: manual | google_sheets | ftp | database | woocommerce_products | pricing
   */
  public function describeSource($table)
  {
    $settings = isset($table->settings) && is_array($table->settings) ? $table->settings : [];
    if ($this->isPricing($table)) {
      return ['type' => 'pricing', 'rows_editable' => false, 'note' => 'A pricing table: read its plans with get_pricing_table, change them with update_pricing_plan, add_pricing_plan, delete_pricing_plan and update_pricing_table. It has no rows and no charts.'];
    }
    if ($this->isProducts($table)) {
      return ['type' => 'woocommerce_products', 'rows_editable' => false, 'note' => 'Rows are WooCommerce products: read them with get_product_table, choose the products and columns with update_product_table; the products themselves are changed in WooCommerce.'];
    }
    if (!empty($settings['source']['database']) && $settings['source']['database'] === 'on') {
      return [
        'type' => 'database',
        'rows_editable' => false,
        'database_table' => isset($settings['source']['dbTable']) ? (string) $settings['source']['dbTable'] : '',
        'note' => 'Rows come from a database table: get_rows and export_json return them; change the data in the database.',
      ];
    }
    $importer = $this->environment->isPro() ? $this->environment->getModule('importer') : null;
    $sync = $importer && method_exists($importer, 'getActiveAutoImportSource') ? $importer->getActiveAutoImportSource($table) : '';
    if ($sync !== '') {
      $source = [
        'type' => $sync === 'google' ? 'google_sheets' : 'ftp',
        'rows_editable' => true,
        'note' => 'Rows are replaced by every sync from ' . ($sync === 'google' ? 'Google Sheets' : 'the FTP file') . ': changes made here are lost, edit the source instead.',
      ];
      if (method_exists($importer, 'getSyncMode')) {
        $source['sync_mode'] = $importer->getSyncMode($table, $sync);
        $status = $importer->getSyncStatus((int) $table->id);
        if (!empty($status['okTime'])) {
          $source['last_sync'] = gmdate('c', (int) $status['okTime']);
        }
      }
      return $source;
    }

    return ['type' => 'manual', 'rows_editable' => true];
  }

  /**
   * The plans of a pricing table as text: name, description, price and period (both prices with the billing switcher),
   * badge, features, buttons with their links.
   * @param object $table
   * @return array
   */
  public function pricingPlans($table)
  {
    $builder = $this->environment->getModule('core')->getModelsFactory()->get('builder', 'pricing')->getBuilder($table);
    $result = [
      'template' => isset($builder['template']) ? (string) $builder['template'] : '',
      'switcher' => null,
      'plans' => [],
    ];
    if (!empty($builder['toggle'])) {
      $options = !empty($builder['toggleOptions']) ? $builder['toggleOptions'] : [['key' => 'monthly', 'label' => 'Monthly'], ['key' => 'yearly', 'label' => 'Yearly']];
      $result['switcher'] = [
        'heading' => isset($builder['toggleText']) ? (string) $builder['toggleText'] : '',
        'default' => isset($builder['toggleDefault']) ? (string) $builder['toggleDefault'] : '',
        'options' => array_values(array_map(function ($o) {
          return ['key' => isset($o['key']) ? (string) $o['key'] : '', 'label' => isset($o['label']) ? (string) $o['label'] : ''];
        }, (array) $options)),
      ];
    }
    $html = isset($builder['html']) ? (string) $builder['html'] : '';
    if ($html === '' || !class_exists('DOMDocument')) {
      return $result;
    }

    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    // The meta tag keeps UTF-8 text (Cyrillic, accents, emoji) as it is
    $doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($doc);
    $has = function ($class) {
      return 'contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")';
    };
    $text = function ($node) {
      return $node ? trim(preg_replace('/\s+/u', ' ', $node->textContent)) : '';
    };

    foreach ($xpath->query('//article[' . $has('st-pricing-card') . ']') as $card) {
      $first = function ($query) use ($xpath, $card) {
        $list = $xpath->query($query, $card);
        return $list && $list->length ? $list->item(0) : null;
      };
      $price = $first('.//*[' . $has('st-pricing-price') . ']');
      $plan = [
        'name' => $text($first('.//*[' . $has('st-pricing-header') . ']//h1|.//*[' . $has('st-pricing-header') . ']//h2|.//*[' . $has('st-pricing-header') . ']//h3|.//*[' . $has('st-pricing-header') . ']//h4')),
        'description' => $text($first('.//*[' . $has('st-pricing-header') . ']//p')),
        'price' => $text($price ? $xpath->query('.//strong', $price)->item(0) : null),
        'period' => $text($price ? $xpath->query('.//small', $price)->item(0) : null),
        'badge' => $text($first('.//*[' . $has('st-pricing-badge') . ']')),
        'highlighted' => strpos(' ' . $card->getAttribute('class') . ' ', ' st-pricing-featured ') !== false,
        'features' => [],
        'buttons' => [],
      ];
      // With the billing switcher every price and period has its value for each option
      foreach ($price ? $xpath->query('.//*[@*[starts-with(name(), "data-price-") or starts-with(name(), "data-period-")]]', $price) : [] as $node) {
        foreach ($node->attributes as $attr) {
          if (preg_match('/^data-(price|period)-([a-z0-9_-]+)$/', $attr->name, $m)) {
            $plan['prices'][$m[2]][$m[1]] = trim($attr->value);
          }
        }
      }
      foreach ($xpath->query('.//li', $card) as $li) {
        $feature = $text($li);
        if ($feature !== '') {
          $plan['features'][] = $feature;
        }
      }
      foreach ($xpath->query('.//a|.//button', $card) as $button) {
        $label = $text($button);
        if ($label === '' || $xpath->query('ancestor::li', $button)->length) {
          continue;
        }
        $item = ['text' => $label];
        $href = $button->getAttribute('href');
        if ($href !== '' && $href !== '#') {
          $item['url'] = $href;
        }
        $products = $button->getAttribute('data-st-products');
        if ($products !== '') {
          $item['woocommerce_products'] = $products;
        }
        $plan['buttons'][] = $item;
      }
      $result['plans'][] = $plan;
    }
    // The switcher of the wizard and the editor keeps one HTML per option with the same cards: their prices
    if (!empty($builder['toggle']) && !empty($builder['toggleVariants']) && is_array($builder['toggleVariants'])) {
      foreach ($builder['toggleVariants'] as $key => $variantHtml) {
        $variant = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $variant->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . (string) $variantHtml . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $vx = new DOMXPath($variant);
        foreach ($vx->query('//article[' . $has('st-pricing-card') . ']') as $i => $card) {
          if (!isset($result['plans'][$i])) {
            continue;
          }
          $price = $vx->query('.//*[' . $has('st-pricing-price') . ']', $card)->item(0);
          $result['plans'][$i]['prices'][(string) $key] = [
            'price' => $text($price ? $vx->query('.//strong', $price)->item(0) : null),
            'period' => $text($price ? $vx->query('.//small', $price)->item(0) : null),
          ];
        }
      }
    }

    return $result;
  }

  /**
   * The products a WooCommerce product table shows, as text: the columns of the table and one row per product.
   * @param object $table
   * @param int $page 1 and up
   * @param int $perPage 1 to 500
   * @param string $search
   * @return array
   */
  public function productRows($table, $page = 1, $perPage = 100, $search = '')
  {
    if (!class_exists('WooCommerce') || !function_exists('wc_get_product')) {
      throw new RuntimeException('WooCommerce is not active on this site.');
    }
    $factory = $this->environment->getModule('core')->getModelsFactory();
    $wooModel = $factory->get('wootables', 'woocommerce');
    $settings = isset($table->woo_settings) && is_array($table->woo_settings) ? $table->woo_settings : [];
    if (empty($settings) && method_exists($factory->get('tables'), 'getWooSettings')) {
      $settings = $factory->get('tables')->getWooSettings((int) $table->id);
      $settings = is_array($settings) ? $settings : [];
    }
    $wooSettings = $wooModel->getSettingValue($settings, 'woocommerce', []);
    $columns = $wooModel->getOrderColumns($wooModel->getSettingValue($wooSettings, 'order'), ['add_to_cart']);
    $perPage = max(1, min(500, (int) $perPage));
    $page = max(1, (int) $page);

    $products = $wooModel->getRows((int) $table->id, $settings, ($page - 1) * $perPage, $perPage, $search !== '' ? $search : false, true);
    $rows = [];
    foreach ((array) $products as $product) {
      $row = ['id' => isset($product['id']) ? (int) $product['id'] : 0];
      foreach ($columns as $column) {
        $slug = $column['slug'];
        $row[$slug] = $this->plainValue(isset($product[$slug]) ? $product[$slug] : '');
      }
      $rows[] = $row;
    }

    return [
      'columns' => array_values(array_map(function ($c) {
        // The heading shown on the page: the display name when it is on, else the column name
        $title = !empty($c['show_display_name']) && !empty($c['display_name']) ? $c['display_name'] : '';
        foreach (['name', 'original_name'] as $key) {
          $title = $title !== '' ? $title : (isset($c[$key]) ? trim((string) $c[$key]) : '');
        }

        return ['key' => $c['slug'], 'title' => $title !== '' ? $title : $c['slug'], 'hidden' => !empty($c['hide_column'])];
      }, $columns)),
      'rows' => $rows,
      'page' => $page,
      'per_page' => $perPage,
      'has_more' => count((array) $products) >= $perPage,
    ];
  }

  /**
   * A cell of a product table as text; an image gives its address, a link its text.
   * @param mixed $value
   * @return string|int|float
   */
  private function plainValue($value)
  {
    if (is_array($value)) {
      $value = implode(', ', array_map([$this, 'plainValue'], $value));
    }
    if (!is_string($value)) {
      return is_scalar($value) ? $value : '';
    }
    if (preg_match('/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $value, $m)) {
      return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES, 'UTF-8')));
  }
}
